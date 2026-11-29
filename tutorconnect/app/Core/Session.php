<?php
/**
 * Secure session, idle timeout, and flash message helper.
 */

namespace App\Core;

class Session
{
    /**
     * Start session securely with HttpOnly, SameSite=Lax, and strict mode,
     * and enforce idle timeout using SESSION_TIMEOUT.
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::enforceIdleTimeout();
            return;
        }

        if (PHP_SAPI !== 'cli') {
            if (!headers_sent()) {
                ini_set('session.use_strict_mode', '1');
                ini_set('session.use_only_cookies', '1');

                $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path' => '/',
                    'secure' => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }

            session_start();
            self::enforceIdleTimeout();
        } elseif (!isset($_SESSION)) {
            $_SESSION = [];
            self::enforceIdleTimeout();
        }
    }

    /**
     * Regenerate the PHP session ID to prevent session fixation.
     */
    public static function regenerate(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * Check idle duration against SESSION_TIMEOUT and reset expired sessions.
     */
    public static function enforceIdleTimeout(?int $now = null): bool
    {
        $currentTime = $now ?? time();
        $timeout = defined('SESSION_TIMEOUT') ? (int) SESSION_TIMEOUT : 1800;
        $expired = false;

        if (isset($_SESSION['_last_activity']) && ($currentTime - (int) $_SESSION['_last_activity']) > $timeout) {
            $wasLoggedIn = isset($_SESSION['user']);
            $_SESSION = [];
            self::regenerate();
            $expired = true;
            if ($wasLoggedIn) {
                $_SESSION['_flash']['warning'] = 'Your session expired due to inactivity. Please log in again.';
            }
        }

        $_SESSION['_last_activity'] = $currentTime;
        return $expired;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function remove(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    /**
     * Store authenticated user details and regenerate session ID.
     */
    public static function setUser(array $user): void
    {
        self::start();
        self::regenerate();

        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
            'avatar' => $user['avatar'] ?? null,
            'dark_mode' => !empty($user['dark_mode']) ? 1 : 0,
        ];
    }

    public static function user(): ?array
    {
        return self::get('user');
    }

    /**
     * Verify that the currently logged-in session user is still active in the database.
     * Immediately logs out suspended or deleted users on their next request.
     */
    public static function enforceActiveUser(?\PDO $db = null): bool
    {
        $sessionUser = self::user();
        if (!$sessionUser || empty($sessionUser['id'])) {
            return true;
        }

        $dbUser = (new \App\Models\User($db))->findById((int) $sessionUser['id']);
        if (!$dbUser || ($dbUser['status'] ?? '') !== 'active') {
            self::logout();
            self::start();
            $message = $dbUser
                ? 'Your account has been suspended. Please contact an administrator.'
                : 'Your session is no longer valid. Please log in again.';
            self::flash('error', $message);
            return false;
        }

        return true;
    }

    public static function userId(): ?int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : null;
    }

    public static function userRole(): ?string
    {
        $user = self::user();
        return $user ? (string) $user['role'] : null;
    }

    public static function isLoggedIn(): bool
    {
        return self::user() !== null;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    $params['secure'],
                    $params['httponly']
                );
            }
            session_destroy();
        }
    }

    /**
     * Store a one-time flash message.
     */
    public static function setFlash(string $key, string $message): void
    {
        self::start();
        $_SESSION['_flash'][$key] = $message;
    }

    /**
     * Retrieve and remove a one-time flash message.
     */
    public static function getFlash(string $key): ?string
    {
        self::start();
        if (!isset($_SESSION['_flash'][$key])) {
            return null;
        }

        $value = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $value;
    }

    /**
     * Combined flash setter/getter for convenience.
     */
    public static function flash(string $key, ?string $message = null): ?string
    {
        if ($message !== null) {
            self::setFlash($key, $message);
            return null;
        }
        return self::getFlash($key);
    }
}
