<?php
/** Authenticated, role-scoped dashboard data for asynchronous filtering. */
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = current_user();
if ($user === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required']);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'HTTP method not supported']);
    exit;
}
$isAdmin = $user['role'] === 'admin';
$readFilter = static function (string $key): string {
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};
$status = $readFilter('status');
$priority = $readFilter('priority');
$category = $readFilter('category');
$assignee = $readFilter('assignee');
$query = mb_substr($readFilter('q'), 0, 100, 'UTF-8');
if ($status !== '' && !in_array($status, STATUSES, true)) {
    $status = '';
}
if ($priority !== '' && !in_array($priority, PRIORITIES, true)) {
    $priority = '';
}
if ($category !== '' && !in_array($category, CATEGORIES, true)) {
    $category = '';
}

$where = [];
$params = [];
if (!$isAdmin) {
    $where[] = 't.user_id = :uid';
    $params[':uid'] = $user['user_id'];
}
if ($status !== '') {
    $where[] = 't.status = :status';
    $params[':status'] = $status;
}
if ($priority !== '') {
    $where[] = 't.priority = :priority';
    $params[':priority'] = $priority;
}
if ($category !== '') {
    $where[] = 't.category = :category';
    $params[':category'] = $category;
}
if ($isAdmin && $assignee !== '') {
    if ($assignee === 'unassigned') {
        $where[] = 't.assigned_to IS NULL';
    } else {
        $assigneeId = filter_var($assignee, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($assigneeId !== false) {
            $where[] = 't.assigned_to = :assignee';
            $params[':assignee'] = $assigneeId;
        }
    }
}
if ($query !== '') {
    $where[] = '(CAST(t.ticket_id AS CHAR) LIKE :id OR t.category LIKE :category_search
                 OR t.description LIKE :description OR u.full_name LIKE :name OR u.email LIKE :email)';
    $needle = '%' . $query . '%';
    $params[':id'] = $needle;
    $params[':category_search'] = $needle;
    $params[':description'] = $needle;
    $params[':name'] = $needle;
    $params[':email'] = $needle;
}

$sql = 'SELECT t.ticket_id, t.category, t.description, t.priority, t.status, t.created_at,
               t.assigned_to, t.sla_due_at, u.full_name, u.email, a.full_name AS assignee_name
          FROM tickets t JOIN users u ON u.user_id = t.user_id
          LEFT JOIN users a ON a.user_id = t.assigned_to';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY FIELD(t.priority, "Critical", "High", "Medium", "Low"), t.created_at DESC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$tickets = $stmt->fetchAll();
foreach ($tickets as &$ticket) {
    $ticket['ticket_id'] = (int)$ticket['ticket_id'];
    $ticket['assigned_to'] = $ticket['assigned_to'] === null ? null : (int)$ticket['assigned_to'];
}
unset($ticket);
echo json_encode(['success' => true, 'admin' => $isAdmin, 'data' => $tickets], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
