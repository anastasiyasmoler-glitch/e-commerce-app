<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Redis, database, or JWT storage failed during token validation (SECU-19).
 */
class AuthTokenStoreUnavailableException extends RuntimeException
{
    public function __construct(
        string $message = 'Authentication service temporarily unavailable.',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
