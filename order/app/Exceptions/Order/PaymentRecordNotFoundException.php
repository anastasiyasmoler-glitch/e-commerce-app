<?php

namespace App\Exceptions\Order;

use RuntimeException;

final class PaymentRecordNotFoundException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Payment not found.');
    }
}
