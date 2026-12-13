<?php
/**
 * Database connection using PDO.
 * Call db() anywhere to get the shared connection.
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;   // created once per request, then reused

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // throw errors instead of failing silently
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows come back as ['column' => value]
            PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements (prevents SQL injection)
        ]);
        // MySQL uses the same clock as PHP, so CURDATE()/NOW() and timestamps agree with date().
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        http_response_code(500);

        $detail = APP_DEBUG
            ? htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
            : 'Please try again later.';

        exit('<div style="font-family:system-ui,sans-serif;max-width:640px;margin:3rem auto;padding:1.5rem;'
            . 'border-radius:8px;background:#f8d7da;color:#842029;border:1px solid #f5c2c7;">'
            . '<strong>Database connection failed.</strong><br>' . $detail
            . '<br><br><small>Checklist: Is MySQL started in the XAMPP Control Panel? '
            . 'Did you import database.sql? Are the settings in config/config.php correct?</small></div>');
    }

    return $pdo;
}
