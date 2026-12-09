<?php
/**
 * Custom exception for structured, actionable subscription errors carrying
 * a machine error_code, friendly message, HTTP status, and optional action metadata.
 */

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class SubscriptionActionException extends RuntimeException
{
    private string $errorCode;
    /** @var array<string, mixed> */
    private array $meta;

    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(
        string $errorCode,
        string $message,
        int $httpStatus = 422,
        array $meta = [],
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $httpStatus, $previous);
        $this->errorCode = $errorCode;
        $this->meta = $meta;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function getMeta(): array
    {
        return $this->meta;
    }
}
