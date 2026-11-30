<?php
/**
 * TutorConnect Front Controller
 */

declare(strict_types=1);

// Allow PHP's built-in server to serve existing static files directly (never execute PHP in uploads/).
if (PHP_SAPI === 'cli-server') {
    $requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (
        str_starts_with($requestedPath, '/uploads/')
        && (
            preg_match('/\.ph(p[0-9]?|tml|ar)(\.|$)/i', $requestedPath)
            || preg_match('#/\.#', $requestedPath)
        )
    ) {
        http_response_code(403);
        exit('Forbidden');
    }
    $staticFile = __DIR__ . $requestedPath;
    if ($requestedPath !== '/' && is_file($staticFile)) {
        return false;
    }
}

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

use App\Core\Router;
use App\Core\Session;

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/app/Core/helpers.php';

// Simple PSR-4-style autoloader for App\* classes.
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', $relative) . '.php';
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
    require dirname(__DIR__) . '/app/Views/errors/500.php';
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
require dirname(__DIR__) . '/app/routes.php';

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
