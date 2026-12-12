<?php
/**
 * Task 6 - RESTful Web API for tickets (administrator session required).
 *
 *   GET    /api/tickets.php          -> all tickets
 *   GET    /api/tickets.php?id=1     -> one ticket
 *   PATCH  /api/tickets.php?id=1     -> update status, priority, or assignee (JSON + CSRF header)
 *
 * Status codes: 200, 400, 401, 403, 404, 405 (500 for unexpected server errors).
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function json_out(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

// ---- Authentication & authorization --------------------------------
$user = current_user();
if ($user === null) {
    json_out(401, ['success' => false, 'message' => 'Authentication required']);
}
if ($user['role'] !== 'admin') {
    json_out(403, ['success' => false, 'message' => 'Access forbidden: administrators only']);
}
// Convenience for API testers: the session's CSRF token is returned as a header.
header('X-CSRF-Token: ' . csrf_token());

// ---- Method check ---------------------------------------------------
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'PATCH'], true)) {
    header('Allow: GET, PATCH');
    json_out(405, ['success' => false, 'message' => 'HTTP method not supported']);
}

// ---- Validate ticket id (when supplied) ------------------------------
$id = null;
if (array_key_exists('id', $_GET)) {
    $id = valid_ticket_id($_GET['id']);
    if ($id === null) {
        json_out(400, ['success' => false, 'message' => 'Invalid ticket id: must be a positive integer']);
    }
}

try {
    $pdo = db();

    // ================= GET =================
    if ($method === 'GET') {
        if ($id === null) {
            $rows = $pdo->query(
                'SELECT ticket_id, category, priority, status FROM tickets ORDER BY ticket_id'
            )->fetchAll();
            foreach ($rows as &$r) {
                $r['ticket_id'] = (int)$r['ticket_id'];
            }
            unset($r);
            json_out(200, ['success' => true, 'data' => $rows]);
        }

        $stmt = $pdo->prepare(
            'SELECT ticket_id, category, description, priority, status
               FROM tickets WHERE ticket_id = :id'
        );
        $stmt->execute([':id' => $id]);
        $ticket = $stmt->fetch();
        if (!$ticket) {
            json_out(404, ['success' => false, 'message' => 'Ticket not found']);
        }
        $ticket['ticket_id'] = (int)$ticket['ticket_id'];
        json_out(200, ['success' => true, 'data' => $ticket]);
    }

    // ================= PATCH =================
    if ($id === null) {
        json_out(400, ['success' => false, 'message' => 'Ticket id is required']);
    }

    // CSRF protection for the state-changing API call
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $real = $_SESSION['csrf'] ?? '';
    if (!is_string($real) || $real === '' || !is_string($sent) || !hash_equals($real, $sent)) {
        json_out(403, ['success' => false, 'message' => 'Invalid or missing CSRF token']);
    }

    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body) || !$body) {
        json_out(400, ['success' => false, 'message' => 'Request body must be a non-empty JSON object']);
    }
    if (isset($body['status']) && (!is_string($body['status']) || !in_array($body['status'], STATUSES, true))) {
        json_out(400, ['success' => false, 'message' => 'Invalid status. Allowed: Open, In Progress, Resolved']);
    }
    if (isset($body['priority']) && (!is_string($body['priority']) || !in_array($body['priority'], PRIORITIES, true))) {
        json_out(400, ['success' => false, 'message' => 'Invalid priority.']);
    }
    if (!array_key_exists('status', $body) && !array_key_exists('priority', $body) && !array_key_exists('assigned_to', $body)) {
        json_out(400, ['success' => false, 'message' => 'Provide status, priority, or assigned_to to update']);
    }

    $stmt = $pdo->prepare('SELECT ticket_id, user_id, status, priority, assigned_to, created_at FROM tickets WHERE ticket_id = :id');
    $stmt->execute([':id' => $id]);
    $ticket = $stmt->fetch();
    if (!$ticket) {
        json_out(404, ['success' => false, 'message' => 'Ticket not found']);
    }

    $changes = [];
    $params = [':id' => $id];
    $auditEvents = [];
    $statusChanged = false;
    if (isset($body['status']) && $ticket['status'] !== $body['status']) {
        $changes[] = 'status = :status';
        $params[':status'] = $body['status'];
        $auditEvents[] = ['status_changed', 'Status changed from ' . $ticket['status'] . ' to ' . $body['status'] . '.'];
        $statusChanged = true;
    }
    if (isset($body['priority']) && $ticket['priority'] !== $body['priority']) {
        $changes[] = 'priority = :priority';
        $params[':priority'] = $body['priority'];
        $changes[] = 'sla_due_at = :sla_due_at';
        $params[':sla_due_at'] = sla_due_at($body['priority'], $ticket['created_at']);
        $auditEvents[] = ['priority_changed', 'Priority changed from ' . $ticket['priority'] . ' to ' . $body['priority'] . '.'];
    }
    $notifyAssignee = null;
    if (array_key_exists('assigned_to', $body)) {
        $assignedTo = $body['assigned_to'];
        if ($assignedTo !== null && (!is_int($assignedTo) || $assignedTo < 1)) {
            json_out(400, ['success' => false, 'message' => 'assigned_to must be a positive admin user id or null']);
        }
        if ($assignedTo !== null) {
            $assigneeStmt = $pdo->prepare("SELECT user_id FROM users WHERE user_id = :id AND role = 'admin'");
            $assigneeStmt->execute([':id' => $assignedTo]);
            if (!$assigneeStmt->fetch()) {
                json_out(400, ['success' => false, 'message' => 'Assignee must be an administrator']);
            }
        }
        $existingAssignee = $ticket['assigned_to'] === null ? null : (int)$ticket['assigned_to'];
        if ($existingAssignee !== $assignedTo) {
            $changes[] = 'assigned_to = :assigned_to';
            $params[':assigned_to'] = $assignedTo;
            $auditEvents[] = ['assignment_changed', 'Ticket assignment changed through the API.'];
            $notifyAssignee = $assignedTo;
        }
    }
    if ($changes) {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('UPDATE tickets SET ' . implode(', ', $changes) . ' WHERE ticket_id = :id');
        $stmt->execute($params);
        foreach ($auditEvents as [$action, $details]) {
            audit_ticket($pdo, $id, $action, $details);
        }
        if ($statusChanged) {
            notify_user($pdo, (int)$ticket['user_id'], $id, 'Ticket #' . $id . ' status changed to ' . $body['status'] . '.');
        }
        if ($notifyAssignee !== null) {
            notify_user($pdo, $notifyAssignee, $id, 'Ticket #' . $id . ' was assigned to you.');
        }
        $pdo->commit();
    }

    json_out(200, ['success' => true, 'message' => 'Ticket updated successfully']);

} catch (PDOException $e) {
    error_log('[UHMS API] ' . $e->getMessage());
    json_out(500, ['success' => false, 'message' => 'Internal server error']);
}
