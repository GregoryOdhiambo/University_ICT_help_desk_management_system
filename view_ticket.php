<?php
/** View a ticket with ownership checks, management controls, and recommendations. */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$isAdmin = $user['role'] === 'admin';
$id = valid_ticket_id($_GET['id'] ?? null);
if ($id === null) {
    abort(400, 'Invalid ticket ID.');
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT t.ticket_id, t.user_id, t.category, t.description, t.priority, t.status, t.created_at,
            t.assigned_to, t.sla_due_at, u.full_name, u.email, a.full_name AS assignee_name
       FROM tickets t JOIN users u ON u.user_id = t.user_id
       LEFT JOIN users a ON a.user_id = t.assigned_to
      WHERE t.ticket_id = :id'
);
$stmt->execute([':id' => $id]);
$ticket = $stmt->fetch();
if (!$ticket) {
    abort(404, 'Ticket not found.');
}
if (!$isAdmin && (int)$ticket['user_id'] !== $user['user_id']) {
    abort(403, 'Access denied. You can only view your own tickets.');
}

$attachmentStmt = $pdo->prepare(
    'SELECT attachment_id, original_name, file_size, created_at FROM attachments WHERE ticket_id = :id'
);
$attachmentStmt->execute([':id' => $id]);
$attachments = $attachmentStmt->fetchAll();

$auditStmt = $pdo->prepare(
    'SELECT l.action, l.details, l.created_at, u.full_name
       FROM audit_logs l LEFT JOIN users u ON u.user_id = l.actor_user_id
      WHERE l.ticket_id = :id ORDER BY l.created_at DESC, l.audit_id DESC'
);
$auditStmt->execute([':id' => $id]);
$auditEntries = $auditStmt->fetchAll();

$admins = $isAdmin ? $pdo->query("SELECT user_id, full_name FROM users WHERE role = 'admin' ORDER BY full_name")->fetchAll() : [];
$feedback = null;
if (!$isAdmin && $ticket['status'] === 'Resolved') {
    $feedbackStmt = $pdo->prepare('SELECT rating, comments, created_at FROM feedback WHERE ticket_id = :id AND user_id = :uid');
    $feedbackStmt->execute([':id' => $id, ':uid' => $user['user_id']]);
    $feedback = $feedbackStmt->fetch() ?: null;
}

$articleStmt = $pdo->prepare(
    'SELECT article_id, title, category, content
       FROM knowledge_articles WHERE category = :category ORDER BY article_id LIMIT 3'
);
$articleStmt->execute([':category' => $ticket['category']]);
$recommendations = $articleStmt->fetchAll();
$similarStmt = $pdo->prepare(
    "SELECT ticket_id, description FROM tickets
      WHERE category = :category AND status = 'Resolved' AND ticket_id <> :id
      ORDER BY created_at DESC LIMIT 2"
);
$similarStmt->execute([':category' => $ticket['category'], ':id' => $id]);
$similarTickets = $similarStmt->fetchAll();

$pageTitle = 'Ticket #' . $ticket['ticket_id'];
require __DIR__ . '/includes/header.php';
?>
<section class="card">
    <h2>Ticket #<?= e($ticket['ticket_id']) ?></h2>
    <dl class="ticket-details">
        <dt>Submitted by</dt><dd><?= e($ticket['full_name']) ?> (<?= e($ticket['email']) ?>)</dd>
        <dt>Category</dt><dd><?= e($ticket['category']) ?></dd>
        <dt>Description</dt><dd><?= nl2br(e($ticket['description'])) ?></dd>
        <dt>Priority</dt><dd><span class="badge prio-<?= e(strtolower($ticket['priority'])) ?>"><?= e($ticket['priority']) ?></span></dd>
        <dt>Status</dt><dd><span class="badge st-<?= e(strtolower(str_replace(' ', '-', $ticket['status']))) ?>"><?= e($ticket['status']) ?></span></dd>
        <dt>Assigned to</dt><dd><?= e($ticket['assignee_name'] ?? 'Unassigned') ?></dd>
        <dt>SLA deadline</dt><dd><?= e($ticket['sla_due_at'] ?? 'Not set') ?>
            <?php if ($ticket['status'] !== 'Resolved' && $ticket['sla_due_at'] !== null && $ticket['sla_due_at'] < date('Y-m-d H:i:s')): ?><span class="badge prio-critical">Overdue</span><?php endif; ?>
        </dd>
        <dt>Submitted</dt><dd><?= e($ticket['created_at']) ?></dd>
    </dl>

    <?php if ($attachments): ?>
    <h3>Attachments</h3>
    <ul><?php foreach ($attachments as $attachment): ?>
        <li><a href="download_attachment.php?id=<?= e($attachment['attachment_id']) ?>"><?= e($attachment['original_name']) ?></a>
            (<?= e(number_format((int)$attachment['file_size'] / 1024, 1)) ?> KB)</li>
    <?php endforeach; ?></ul>
    <?php endif; ?>

    <?php if ($isAdmin): ?>
    <section class="card inner-card">
        <h3>Manage ticket</h3>
        <form method="post" action="update_status.php">
            <?= csrf_field() ?>
            <input type="hidden" name="ticket_id" value="<?= e($ticket['ticket_id']) ?>">
            <label for="status">Status</label>
            <select name="status" id="status"><?php foreach (STATUSES as $status): ?>
                <option value="<?= e($status) ?>" <?= $ticket['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
            <?php endforeach; ?></select>
            <label for="priority">Priority</label>
            <select name="priority" id="priority"><?php foreach (PRIORITIES as $priority): ?>
                <option value="<?= e($priority) ?>" <?= $ticket['priority'] === $priority ? 'selected' : '' ?>><?= e($priority) ?></option>
            <?php endforeach; ?></select>
            <label for="assigned_to">Assign administrator</label>
            <select name="assigned_to" id="assigned_to">
                <option value="">Unassigned</option>
                <?php foreach ($admins as $admin): ?><option value="<?= e($admin['user_id']) ?>" <?= (int)$ticket['assigned_to'] === (int)$admin['user_id'] ? 'selected' : '' ?>><?= e($admin['full_name']) ?></option><?php endforeach; ?>
            </select>
            <button type="submit">Save changes</button>
        </form>
    </section>
    <?php elseif ($ticket['status'] === 'Resolved'): ?>
    <section class="card inner-card">
        <h3>Rate your support experience</h3>
        <?php if ($feedback): ?>
            <p>Your rating: <?= e($feedback['rating']) ?>/5</p>
            <?php if ($feedback['comments'] !== ''): ?><p><?= nl2br(e($feedback['comments'])) ?></p><?php endif; ?>
        <?php else: ?>
            <form method="post" action="submit_feedback.php">
                <?= csrf_field() ?><input type="hidden" name="ticket_id" value="<?= e($ticket['ticket_id']) ?>">
                <label for="rating">Rating</label>
                <select name="rating" id="rating" required>
                    <option value="">Choose a rating</option>
                    <?php for ($rating = 5; $rating >= 1; $rating--): ?><option value="<?= $rating ?>"><?= $rating ?> / 5</option><?php endfor; ?>
                </select>
                <label for="comments">Comments (optional)</label>
                <textarea name="comments" id="comments" rows="3" maxlength="1000"></textarea>
                <button type="submit">Send feedback</button>
            </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</section>

<section class="card">
    <h3>Ticket activity</h3>
    <?php if (!$auditEntries): ?><p>No activity recorded yet.</p><?php else: ?>
        <ol class="activity-list"><?php foreach ($auditEntries as $entry): ?>
            <li><strong><?= e($entry['action']) ?></strong> — <?= e($entry['details']) ?>
                <small>by <?= e($entry['full_name'] ?? 'Former user') ?> at <?= e($entry['created_at']) ?></small></li>
        <?php endforeach; ?></ol>
    <?php endif; ?>
</section>

<section class="card">
    <h3>Recommended help</h3>
    <?php if ($recommendations): ?>
        <ul><?php foreach ($recommendations as $article): ?><li><a href="knowledge_base.php?id=<?= e($article['article_id']) ?>"><?= e($article['title']) ?></a></li><?php endforeach; ?></ul>
    <?php else: ?><p>No matching knowledge articles are available yet. <a href="knowledge_base.php">Browse the knowledge base</a>.</p><?php endif; ?>
    <?php if ($similarTickets): ?>
        <h4>Similar resolved tickets</h4>
        <ul><?php foreach ($similarTickets as $similar): ?><li><a href="view_ticket.php?id=<?= e($similar['ticket_id']) ?>">Ticket #<?= e($similar['ticket_id']) ?></a>: <?= e(mb_substr($similar['description'], 0, 120, 'UTF-8')) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
</section>
<p><a class="button secondary" href="dashboard.php">Back to dashboard</a></p>
<?php require __DIR__ . '/includes/footer.php'; ?>
