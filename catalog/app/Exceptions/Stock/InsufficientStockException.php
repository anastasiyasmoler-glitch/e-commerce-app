<?php

namespace App\Exceptions\Stock;

use RuntimeException;

final class InsufficientStockException extends RuntimeException
{
    public function failureReason(): string
    {
        return 'insufficient_stock';
    }
}
