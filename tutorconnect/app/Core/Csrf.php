<?php
/**
 * CSRF token generation, HTML helpers, and constant-time verification.
 */

namespace App\Core;

class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    /**
     * Get the current session CSRF token, generating one if absent.
     */
    public static function generate(): string
    {
        Session::start();
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Alias for generate().
     */
    public static function token(): string
    {
        return self::generate();
    }

    /**
     * Render hidden form input for traditional HTML POST forms.
     */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    /**
     * Render meta tag for Fetch API JavaScript requests.
     */
    public static function meta(): string
    {
        return '<meta name="csrf-token" content="' . e(self::token()) . '">';
    }

    /**
     * Verify submitted token against session token using constant-time comparison.
     */
    public static function verify(?string $submittedToken): bool
    {
        if (!is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        $expected = self::token();
        return hash_equals($expected, $submittedToken);
    }

    /**
     * Extract CSRF token from form field (_csrf), header (X-CSRF-Token), or JSON payload.
     */
    public static function extractFromRequest(?array $jsonBody = null): ?string
    {
        if (!empty($_POST['_csrf']) && is_string($_POST['_csrf'])) {
            return $_POST['_csrf'];
        }

        if (!empty($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            return $_SERVER['HTTP_X_CSRF_TOKEN'];
        }

        if ($jsonBody === null) {
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
            if (str_contains($contentType, 'application/json')) {
                $raw = file_get_contents('php://input');
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                $jsonBody = is_array($decoded) ? $decoded : [];
            } else {
                $jsonBody = [];
            }
        }

        if (!empty($jsonBody['_csrf']) && is_string($jsonBody['_csrf'])) {
            return $jsonBody['_csrf'];
        }

        return null;
    }
}
