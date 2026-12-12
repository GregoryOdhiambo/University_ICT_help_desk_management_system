<?php
/** Task 4.3 - UPDATE: administrator changes a ticket's status (POST + CSRF). */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_role('admin');
require_post();
csrf_verify_or_abort();

$id     = valid_ticket_id($_POST['ticket_id'] ?? null);
$status = $_POST['status'] ?? '';

if ($id === null) {
    abort(400, 'Invalid ticket ID.');
}
if (!is_string($status) || !in_array($status, STATUSES, true)) {
    abort(400, 'Invalid status. Allowed values: Open, In Progress, Resolved.');
}

$pdo  = db();
$stmt = $pdo->prepare(
    'SELECT ticket_id, user_id, status, priority, assigned_to, created_at FROM tickets WHERE ticket_id = :id'
);
$stmt->execute([':id' => $id]);
$ticket = $stmt->fetch();
if (!$ticket) {
    abort(404, 'Ticket not found.');
}

$changes = [];
$params = [':id' => $id];
$auditEvents = [];
$notifyAssignee = null;
if ($ticket['status'] !== $status) {
    $changes[] = 'status = :status';
    $params[':status'] = $status;
    $auditEvents[] = ['status_changed', 'Status changed from ' . $ticket['status'] . ' to ' . $status . '.'];
}

$priority = $_POST['priority'] ?? null;
if ($priority !== null) {
    if (!is_string($priority) || !in_array($priority, PRIORITIES, true)) {
        abort(400, 'Invalid priority.');
    }
    if ($ticket['priority'] !== $priority) {
        $changes[] = 'priority = :priority';
        $params[':priority'] = $priority;
        $changes[] = 'sla_due_at = :sla_due_at';
        $params[':sla_due_at'] = sla_due_at($priority, $ticket['created_at']);
        $auditEvents[] = ['priority_changed', 'Priority changed from ' . $ticket['priority'] . ' to ' . $priority . '.'];
    }
}

if (array_key_exists('assigned_to', $_POST)) {
    $assigneeValue = $_POST['assigned_to'];
    $assigneeId = null;
    if ($assigneeValue !== '') {
        if (!is_string($assigneeValue) && !is_int($assigneeValue)) {
            abort(400, 'Invalid assignee.');
        }
        $assigneeId = filter_var($assigneeValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($assigneeId === false) {
            abort(400, 'Invalid assignee.');
        }
        $check = $pdo->prepare("SELECT user_id FROM users WHERE user_id = :id AND role = 'admin'");
        $check->execute([':id' => $assigneeId]);
        if (!$check->fetch()) {
            abort(400, 'Assignee must be an administrator.');
        }
        $assigneeId = (int)$assigneeId;
    }
    if (($ticket['assigned_to'] === null ? null : (int)$ticket['assigned_to']) !== $assigneeId) {
        $changes[] = 'assigned_to = :assigned_to';
        $params[':assigned_to'] = $assigneeId;
        $auditEvents[] = ['assignment_changed', 'Ticket assignment changed.'];
        $notifyAssignee = $assigneeId;
    }
}

if ($changes) {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('UPDATE tickets SET ' . implode(', ', $changes) . ' WHERE ticket_id = :id');
    $stmt->execute($params);
    foreach ($auditEvents as [$action, $details]) {
        audit_ticket($pdo, $id, $action, $details);
    }
    if ($ticket['status'] !== $status) {
        notify_user($pdo, (int)$ticket['user_id'], $id, 'Ticket #' . $id . ' status changed to ' . $status . '.');
    }
    if ($notifyAssignee !== null) {
        notify_user($pdo, $notifyAssignee, $id, 'Ticket #' . $id . ' was assigned to you.');
    }
    $pdo->commit();
}

flash('success', 'Ticket #' . $id . ' updated.');
redirect('dashboard.php');
