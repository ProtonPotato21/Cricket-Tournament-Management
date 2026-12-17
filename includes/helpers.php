<?php
/**
 * Shared helper functions (URLs, HTML escaping, sessions, flash messages).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Base URL path of the application ('' when served from the web root,
 * or e.g. '/cricket-tournament-management' inside XAMPP's htdocs).
 */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $base = '';
    $docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $appRoot = realpath(APP_ROOT);

    if ($docRoot !== false && $appRoot !== false) {
        $docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');
        $appRoot = rtrim(str_replace('\\', '/', $appRoot), '/');

        if ($appRoot !== $docRoot && strpos($appRoot, $docRoot . '/') === 0) {
            $base = substr($appRoot, strlen($docRoot));
        }
    }

    return $base;
}

/**
 * Build an application-relative URL, e.g. url('tournaments/edit.php?id=3').
 */
function url(string $path = ''): string
{
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return base_path() . '/' . ltrim($path, '/');
}

/**
 * HTML-escape a value for safe output.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Start the PHP session with hardened cookie settings.
 */
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('cricket_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() !== '' ? base_path() . '/' : '/',
        'httponly' => true,
        'secure'   => $https,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Queue a one-time notification shown on the next page load.
 * Types: success, error, info.
 */
function flash(string $type, string $message): void
{
    start_session();
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

/**
 * Fetch and clear all queued notifications.
 */
function get_flashes(): array
{
    start_session();
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function format_date(?string $date, string $fallback = '—'): string
{
    if ($date === null || $date === '' || str_starts_with($date, '0000-00-00')) {
        return $fallback;
    }
    $ts = strtotime($date);
    return $ts === false ? $fallback : date('M j, Y', $ts);
}

function format_datetime(?string $datetime, string $fallback = '—'): string
{
    if ($datetime === null || $datetime === '' || str_starts_with($datetime, '0000-00-00')) {
        return $fallback;
    }
    $ts = strtotime($datetime);
    return $ts === false ? $fallback : date('M j, Y, g:i A', $ts);
}

function age_from_dob(?string $dob): ?int
{
    if ($dob === null || $dob === '') {
        return null;
    }
    try {
        $birth = new DateTimeImmutable($dob);
        return $birth->diff(new DateTimeImmutable('today'))->y;
    } catch (Exception) {
        return null;
    }
}

/**
 * Convert a MySQL DATETIME string to the value format used by
 * <input type="datetime-local"> (YYYY-MM-DDTHH:MM).
 */
function to_datetime_local(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return date('Y-m-d\TH:i');
    }
    $ts = strtotime($datetime);
    return $ts === false ? date('Y-m-d\TH:i') : date('Y-m-d\TH:i', $ts);
}

function selected(string $value, ?string $current): string
{
    return (string)$current === $value ? ' selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? ' checked' : '';
}

/**
 * Initials for avatar circles.
 */
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';
    return mb_strtoupper($first . $last);
}
