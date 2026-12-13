<?php
/**
 * Authentication for both roles: login, logout, page protection.
 *   'admin'  = staff, table admins   -> admin pages (dashboard, members ...)
 *   'member' = gym member, table members -> member pages (profile ...)
 * The session holds either admin_id or member_id, never both.
 */
declare(strict_types=1);

// A real bcrypt hash of a random value. When someone tries a username that
// does not exist, we still run password_verify() against this so the response
// takes the same time - attackers cannot discover valid usernames by timing.
const DUMMY_PASSWORD_HASH = '$2y$12$QWHgXlK.z0sjYEgCIgppwuo5TbADAmYHfDIcNRIUqlQFiJRByHpSi';

// Table and "account is usable" condition for each role. Fixed values, never user input.
const ACCOUNT_TABLES = [
    'admin'  => ['table' => 'admins',  'active' => 'is_active = 1'],
    'member' => ['table' => 'members', 'active' => "status = 'active'"],
];

function current_role(): ?string
{
    return isset($_SESSION['admin_id']) ? 'admin' : (isset($_SESSION['member_id']) ? 'member' : null);
}

function is_logged_in(): bool
{
    return current_role() !== null;
}

/** The page each role lands on after login. */
function home_page(): string
{
    return current_role() === 'member' ? 'home.php' : 'dashboard.php';
}

function admin_count(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
}


/** Load the logged-in admin from the database (null if missing or disabled). */
function current_admin(): ?array
{
    static $admin = false;

    if ($admin === false) {
        $admin = null;
        if (isset($_SESSION['admin_id'])) {
            $stmt = db()->prepare(
                'SELECT id, username, full_name, email, role, last_login_at
                   FROM admins
                  WHERE id = ? AND is_active = 1
                  LIMIT 1'
            );
            $stmt->execute([$_SESSION['admin_id']]);
            $admin = $stmt->fetch() ?: null;
        }
    }
    return $admin;
}

/** Load the logged-in member (null if missing or deactivated). */
function current_member(): ?array
{
    static $member = false;

    if ($member === false) {
        $member = null;
        if (isset($_SESSION['member_id'])) {
            $stmt = db()->prepare(
                "SELECT m.*, p.plan_name
                   FROM members m
                   LEFT JOIN membership_plans p ON p.id = m.plan_id
                  WHERE m.id = ? AND m.status = 'active'
                  LIMIT 1"
            );
            $stmt->execute([$_SESSION['member_id']]);
            $member = $stmt->fetch() ?: null;
        }
    }
    return $member;
}

/** Staff pages:  $admin = require_login(); */
function require_login(): array
{
    return require_role('admin');
}

/** Manager-only pages / actions (staff accounts, reports): $admin = require_manager(); */
function require_manager(string $backTo = 'dashboard.php'): array
{
    $admin = require_login();
    if ($admin['role'] !== 'manager') {
        set_flash('danger', 'Only the manager can do that.');
        redirect($backTo);
    }
    return $admin;
}

/** Member pages: $member = require_member(); */
function require_member(): array
{
    return require_role('member');
}

function require_role(string $role): array
{
    if (current_role() === null) {
        set_flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
    if (current_role() !== $role) {           // e.g. a member opening a staff page
        set_flash('danger', 'You do not have access to that page.');
        redirect(home_page());
    }

    $idleSeconds = time() - (int) ($_SESSION['last_activity'] ?? 0);
    if ($idleSeconds > SESSION_TIMEOUT_MINUTES * 60) {
        logout_user();
        set_flash('warning', 'You were logged out after ' . SESSION_TIMEOUT_MINUTES . ' minutes of inactivity.');
        redirect('login.php');
    }

    $user = $role === 'admin' ? current_admin() : current_member();
    if ($user === null) {           // account deleted or deactivated while logged in
        logout_user();
        set_flash('danger', 'Your account is no longer available.');
        redirect('login.php');
    }

    $_SESSION['last_activity'] = time();
    return $user;
}

/**
 * Try to log in as $role ('admin' or 'member').
 * Returns null on success, or an error message on failure.
 */
function attempt_login(string $role, string $username, string $password): ?string
{
    $pdo = db();
    ['table' => $table, 'active' => $active] = ACCOUNT_TABLES[$role];

    // NOW() is taken from the database so lock times are always consistent.
    $stmt = $pdo->prepare(
        "SELECT id, full_name, password_hash, ($active) AS is_active,
                (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked,
                CEIL(TIMESTAMPDIFF(SECOND, NOW(), locked_until) / 60) AS minutes_left
           FROM $table
          WHERE username = ?
          LIMIT 1"
    );
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    $genericError = 'Invalid username or password.';

    if (!$user || $user['password_hash'] === null) {
        password_verify($password, DUMMY_PASSWORD_HASH);   // keep timing the same
        return $genericError;
    }

    if ((int) $user['is_locked'] === 1) {
        $minutes = max(1, (int) $user['minutes_left']);
        return "Too many failed attempts. Please try again in {$minutes} minute(s).";
    }

    if (!password_verify($password, $user['password_hash'])) {
        $pdo->prepare("UPDATE $table SET failed_attempts = failed_attempts + 1 WHERE id = ?")
            ->execute([$user['id']]);

        $attempts = (int) $pdo->query("SELECT failed_attempts FROM $table WHERE id = " . (int) $user['id'])
                              ->fetchColumn();

        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $pdo->prepare("UPDATE $table
                              SET failed_attempts = 0,
                                  locked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE)
                            WHERE id = ?")
                ->execute([LOCKOUT_MINUTES, $user['id']]);
            return 'Too many failed attempts. The account is locked for ' . LOCKOUT_MINUTES . ' minutes.';
        }
        return $genericError;
    }

    if ((int) $user['is_active'] !== 1) {
        return 'This account has been deactivated. Please contact the gym.';
    }

    // ---- Success ----
    // Upgrade the hash automatically if PHP's default algorithm/cost has changed.
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare("UPDATE $table SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }

    $pdo->prepare("UPDATE $table
                      SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW()
                    WHERE id = ?")
        ->execute([$user['id']]);

    session_regenerate_id(true);           // new session ID prevents session fixation
    $_SESSION = [];                        // drop any previous login and old CSRF token
    $_SESSION[$role . '_id']   = (int) $user['id'];
    $_SESSION['user_name']     = $user['full_name'];
    $_SESSION['last_activity'] = time();

    return null;
}

/** Returns an error message if the new password is too weak, otherwise null. */
function password_error(string $password, string $confirm): ?string
{
    if (strlen($password) < 8 || strlen($password) > 72) {
        return 'Password must be 8 to 72 characters.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain at least one letter and one number.';
    }
    if ($password !== $confirm) {
        return 'The two passwords do not match.';
    }
    return null;
}

/**
 * Find the active account (staff or member) that owns a not-expired reset token.
 * Returns ['table' => ..., 'id' => ..., 'username' => ...] or null.
 */
function find_account_by_reset_token(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    foreach (ACCOUNT_TABLES as ['table' => $table, 'active' => $active]) {
        $stmt = db()->prepare(
            "SELECT id, username, '$table' AS `table` FROM $table
              WHERE reset_token_hash = ? AND reset_expires > NOW() AND $active
              LIMIT 1"
        );
        $stmt->execute([hash('sha256', $token)]);
        if ($account = $stmt->fetch()) {
            return $account;
        }
    }
    return null;
}

/** Clear all login data and switch to a brand-new session ID. */
function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}
