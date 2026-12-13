<?php
/**
 * Small helper functions used on every page.
 */
declare(strict_types=1);

/** Escape text before printing it into HTML (prevents XSS). Use it on ALL user data. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Build a full URL path inside the app, e.g. url('login.php') -> /gym_system/login.php */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/** Send the browser to another page and stop the script. */
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

// ---------------------------------------------------------------------
// CSRF protection: every POST form includes a secret token that only
// our own pages know, so other websites cannot submit forms as you.
// ---------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

// ---------------------------------------------------------------------
// Flash messages: one-time messages shown on the next page load.
// Types match Bootstrap alerts: success, danger, warning, info.
// ---------------------------------------------------------------------
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function render_flashes(): string
{
    $html = '';
    foreach ($_SESSION['flash'] ?? [] as $flash) {
        $html .= '<div class="alert alert-' . e($flash['type']) . ' alert-dismissible fade show" role="alert">'
               . e($flash['message'])
               . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
               . '</div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

/** Read a trimmed text value from the submitted form. */
function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}
