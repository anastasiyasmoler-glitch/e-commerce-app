<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\KafkaPublisherInterface;
use App\Enums\OrderStatus;
use App\Exceptions\Order\InvalidOrderTransitionException;
use App\Exceptions\Order\OrderNotFoundException;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Support\OrderEventPayload;
use Illuminate\Support\Facades\DB;

class OrderFulfillmentService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly KafkaPublisherInterface $kafka,
    ) {}

    public function shipForStaff(int $orderId): Order
    {
        return $this->transitionForStaff(
            $orderId,
            OrderStatus::Confirmed->value,
            OrderStatus::Shipped->value,
            'order.shipped',
        );
    }

    public function completeForStaff(int $orderId): Order
    {
        return $this->transitionForStaff(
            $orderId,
            OrderStatus::Shipped->value,
            OrderStatus::Completed->value,
            'order.completed',
        );
    }

    private function transitionForStaff(
        int $orderId,
        string $fromStatus,
        string $toStatus,
        string $topic,
    ): Order {
        return DB::transaction(function () use ($orderId, $fromStatus, $toStatus, $topic): Order {
            $order = $this->orders->findById($orderId);

            if ($order === null) {
                throw new OrderNotFoundException;
            }

            $moved = $this->orders->transitionStatus($orderId, $fromStatus, $toStatus);

            if (! $moved) {
                throw InvalidOrderTransitionException::between($fromStatus, $toStatus);
            }

            $fresh = $order->fresh() ?? $order;

            $this->kafka->publish($topic, OrderEventPayload::notificationFields($fresh, [
                'total_cents' => (int) $fresh->total_cents,
                'currency' => (string) $fresh->currency,
            ]));

            return $fresh;
        });
    }
}
