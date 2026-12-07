<?php

namespace App\Exceptions\Stock;

use RuntimeException;

final class ReservationConflictException extends RuntimeException
{
    public function failureReason(): string
    {
        return 'reservation_conflict';
    }
}
