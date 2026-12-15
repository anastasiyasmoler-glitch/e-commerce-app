<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Infrastructure\Payments\StripePaymentGateway;
use App\Jobs\RefundPaymentIntentJob;
use App\Models\Order;
use App\Models\OutboxMessage;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_stripe_webhook_does_not_require_gateway_identity_headers(): void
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
            'provider_payment_id' => 'pi_fake_'.$order->id,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 500,
            'currency' => 'USD',
        ]);

        $this->postJson('/webhooks/stripe', [
            'outcome' => 'succeeded',
            'provider_payment_id' => 'pi_fake_'.$order->id,
        ])->assertNoContent();

        $this->assertSame(OrderStatus::Confirmed->value, $order->fresh()->status);
    }

    public function test_stripe_webhook_payment_failed_keeps_order_retryable(): void
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 800,
            'currency' => 'USD',
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_fake_'.$order->id,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 800,
            'currency' => 'USD',
        ]);

        $this->postJson('/webhooks/stripe', [
            'outcome' => 'failed',
            'provider_payment_id' => 'pi_fake_'.$order->id,
            'failure_reason' => 'card_declined',
        ])->assertNoContent();

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Failed->value, Payment::query()->first()->status);
    }

    public function test_stripe_webhook_ignores_invalid_payload_with_no_content(): void
    {
        $this->postJson('/webhooks/stripe', ['unexpected' => true])
            ->assertNoContent();
    }

    public function test_stripe_webhook_rejects_bad_signature_when_stripe_gateway_is_bound(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_integration_test_secret']);
        $this->app->instance(PaymentGatewayInterface::class, new StripePaymentGateway);

        $this->postJson('/webhooks/stripe', [], [
            'Stripe-Signature' => 't=0,v1=not-a-valid-signature',
        ])->assertBadRequest();
    }

    public function test_duplicate_succeeded_webhook_does_not_duplicate_outbox_events(): void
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
            'provider_payment_id' => 'pi_dup_'.$order->id,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 500,
            'currency' => 'USD',
        ]);

        $payload = [
            'outcome' => 'succeeded',
            'provider_payment_id' => 'pi_dup_'.$order->id,
        ];

        $this->postJson('/webhooks/stripe', $payload)->assertNoContent();
        $this->assertSame(3, OutboxMessage::query()->count());

        $this->postJson('/webhooks/stripe', $payload)->assertNoContent();
        $this->assertSame(3, OutboxMessage::query()->count());
        $this->assertSame(OrderStatus::Confirmed->value, $order->fresh()->status);
    }

    public function test_succeeded_webhook_on_cancelled_order_queues_refund_via_http(): void
    {
        Bus::fake();

        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::Cancelled->value,
            'total_cents' => 900,
            'currency' => 'USD',
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_late_pay_'.$order->id,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 900,
            'currency' => 'USD',
        ]);

        $this->postJson('/webhooks/stripe', [
            'outcome' => 'succeeded',
            'provider_payment_id' => 'pi_late_pay_'.$order->id,
        ])->assertNoContent();

        $this->assertSame(OrderStatus::Cancelled->value, $order->fresh()->status);
        $this->assertSame(PaymentStatus::Refunded->value, Payment::query()->first()->status);
        $this->assertDatabaseCount('outbox_messages', 0);

        Bus::assertDispatched(
            RefundPaymentIntentJob::class,
            fn (RefundPaymentIntentJob $job): bool => $job->providerPaymentId === 'pi_late_pay_'.$order->id,
        );
    }

    public function test_failed_then_succeeded_webhooks_confirm_order(): void
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 1200,
            'currency' => 'USD',
        ]);

        $paymentId = 'pi_retry_'.$order->id;

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => $paymentId,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => 1200,
            'currency' => 'USD',
        ]);

        $this->postJson('/webhooks/stripe', [
            'outcome' => 'failed',
            'provider_payment_id' => $paymentId,
            'failure_reason' => 'card_declined',
        ])->assertNoContent();

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);

        $this->postJson('/webhooks/stripe', [
            'outcome' => 'succeeded',
            'provider_payment_id' => $paymentId,
        ])->assertNoContent();

        $this->assertSame(OrderStatus::Confirmed->value, $order->fresh()->status);
        $topics = OutboxMessage::query()->orderBy('id')->pluck('topic')->all();
        $this->assertContains('order.payment_failed', $topics);
        $this->assertContains('order.paid', $topics);
        $this->assertContains('stock.commit_requested', $topics);
    }
}
