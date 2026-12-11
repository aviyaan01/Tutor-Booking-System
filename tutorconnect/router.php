<?php
/**
 * Router script for PHP's built-in development server:
 *   php -S localhost:8000 router.php
 *
 * Enforces fail-closed access control matching .htaccess before serving static assets
 * or forwarding dynamic routes to index.php.
 */

declare(strict_types=1);

$rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$decodedPath = rawurldecode($rawPath);

// 1. Fail-closed block on dotfiles, internal directories, and sensitive extensions
if (
    preg_match('#(^|/)(\.[^/]+)#', $decodedPath)
    || preg_match('#^/(app|config|sql|storage|cli|tests|docs|mcp|public|_archive)(/|$)#i', $decodedPath)
    || preg_match('/\.(sql|log|md|dbml|py|lock|ini|bak|dist)$/i', $decodedPath)
    || preg_match('#^/(router\.php|composer\.(json|lock)|package(-lock)?\.json|vite\.config\.js)$#i', $decodedPath)
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Forbidden');
}

// 2. Never execute PHP or dotfiles inside uploads/ or assets/
if (
    preg_match('#^/(uploads|assets)/#i', $decodedPath)
    && (
        preg_match('/\.ph(p[0-9]?|tml|ar)(\.|$)/i', $decodedPath)
        || preg_match('#/\.#', $decodedPath)
    )
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Forbidden');
}

// 3. Serve existing static files directly from assets/, uploads/, or /robots.txt
if (
    $decodedPath === '/robots.txt'
    || preg_match('#^/(assets|uploads)/#', $decodedPath)
) {
    $fullPath = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $decodedPath);
    if (is_file($fullPath)) {
        return false;
    }
}

// 4. Route everything else to the front controller
require __DIR__ . '/index.php';
