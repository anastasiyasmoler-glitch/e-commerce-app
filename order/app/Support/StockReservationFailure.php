<?php

declare(strict_types=1);

namespace App\Support;

final class StockReservationFailure
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public static function shouldCancelOrder(array $payload): bool
    {
        $failureKind = (string) ($payload['failure_kind'] ?? '');

        if ($failureKind === 'infrastructure') {
            return false;
        }

        if ($failureKind !== '') {
            return true;
        }

        $reason = (string) ($payload['reason'] ?? '');

        return $reason !== 'infrastructure_error';
    }
}
