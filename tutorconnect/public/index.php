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

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\BookingController;
use App\Controllers\HomeController;
use App\Controllers\TutorController;
use App\Controllers\TutorDashboardController;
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

// Public pages
$router->get('/', [HomeController::class, 'index']);
$router->get('/tutors', [TutorController::class, 'index']);
$router->get('/tutors/{id}', [TutorController::class, 'show']);

// Authentication
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->post('/logout', [AuthController::class, 'logout']);

// Student bookings
$router->get('/bookings', [BookingController::class, 'studentIndex']);

// Tutor dashboard
$router->get('/tutor/dashboard', [TutorDashboardController::class, 'index']);

// Admin dashboard
$router->get('/admin', [AdminController::class, 'index']);

// JSON API endpoints
$router->get('/api/tutors', [TutorController::class, 'apiSearch']);
$router->get('/api/tutors/{id}/slots', [TutorController::class, 'apiSlots']);

$router->post('/api/bookings', [BookingController::class, 'apiCreate']);
$router->post('/api/bookings/{id}/cancel', [BookingController::class, 'apiCancel']);
$router->post('/api/bookings/{id}/status', [BookingController::class, 'apiTutorUpdateStatus']);
$router->post('/api/bookings/{id}/review', [BookingController::class, 'apiReview']);

$router->post('/api/tutor/profile', [TutorDashboardController::class, 'apiUpdateProfile']);
$router->post('/api/tutor/availability', [TutorDashboardController::class, 'apiAddAvailability']);
$router->post('/api/tutor/availability/{id}/toggle', [TutorDashboardController::class, 'apiToggleAvailability']);
$router->post('/api/tutor/availability/{id}/delete', [TutorDashboardController::class, 'apiDeleteAvailability']);

$router->get('/api/admin/stats', [AdminController::class, 'apiStats']);
$router->post('/api/admin/tutors/{id}/verify', [AdminController::class, 'apiToggleVerifyTutor']);
$router->post('/api/admin/users/{id}/toggle-active', [AdminController::class, 'apiToggleUserActive']);
$router->post('/api/admin/subjects', [AdminController::class, 'apiCreateSubject']);
$router->post('/api/admin/subjects/{id}/update', [AdminController::class, 'apiUpdateSubject']);
$router->post('/api/admin/subjects/{id}/delete', [AdminController::class, 'apiDeleteSubject']);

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
