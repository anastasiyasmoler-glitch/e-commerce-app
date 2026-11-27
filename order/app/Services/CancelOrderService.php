<?php

namespace App\Services;

use App\Contracts\KafkaPublisherInterface;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\CancelPaymentIntentJob;
use App\Jobs\RefundPaymentIntentJob;
use App\Models\Order;
use App\Models\Payment;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Support\OrderEventPayload;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Customer-initiated cancel before payment succeeds (saga compensation when stock was reserved).
 */
class CancelOrderService
{
    /** @var list<string> */
    private const CANCELLABLE_STATUSES = [
        OrderStatus::Created->value,
        OrderStatus::StockReserved->value,
        OrderStatus::PaymentPending->value,
    ];

    /** @var list<string> */
    private const STOCK_RELEASE_STATUSES = [
        OrderStatus::Created->value,
        OrderStatus::StockReserved->value,
        OrderStatus::PaymentPending->value,
    ];

    /** @var list<string> */
    private const STAFF_PAID_CANCEL_STATUSES = [
        OrderStatus::Paid->value,
        OrderStatus::Confirmed->value,
    ];

    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly KafkaPublisherInterface $kafka,
    ) {}

    public function cancelForViewer(int $viewerUserId, bool $canViewAll, int $orderId, ?string $reason = null): Order
    {
        $order = $this->orders->findById($orderId);

        if ($order === null) {
            abort(404);
        }

        if (! $canViewAll && $order->user_id !== $viewerUserId) {
            abort(404);
        }

        if (
            $canViewAll
            && in_array($order->status, self::STAFF_PAID_CANCEL_STATUSES, true)
        ) {
            return $this->cancelPaidOrderAsStaff($order, $reason ?? 'staff_cancelled');
        }

        if (! in_array($order->status, self::CANCELLABLE_STATUSES, true)) {
            throw new UnprocessableEntityHttpException('This order cannot be cancelled.');
        }

        $previousStatus = $order->status;
        $cancelReason = $reason ?? 'customer_cancelled';

        DB::transaction(function () use ($order, $previousStatus, $cancelReason): void {
            $moved = $this->orders->transitionStatusFromAny(
                (int) $order->id,
                self::CANCELLABLE_STATUSES,
                OrderStatus::Cancelled->value,
            );

            if (! $moved) {
                throw new UnprocessableEntityHttpException('This order cannot be cancelled.');
            }

            $this->kafka->publish(
                'order.cancelled',
                OrderEventPayload::notificationFields($order, ['reason' => $cancelReason]),
            );

            if (in_array($previousStatus, self::STOCK_RELEASE_STATUSES, true)) {
                $this->kafka->publish('stock.release_requested', $this->releasePayload($order));
            }

            if ($previousStatus === OrderStatus::PaymentPending->value) {
                $this->dispatchPaymentIntentCancel((int) $order->id);
            }
        });

        $fresh = $this->orders->findById((int) $order->id);

        return $fresh ?? $order;
    }

    private function cancelPaidOrderAsStaff(Order $order, string $cancelReason): Order
    {
        $orderId = (int) $order->id;

        DB::transaction(function () use ($order, $orderId, $cancelReason): void {
            $moved = $this->orders->transitionStatusFromAny(
                $orderId,
                self::STAFF_PAID_CANCEL_STATUSES,
                OrderStatus::Cancelled->value,
            );

            if (! $moved) {
                throw new UnprocessableEntityHttpException('This order cannot be cancelled.');
            }

            $this->kafka->publish(
                'order.cancelled',
                OrderEventPayload::notificationFields($order, ['reason' => $cancelReason]),
            );

            $order->loadMissing('items');

            if ($order->items->isNotEmpty()) {
                $this->kafka->publish('stock.release_requested', $this->releasePayload($order));
            }

            $payment = Payment::query()
                ->where('order_id', $orderId)
                ->where('status', PaymentStatus::Succeeded->value)
                ->orderByDesc('id')
                ->first();

            if ($payment === null) {
                return;
            }

            $providerPaymentId = (string) $payment->provider_payment_id;

            if ($providerPaymentId === '' || str_starts_with($providerPaymentId, 'creating:')) {
                return;
            }

            RefundPaymentIntentJob::dispatch(
                $providerPaymentId,
                'staff-cancel-order-'.$orderId,
            )->afterCommit();
        });

        $fresh = $this->orders->findById($orderId);

        return $fresh ?? $order;
    }

    private function dispatchPaymentIntentCancel(int $orderId): void
    {
        $payment = Payment::query()
            ->where('order_id', $orderId)
            ->where('status', PaymentStatus::Pending->value)
            ->orderByDesc('id')
            ->first();

        if ($payment === null) {
            return;
        }

        $providerPaymentId = (string) $payment->provider_payment_id;

        if ($providerPaymentId === '' || str_starts_with($providerPaymentId, 'creating:')) {
            return;
        }

        CancelPaymentIntentJob::dispatch($providerPaymentId)->afterCommit();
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
