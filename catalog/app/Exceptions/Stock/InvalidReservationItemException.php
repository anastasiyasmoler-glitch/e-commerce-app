<?php

declare(strict_types=1);

namespace App\Exceptions\Stock;

use RuntimeException;

final class InvalidReservationItemException extends RuntimeException
{
    public function failureReason(): string
    {
        return 'invalid_item';
    }
}
