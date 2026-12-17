<?php
/**
 * Central database configuration and PDO connection.
 *
 * Edit the defaults below for your local MySQL / MariaDB installation, or
 * override them with environment variables:
 *   DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, DB_SOCKET, APP_TIMEZONE
 *
 * The application connects with PDO and executes explicitly written SQL
 * queries against MySQL/MariaDB. No ORM or query builder is used.
 */

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

// Local development defaults (XAMPP: root with an empty password).
const DB_DEFAULT_HOST = '127.0.0.1';
const DB_DEFAULT_PORT = '3306';
const DB_DEFAULT_NAME = 'cricket_management';
const DB_DEFAULT_USER = 'root';
const DB_DEFAULT_PASS = '';

date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Dhaka');

/**
 * Returns the effective database connection settings.
 * Environment variables take precedence over the defaults above.
 */
function db_config(): array
{
    return [
        'host'   => getenv('DB_HOST') !== false ? (string)getenv('DB_HOST') : DB_DEFAULT_HOST,
        'port'   => getenv('DB_PORT') !== false ? (string)getenv('DB_PORT') : DB_DEFAULT_PORT,
        'name'   => getenv('DB_NAME') !== false ? (string)getenv('DB_NAME') : DB_DEFAULT_NAME,
        'user'   => getenv('DB_USER') !== false ? (string)getenv('DB_USER') : DB_DEFAULT_USER,
        'pass'   => getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : DB_DEFAULT_PASS,
        'socket' => getenv('DB_SOCKET') !== false ? (string)getenv('DB_SOCKET') : '',
    ];
}

/**
 * Shared PDO connection (lazily created once per request).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = db_config();

    try {
        if ($cfg['socket'] !== '') {
            $dsn = 'mysql:unix_socket=' . $cfg['socket'] . ';dbname=' . $cfg['name'] . ';charset=utf8mb4';
        } else {
            $dsn = 'mysql:host=' . $cfg['host'] . ';port=' . $cfg['port'] . ';dbname=' . $cfg['name'] . ';charset=utf8mb4';
        }

        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
    } catch (PDOException $e) {
        error_log('[CricketMS] Database connection failed: ' . $e->getMessage());

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Database connection failed: " . $e->getMessage() . PHP_EOL);
            exit(1);
        }

        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Database connection error</title>'
            . '<style>body{font-family:system-ui,sans-serif;background:#f3f6f4;color:#0f1f1a;padding:48px;line-height:1.6}'
            . '.card{max-width:640px;margin:0 auto;background:#fff;border-radius:16px;padding:32px;box-shadow:0 12px 32px rgba(8,28,23,.12)}'
            . 'code{background:#eef4f1;padding:2px 6px;border-radius:6px}</style></head><body><div class="card">'
            . '<h1>Database connection failed</h1>'
            . '<p>The application could not connect to MySQL/MariaDB. Make sure the database server is running and that '
            . '<code>config/database.php</code> (or the <code>DB_*</code> environment variables) contains the correct credentials.</p>'
            . '<p>Import <code>database/schema.sql</code> and <code>database/seed.sql</code> first if you have not done so.</p>'
            . '</div></body></html>';
        exit;
    }

    return $pdo;
}
