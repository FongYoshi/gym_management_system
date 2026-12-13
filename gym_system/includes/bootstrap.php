<?php
/**
 * Loaded at the top of EVERY page:
 *     require_once __DIR__ . '/includes/bootstrap.php';
 * It loads settings, the database, helpers, and starts a secure session.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/members.php';
require_once __DIR__ . '/equipment.php';
require_once __DIR__ . '/trainers.php';
require_once __DIR__ . '/schedules.php';
require_once __DIR__ . '/auth_layout.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/reports.php';

// Show errors while developing, hide them when APP_DEBUG is false.
ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

// Basic security headers.
header('X-Frame-Options: DENY');                       // no embedding in other sites (clickjacking)
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');                   // always fetch fresh data (no stale lists after Back; no private pages cached after logout)

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');            // reject made-up session IDs
    ini_set('session.use_only_cookies', '1');
    session_name('GYMSESSID');
    session_set_cookie_params([
        'lifetime' => 0,                                // cookie deleted when browser closes
        'path'     => BASE_URL . '/',
        'httponly' => true,                             // JavaScript cannot read the cookie
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}
