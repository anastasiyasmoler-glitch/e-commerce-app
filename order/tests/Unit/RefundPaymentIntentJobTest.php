<?php

namespace Tests\Unit;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Infrastructure\Payments\FakePaymentGateway;
use App\Jobs\RefundPaymentIntentJob;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundPaymentIntentJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_refund_marks_payment_refunded(): void
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::Paid->value,
            'total_cents' => 900,
            'currency' => 'USD',
        ]);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_refund_job',
            'status' => PaymentStatus::Succeeded->value,
            'amount_cents' => 900,
            'currency' => 'USD',
        ]);

        $this->app->instance(
            PaymentGatewayInterface::class,
            new FakePaymentGateway,
        );

        $job = new RefundPaymentIntentJob('pi_refund_job', 'test-refund');
        $job->handle(new FakePaymentGateway);

        $this->assertSame(
            PaymentStatus::Refunded->value,
            Payment::query()->value('status'),
        );
    }
}
