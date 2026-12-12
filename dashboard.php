<?php
/** Role-aware ticket dashboard with search, operational metrics, and SLA monitoring. */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$isAdmin = $user['role'] === 'admin';
$pdo = db();

$statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
$priorityFilter = isset($_GET['priority']) && is_string($_GET['priority']) ? $_GET['priority'] : '';
$categoryFilter = isset($_GET['category']) && is_string($_GET['category']) ? $_GET['category'] : '';
$assigneeFilter = isset($_GET['assignee']) && is_string($_GET['assignee']) ? $_GET['assignee'] : '';
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 100, 'UTF-8')) : '';
if (!is_string($statusFilter) || !in_array($statusFilter, STATUSES, true)) {
    $statusFilter = '';
}
if (!is_string($priorityFilter) || !in_array($priorityFilter, PRIORITIES, true)) {
    $priorityFilter = '';
}
if (!is_string($categoryFilter) || !in_array($categoryFilter, CATEGORIES, true)) {
    $categoryFilter = '';
}
if (!$isAdmin) {
    $assigneeFilter = '';
}

$where = [];
$params = [];
if (!$isAdmin) {
    $where[] = 't.user_id = :uid';
    $params[':uid'] = $user['user_id'];
}
if ($statusFilter !== '') {
    $where[] = 't.status = :status';
    $params[':status'] = $statusFilter;
}
if ($priorityFilter !== '') {
    $where[] = 't.priority = :priority';
    $params[':priority'] = $priorityFilter;
}
if ($categoryFilter !== '') {
    $where[] = 't.category = :category';
    $params[':category'] = $categoryFilter;
}
if ($isAdmin && $assigneeFilter !== '') {
    if ($assigneeFilter === 'unassigned') {
        $where[] = 't.assigned_to IS NULL';
    } else {
        $assigneeId = filter_var($assigneeFilter, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($assigneeId !== false) {
            $where[] = 't.assigned_to = :assignee';
            $params[':assignee'] = $assigneeId;
        }
    }
}
if ($search !== '') {
    $where[] = '(CAST(t.ticket_id AS CHAR) LIKE :search_id OR t.category LIKE :search_category
                 OR t.description LIKE :search_description OR u.full_name LIKE :search_name OR u.email LIKE :search_email)';
    $needle = '%' . $search . '%';
    $params[':search_id'] = $needle;
    $params[':search_category'] = $needle;
    $params[':search_description'] = $needle;
    $params[':search_name'] = $needle;
    $params[':search_email'] = $needle;
}

$scopeSql = $isAdmin ? '' : ' WHERE user_id = :uid';
$countStmt = $pdo->prepare('SELECT status, COUNT(*) AS total FROM tickets' . $scopeSql . ' GROUP BY status');
$countStmt->execute($isAdmin ? [] : [':uid' => $user['user_id']]);
$counts = array_fill_keys(STATUSES, 0);
foreach ($countStmt->fetchAll() as $row) {
    $counts[$row['status']] = (int)$row['total'];
}
$summarySql = 'SELECT priority, COUNT(*) AS total FROM tickets' . $scopeSql . ' GROUP BY priority';
$summaryStmt = $pdo->prepare($summarySql);
$summaryStmt->execute($isAdmin ? [] : [':uid' => $user['user_id']]);
$priorityCounts = array_fill_keys(PRIORITIES, 0);
foreach ($summaryStmt->fetchAll() as $row) {
    $priorityCounts[$row['priority']] = (int)$row['total'];
}
$overdueSql = "SELECT COUNT(*) FROM tickets WHERE status <> 'Resolved' AND sla_due_at < NOW()";
if (!$isAdmin) {
    $overdueSql .= ' AND user_id = :uid';
}
$overdueStmt = $pdo->prepare($overdueSql);
$overdueStmt->execute($isAdmin ? [] : [':uid' => $user['user_id']]);
$overdueCount = (int)$overdueStmt->fetchColumn();

$sql = 'SELECT t.ticket_id, t.category, t.description, t.priority, t.status, t.created_at,
               t.assigned_to, t.sla_due_at, u.full_name, u.email, a.full_name AS assignee_name
          FROM tickets t
          JOIN users u ON u.user_id = t.user_id
          LEFT JOIN users a ON a.user_id = t.assigned_to';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY FIELD(t.priority, "Critical", "High", "Medium", "Low"), t.created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tickets = $stmt->fetchAll();
$admins = $isAdmin ? $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'admin' ORDER BY full_name")->fetchAll() : [];
$unreadStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0');
$unreadStmt->execute([':uid' => $user['user_id']]);
$unreadNotifications = (int)$unreadStmt->fetchColumn();

$pageTitle = $isAdmin ? 'ICT Helpdesk Dashboard' : 'My Tickets';
require __DIR__ . '/includes/header.php';
?>
<h2><?= $isAdmin ? 'ICT Helpdesk Dashboard (Administrator)' : 'My ICT Tickets' ?></h2>

<section class="dashboard-summary" aria-label="Ticket overview">
    <?php foreach (STATUSES as $status): ?>
        <div class="counter"><span class="label"><?= e($status) ?></span><span class="num"><?= e($counts[$status]) ?></span></div>
    <?php endforeach; ?>
    <div class="counter <?= $overdueCount > 0 ? 'counter-alert' : '' ?>">
        <span class="label">SLA overdue</span><span class="num"><?= e($overdueCount) ?></span>
    </div>
</section>

<section class="card">
    <h3>Priority overview</h3>
    <div class="priority-chart">
        <?php foreach (PRIORITIES as $priority): ?>
            <?php $totalPriority = array_sum($priorityCounts); $width = $totalPriority ? round($priorityCounts[$priority] / $totalPriority * 100) : 0; ?>
            <div class="chart-row">
                <span><?= e($priority) ?></span>
                <div class="chart-track"><span class="chart-bar prio-<?= e(strtolower($priority)) ?>" style="width: <?= e($width) ?>%"></span></div>
                <strong><?= e($priorityCounts[$priority]) ?></strong>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<form method="get" action="dashboard.php" class="card filter search-filters" id="ticket-filters">
    <div class="filter-field">
        <label for="q">Search tickets</label>
        <input type="search" name="q" id="q" value="<?= e($search) ?>" placeholder="ID, category, description<?= $isAdmin ? ', student' : '' ?>">
    </div>
    <div class="filter-field">
        <label for="status">Status</label>
        <select name="status" id="status">
            <option value="">All statuses</option>
            <?php foreach (STATUSES as $status): ?><option value="<?= e($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= e($status) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <label for="priority">Priority</label>
        <select name="priority" id="priority">
            <option value="">All priorities</option>
            <?php foreach (PRIORITIES as $priority): ?><option value="<?= e($priority) ?>" <?= $priorityFilter === $priority ? 'selected' : '' ?>><?= e($priority) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <label for="category">Category</label>
        <select name="category" id="category">
            <option value="">All categories</option>
            <?php foreach (CATEGORIES as $category): ?><option value="<?= e($category) ?>" <?= $categoryFilter === $category ? 'selected' : '' ?>><?= e($category) ?></option><?php endforeach; ?>
        </select>
    </div>
    <?php if ($isAdmin): ?>
        <div class="filter-field">
            <label for="assignee">Assignee</label>
            <select name="assignee" id="assignee">
                <option value="">All assignees</option>
                <option value="unassigned" <?= $assigneeFilter === 'unassigned' ? 'selected' : '' ?>>Unassigned</option>
                <?php foreach ($admins as $admin): ?><option value="<?= e($admin['user_id']) ?>" <?= $assigneeFilter === (string)$admin['user_id'] ? 'selected' : '' ?>><?= e($admin['full_name']) ?></option><?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="filter-actions">
        <button type="submit">Search / filter</button>
        <a class="button secondary" href="dashboard.php">Clear</a>
        <?php if (!$isAdmin): ?><a class="button" href="submit_ticket.php">Report a new problem</a><?php endif; ?>
        <?php if ($isAdmin): ?><a class="button" href="reports.php">Reports</a><?php endif; ?>
    </div>
    <p class="async-status" id="async-status" aria-live="polite"></p>
</form>

<div class="table-wrap">
<table id="tickets-table" data-is-admin="<?= $isAdmin ? '1' : '0' ?>">
    <thead><tr>
        <th>ID</th>
        <?php if ($isAdmin): ?><th>Submitted by</th><?php endif; ?>
        <th>Category / Description</th><th>Priority</th><th>Status</th>
        <th>Assigned to</th><th>SLA due</th><th>Submitted</th>
        <?php if ($isAdmin): ?><th>Actions</th><?php endif; ?>
    </tr></thead>
    <tbody>
    <?php if (!$tickets): ?><tr><td colspan="<?= $isAdmin ? 9 : 7 ?>" class="empty">No tickets match these filters.</td></tr><?php endif; ?>
    <?php foreach ($tickets as $ticket): ?>
        <tr>
            <td><a href="view_ticket.php?id=<?= e($ticket['ticket_id']) ?>">#<?= e($ticket['ticket_id']) ?></a></td>
            <?php if ($isAdmin): ?><td><?= e($ticket['full_name']) ?><br><small><?= e($ticket['email']) ?></small></td><?php endif; ?>
            <td><strong><?= e($ticket['category']) ?></strong><br><span class="desc"><?= nl2br(e($ticket['description'])) ?></span></td>
            <td><span class="badge prio-<?= e(strtolower($ticket['priority'])) ?>"><?= e($ticket['priority']) ?></span></td>
            <td><span class="badge st-<?= e(strtolower(str_replace(' ', '-', $ticket['status']))) ?>"><?= e($ticket['status']) ?></span></td>
            <td><?= e($ticket['assignee_name'] ?? 'Unassigned') ?></td>
            <td class="<?= $ticket['status'] !== 'Resolved' && $ticket['sla_due_at'] !== null && $ticket['sla_due_at'] < date('Y-m-d H:i:s') ? 'warn' : '' ?>">
                <?= e($ticket['sla_due_at'] ?? 'Not set') ?>
                <?php if ($ticket['status'] !== 'Resolved' && $ticket['sla_due_at'] !== null && $ticket['sla_due_at'] < date('Y-m-d H:i:s')): ?><br><small>Overdue</small><?php endif; ?>
            </td>
            <td><?= e($ticket['created_at']) ?></td>
            <?php if ($isAdmin): ?>
                <td class="actions"><a class="button small-button" href="view_ticket.php?id=<?= e($ticket['ticket_id']) ?>">Manage</a>
                    <a class="button danger small-button" href="delete_ticket.php?id=<?= e($ticket['ticket_id']) ?>">Delete</a></td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<p><a href="notifications.php">Notifications<?= $unreadNotifications ? ' (' . e($unreadNotifications) . ' unread)' : '' ?></a> · <a href="knowledge_base.php">Knowledge base</a></p>

<?php if ($isAdmin): ?>
<section class="card">
    <h3>API testing helper</h3>
    <p>For <code>PATCH /api/tickets.php?id=N</code>, use this current-session value in the <code>X-CSRF-Token</code> header:</p>
    <p><code><?= e(csrf_token()) ?></code></p>
</section>
<?php endif; ?>
<script src="assets/dashboard.js" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
