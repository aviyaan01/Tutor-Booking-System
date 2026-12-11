<?php
/**
 * TutorConnect Front Controller
 */

declare(strict_types=1);

// Block sensitive directories and dotfiles (.env, storage, sql, tests, cli, app, config, mcp, public, _archive) at any URL
$rawReqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (
    preg_match('#(^|/)(\.env(\.|$)|\.git(/|$)|(storage|database|sql|tests|cli|app|config|mcp|public|_archive)(/|$))#i', $rawReqPath)
    || preg_match('/\.(log|sql|md|dbml|py|lock|ini)$/i', $rawReqPath)
) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Forbidden');
}

// archived by restructure (handled by router.php when running php -S localhost:8000 router.php)
// if (PHP_SAPI === 'cli-server') {
//     $requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
//     if (
//         str_starts_with($requestedPath, '/uploads/')
//         && (
//             preg_match('/\.ph(p[0-9]?|tml|ar)(\.|$)/i', $requestedPath)
//             || preg_match('#/\.#', $requestedPath)
//         )
//     ) {
//         http_response_code(403);
//         exit('Forbidden');
//     }
//     $staticFile = __DIR__ . $requestedPath;
//     if ($requestedPath !== '/' && is_file($staticFile)) {
//         return false;
//     }
// }

// Never expose raw PHP errors, stack traces, or PHP version headers in browser responses.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (!headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    $isHttpsReq = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if ($isHttpsReq) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "script-src 'self' https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; "
        . "font-src 'self' https://cdn.jsdelivr.net https://fonts.gstatic.com data:; "
        . "img-src 'self' data: blob:; "
        . "media-src 'self' blob:; "
        . "connect-src 'self'; "
        . "frame-ancestors 'none'; "
        . "base-uri 'self'; "
        . "form-action 'self'; "
        . "object-src 'none'"
    );
}

use App\Core\Env;
use App\Core\Router;
use App\Core\Session;

require_once __DIR__ . '/app/Core/Env.php';
require_once __DIR__ . '/app/Core/helpers.php';

// Load .env before config.php; if missing, render a clear friendly setup page instead of a fatal error.
$envPath = __DIR__ . '/.env';
if (!Env::load($envPath)) {
    http_response_code(503);
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (str_contains($accept, 'application/json') || str_contains($reqPath, '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Application not configured. Copy .env.example to .env and fill in your database settings.',
            'data' => null,
        ]);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>TutorConnect — Setup Required</title>'
        . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f8f9fa;color:#1f2937;margin:0;padding:2rem;display:flex;align-items:center;justify-content:center;min-height:100vh}'
        . '.card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;max-width:560px;width:100%;padding:2rem;box-shadow:0 10px 25px rgba(0,0,0,.05)}'
        . 'h1{margin:0 0 .75rem;font-size:1.45rem;color:#0f766e}p{line-height:1.6;margin:.5rem 0}code{background:#f1f5f9;padding:.15rem .4rem;border-radius:6px;font-size:.92em}'
        . 'ol{padding-left:1.25rem;line-height:1.7}</style></head><body><main class="card">'
        . '<h1>TutorConnect Setup Required</h1>'
        . '<p>The environment configuration file (<code>.env</code>) was not found.</p>'
        . '<p><strong>Copy <code>.env.example</code> to <code>.env</code> and fill in your database settings</strong>, then reload this page:</p>'
        . '<ol><li>Copy <code>tutorconnect/.env.example</code> to <code>tutorconnect/.env</code>.</li>'
        . '<li>Set <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_NAME</code>, <code>DB_USER</code>, and <code>DB_PASS</code>.</li>'
        . '<li>Run <code>php tutorconnect/cli/generate_salt.php</code> and paste the value into <code>ID_HASH_SALT</code>.</li>'
        . '<li>Set <code>BASE_URL</code> for your server and restart Apache if needed.</li></ol>'
        . '</main></body></html>';
    exit;
}

require_once __DIR__ . '/config/config.php';

// Enforce strict production / non-debug error hiding (never display stack traces)
if (!isDev() || !APP_DEBUG) {
    ini_set('display_errors', '0');
}

// Simple PSR-4-style autoloader for App\* classes.
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

/**
 * Render safe 500 JSON or HTML response without leaking internal details or stack traces.
 */
$renderFriendly500 = static function (): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

    $rawUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = base_path_url();
    $relPath = ($base !== '' && ($rawUri === $base || str_starts_with($rawUri, $base . '/')))
        ? substr($rawUri, strlen($base))
        : $rawUri;
    $relPath = '/' . trim($relPath, '/');
    $isApi = $relPath === '/api' || str_starts_with($relPath, '/api/');

    http_response_code(500);

    if ($isApi || str_contains($accept, 'application/json') || str_contains($contentType, 'application/json') || $isAjax) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'message' => 'Something went wrong, please try again.',
            'data' => null,
        ]);
        return;
    }

    $pageTitle = 'Server Error';
    require __DIR__ . '/app/Views/errors/500.php';
};

// Convert reportable PHP warnings/notices into exceptions so they are logged cleanly.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Log uncaught exceptions to storage/logs/app.log and display a generic error response.
set_exception_handler(static function (Throwable $e) use ($renderFriendly500): void {
    log_error('Uncaught exception', $e);
    $renderFriendly500();
    exit;
});

// Catch fatal errors at shutdown (e.g. E_ERROR / E_PARSE in included files) safely.
register_shutdown_function(static function () use ($renderFriendly500): void {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        log_error(sprintf('Fatal error [%d]: %s in %s:%d', $err['type'], $err['message'], $err['file'], $err['line']));
        $renderFriendly500();
    }
});

Session::start();
try {
    Session::enforceActiveUser();
} catch (Throwable $e) {
    log_error('Session::enforceActiveUser failed', $e);
}

$router = new Router();
require __DIR__ . '/app/routes.php';

// Parse request method and normalized path into variables for routing.
$requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$rawUriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$baseUrlPath = base_path_url();
if ($baseUrlPath !== '' && ($rawUriPath === $baseUrlPath || str_starts_with($rawUriPath, $baseUrlPath . '/'))) {
    $rawUriPath = substr($rawUriPath, strlen($baseUrlPath));
}
$requestPath = '/' . trim($rawUriPath, '/');
if ($requestPath === '') {
    $requestPath = '/';
}

$router->dispatch($requestMethod, $requestPath);
