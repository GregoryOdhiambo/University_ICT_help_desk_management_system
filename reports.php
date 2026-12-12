<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_role('admin');

$priority = $_GET['priority'] ?? '';
$status = $_GET['status'] ?? '';
if (!is_string($priority) || !in_array($priority, PRIORITIES, true)) {
    $priority = '';
}
if (!is_string($status) || !in_array($status, STATUSES, true)) {
    $status = '';
}
$where = [];
$params = [];
if ($priority !== '') {
    $where[] = 't.priority = :priority';
    $params[':priority'] = $priority;
}
if ($status !== '') {
    $where[] = 't.status = :status';
    $params[':status'] = $status;
}
$condition = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$pdo = db();

if (($_GET['format'] ?? '') === 'csv') {
    $stmt = $pdo->prepare(
        'SELECT t.ticket_id, t.category, t.priority, t.status, t.created_at, t.sla_due_at,
                u.full_name AS submitter, a.full_name AS assignee
           FROM tickets t JOIN users u ON u.user_id = t.user_id
           LEFT JOIN users a ON a.user_id = t.assigned_to' . $condition . ' ORDER BY t.created_at DESC'
    );
    $stmt->execute($params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="uhms-ticket-report-' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Ticket ID', 'Category', 'Priority', 'Status', 'Submitted by', 'Assigned to', 'SLA deadline', 'Created']);
    while ($row = $stmt->fetch()) {
        foreach ($row as &$value) {
            if (is_string($value) && preg_match('/\A[=+\-@\t\r]/', $value)) {
                $value = "'" . $value;
            }
        }
        unset($value);
        fputcsv($output, $row);
    }
    fclose($output);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT t.status, t.priority, COUNT(*) AS total
       FROM tickets t' . $condition . ' GROUP BY t.status, t.priority ORDER BY t.status, t.priority'
);
$stmt->execute($params);
$reportRows = $stmt->fetchAll();
$feedbackStmt = $pdo->query('SELECT COUNT(*) AS total, ROUND(AVG(rating), 2) AS average_rating FROM feedback');
$feedbackSummary = $feedbackStmt->fetch();
$overdueStmt = $pdo->query("SELECT COUNT(*) FROM tickets WHERE status <> 'Resolved' AND sla_due_at < NOW()");
$overdueTotal = (int)$overdueStmt->fetchColumn();

$pageTitle = 'Ticket reports';
require __DIR__ . '/includes/header.php';
?>
<h2>Ticket reports</h2>
<form method="get" action="reports.php" class="card filter">
    <label for="status">Status</label><select name="status" id="status"><option value="">All statuses</option>
        <?php foreach (STATUSES as $item): ?><option value="<?= e($item) ?>" <?= $status === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?>
    </select>
    <label for="priority">Priority</label><select name="priority" id="priority"><option value="">All priorities</option>
        <?php foreach (PRIORITIES as $item): ?><option value="<?= e($item) ?>" <?= $priority === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?>
    </select>
    <button type="submit">Apply filters</button>
    <a class="button" href="reports.php?<?= e(http_build_query(array_merge($_GET, ['format' => 'csv']))) ?>">Download CSV</a>
</form>
<section class="dashboard-summary">
    <div class="counter"><span class="label">Tickets past SLA</span><span class="num"><?= e($overdueTotal) ?></span></div>
    <div class="counter"><span class="label">Customer ratings</span><span class="num"><?= e($feedbackSummary['total']) ?></span></div>
    <div class="counter"><span class="label">Average rating</span><span class="num"><?= e($feedbackSummary['average_rating'] ?? '—') ?></span></div>
</section>
<div class="table-wrap"><table><thead><tr><th>Status</th><th>Priority</th><th>Tickets</th></tr></thead><tbody>
<?php if (!$reportRows): ?><tr><td class="empty" colspan="3">No tickets match these filters.</td></tr><?php endif; ?>
<?php foreach ($reportRows as $row): ?><tr><td><?= e($row['status']) ?></td><td><?= e($row['priority']) ?></td><td><?= e($row['total']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
