<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\OrderStatus;
use App\Repositories\EloquentOrderRepository;
use App\Services\CancelOrderService;

/**
 * Canonical order status transition table (ORDE-15 / SAGA-22).
 *
 * Enforced in {@see EloquentOrderRepository}. Staff-only edges:
 * confirmed → shipped → completed. Staff cancel from paid/confirmed is handled in
 * {@see CancelOrderService} (not customer-initiated edges).
 *
 * Note: failed Stripe webhooks do not move the order to `payment_failed`; the order stays
 * `payment_pending` for retry while `order.payment_failed` is published (see payment saga).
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

    /**
     * @return array<string, list<string>>
     */
    public static function transitionTable(): array
    {
        return self::ALLOWED;
    }

    /**
     * @return list<string>
     */
    public static function allowedTargets(string $fromStatus): array
    {
        return self::ALLOWED[$fromStatus] ?? [];
    }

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
