<?php

declare(strict_types=1);

namespace App\Exceptions\Order;

use RuntimeException;

final class OrderNotAwaitingPaymentException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Order is not awaiting payment.');
    }
}
