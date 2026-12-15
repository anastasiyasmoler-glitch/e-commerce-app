<?php

declare(strict_types=1);

namespace App\Exceptions\Stock;

use RuntimeException;

final class InsufficientStockException extends RuntimeException
{
    public function __construct(private readonly string $reason = 'insufficient_stock')
    {
        parent::__construct($reason);
    }

    public function failureReason(): string
    {
        return $this->reason;
    }
}
