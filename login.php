<?php
/** Task 3 - Login: email + password, hash verification, session creation. */
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

// Valid bcrypt hash used to keep response time similar for unknown emails.
const DUMMY_HASH = '$2y$10$2P3q/1ehZZ6bl8oezWefzul02X/5yIriPt/8CUTR0s5g/vS8n8CBS';

$errors = [];
$email  = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify_or_abort();

    $email    = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    // Server-side validation
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($password === '') {
        $errors[] = 'Enter your password.';
    }

    if (!$errors) {
        $stmt = db()->prepare(
            'SELECT user_id, full_name, email, password, role
               FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        $hash     = $user['password'] ?? DUMMY_HASH;
        $verified = password_verify($password, $hash);

        if ($user && $verified) {
            session_regenerate_id(true);           // prevent session fixation
            unset($_SESSION['csrf']);              // fresh CSRF token for the new session
            $_SESSION['user'] = [
                'user_id'   => (int)$user['user_id'],
                'full_name' => $user['full_name'],
                'email'     => $user['email'],
                'role'      => $user['role'],
            ];
            $_SESSION['last_activity'] = time();
            redirect('dashboard.php');
        }

        $errors[] = 'Invalid email or password.';
    }
}

$pageTitle = 'Login';
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow">
    <h2>Sign in</h2>

    <?php if (isset($_GET['loggedout'])): ?>
        <div class="alert alert-success">You have been logged out.</div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <form method="post" action="login.php" novalidate>
        <?= csrf_field() ?>
        <label for="email">Email address</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>

        <button type="submit">Login</button>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
