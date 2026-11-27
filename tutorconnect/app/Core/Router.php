<?php
/**
 * Lightweight MVC Router supporting GET/POST routes, route groups (e.g. /api),
 * {param} placeholders, and "Controller@method" dispatch.
 */

namespace App\Core;

use RuntimeException;

class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, handler:string|array|callable}> */
    private array $routes = [];

    private string $groupPrefix = '';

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
     * Match request method and path, then invoke the controller action with route parameters.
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

    private function handleNotFound(string $path): void
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        $isApiPath = $path === '/api' || str_starts_with($path, '/api/');

        if ($isApiPath || str_contains($accept, 'application/json') || $isAjax) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Resource not found.',
                'data' => null,
            ]);
            exit;
        }

        http_response_code(404);
        $pageTitle = 'Page Not Found';
        require dirname(__DIR__) . '/Views/errors/404.php';
    }
}
