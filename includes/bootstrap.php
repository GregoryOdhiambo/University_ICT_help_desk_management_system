<?php
/**
 * includes/bootstrap.php - shared application setup:
 * session handling, security headers, validation constants,
 * CSRF helpers, authentication/authorization helpers and output escaping.
 */
declare(strict_types=1);

if (defined('UHMS_BOOTSTRAPPED')) {
    return;
}
define('UHMS_BOOTSTRAPPED', true);

require_once __DIR__ . '/../db.php';

// ---------------------------------------------------------------------
// Configuration / whitelists (used for validation)
// ---------------------------------------------------------------------
const CATEGORIES = [
    'Moodle LMS',
    'Email',
    'Wi-Fi',
    'Student Portal',
    'Computer Lab',
    'Internet Connectivity',
];
const PRIORITIES = ['Low', 'Medium', 'High', 'Critical'];
const STATUSES   = ['Open', 'In Progress', 'Resolved'];
const SESSION_IDLE_SECONDS = 1800; // 30 minutes

// Never leak PHP errors to the browser; they go to the server log.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// ---------------------------------------------------------------------
// Security headers
// ---------------------------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'");

// ---------------------------------------------------------------------
// Session
// ---------------------------------------------------------------------
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('UHMSSESSID');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

// Expire idle sessions
if (isset($_SESSION['user'])) {
    $last = $_SESSION['last_activity'] ?? 0;
    if (time() - (int)$last > SESSION_IDLE_SECONDS) {
        unset($_SESSION['user'], $_SESSION['last_activity']);
    } else {
        $_SESSION['last_activity'] = time();
    }
}

// ---------------------------------------------------------------------
// Output escaping (XSS protection) - use e() for EVERY dynamic value in HTML
// ---------------------------------------------------------------------
function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ---------------------------------------------------------------------
// Navigation / flash helpers
// ---------------------------------------------------------------------
function redirect(string $path)
{
    header('Location: ' . $path);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/** Render an error page and stop (used for 400/403/404/405 on web pages). */
function abort(int $code, string $message)
{
    http_response_code($code);
    $pageTitle = 'Error ' . $code;
    require __DIR__ . '/header.php';
    echo '<section class="card error-page"><h2>Error ' . e($code) . '</h2><p>'
        . e($message) . '</p><p><a href="dashboard.php">Back to dashboard</a></p></section>';
    require __DIR__ . '/footer.php';
    exit;
}

// ---------------------------------------------------------------------
// Authentication / authorization (server-side)
// ---------------------------------------------------------------------
function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect('login.php');
    }
    return $user;
}

function require_role(string $role): array
{
    $user = require_login();
    if ($user['role'] !== $role) {
        abort(403, 'Access denied. You do not have permission to perform this action.');
    }
    return $user;
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        abort(405, 'This action only accepts POST requests.');
    }
}

// ---------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify_or_abort(): void
{
    $sent = $_POST['csrf_token'] ?? '';
    $real = $_SESSION['csrf'] ?? '';
    if (!is_string($sent) || !is_string($real) || $real === '' || !hash_equals($real, $sent)) {
        abort(403, 'Invalid or missing CSRF token. The request was rejected.');
    }
}

// ---------------------------------------------------------------------
// Validation helpers
// ---------------------------------------------------------------------
/** Returns a positive int, or null when the value is not a valid ticket ID. */
function valid_ticket_id(mixed $value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : (int)$id;
}

function audit_ticket(PDO $pdo, ?int $ticketId, string $action, string $details): void
{
    $user = current_user();
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (ticket_id, actor_user_id, action, details)
         VALUES (:ticket_id, :actor_id, :action, :details)'
    );
    $stmt->execute([
        ':ticket_id' => $ticketId,
        ':actor_id' => $user['user_id'] ?? null,
        ':action' => $action,
        ':details' => mb_substr($details, 0, 500, 'UTF-8'),
    ]);
}

function notify_user(PDO $pdo, int $userId, ?int $ticketId, string $message): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, ticket_id, message) VALUES (:user_id, :ticket_id, :message)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':ticket_id' => $ticketId,
        ':message' => mb_substr($message, 0, 255, 'UTF-8'),
    ]);
}

function auto_assign_admin(PDO $pdo): ?int
{
    $stmt = $pdo->query(
        "SELECT u.user_id
           FROM users u
           LEFT JOIN tickets t ON t.assigned_to = u.user_id AND t.status <> 'Resolved'
          WHERE u.role = 'admin'
          GROUP BY u.user_id
          ORDER BY COUNT(t.ticket_id), u.user_id
          LIMIT 1"
    );
    $adminId = $stmt->fetchColumn();
    return $adminId === false ? null : (int)$adminId;
}

function sla_due_at(string $priority, ?string $from = null): string
{
    $hours = ['Critical' => 4, 'High' => 24, 'Medium' => 48, 'Low' => 72];
    $due = new DateTimeImmutable($from ?? 'now');
    return $due->modify('+' . ($hours[$priority] ?? 48) . ' hours')->format('Y-m-d H:i:s');
}
