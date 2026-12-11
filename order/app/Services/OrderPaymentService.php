<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\KafkaPublisherInterface;
use App\Contracts\PaymentGatewayInterface;
use App\Dto\PaymentWebhookNotification;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentWebhookOutcome;
use App\Exceptions\Order\OrderNotAwaitingPaymentException;
use App\Exceptions\Order\PaymentRecordNotFoundException;
use App\Jobs\CreatePaymentIntentJob;
use App\Jobs\RefundPaymentIntentJob;
use App\Models\Order;
use App\Models\Payment;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Support\OrderEventPayload;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Payment saga step after stock.reserved: start PaymentIntent with the provider, finish on webhook.
 */
class OrderPaymentService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderTransitionService $transitions,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly KafkaPublisherInterface $kafka,
    ) {}

    public function beginAfterStockReserved(int $orderId): void
    {
        $order = $this->orders->findById($orderId);

        if ($order === null) {
            return;
        }

        $provider = $this->paymentGateway->providerName();
        $placeholderPaymentId = 'creating:'.$orderId;

        $moved = DB::transaction(function () use ($orderId, $order, $provider, $placeholderPaymentId): bool {
            $moved = $this->transitions->transitionTo(
                $orderId,
                OrderStatus::StockReserved->value,
                OrderStatus::PaymentPending->value,
            );

            if (! $moved) {
                return false;
            }

            Payment::query()->updateOrCreate(
                [
                    'order_id' => $order->id,
                    'provider' => $provider,
                ],
                [
                    'provider_payment_id' => $placeholderPaymentId,
                    'status' => PaymentStatus::Pending->value,
                    'amount_cents' => (int) $order->total_cents,
                    'currency' => (string) $order->currency,
                ],
            );

            return true;
        });

        if (! $moved) {
            return;
        }

        CreatePaymentIntentJob::dispatch($orderId);
    }

    /**
     * Queue worker / retry path: create Stripe PaymentIntent without blocking the Kafka consumer.
     */
    public function createPaymentIntentForOrder(int $orderId): void
    {
        $order = $this->orders->findById($orderId);

        if ($order === null || $order->status !== OrderStatus::PaymentPending->value) {
            return;
        }

        $provider = $this->paymentGateway->providerName();

        $existing = Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', $provider)
            ->first();

        if ($existing !== null && $this->isUsableProviderPaymentId((string) $existing->provider_payment_id)) {
            return;
        }

        try {
            $checkout = $this->paymentGateway->startPayment(
                (int) $order->total_cents,
                (string) $order->currency,
                ['order_id' => (string) $order->id],
                $this->paymentIntentIdempotencyKey($orderId),
            );
        } catch (Throwable $exception) {
            $this->recordPaymentIntentStartFailure($order, $exception->getMessage());

            throw $exception;
        }

        Payment::query()->updateOrCreate(
            [
                'order_id' => $order->id,
                'provider' => $checkout->provider,
            ],
            [
                'provider_payment_id' => $checkout->providerPaymentId,
                'amount_cents' => $checkout->amountCents,
                'currency' => $checkout->currency,
                'status' => PaymentStatus::Pending->value,
                'error_message' => null,
            ],
        );
    }

    public function syncPaymentStatusFromProvider(Order $order): void
    {
        if ($order->status !== OrderStatus::PaymentPending->value) {
            return;
        }

        $provider = $this->paymentGateway->providerName();

        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', $provider)
            ->first();

        if ($payment === null || ! $this->isUsableProviderPaymentId((string) $payment->provider_payment_id)) {
            return;
        }

        $notification = $this->paymentGateway->providerPaymentNotification(
            (string) $payment->provider_payment_id,
        );

        if ($notification !== null) {
            $this->handleWebhookNotification($notification);
        }
    }

    public function paymentDetailsForOrder(Order $order): array
    {
        if ($order->status !== OrderStatus::PaymentPending->value) {
            throw new OrderNotAwaitingPaymentException;
        }

        $this->syncPaymentStatusFromProvider($order);

        $order = $this->orders->findById((int) $order->id) ?? $order;

        if ($order->status !== OrderStatus::PaymentPending->value) {
            throw new OrderNotAwaitingPaymentException;
        }

        $payment = $this->ensurePaymentIntentForOrder($order);

        if ($payment === null) {
            throw new PaymentRecordNotFoundException;
        }

        $clientSecret = $this->paymentGateway->clientSecretForPayment((string) $payment->provider_payment_id);

        return [
            'publishable_key' => (string) config('services.stripe.key'),
            'client_secret' => $clientSecret,
        ];
    }

    public function handleWebhookNotification(PaymentWebhookNotification $notification): void
    {
        match ($notification->outcome) {
            PaymentWebhookOutcome::Succeeded => $this->onPaymentSucceeded($notification),
            PaymentWebhookOutcome::Failed => $this->onPaymentFailed($notification),
        };
    }

    private function onPaymentSucceeded(PaymentWebhookNotification $notification): void
    {
        $payment = $this->findPayment($notification);

        if ($payment === null) {
            return;
        }

        DB::transaction(function () use ($payment, $notification): void {
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null) {
                return;
            }

            if ($lockedPayment->status === PaymentStatus::Succeeded->value) {
                return;
            }

            $orderId = (int) $lockedPayment->order_id;

            $lockedOrder = Order::query()
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();

            if ($lockedOrder === null) {
                return;
            }

            if ($this->webhookAmountMismatch($lockedOrder, $notification)
                || $this->webhookMetadataMismatch($lockedPayment, $notification)) {
                $this->requestRefund((string) $lockedPayment->provider_payment_id, 'amount_mismatch');
                $lockedPayment->status = PaymentStatus::Refunded->value;
                $lockedPayment->error_message = 'amount_or_currency_mismatch';
                $lockedPayment->save();

                return;
            }

            $lockedPayment->status = PaymentStatus::Succeeded->value;
            $lockedPayment->error_message = null;
            $lockedPayment->save();

            if (in_array($lockedOrder->status, [
                OrderStatus::Confirmed->value,
                OrderStatus::Shipped->value,
                OrderStatus::Completed->value,
            ], true)) {
                return;
            }

            if ($lockedOrder->status === OrderStatus::Cancelled->value) {
                $this->requestRefund((string) $lockedPayment->provider_payment_id, 'order_cancelled');
                $lockedPayment->status = PaymentStatus::Refunded->value;
                $lockedPayment->save();

                return;
            }

            $movedToPaid = $this->transitions->transitionToFromAny(
                $orderId,
                [
                    OrderStatus::PaymentPending->value,
                    OrderStatus::PaymentFailed->value,
                ],
                OrderStatus::Paid->value,
            );

            if ($movedToPaid) {
                $paidOrder = $this->orders->findById($orderId);

                if ($paidOrder !== null) {
                    $this->kafka->publish('order.paid', OrderEventPayload::notificationFields($paidOrder, [
                        'total_cents' => (int) $paidOrder->total_cents,
                        'currency' => (string) $paidOrder->currency,
                    ]));
                }
            }

            $movedToConfirmed = $this->transitions->transitionTo(
                $orderId,
                OrderStatus::Paid->value,
                OrderStatus::Confirmed->value,
            );

            if ($movedToConfirmed) {
                $confirmedOrder = $this->orders->findById($orderId);

                if ($confirmedOrder !== null) {
                    $this->kafka->publish('order.confirmed', OrderEventPayload::notificationFields($confirmedOrder));
                    $this->kafka->publish('stock.commit_requested', OrderEventPayload::stockInventoryMessage($confirmedOrder));
                }
            }
        });
    }

    private function onPaymentFailed(PaymentWebhookNotification $notification): void
    {
        $payment = $this->findPayment($notification);

        if ($payment === null) {
            return;
        }

        $order = $this->orders->findById((int) $payment->order_id);

        if ($order === null) {
            return;
        }

        if ($payment->status === PaymentStatus::Succeeded->value) {
            return;
        }

        if ($this->webhookMetadataMismatch($payment, $notification)) {
            return;
        }

        $message = $notification->failureReason ?? 'payment_failed';

        $this->markPaymentFailed($order, $payment, $message);
    }

    /**
     * Record a failed card attempt while the order remains payable. No-ops when the order
     * is already terminal (paid, fulfilled, or cancelled) — X-SAGA-1.
     */
    private function markPaymentFailed(Order $order, Payment $payment, string $message): void
    {
        if ($this->isTerminalOrderStatus((string) $order->status)) {
            return;
        }

        if ($order->status !== OrderStatus::PaymentPending->value) {
            return;
        }

        DB::transaction(function () use ($order, $payment, $message): void {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->first();

            if ($lockedOrder === null || $this->isTerminalOrderStatus((string) $lockedOrder->status)) {
                return;
            }

            if ($lockedOrder->status !== OrderStatus::PaymentPending->value) {
                return;
            }

            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null || $lockedPayment->status === PaymentStatus::Succeeded->value) {
                return;
            }

            $lockedPayment->status = PaymentStatus::Failed->value;
            $lockedPayment->error_message = $message;
            $lockedPayment->save();

            $this->kafka->publish(
                'order.payment_failed',
                OrderEventPayload::notificationFields($lockedOrder, [
                    'reason' => $message,
                ]),
            );
        });
    }

    private function isTerminalOrderStatus(string $status): bool
    {
        return in_array($status, [
            OrderStatus::Paid->value,
            OrderStatus::Confirmed->value,
            OrderStatus::Shipped->value,
            OrderStatus::Completed->value,
            OrderStatus::Cancelled->value,
        ], true);
    }

    private function findPayment(PaymentWebhookNotification $notification): ?Payment
    {
        return Payment::query()
            ->where('provider', $notification->provider)
            ->where('provider_payment_id', $notification->providerPaymentId)
            ->first();
    }

    /**
     * Stripe/API failure while creating PaymentIntent: keep order payment_pending, do not release stock.
     */
    private function recordPaymentIntentStartFailure(Order $order, string $message): void
    {
        Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', $this->paymentGateway->providerName())
            ->update([
                'status' => PaymentStatus::Failed->value,
                'error_message' => $message,
            ]);
    }

    private function ensurePaymentIntentForOrder(Order $order): ?Payment
    {
        $provider = $this->paymentGateway->providerName();

        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', $provider)
            ->first();

        if ($payment !== null && $this->isUsableProviderPaymentId((string) $payment->provider_payment_id)) {
            return $payment;
        }

        $this->createPaymentIntentForOrder((int) $order->id);

        return Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', $provider)
            ->first();
    }

    private function requestRefund(string $providerPaymentId, string $reason): void
    {
        RefundPaymentIntentJob::dispatch(
            $providerPaymentId,
            'refund-'.$providerPaymentId.'-'.$reason,
        )->afterCommit();
    }

    private function isUsableProviderPaymentId(string $providerPaymentId): bool
    {
        if ($providerPaymentId === '' || str_starts_with($providerPaymentId, 'creating:')) {
            return false;
        }

        return $providerPaymentId !== '0';
    }

    private function paymentIntentIdempotencyKey(int $orderId): string
    {
        return 'order-'.$orderId.'-payment-intent';
    }

    private function webhookAmountMismatch(Order $order, PaymentWebhookNotification $notification): bool
    {
        if ($notification->amountCents !== null
            && (int) $notification->amountCents !== (int) $order->total_cents) {
            return true;
        }

        if ($notification->currency !== null
            && strtoupper($notification->currency) !== strtoupper((string) $order->currency)) {
            return true;
        }

        return false;
    }

    private function webhookMetadataMismatch(Payment $payment, PaymentWebhookNotification $notification): bool
    {
        if ($notification->metadataOrderId === null) {
            return false;
        }

        return $notification->metadataOrderId !== (int) $payment->order_id;
    }
}
