<?php
/**
 * db.php - Reusable PDO connection component (Task 2).
 *
 * Usage in any script:
 *     require_once __DIR__ . '/db.php';
 *     $pdo = db();
 *
 * - Uses PDO with exception-based error handling.
 * - The connection is created once per request and reused.
 * - Connection details and driver errors are written to the server log only;
 *   users see a generic message.
 */
declare(strict_types=1);

const DB_HOST    = '127.0.0.1';
const DB_PORT    = '3306';
const DB_NAME    = 'ict_helpdesk';
const DB_USER    = 'root';   // change to match your MySQL/MariaDB account
const DB_PASS    = '';       // change to match your MySQL/MariaDB account
const DB_CHARSET = 'utf8mb4';

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // real prepared statements
        ]);
    } catch (PDOException $e) {
        // Log the technical detail privately; never show it to the user.
        error_log('[UHMS] Database connection failed: ' . $e->getMessage());
        http_response_code(500);

        if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Service temporarily unavailable']);
        } else {
            echo 'Service temporarily unavailable. Please try again later.';
        }
        exit;
    }

    return $pdo;
}
