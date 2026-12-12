<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    abort(405, 'Method not allowed.');
}
$attachmentInput = $_GET['id'] ?? null;
$attachmentId = (is_string($attachmentInput) || is_int($attachmentInput))
    ? filter_var($attachmentInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if ($attachmentId === false) {
    abort(400, 'Invalid attachment ID.');
}

$stmt = db()->prepare(
    'SELECT a.original_name, a.stored_name, a.mime_type, t.user_id
       FROM attachments a JOIN tickets t ON t.ticket_id = a.ticket_id
      WHERE a.attachment_id = :id'
);
$stmt->execute([':id' => $attachmentId]);
$attachment = $stmt->fetch();
if (!$attachment) {
    abort(404, 'Attachment not found.');
}
if ($user['role'] !== 'admin' && (int)$attachment['user_id'] !== $user['user_id']) {
    abort(403, 'Access denied.');
}
if (!in_array($attachment['mime_type'], ['application/pdf', 'image/jpeg', 'image/png', 'text/plain'], true)) {
    abort(404, 'Attachment not found.');
}

$storedName = $attachment['stored_name'];
if (!is_string($storedName) || !preg_match('/\A[a-f0-9]{32}\.(pdf|jpg|png|txt)\z/', $storedName)) {
    abort(404, 'Attachment not found.');
}
$path = __DIR__ . '/uploads/' . $storedName;
if (!is_file($path)) {
    abort(404, 'Attachment file is unavailable.');
}

header('Content-Type: ' . $attachment['mime_type']);
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . (string)filesize($path));
header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($attachment['original_name']));
readfile($path);
