<?php
/**
 * Base Controller providing view rendering, JSON responses, auth guards, and CSRF checks.
 */

namespace App\Core;

class Controller
{
    /**
     * Render a view wrapped with header, navbar, and footer.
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

        require $viewsRoot . '/layouts/header.php';
        require $viewsRoot . '/layouts/navbar.php';
        require $viewFile;
        require $viewsRoot . '/layouts/footer.php';
    }

    /**
     * Output standardized JSON response envelope with explicit HTTP status code.
     */
    protected function json(bool $success, string $message, mixed $data = null, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => $success,
            'message' => $message,
            'data' => $data,
        ]);
        exit;
    }

    /**
     * Decode JSON request body safely.
     */
    protected function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Ensure user is authenticated. Verifies user is still active in DB when available.
     */
    protected function requireAuth(bool $asJson = false): array
    {
        $sessionUser = Session::user();
        if (!$sessionUser) {
            if ($asJson) {
                $this->json(false, 'Please log in to continue.', null, 401);
            }
            Session::flash('error', 'Please log in to continue.');
            redirect('login');
        }

        // Re-check active flag in database so deactivated users are blocked immediately.
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare('SELECT id, name, email, role, is_active FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([(int) $sessionUser['id']]);
            $dbUser = $stmt->fetch();
            if (!$dbUser || (int) $dbUser['is_active'] !== 1) {
                Session::logout();
                if ($asJson) {
                    $this->json(false, 'Your account is inactive or unavailable.', null, 401);
                }
                Session::flash('error', 'Your account is inactive.');
                redirect('login');
            }
            return $dbUser;
        } catch (\Throwable $e) {
            log_error('Auth DB verification failed', $e);
            if ($asJson) {
                $this->json(false, 'Something went wrong, please try again.', null, 500);
            }
            Session::flash('error', 'Something went wrong, please try again.');
            redirect('login');
        }
    }

    /**
     * Ensure authenticated user holds one of the allowed roles.
     */
    protected function requireRole(string|array $roles, bool $asJson = false): array
    {
        $user = $this->requireAuth($asJson);
        $allowed = is_array($roles) ? $roles : [$roles];

        if (!in_array($user['role'], $allowed, true)) {
            if ($asJson) {
                $this->json(false, 'You are not authorized to perform this action.', null, 403);
            }
            Session::flash('error', 'You are not authorized to access that page.');
            redirect('');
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
            redirect('');
        }
    }
}
