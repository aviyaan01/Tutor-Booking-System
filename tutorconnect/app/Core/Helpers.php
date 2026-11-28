<?php
/**
 * Global helper functions for views, URLs, escaping, and logging.
 */

if (!function_exists('e')) {
    /**
     * Escape output for safe HTML rendering.
     */
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('csrf_field')) {
    /**
     * Output a hidden _csrf input field for HTML forms.
     */
    function csrf_field(): string
    {
        return \App\Core\Csrf::field();
    }
}

if (!function_exists('csrf_meta')) {
    /**
     * Output a csrf-token <meta> tag for Fetch API calls.
     */
    function csrf_meta(): string
    {
        return \App\Core\Csrf::meta();
    }
}

if (!function_exists('app_config')) {
    /**
     * Read application configuration values from config/config.php.
     */
    function app_config(?string $key = null, mixed $default = null): mixed
    {
        static $config = null;
        if ($config === null) {
            $config = require dirname(__DIR__, 2) . '/config/config.php';
        }
        if ($key === null) {
            return $config;
        }
        return $config[$key] ?? $default;
    }
}

if (!function_exists('base_path_url')) {
    /**
     * Detect base URL path dynamically so XAMPP subfolders and built-in PHP server both work.
     */
    function base_path_url(): string
    {
        if (PHP_SAPI === 'cli-server') {
            return '';
        }

        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $scriptDir = rtrim(dirname($scriptName), '/');
        if ($scriptDir === '' || $scriptDir === '.') {
            return '';
        }

        // Handle root .htaccess forwarding (e.g. /tutorconnect/tutors -> /tutorconnect/public/index.php)
        if (str_ends_with($scriptDir, '/public')) {
            $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            if ($requestPath === $scriptDir || str_starts_with($requestPath, $scriptDir . '/')) {
                return $scriptDir;
            }
            return substr($scriptDir, 0, -strlen('/public'));
        }

        return $scriptDir;
    }
}

if (!function_exists('url')) {
    /**
     * Build an application URL relative to the public front controller.
     */
    function url(string $path = ''): string
    {
        $base = base_path_url();
        $clean = ltrim($path, '/');
        if ($clean === '') {
            return $base === '' ? '/' : $base . '/';
        }
        return $base . '/' . $clean;
    }
}

if (!function_exists('asset')) {
    /**
     * Build a URL for static files in public/assets.
     */
    function asset(string $path): string
    {
        return url('assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('upload_url')) {
    /**
     * Build a URL for uploaded tutor avatars in public/uploads.
     */
    function upload_url(?string $filename): string
    {
        if (!$filename) {
            return '';
        }
        return url('uploads/avatars/' . ltrim($filename, '/'));
    }
}

if (!function_exists('redirect')) {
    /**
     * Send HTTP redirect and stop execution.
     */
    function redirect(string $path): never
    {
        header('Location: ' . url($path));
        exit;
    }
}

if (!function_exists('log_error')) {
    /**
     * Log internal error details to storage/logs/app.log without exposing them to users.
     */
    function log_error(string $context, ?Throwable $exception = null): void
    {
        $logFile = app_config('log_file', dirname(__DIR__, 2) . '/storage/logs/app.log');
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $line = sprintf("[%s] %s", date('Y-m-d H:i:s'), $context);
        if ($exception !== null) {
            $line .= sprintf(
                " | %s: %s in %s:%d",
                get_class($exception),
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine()
            );
        }
        $line .= PHP_EOL;

        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
        error_log(trim($line));
    }
}

if (!function_exists('day_name')) {
    /**
     * Convert ISO weekday number (1=Monday .. 7=Sunday) to readable name.
     */
    function day_name(int $day): string
    {
        $days = [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            7 => 'Sunday',
        ];
        return $days[$day] ?? 'Unknown';
    }
}
