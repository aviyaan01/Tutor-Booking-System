<?php
/**
 * Global helper functions for escaping, URLs, form state, flash messages, auth, and logging.
 */

use App\Core\Csrf;
use App\Core\Env;
use App\Core\Session;

if (!function_exists('env')) {
    /**
     * Read an environment value loaded from .env via App\Core\Env.
     */
    function env(string $key, mixed $default = null): mixed
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('money')) {
    /**
     * Format a monetary amount using CURRENCY_SYMBOL (default ৳), thousand separators,
     * no decimals when whole (৳1,200), or 2 decimals otherwise (৳1,250.50).
     */
    function money(float $amount): string
    {
        $symbol = defined('CURRENCY_SYMBOL')
            ? (string) CURRENCY_SYMBOL
            : (string) env('CURRENCY_SYMBOL', '৳');
        $rounded = round($amount, 2);
        $negative = $rounded < 0;
        $abs = abs($rounded);
        $formatted = (fmod($abs, 1.0) === 0.0)
            ? number_format($abs, 0, '.', ',')
            : number_format($abs, 2, '.', ',');

        return ($negative ? '-' : '') . $symbol . $formatted;
    }
}

if (!function_exists('money_html')) {
    /**
     * money() wrapped in <span class="tc-money"> so the currency symbol and digits always render
     * with a font stack that contains the Taka glyph (see .tc-money in style.css). Output is HTML-safe.
     */
    function money_html(float $amount, string $extraClass = ''): string
    {
        $cls = trim('tc-money ' . $extraClass);
        return '<span class="' . htmlspecialchars($cls, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars(money($amount), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</span>';
    }
}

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
        return Csrf::field();
    }
}

if (!function_exists('csrf_meta')) {
    /**
     * Output a csrf-token <meta> tag for Fetch API calls.
     */
    function csrf_meta(): string
    {
        return Csrf::meta();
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
        $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        if ($scriptDir === '' || $scriptDir === '.') {
            return '';
        }

        // archived by restructure (index.php now lives at project root)
        // if (str_ends_with($scriptDir, '/public')) {
        //     $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        //     if ($requestPath === $scriptDir || str_starts_with($requestPath, $scriptDir . '/')) {
        //         return $scriptDir;
        //     }
        //     return substr($scriptDir, 0, -strlen('/public'));
        // }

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
     * Build a URL for uploaded tutor avatars in public/uploads/avatars.
     */
    function upload_url(?string $filename): string
    {
        if (!$filename) {
            return '';
        }
        return url('uploads/avatars/' . ltrim($filename, '/'));
    }
}

if (!function_exists('course_thumb_url')) {
    /**
     * Build a URL for uploaded course thumbnails in public/uploads/courses.
     */
    function course_thumb_url(?string $filename): string
    {
        if (!$filename) {
            return '';
        }
        return url('uploads/courses/' . ltrim($filename, '/'));
    }
}

if (!function_exists('flash_old')) {
    /**
     * Store submitted form input (excluding passwords) in session for one redirect.
     */
    function flash_old(array $input): void
    {
        $filtered = $input;
        unset($filtered['password'], $filtered['password_confirm'], $filtered['_csrf']);
        Session::set('_old_input', $filtered);
    }
}

if (!function_exists('old')) {
    /**
     * Retrieve flashed old form input value safely escaped for HTML value attributes.
     */
    function old(string $key, string $default = ''): string
    {
        $oldData = Session::get('_old_input', []);
        if (!is_array($oldData) || !array_key_exists($key, $oldData)) {
            return $default;
        }
        $val = (string) $oldData[$key];
        unset($_SESSION['_old_input'][$key]);
        return $val;
    }
}

if (!function_exists('flash')) {
    /**
     * Set or get a one-time session flash message.
     */
    function flash(string $key, ?string $message = null): ?string
    {
        return Session::flash($key, $message);
    }
}

if (!function_exists('auth')) {
    /**
     * Return the currently authenticated session user array, or null.
     */
    function auth(): ?array
    {
        return Session::user();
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

if (!function_exists('normalizePhone')) {
    /**
     * Normalize Bangladesh mobile numbers (01XXXXXXXXX, +8801XXXXXXXXX, 8801XXXXXXXXX, 008801XXXXXXXXX)
     * into standard 11-digit 01XXXXXXXXX format. Returns null if invalid.
     */
    function normalizePhone(string $raw): ?string
    {
        $cleaned = preg_replace('/[\s\-\(\)\.]+/', '', trim($raw)) ?? '';
        if ($cleaned === '') {
            return null;
        }

        if (str_starts_with($cleaned, '+880')) {
            $cleaned = '0' . substr($cleaned, 4);
        } elseif (str_starts_with($cleaned, '00880')) {
            $cleaned = '0' . substr($cleaned, 5);
        } elseif (str_starts_with($cleaned, '880') && strlen($cleaned) === 13) {
            $cleaned = '0' . substr($cleaned, 3);
        }

        if (!preg_match('/^01[3-9]\d{8}$/', $cleaned)) {
            return null;
        }

        return $cleaned;
    }
}

if (!function_exists('maskEmail')) {
    /**
     * Mask the local part of an email address for safe UI display (e.g. ma***@cou.ac.bd).
     */
    function maskEmail(string $email): string
    {
        $trimmed = trim($email);
        $parts = explode('@', $trimmed, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return $trimmed;
        }

        $local = $parts[0];
        $domain = $parts[1];
        $len = mb_strlen($local);

        if ($len <= 1) {
            $maskedLocal = '*';
        } elseif ($len === 2) {
            $maskedLocal = mb_substr($local, 0, 1) . '*';
        } else {
            $maskedLocal = mb_substr($local, 0, 2) . str_repeat('*', min(5, $len - 2));
        }

        return $maskedLocal . '@' . $domain;
    }
}

if (!function_exists('isDev')) {
    /**
     * Return true ONLY when APP_ENV is 'local' or 'development' (never 'production').
     */
    function isDev(): bool
    {
        $envVal = env('APP_ENV', defined('APP_ENV') ? (string) APP_ENV : 'local');
        $clean = strtolower(trim((string) $envVal));
        return in_array($clean, ['local', 'development'], true);
    }
}

if (!function_exists('isProduction')) {
    /**
     * Return true when APP_ENV is 'production'.
     */
    function isProduction(): bool
    {
        $envVal = env('APP_ENV', defined('APP_ENV') ? (string) APP_ENV : 'local');
        return strtolower(trim((string) $envVal)) === 'production';
    }
}

if (!function_exists('showPaymentTestNotice')) {
    /**
     * Return true when the minimal checkout test-mode notice is enabled.
     */
    function showPaymentTestNotice(): bool
    {
        return defined('PAYMENT_TEST_NOTICE') ? PAYMENT_TEST_NOTICE === true : true;
    }
}
