<?php
/**
 * Base Controller providing view rendering, JSON responses, redirects,
 * request input reading, CSRF verification, and auth/role guard stubs.
 */

namespace App\Core;

use RuntimeException;

class Controller
{
    private ?array $cachedJsonBody = null;

    /**
     * Render a view wrapped with the shared layout (header, navbar, footer).
     */
    protected function render(string $view, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        $currentUser = Session::user();
        $flashSuccess = Session::flash('success');
        $flashError = Session::flash('error');
        $flashWarning = Session::flash('warning');

        $viewsRoot = dirname(__DIR__) . '/Views';
        $viewFile = $viewsRoot . '/' . ltrim($view, '/') . '.php';
        if (!is_file($viewFile)) {
            throw new RuntimeException("View file not found: {$view}");
        }

        require $viewsRoot . '/layouts/header.php';
        require $viewsRoot . '/layouts/navbar.php';
        require $viewFile;
        require $viewsRoot . '/layouts/footer.php';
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
     * Stub: Require an authenticated user (full DB status checks added in Auth task).
     */
    protected function requireLogin(bool $asJson = false): array
    {
        $user = Session::user();
        if (!$user) {
            if ($asJson) {
                $this->json(false, 'Please log in to continue.', null, 401);
            }
            Session::flash('error', 'Please log in to continue.');
            $this->redirect('login');
        }
        return $user;
    }

    /**
     * Alias kept for existing controller callers.
     */
    protected function requireAuth(bool $asJson = false): array
    {
        return $this->requireLogin($asJson);
    }

    /**
     * Stub: Require authenticated user with an allowed role (refined in Auth task).
     */
    protected function requireRole(string|array $roles, bool $asJson = false): array
    {
        $user = $this->requireLogin($asJson);
        $allowed = is_array($roles) ? $roles : [$roles];

        if (!in_array($user['role'] ?? '', $allowed, true)) {
            if ($asJson) {
                $this->json(false, 'You are not authorized to perform this action.', null, 403);
            }
            Session::flash('error', 'You are not authorized to access that page.');
            $this->redirect('');
        }

        return $user;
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
