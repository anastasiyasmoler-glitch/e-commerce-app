<?php

namespace Tests\Unit;

use App\Contracts\PaymentGatewayInterface;
use App\Dto\PaymentWebhookNotification;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentWebhookOutcome;
use App\Infrastructure\Payments\FakePaymentGateway;
use App\Models\Order;
use App\Models\OutboxMessage;
use App\Models\Payment;
use App\Services\OrderPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderPaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_succeeded_marks_order_confirmed_and_enqueues_outbox_events(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_1');

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_1',
                outcome: PaymentWebhookOutcome::Succeeded,
            ),
        );

        $this->assertSame(OrderStatus::Confirmed->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Succeeded->value, Payment::query()->first()->status);

        $topics = OutboxMessage::query()->orderBy('id')->pluck('topic')->all();
        $this->assertSame(['order.paid', 'order.confirmed', 'stock.commit_requested'], $topics);

        $messages = OutboxMessage::query()->orderBy('id')->get();
        foreach ($messages as $message) {
            if (! in_array($message->topic, ['order.paid', 'order.confirmed'], true)) {
                continue;
            }
            $this->assertSame('u@example.com', $message->payload['email'] ?? null);
        }
    }

    public function test_payment_webhook_is_idempotent_when_order_already_confirmed(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_3');
        $order->update(['status' => OrderStatus::Confirmed->value]);
        Payment::query()->where('order_id', $order->id)->update(['status' => PaymentStatus::Succeeded->value]);

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_3',
                outcome: PaymentWebhookOutcome::Succeeded,
            ),
        );

        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_payment_failed_webhook_leaves_order_awaiting_payment_for_retry(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_2');

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_2',
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: 'card_declined',
            ),
        );

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Failed->value, Payment::query()->first()->status);

        $outbox = OutboxMessage::query()->first();
        $this->assertNotNull($outbox);
        $this->assertSame('order.payment_failed', $outbox->topic);
        $this->assertSame('card_declined', $outbox->payload['reason'] ?? null);
        $this->assertSame('u@example.com', $outbox->payload['email'] ?? null);
    }

    public function test_payment_succeeded_on_cancelled_order_triggers_refund(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_cancel_1');
        $order->update(['status' => OrderStatus::Cancelled->value]);

        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGatewayInterface::class, $gateway);

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_cancel_1',
                outcome: PaymentWebhookOutcome::Succeeded,
            ),
        );

        $this->assertSame(OrderStatus::Cancelled->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded->value, Payment::query()->first()->status);
        $this->assertSame(1, $gateway->refundCallCount);
    }

    public function test_payment_intent_start_failure_leaves_order_awaiting_payment(): void
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::StockReserved->value,
            'total_cents' => 1200,
            'currency' => 'USD',
        ]);

        $gateway = new FakePaymentGateway;
        $gateway->throwOnStart = true;
        $this->app->instance(PaymentGatewayInterface::class, $gateway);

        $order->update(['status' => OrderStatus::PaymentPending->value]);
        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => 'creating:1',
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 1200,
            'currency' => 'USD',
        ]);

        $service = $this->app->make(OrderPaymentService::class);

        try {
            $service->createPaymentIntentForOrder((int) $order->id);
            $this->fail('Expected payment provider exception.');
        } catch (\RuntimeException) {
            // Job retry path must surface the error.
        }

        $this->assertSame(PaymentStatus::Failed->value, Payment::query()->first()->status);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_payment_details_creates_intent_when_payment_row_missing(): void
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 700,
            'currency' => 'USD',
        ]);

        $service = $this->app->make(OrderPaymentService::class);
        $details = $service->paymentDetailsForOrder($order);

        $this->assertNotEmpty($details['client_secret']);
        $this->assertStringStartsWith('pi_fake_', Payment::query()->first()->provider_payment_id);
    }

    public function test_payment_details_retries_creating_payment_intent(): void
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 500,
            'currency' => 'USD',
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => 'creating:1',
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 500,
            'currency' => 'USD',
        ]);

        $service = $this->app->make(OrderPaymentService::class);
        $details = $service->paymentDetailsForOrder($order);

        $this->assertNotEmpty($details['client_secret']);
        $this->assertStringStartsWith('pi_fake_', Payment::query()->first()->provider_payment_id);
    }

    public function test_payment_succeeded_with_currency_mismatch_triggers_refund(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_bad_currency');
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGatewayInterface::class, $gateway);

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_bad_currency',
                outcome: PaymentWebhookOutcome::Succeeded,
                amountCents: 900,
                currency: 'EUR',
            ),
        );

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded->value, Payment::query()->first()->status);
        $this->assertSame(1, $gateway->refundCallCount);
    }

    public function test_payment_succeeded_with_amount_mismatch_triggers_refund(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_mismatch');
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGatewayInterface::class, $gateway);

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_mismatch',
                outcome: PaymentWebhookOutcome::Succeeded,
                amountCents: 1,
                currency: 'USD',
            ),
        );

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded->value, Payment::query()->first()->status);
        $this->assertSame(1, $gateway->refundCallCount);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_payment_failed_webhook_noops_when_order_cancelled(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_cancel_failed');
        $order->update(['status' => OrderStatus::Cancelled->value]);

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_cancel_failed',
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: 'card_declined',
            ),
        );

        $this->assertSame(OrderStatus::Cancelled->value, $order->fresh()->status);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_payment_failed_webhook_noops_when_order_already_paid(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_paid_failed');
        $order->update(['status' => OrderStatus::Paid->value]);

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_paid_failed',
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: 'card_declined',
            ),
        );

        $this->assertSame(OrderStatus::Paid->value, $order->fresh()->status);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_late_payment_failed_webhook_is_ignored_after_succeeded(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_late');
        $service = $this->app->make(OrderPaymentService::class);

        $service->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_late',
                outcome: PaymentWebhookOutcome::Succeeded,
            ),
        );

        $service->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_late',
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: 'card_declined',
            ),
        );

        $this->assertSame(OrderStatus::Confirmed->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Succeeded->value, Payment::query()->first()->status);
    }

    public function test_create_payment_intent_uses_stable_stripe_idempotency_key(): void
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 500,
            'currency' => 'USD',
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => 'creating:1',
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 500,
            'currency' => 'USD',
        ]);

        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGatewayInterface::class, $gateway);

        $this->app->make(OrderPaymentService::class)->createPaymentIntentForOrder((int) $order->id);

        $this->assertSame('order-'.$order->id.'-payment-intent', $gateway->lastStartPaymentIdempotencyKey);
    }

    public function test_payment_succeeded_with_metadata_order_mismatch_triggers_refund(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_bad_metadata');
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGatewayInterface::class, $gateway);

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_bad_metadata',
                outcome: PaymentWebhookOutcome::Succeeded,
                metadataOrderId: 99999,
            ),
        );

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded->value, Payment::query()->first()->status);
        $this->assertSame(1, $gateway->refundCallCount);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_payment_failed_webhook_ignored_when_metadata_order_mismatch(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_meta_fail');

        $this->app->make(OrderPaymentService::class)->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_meta_fail',
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: 'card_declined',
                metadataOrderId: 99999,
            ),
        );

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Pending->value, Payment::query()->first()->status);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_payment_succeeds_after_declined_card_webhook(): void
    {
        $order = $this->seedPaymentPendingOrder('pi_test_4');
        $service = $this->app->make(OrderPaymentService::class);

        $service->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_4',
                outcome: PaymentWebhookOutcome::Failed,
                failureReason: 'card_declined',
            ),
        );

        $service->handleWebhookNotification(
            new PaymentWebhookNotification(
                provider: 'stripe',
                providerPaymentId: 'pi_test_4',
                outcome: PaymentWebhookOutcome::Succeeded,
            ),
        );

        $this->assertSame(OrderStatus::Confirmed->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Succeeded->value, Payment::query()->first()->status);
    }

    private function seedPaymentPendingOrder(string $providerPaymentId): Order
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 900,
            'currency' => 'USD',
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => $providerPaymentId,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 900,
            'currency' => 'USD',
        ]);

        return $order;
    }
}
