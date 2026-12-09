<?php
/**
 * Custom exception thrown when one or more dates in a monthly subscription conflict.
 */

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class SubscriptionConflictException extends RuntimeException
{
    /** @var array<int, array<string, mixed>> */
    private array $conflicts;

    /**
     * @param array<int, array<string, mixed>> $conflicts
     */
    public function __construct(string $message, array $conflicts = [], int $code = 409, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->conflicts = $conflicts;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getConflicts(): array
    {
        return $this->conflicts;
    }
}
