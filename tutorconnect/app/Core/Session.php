<?php
/**
 * Session and flash message helper.
 */

namespace App\Core;

class Session
{
    /**
     * Start session safely if not already active.
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // Only configure cookie params when running over HTTP (not CLI tests).
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        if (PHP_SAPI !== 'cli') {
            session_start();
            $timeout = defined('SESSION_TIMEOUT') ? (int) SESSION_TIMEOUT : 1800;
            if (isset($_SESSION['_last_activity']) && (time() - (int) $_SESSION['_last_activity']) > $timeout) {
                $_SESSION = [];
                session_regenerate_id(true);
            }
            $_SESSION['_last_activity'] = time();
        } elseif (!isset($_SESSION)) {
            $_SESSION = [];
        }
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
     * Store authenticated user details and regenerate session ID against fixation.
     */
    public static function setUser(array $user): void
    {
        self::start();
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];
    }

    public static function user(): ?array
    {
        return self::get('user');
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
            session_destroy();
        }
    }

    /**
     * Set a one-time flash message (when $message !== null) or consume it.
     */
    public static function flash(string $key, ?string $message = null): ?string
    {
        self::start();
        if ($message !== null) {
            $_SESSION['_flash'][$key] = $message;
            return null;
        }

        if (!isset($_SESSION['_flash'][$key])) {
            return null;
        }

        $value = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $value;
    }
}
