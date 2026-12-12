<?php
/** Task 4.1 - CREATE: students submit an ICT support ticket. */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_role('student');   // administrators get 403

$errors      = [];
$category    = '';
$description = '';
$priority    = 'Medium';
$upload      = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify_or_abort();

    $category    = isset($_POST['category']) && is_string($_POST['category']) ? $_POST['category'] : '';
    $description = isset($_POST['description']) && is_string($_POST['description']) ? trim($_POST['description']) : '';
    $priority    = isset($_POST['priority']) && is_string($_POST['priority']) ? $_POST['priority'] : '';

    // ---- Server-side validation ----
    if (!in_array($category, CATEGORIES, true)) {
        $errors['category'] = 'Select a valid category from the list.';
    }
    if ($description === '') {
        $errors['description'] = 'The problem description is required.';
    } elseif (mb_strlen($description, 'UTF-8') < 10) {
        $errors['description'] = 'The description must be at least 10 characters long.';
    } elseif (mb_strlen($description, 'UTF-8') > 2000) {
        $errors['description'] = 'The description must not exceed 2000 characters.';
    }
    if (!in_array($priority, PRIORITIES, true)) {
        $errors['priority'] = 'Select a valid priority.';
    }

    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['attachment'];
        if (!is_array($file) || !isset($file['error'], $file['size'], $file['tmp_name'], $file['name'])) {
            $errors['attachment'] = 'Invalid uploaded file.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $errors['attachment'] = 'The attachment could not be uploaded.';
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $errors['attachment'] = 'Attachments must be 5 MB or smaller.';
        } elseif (!is_uploaded_file($file['tmp_name'])) {
            $errors['attachment'] = 'Invalid uploaded file.';
        } else {
            $allowed = [
                'application/pdf' => 'pdf',
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'text/plain' => 'txt',
            ];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            if (!is_string($mime) || !isset($allowed[$mime])) {
                $errors['attachment'] = 'Attach a PDF, JPG, PNG, or plain-text file.';
            } else {
                $upload = [
                    'tmp_name' => $file['tmp_name'],
                    'original_name' => mb_substr(basename((string)$file['name']), 0, 255, 'UTF-8'),
                    'mime_type' => $mime,
                    'extension' => $allowed[$mime],
                    'file_size' => (int)$file['size'],
                ];
            }
        }
    }

    if (!$errors) {
        $pdo = db();
        $assignedTo = auto_assign_admin($pdo);
        $storedName = $upload === null
            ? null
            : bin2hex(random_bytes(16)) . '.' . $upload['extension'];
        $targetPath = $storedName === null ? null : __DIR__ . '/uploads/' . $storedName;

        if ($upload !== null && !move_uploaded_file($upload['tmp_name'], $targetPath)) {
            $errors['attachment'] = 'The attachment could not be saved. Please try again.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare(
                    'INSERT INTO tickets (user_id, category, description, priority, status, assigned_to, sla_due_at)
                     VALUES (:uid, :category, :description, :priority, :status, :assigned_to, :sla_due_at)'
                );
                $stmt->execute([
                    ':uid' => $user['user_id'],
                    ':category' => $category,
                    ':description' => $description,
                    ':priority' => $priority,
                    ':status' => 'Open',
                    ':assigned_to' => $assignedTo,
                    ':sla_due_at' => sla_due_at($priority),
                ]);
                $ticketId = (int)$pdo->lastInsertId();

                if ($upload !== null) {
                    $stmt = $pdo->prepare(
                        'INSERT INTO attachments (ticket_id, original_name, stored_name, mime_type, file_size)
                         VALUES (:ticket_id, :original_name, :stored_name, :mime_type, :file_size)'
                    );
                    $stmt->execute([
                        ':ticket_id' => $ticketId,
                        ':original_name' => $upload['original_name'],
                        ':stored_name' => $storedName,
                        ':mime_type' => $upload['mime_type'],
                        ':file_size' => $upload['file_size'],
                    ]);
                }

                audit_ticket($pdo, $ticketId, 'created', 'Ticket submitted with ' . $priority . ' priority.');
                $admins = $pdo->query("SELECT user_id FROM users WHERE role = 'admin'")->fetchAll();
                foreach ($admins as $admin) {
                    $adminId = (int)$admin['user_id'];
                    $message = $adminId === $assignedTo
                        ? 'Ticket #' . $ticketId . ' was assigned to you.'
                        : 'New ticket #' . $ticketId . ' submitted.';
                    notify_user($pdo, $adminId, $ticketId, $message);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($targetPath !== null && is_file($targetPath)) {
                    unlink($targetPath);
                }
                throw $exception;
            }

            flash('success', 'Ticket #' . $ticketId . ' submitted successfully.');
            redirect('dashboard.php');
        }
    }
}

$pageTitle = 'Report an ICT problem';
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow">
    <h2>Report an ICT problem</h2>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <strong>Please correct the following:</strong>
            <ul>
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="submit_ticket.php" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>

        <label for="category">Problem category</label>
        <select name="category" id="category" required>
            <option value="">-- Select category --</option>
            <?php foreach (CATEGORIES as $c): ?>
                <option value="<?= e($c) ?>" <?= $category === $c ? 'selected' : '' ?>><?= e($c) ?></option>
            <?php endforeach; ?>
        </select>

        <label for="description">Problem description</label>
        <textarea name="description" id="description" rows="5" required><?= e($description) ?></textarea>

        <label for="priority">Priority</label>
        <select name="priority" id="priority" required>
            <?php foreach (PRIORITIES as $p): ?>
                <option value="<?= e($p) ?>" <?= $priority === $p ? 'selected' : '' ?>><?= e($p) ?></option>
            <?php endforeach; ?>
        </select>

        <label for="attachment">Attachment (optional, PDF/JPG/PNG/TXT, max 5 MB)</label>
        <input type="file" name="attachment" id="attachment" accept=".pdf,.jpg,.jpeg,.png,.txt,application/pdf,image/jpeg,image/png,text/plain">

        <button type="submit">Submit ticket</button>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
