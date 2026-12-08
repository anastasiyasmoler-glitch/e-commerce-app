<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\Contracts\OrderRepositoryInterface;

/**
 * Thin saga-facing wrapper around {@see OrderRepositoryInterface} status moves (SAGA-22).
 */
final class OrderTransitionService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
    ) {}

    public function transitionTo(int $orderId, string $fromStatus, string $toStatus): bool
    {
        return $this->orders->transitionStatus($orderId, $fromStatus, $toStatus);
    }

    /**
     * @param  list<string>  $fromStatuses
     */
    public function transitionToFromAny(int $orderId, array $fromStatuses, string $toStatus): bool
    {
        return $this->orders->transitionStatusFromAny($orderId, $fromStatuses, $toStatus);
    }
}
