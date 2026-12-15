<?php

declare(strict_types=1);

namespace App\Exceptions\Order;

use RuntimeException;

final class PaymentRecordNotFoundException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Payment not found.');
    }
}
