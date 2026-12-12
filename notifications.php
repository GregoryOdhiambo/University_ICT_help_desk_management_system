<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$pdo = db();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_post();
    csrf_verify_or_abort();
    $notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($notificationId === false) {
        abort(400, 'Invalid notification ID.');
    }
    $stmt = $pdo->prepare(
        'SELECT notification_id FROM notifications WHERE notification_id = :id AND user_id = :user_id'
    );
    $stmt->execute([':id' => $notificationId, ':user_id' => $user['user_id']]);
    if (!$stmt->fetch()) {
        abort(404, 'Notification not found.');
    }
    $stmt = $pdo->prepare(
        'UPDATE notifications SET is_read = 1 WHERE notification_id = :id AND user_id = :user_id'
    );
    $stmt->execute([':id' => $notificationId, ':user_id' => $user['user_id']]);
    flash('success', 'Notification marked as read.');
    redirect('notifications.php');
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET, POST');
    abort(405, 'Method not allowed.');
}

$stmt = $pdo->prepare(
    'SELECT notification_id, ticket_id, message, is_read, created_at
       FROM notifications WHERE user_id = :user_id
      ORDER BY created_at DESC, notification_id DESC LIMIT 100'
);
$stmt->execute([':user_id' => $user['user_id']]);
$notifications = $stmt->fetchAll();
$pageTitle = 'Notifications';
require __DIR__ . '/includes/header.php';
?>
<h2>Notifications</h2>
<?php if (!$notifications): ?><section class="card"><p>You have no notifications.</p></section><?php endif; ?>
<?php foreach ($notifications as $notification): ?>
    <article class="card notification <?= (int)$notification['is_read'] === 0 ? 'unread' : '' ?>">
        <p><?= e($notification['message']) ?></p>
        <small><?= e($notification['created_at']) ?><?= (int)$notification['is_read'] === 0 ? ' · Unread' : '' ?></small>
        <div class="notification-actions">
            <?php if ($notification['ticket_id'] !== null): ?><a href="view_ticket.php?id=<?= e($notification['ticket_id']) ?>">View ticket</a><?php endif; ?>
            <?php if ((int)$notification['is_read'] === 0): ?>
                <form method="post" action="notifications.php" class="inline">
                    <?= csrf_field() ?><input type="hidden" name="notification_id" value="<?= e($notification['notification_id']) ?>">
                    <button type="submit" class="secondary">Mark as read</button>
                </form>
            <?php endif; ?>
        </div>
    </article>
<?php endforeach; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
