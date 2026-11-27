<?php
/**
 * TutorConnect Front Controller
 */

declare(strict_types=1);

// Allow PHP's built-in server to serve existing static files directly.
if (PHP_SAPI === 'cli-server') {
    $requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $staticFile = __DIR__ . $requestedPath;
    if ($requestedPath !== '/' && is_file($staticFile)) {
        return false;
    }
}

use App\Core\Router;
use App\Core\Session;

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/app/Core/Helpers.php';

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

// Log uncaught exceptions and show a safe generic message to users.
set_exception_handler(static function (Throwable $e): void {
    log_error('Uncaught exception', $e);
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

    if (str_contains($accept, 'application/json') || $isAjax || str_contains($uri, '/api/')) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Something went wrong, please try again.',
            'data' => null,
        ]);
        exit;
    }

    http_response_code(500);
    $pageTitle = 'Server Error';
    require dirname(__DIR__) . '/app/Views/errors/500.php';
});

Session::start();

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
