<?php
/**
 * Thrown when an availability slot cannot be booked (missing, not open, or already claimed).
 */

namespace App\Exceptions;

use RuntimeException;

class SlotUnavailableException extends RuntimeException
{
    public function __construct(
        string $message = 'This time slot is no longer available.',
        int $code = 409,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}
