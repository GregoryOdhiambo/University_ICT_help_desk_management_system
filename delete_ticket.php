<?php
/**
 * Task 4.4 - DELETE: administrator removes a ticket.
 * GET  -> shows a confirmation page (no data is changed).
 * POST -> performs the deletion (requires a valid CSRF token).
 */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

require_role('admin');   // students receive "Access denied" (403)

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    csrf_verify_or_abort();
    $id = valid_ticket_id($_POST['ticket_id'] ?? null);
    if ($id === null) {
        abort(400, 'Invalid ticket ID.');
    }

    $pdo->beginTransaction();
    $lookup = $pdo->prepare('SELECT ticket_id FROM tickets WHERE ticket_id = :id');
    $lookup->execute([':id' => $id]);
    if (!$lookup->fetch()) {
        $pdo->rollBack();
        abort(404, 'Ticket not found.');
    }
    $attachmentStmt = $pdo->prepare('SELECT stored_name FROM attachments WHERE ticket_id = :id');
    $attachmentStmt->execute([':id' => $id]);
    $storedFiles = $attachmentStmt->fetchAll(PDO::FETCH_COLUMN);
    audit_ticket($pdo, $id, 'deleted', 'Ticket deleted by an administrator.');
    $stmt = $pdo->prepare('DELETE FROM tickets WHERE ticket_id = :id');
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() === 0) {
        $pdo->rollBack();
        abort(404, 'Ticket not found.');
    }
    $pdo->commit();
    foreach ($storedFiles as $storedFile) {
        if (is_string($storedFile) && preg_match('/\A[a-f0-9]{32}\.(pdf|jpg|png|txt)\z/', $storedFile)) {
            $path = __DIR__ . '/uploads/' . $storedFile;
            if (is_file($path) && !unlink($path)) {
                error_log('[UHMS] Could not remove ticket attachment: ' . $path);
            }
        }
    }
    flash('success', 'Ticket #' . $id . ' was deleted.');
    redirect('dashboard.php');
}

if ($method !== 'GET') {
    header('Allow: GET, POST');
    abort(405, 'Method not allowed.');
}

// ---- GET: confirmation screen ----
$id = valid_ticket_id($_GET['id'] ?? null);
if ($id === null) {
    abort(400, 'Invalid ticket ID.');
}
$stmt = $pdo->prepare(
    'SELECT t.ticket_id, t.category, t.description, t.priority, t.status, t.created_at, u.full_name
       FROM tickets t JOIN users u ON u.user_id = t.user_id
      WHERE t.ticket_id = :id'
);
$stmt->execute([':id' => $id]);
$ticket = $stmt->fetch();
if (!$ticket) {
    abort(404, 'Ticket not found.');
}

$pageTitle = 'Confirm deletion';
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow">
    <h2>Delete ticket #<?= e($ticket['ticket_id']) ?>?</h2>
    <p class="warn">This action cannot be undone.</p>
    <dl>
        <dt>Submitted by</dt><dd><?= e($ticket['full_name']) ?></dd>
        <dt>Category</dt><dd><?= e($ticket['category']) ?></dd>
        <dt>Description</dt><dd><?= nl2br(e($ticket['description'])) ?></dd>
        <dt>Priority / Status</dt><dd><?= e($ticket['priority']) ?> / <?= e($ticket['status']) ?></dd>
    </dl>
    <form method="post" action="delete_ticket.php" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="ticket_id" value="<?= e($ticket['ticket_id']) ?>">
        <button type="submit" class="danger">Yes, delete this ticket</button>
    </form>
    <a class="button" href="dashboard.php">Cancel</a>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
