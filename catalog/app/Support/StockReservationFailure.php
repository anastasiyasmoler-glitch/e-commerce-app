<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\Stock\InsufficientStockException;
use App\Exceptions\Stock\InvalidReservationItemException;
use App\Exceptions\Stock\ReservationConflictException;
use Throwable;

final class StockReservationFailure
{
    /**
     * @return array{reason: string, failure_kind: string}
     */
    public static function fromThrowable(Throwable $exception): array
    {
        if ($exception instanceof InsufficientStockException) {
            return [
                'reason' => $exception->failureReason(),
                'failure_kind' => 'inventory',
            ];
        }

        if ($exception instanceof InvalidReservationItemException) {
            return [
                'reason' => $exception->failureReason(),
                'failure_kind' => 'validation',
            ];
        }

        if ($exception instanceof ReservationConflictException) {
            return [
                'reason' => $exception->failureReason(),
                'failure_kind' => 'conflict',
            ];
        }

        return [
            'reason' => 'infrastructure_error',
            'failure_kind' => 'infrastructure',
        ];
    }
}
