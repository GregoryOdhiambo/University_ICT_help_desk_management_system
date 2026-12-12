<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_role('student');
require_post();
csrf_verify_or_abort();

$ticketId = valid_ticket_id($_POST['ticket_id'] ?? null);
$ratingInput = $_POST['rating'] ?? null;
$rating = (is_string($ratingInput) || is_int($ratingInput))
    ? filter_var($ratingInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]])
    : false;
$comments = isset($_POST['comments']) && is_string($_POST['comments']) ? trim($_POST['comments']) : '';
if ($ticketId === null || $rating === false) {
    abort(400, 'A valid ticket and rating from 1 to 5 are required.');
}
if (mb_strlen($comments, 'UTF-8') > 1000) {
    abort(400, 'Feedback must not exceed 1000 characters.');
}

$pdo = db();
$stmt = $pdo->prepare(
    "SELECT ticket_id FROM tickets
      WHERE ticket_id = :ticket_id AND user_id = :user_id AND status = 'Resolved'"
);
$stmt->execute([':ticket_id' => $ticketId, ':user_id' => $user['user_id']]);
if (!$stmt->fetch()) {
    abort(403, 'Feedback is available only for your resolved tickets.');
}

$stmt = $pdo->prepare(
    'INSERT INTO feedback (ticket_id, user_id, rating, comments)
     VALUES (:ticket_id, :user_id, :rating, :comments)
     ON DUPLICATE KEY UPDATE rating = VALUES(rating), comments = VALUES(comments)'
);
$stmt->execute([
    ':ticket_id' => $ticketId,
    ':user_id' => $user['user_id'],
    ':rating' => $rating,
    ':comments' => $comments,
]);
audit_ticket($pdo, $ticketId, 'feedback_submitted', 'Customer submitted a ' . $rating . '/5 rating.');
flash('success', 'Thank you for your feedback.');
redirect('view_ticket.php?id=' . $ticketId);
