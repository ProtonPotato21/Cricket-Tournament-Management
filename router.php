<?php
/**
 * Router script for PHP's built-in development server:
 *   php -S 127.0.0.1:8000 router.php
 *
 * Blocks direct web access to backend-only directories and lets the
 * built-in server handle existing PHP files and static assets.
 */

$uriPath = rawurldecode((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
$uriPath = '/' . ltrim(str_replace('\\', '/', $uriPath), '/');

if (preg_match('#^/(config|includes|database|scripts)(/|$)#i', $uriPath)
    || preg_match('#/\.[^/]#', $uriPath)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '403 Forbidden';
    return true;
}

if ($uriPath === '/') {
    return false; // built-in server serves index.php
}

$target = __DIR__ . $uriPath;
if (is_file($target)) {
    return false; // let the built-in server execute/serve the file
}

http_response_code(404);
header('Content-Type: text/html; charset=UTF-8');
echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Not found</title></head>'
    . '<body><h1>404 — Page not found</h1><p><a href="/">Return to the application</a></p></body></html>';
return true;
