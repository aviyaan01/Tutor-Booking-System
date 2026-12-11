<?php
/**
 * Thrown when a booking status transition violates the allowed state machine.
 */

namespace App\Exceptions;

use RuntimeException;

class InvalidTransitionException extends RuntimeException
{
}
