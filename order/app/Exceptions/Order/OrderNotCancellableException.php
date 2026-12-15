<?php

declare(strict_types=1);

namespace App\Exceptions\Order;

use RuntimeException;

final class OrderNotCancellableException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('This order cannot be cancelled.');
    }
}
