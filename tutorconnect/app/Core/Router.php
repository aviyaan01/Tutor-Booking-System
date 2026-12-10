<?php
/**
 * Lightweight MVC Router supporting GET/POST routes, route groups (e.g. /api),
 * {param} placeholders, "Controller@method" dispatch, and automatic POST CSRF enforcement.
 */

namespace App\Core;

use RuntimeException;

class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, handler:string|array|callable}> */
    private array $routes = [];

    private string $groupPrefix = '';

    private bool $terminateOnResponse;

    public function __construct(bool $terminateOnResponse = true)
    {
        $this->terminateOnResponse = $terminateOnResponse;
    }

    /**
     * Register a GET route.
     */
    public function get(string $pattern, string|array|callable $handler): void
    {
        $this->addRoute('GET', $pattern, $handler);
    }

    /**
     * Register a POST route.
     */
    public function post(string $pattern, string|array|callable $handler): void
    {
        $this->addRoute('POST', $pattern, $handler);
    }

    /**
     * Register a group of routes sharing a URL prefix (such as /api).
     */
    public function group(string $prefix, callable $callback): void
    {
        $previousPrefix = $this->groupPrefix;
        $cleanPrefix = '/' . trim($prefix, '/');
        if ($cleanPrefix === '/') {
            $cleanPrefix = '';
        }

        $this->groupPrefix = $previousPrefix . $cleanPrefix;
        $callback($this);
        $this->groupPrefix = $previousPrefix;
    }

    private function addRoute(string $method, string $pattern, string|array|callable $handler): void
    {
        $cleanPattern = '/' . trim($pattern, '/');
        if ($cleanPattern === '/' && $this->groupPrefix !== '') {
            $normalized = $this->groupPrefix;
        } else {
            $normalized = $this->groupPrefix . $cleanPattern;
        }
        $normalized = '/' . trim($normalized, '/');
        if ($normalized === '') {
            $normalized = '/';
        }

        // Convert /tutors/{id} into a named regex capture group.
        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalized);
        $regex = '#^' . $regex . '$#';

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $normalized,
            'regex' => $regex,
            'handler' => $handler,
        ];
    }

    /**
     * Enforce CSRF on every POST request, match route, and invoke controller action.
     */
    public function dispatch(string $requestMethod, string $requestUri): void
    {
        $method = strtoupper($requestMethod);
        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';

        // Strip base path (e.g. /tutorconnect or /tutorconnect/public) when running in a subfolder.
        $base = base_path_url();
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base));
        }

        $path = '/' . trim($path, '/');
        if ($path === '') {
            $path = '/';
        }

        // Detect post_max_size exceeded on multipart uploads BEFORE CSRF (since PHP empties $_POST & $_FILES).
        if ($method === 'POST' && $this->isJsonExpected($path) && $this->exceededPostMaxSize()) {
            http_response_code(413);
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            $postMax = trim((string) ini_get('post_max_size')) ?: '330M';
            echo json_encode([
                'success' => false,
                'message' => "This file is larger than the server upload limit ({$postMax}). Ask the site admin to raise post_max_size and upload_max_filesize.",
                'data' => ['error_code' => 'post_too_large'],
            ], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Automatic CSRF validation for every state-changing request (form field _csrf or header X-CSRF-Token).
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $submittedToken = Csrf::extractFromRequest();
            if (!Csrf::verify($submittedToken)) {
                $this->handleCsrfFailure($path);
                return;
            }
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            if (preg_match($route['regex'], $path, $matches)) {
                $params = [];
                foreach ($matches as $key => $val) {
                    if (is_string($key)) {
                        $params[$key] = $val;
                    }
                }

                $this->invokeHandler($route['handler'], array_values($params));
                return;
            }
        }

        $this->handleNotFound($path);
    }

    private function invokeHandler(string|array|callable $handler, array $params): void
    {
        if (is_callable($handler) && !is_string($handler) && !is_array($handler)) {
            $handler(...$params);
            return;
        }

        if (is_string($handler)) {
            if (!str_contains($handler, '@')) {
                throw new RuntimeException("Invalid route handler format: {$handler}. Expected Controller@method.");
            }
            [$controllerName, $action] = explode('@', $handler, 2);
            $controllerName = str_replace('/', '\\', $controllerName);
            $controllerClass = str_starts_with($controllerName, 'App\\')
                ? $controllerName
                : 'App\\Controllers\\' . ltrim($controllerName, '\\');
        } else {
            [$controllerClass, $action] = $handler;
        }

        if (!class_exists($controllerClass)) {
            throw new RuntimeException("Controller class not found: {$controllerClass}");
        }

        $controller = new $controllerClass();
        if (!method_exists($controller, $action)) {
            throw new RuntimeException("Action {$action} not found on {$controllerClass}");
        }

        $controller->$action(...$params);
    }

    private function isJsonExpected(string $path): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        $isApiPath = $path === '/api' || str_starts_with($path, '/api/');

        return $isApiPath
            || str_contains($accept, 'application/json')
            || str_contains($contentType, 'application/json')
            || $isAjax;
    }

    private function exceededPostMaxSize(): bool
    {
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if ($contentType === '' || !str_contains($contentType, 'multipart/form-data')) {
            return false;
        }
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength <= 0) {
            return false;
        }
        if (empty($_POST) && empty($_FILES)) {
            return true;
        }
        $postMaxBytes = $this->parseIniBytes((string) ini_get('post_max_size'));
        return $postMaxBytes > 0 && $contentLength > $postMaxBytes;
    }

    private function parseIniBytes(string $val): int
    {
        $trimmed = trim($val);
        if ($trimmed === '' || $trimmed === '-1') {
            return -1;
        }
        $unit = strtolower(substr($trimmed, -1));
        $num = (float) $trimmed;
        return match ($unit) {
            'g' => (int) round($num * 1024 * 1024 * 1024),
            'm' => (int) round($num * 1024 * 1024),
            'k' => (int) round($num * 1024),
            default => (int) round($num),
        };
    }

    private function handleCsrfFailure(string $path): void
    {
        http_response_code(419);

        if ($this->isJsonExpected($path)) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'message' => 'Invalid or expired security token. Please refresh and try again.',
                'data' => null,
            ]);
            if ($this->terminateOnResponse) {
                exit;
            }
            return;
        }

        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>419 Page Expired | TutorConnect</title>'
            . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
            . '<body class="bg-light d-flex align-items-center min-vh-100"><div class="container text-center py-5">'
            . '<h1 class="display-5 fw-bold text-warning">419</h1>'
            . '<p class="lead text-muted mb-4">Your form session has expired. Please refresh and try again.</p>'
            . '<a href="' . e(url()) . '" class="btn btn-primary">Return Home</a>'
            . '</div></body></html>';

        if ($this->terminateOnResponse) {
            exit;
        }
    }

    private function handleNotFound(string $path): void
    {
        http_response_code(404);

        if ($this->isJsonExpected($path)) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'message' => 'Resource not found.',
                'data' => null,
            ]);
            if ($this->terminateOnResponse) {
                exit;
            }
            return;
        }

        $pageTitle = 'Page Not Found';
        require dirname(__DIR__) . '/Views/errors/404.php';
        if ($this->terminateOnResponse) {
            exit;
        }
    }
}
