<?php

namespace App\Support;

use App\Enums\OrderStatus;

/**
 * Documented order lifecycle (SAGA-22). Repository transitions must satisfy these edges.
 */
final class OrderTransitionPolicy
{
    /** @var array<string, list<string>> */
    private const ALLOWED = [
        OrderStatus::Created->value => [
            OrderStatus::StockReserved->value,
            OrderStatus::Cancelled->value,
        ],
        OrderStatus::StockReserved->value => [
            OrderStatus::PaymentPending->value,
            OrderStatus::Cancelled->value,
        ],
        OrderStatus::PaymentPending->value => [
            OrderStatus::Paid->value,
            OrderStatus::Cancelled->value,
        ],
        OrderStatus::Paid->value => [
            OrderStatus::Confirmed->value,
            OrderStatus::Cancelled->value,
        ],
        OrderStatus::Confirmed->value => [
            OrderStatus::Shipped->value,
            OrderStatus::Cancelled->value,
        ],
        OrderStatus::Shipped->value => [
            OrderStatus::Completed->value,
        ],
        OrderStatus::PaymentFailed->value => [
            OrderStatus::PaymentPending->value,
            OrderStatus::Paid->value,
            OrderStatus::Cancelled->value,
        ],
        OrderStatus::Cancelled->value => [],
        OrderStatus::Completed->value => [],
    ];

    public static function canTransition(string $fromStatus, string $toStatus): bool
    {
        if ($fromStatus === $toStatus) {
            return true;
        }

        $targets = self::ALLOWED[$fromStatus] ?? [];

        return in_array($toStatus, $targets, true);
    }

    /**
     * @param  list<string>  $fromStatuses
     */
    public static function canTransitionFromAny(array $fromStatuses, string $toStatus): bool
    {
        foreach ($fromStatuses as $from) {
            if (self::canTransition($from, $toStatus)) {
                return true;
            }
        }

        return false;
    }
}
