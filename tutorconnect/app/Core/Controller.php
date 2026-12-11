<?php
/**
 * Base Controller providing view rendering, JSON responses, redirects,
 * request input reading, CSRF verification, and auth/role guard stubs.
 */

namespace App\Core;

use App\Models\User;
use RuntimeException;

class Controller
{
    private ?array $cachedJsonBody = null;

    /**
     * Render a view wrapped inside app/Views/layouts/main.php.
     */
    protected function render(string $view, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        $currentUser = Session::user();
        $unreadMessagesCount = 0;
        if ($currentUser && !empty($currentUser['id']) && in_array($currentUser['role'] ?? '', ['student', 'tutor'], true)) {
            try {
                $unreadMessagesCount = (new \App\Models\Message())->countUnreadForUser((int) $currentUser['id']);
            } catch (\Throwable $e) {
                $unreadMessagesCount = 0;
            }
        }
        $flashSuccess = Session::flash('success');
        $flashError = Session::flash('error');
        $flashWarning = Session::flash('warning');
        $flashInfo = Session::flash('info');

        $viewsRoot = dirname(__DIR__) . '/Views';
        $viewFile = $viewsRoot . '/' . ltrim($view, '/') . '.php';
        if (!is_file($viewFile)) {
            throw new RuntimeException("View file not found: {$view}");
        }

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        require $viewsRoot . '/layouts/main.php';
    }

    /**
     * Output standardized JSON response {"success":bool,"message":string,"data":...}.
     *
     * Supports both:
     *   $this->json(['key' => 'val'], 200)
     *   $this->json(true, 'OK', ['key' => 'val'], 200)
     */
    protected function json(mixed $dataOrSuccess, int|string $codeOrMessage = 200, mixed $data = null, int $statusCode = 200): never
    {
        if (is_bool($dataOrSuccess)) {
            $payload = [
                'success' => $dataOrSuccess,
                'message' => (string) $codeOrMessage,
                'data' => $data,
            ];
            $httpCode = $statusCode;
        } else {
            $httpCode = is_int($codeOrMessage) ? $codeOrMessage : 200;
            if (is_array($dataOrSuccess) && array_key_exists('success', $dataOrSuccess) && array_key_exists('message', $dataOrSuccess)) {
                $payload = [
                    'success' => (bool) $dataOrSuccess['success'],
                    'message' => (string) $dataOrSuccess['message'],
                    'data' => $dataOrSuccess['data'] ?? null,
                ];
            } else {
                $payload = [
                    'success' => $httpCode >= 200 && $httpCode < 400,
                    'message' => $httpCode >= 200 && $httpCode < 400 ? 'OK' : 'Request failed.',
                    'data' => $dataOrSuccess,
                ];
            }
        }

        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode($payload);
        exit;
    }

    /**
     * Redirect to an internal application route or URL.
     */
    protected function redirect(string $path): never
    {
        if (preg_match('#^https?://#i', $path)) {
            header('Location: ' . $path);
            exit;
        }
        redirect($path);
    }

    /**
     * Read a parameter from JSON body, POST data, or GET query string.
     */
    protected function input(string $key, mixed $default = null): mixed
    {
        $json = $this->jsonBody();
        if (array_key_exists($key, $json)) {
            return $json[$key];
        }
        if (array_key_exists($key, $_POST)) {
            return $_POST[$key];
        }
        if (array_key_exists($key, $_GET)) {
            return $_GET[$key];
        }
        return $default;
    }

    /**
     * Decode JSON request body safely once per request.
     */
    protected function jsonBody(): array
    {
        if ($this->cachedJsonBody !== null) {
            return $this->cachedJsonBody;
        }

        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            $this->cachedJsonBody = [];
            return $this->cachedJsonBody;
        }

        $decoded = json_decode($raw, true);
        $this->cachedJsonBody = is_array($decoded) ? $decoded : [];
        return $this->cachedJsonBody;
    }

    /**
     * Ensure even fatal PHP errors on JSON endpoints return valid JSON instead of HTML.
     */
    protected function enableJsonFatalHandler(string $fallbackMessage = 'AI request could not be completed.'): void
    {
        if (ob_get_level() === 0) {
            ob_start();
        }
        register_shutdown_function(static function () use ($fallbackMessage): void {
            $err = error_get_last();
            if ($err === null || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                return;
            }
            while (ob_get_level() > 0) {
                @ob_end_clean();
            }
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            log_error('JSON fatal error: ' . ($err['message'] ?? 'unknown') . ' in ' . ($err['file'] ?? '') . ':' . ($err['line'] ?? 0));
            echo json_encode([
                'success' => false,
                'message' => $fallbackMessage,
                'data' => ['error_code' => 'fatal_error'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });
    }

    /**
     * Require an authenticated, active user. Redirects guests/suspended users to /login
     * (or returns 401 JSON for API/AJAX requests).
     */
    protected function requireLogin(bool $asJson = false): array
    {
        $sessionUser = Session::user();
        if (!$sessionUser || empty($sessionUser['id'])) {
            if ($asJson) {
                $this->json(false, 'Please log in to continue.', null, 401);
            }
            Session::flash('error', 'Please log in to continue.');
            $this->redirect('login');
        }

        try {
            $dbUser = (new User())->findById((int) $sessionUser['id']);
            if (!$dbUser || ($dbUser['status'] ?? '') !== 'active') {
                Session::logout();
                Session::start();
                $message = $dbUser
                    ? 'Your account has been suspended. Please contact an administrator.'
                    : 'Your session is no longer valid. Please log in again.';
                if ($asJson) {
                    $this->json(false, $message, null, 401);
                }
                Session::flash('error', $message);
                $this->redirect('login');
            }

            return [
                'id' => (int) $dbUser['id'],
                'name' => (string) $dbUser['name'],
                'email' => (string) $dbUser['email'],
                'role' => (string) $dbUser['role'],
                'status' => (string) $dbUser['status'],
                'avatar' => $dbUser['avatar'] ?? null,
                'dark_mode' => !empty($dbUser['dark_mode']) ? 1 : 0,
            ];
        } catch (\Throwable $e) {
            log_error('Controller::requireLogin verification failed', $e);
            if ($asJson) {
                $this->json(false, 'Something went wrong, please try again.', null, 500);
            }
            Session::flash('error', 'Something went wrong, please try again.');
            $this->redirect('login');
        }
    }

    /**
     * Alias kept for existing controller callers.
     */
    protected function requireAuth(bool $asJson = false): array
    {
        return $this->requireLogin($asJson);
    }

    /**
     * Require authenticated user holding one of the allowed roles.
     * Renders 403 view or returns 403 JSON when the role does not match.
     */
    protected function requireRole(string|array $roles, ?bool $asJson = null): array
    {
        $wantsJson = $asJson ?? $this->isJsonRequest();
        $user = $this->requireLogin($wantsJson);
        $allowed = is_array($roles) ? $roles : [$roles];

        if (!in_array($user['role'] ?? '', $allowed, true)) {
            http_response_code(403);
            if ($wantsJson) {
                $this->json(false, 'You are not authorized to perform this action.', null, 403);
            }
            $this->render('errors/403', [
                'pageTitle' => 'Access Denied',
                'user' => $user,
            ]);
            exit;
        }

        return $user;
    }

    private function isJsonRequest(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        return str_contains($accept, 'application/json')
            || str_contains($contentType, 'application/json')
            || $isAjax
            || str_contains($uri, '/api/');
    }

    /**
     * Validate CSRF token for state-changing POST/Fetch requests.
     */
    protected function requireCsrf(bool $asJson = false, array $jsonBody = []): void
    {
        $token = Csrf::extractFromRequest($jsonBody);
        if (!Csrf::verify($token)) {
            if ($asJson) {
                $this->json(false, 'Invalid or expired security token. Please refresh and try again.', null, 403);
            }
            Session::flash('error', 'Invalid or expired security token. Please try again.');
            $this->redirect('');
        }
    }
}
