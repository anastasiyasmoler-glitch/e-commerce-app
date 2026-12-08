<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\KafkaPublisherInterface;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Support\OrderEventPayload;
use App\Support\StockReservationFailure;
use Illuminate\Support\Facades\DB;

class OrderStockReservationHandler
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly KafkaPublisherInterface $kafka,
        private readonly OrderPaymentService $payments,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $topic, array $payload): void
    {
        if ($topic === 'stock.reserved') {
            $this->onStockReserved($payload);

            return;
        }

        if ($topic === 'stock.reservation_failed') {
            $this->onStockReservationFailed($payload);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function onStockReserved(array $payload): void
    {
        $orderId = $this->orderIdFromPayload($payload);

        if ($orderId === null) {
            return;
        }

        $order = $this->orders->findById($orderId);

        if ($order === null) {
            return;
        }

        if ($order->status === OrderStatus::Cancelled->value) {
            $this->kafka->publish('stock.release_requested', $this->releasePayload($order));

            return;
        }

        if ($order->status === OrderStatus::PaymentPending->value) {
            $this->payments->createPaymentIntentForOrder($orderId);

            return;
        }

        if ($order->status === OrderStatus::StockReserved->value) {
            $this->payments->beginAfterStockReserved($orderId);

            return;
        }

        $moved = $this->orders->transitionStatus(
            $orderId,
            OrderStatus::Created->value,
            OrderStatus::StockReserved->value,
        );

        if ($moved) {
            $this->payments->beginAfterStockReserved($orderId);

            return;
        }

        $fresh = $this->orders->findById($orderId);

        if ($fresh === null) {
            return;
        }

        if ($fresh->status === OrderStatus::Cancelled->value) {
            $this->kafka->publish('stock.release_requested', $this->releasePayload($fresh));

            return;
        }

        if ($fresh->status === OrderStatus::StockReserved->value) {
            $this->payments->beginAfterStockReserved($orderId);

            return;
        }

        if ($fresh->status === OrderStatus::PaymentPending->value) {
            $this->payments->createPaymentIntentForOrder($orderId);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function onStockReservationFailed(array $payload): void
    {
        $orderId = $this->orderIdFromPayload($payload);

        if ($orderId === null) {
            return;
        }

        $order = $this->orders->findById($orderId);

        if ($order === null) {
            return;
        }

        if (! StockReservationFailure::shouldCancelOrder($payload)) {
            return;
        }

        DB::transaction(function () use ($order, $orderId, $payload): void {
            $moved = $this->orders->transitionStatus(
                $orderId,
                OrderStatus::Created->value,
                OrderStatus::Cancelled->value,
            );

            if (! $moved) {
                return;
            }

            $this->kafka->publish(
                'order.cancelled',
                OrderEventPayload::notificationFields($order, [
                    'reason' => (string) ($payload['reason'] ?? 'stock_reservation_failed'),
                ]),
            );
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function orderIdFromPayload(array $payload): ?int
    {
        $orderId = $payload['order_id'] ?? null;

        if (! is_numeric($orderId)) {
            return null;
        }

        $id = (int) $orderId;

        return $id > 0 ? $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function releasePayload(Order $order): array
    {
        $order->loadMissing('items');

        return [
            'order_id' => $order->id,
            'items' => $order->items->map(fn ($item): array => [
                'product_id' => $item->product_id,
                'store_id' => $item->store_id,
                'quantity' => $item->quantity,
            ])->values()->all(),
        ];
    }
}
