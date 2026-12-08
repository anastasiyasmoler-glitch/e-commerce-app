<?php

declare(strict_types=1);

namespace App\Exceptions\Order;

use RuntimeException;

final class InvalidOrderTransitionException extends RuntimeException
{
    public static function between(string $fromStatus, string $toStatus): self
    {
        return new self("Order cannot move from {$fromStatus} to {$toStatus}.");
    }
}
