<?php
/**
 * Session-based authentication and role authorization.
 * Roles: ADMIN (full access, including deletions) and ORGANIZER
 * (create/edit/register/manage squads, no deletions).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

/**
 * The logged-in user stored in the session, or null.
 *
 * @return array{user_id:int,name:string,email:string,role:string}|null
 */
function current_user(): ?array
{
    start_session();
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['role'] ?? '') === 'ADMIN';
}

function current_user_id(): int
{
    $user = current_user();
    return $user ? (int)$user['user_id'] : 0;
}

/**
 * Authenticate a user: regenerate the session id (prevents session fixation)
 * and store only the non-sensitive user fields in the session.
 */
function login_user(array $user): void
{
    start_session();
    session_regenerate_id(true);

    $_SESSION['user'] = [
        'user_id' => (int)$user['user_id'],
        'name'    => (string)$user['name'],
        'email'   => (string)$user['email'],
        'role'    => (string)$user['role'],
    ];
    $_SESSION['authenticated_at'] = time();

    // Rotate the CSRF token after a successful login.
    unset($_SESSION['csrf_token']);
}

/**
 * Destroy the session and expire the session cookie.
 */
function logout_user(): void
{
    start_session();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?? '/',
            'domain'   => $params['domain'] ?? '',
            'secure'   => (bool)($params['secure'] ?? false),
            'httponly' => (bool)($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }

    session_destroy();
}

/**
 * Redirect guests to the login page.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        flash('error', 'Please log in to continue.');
        redirect('auth/login.php');
    }
}

/**
 * Restrict a page/action to ADMIN users.
 */
function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        flash('error', 'Only administrators can perform this action.');
        redirect('dashboard.php');
    }
}
