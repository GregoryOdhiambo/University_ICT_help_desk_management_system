<?php
/** Shared page header. Expects optional $pageTitle. */
$pageTitle = $pageTitle ?? 'University ICT Helpdesk';
$navUser   = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> - UHMS</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topbar">
    <div class="brand">University ICT Helpdesk</div>
    <?php if ($navUser): ?>
        <nav>
            <a href="dashboard.php">Dashboard</a>
            <a href="knowledge_base.php">Knowledge base</a>
            <a href="notifications.php">Notifications</a>
            <?php if ($navUser['role'] === 'admin'): ?><a href="reports.php">Reports</a><?php endif; ?>
            <?php if ($navUser['role'] === 'student'): ?>
                <a href="submit_ticket.php">Report a problem</a>
            <?php endif; ?>
            <span class="who"><?= e($navUser['full_name']) ?> (<?= e($navUser['role']) ?>)</span>
            <form method="post" action="logout.php" class="inline">
                <?= csrf_field() ?>
                <button type="submit" class="link-button">Logout</button>
            </form>
        </nav>
    <?php endif; ?>
</header>
<main class="container">
<?php foreach (take_flash() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
<?php endforeach; ?>
