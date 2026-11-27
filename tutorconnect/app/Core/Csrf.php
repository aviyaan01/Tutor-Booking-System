<?php
/**
 * CSRF token generation and verification.
 */

namespace App\Core;

class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    /**
     * Get or generate the current session's CSRF token.
     */
    public static function token(): string
    {
        Session::start();
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Render a hidden CSRF input field for HTML forms.
     */
    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    /**
     * Verify a submitted token in constant time.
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
     * Extract CSRF token from POST form fields, custom header, or JSON payload.
     */
    public static function extractFromRequest(array $jsonBody = []): ?string
    {
        if (!empty($_POST['_csrf']) && is_string($_POST['_csrf'])) {
            return $_POST['_csrf'];
        }
        if (!empty($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            return $_SERVER['HTTP_X_CSRF_TOKEN'];
        }
        if (!empty($jsonBody['_csrf']) && is_string($jsonBody['_csrf'])) {
            return $jsonBody['_csrf'];
        }
        return null;
    }
}
