<?php
/**
 * Typed exception for Google OAuth 2.0 / OIDC authorization and callback failures.
 */

namespace App\Exceptions;

use RuntimeException;

class GoogleOAuthException extends RuntimeException
{
    private string $errorCode;

    public function __construct(string $errorCode, string $message = '', int $httpStatus = 400)
    {
        parent::__construct($message !== '' ? $message : $errorCode, $httpStatus);
        $this->errorCode = $errorCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
