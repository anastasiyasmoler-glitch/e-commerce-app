<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\RefundPaymentIntentJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OutboxMessage;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class CancelOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_cancel_own_created_order(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::Created, withItem: true);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(7, 'c@example.com', 'customer'))
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Cancelled->value);

        $topics = OutboxMessage::query()->pluck('topic')->all();
        $this->assertContains('order.cancelled', $topics);
        $this->assertContains('stock.release_requested', $topics);
    }

    public function test_cancel_after_stock_reserved_requests_stock_release(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::StockReserved, withItem: true);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(7, 'c@example.com', 'customer'))
            ->assertOk();

        $topics = OutboxMessage::query()->orderBy('id')->pluck('topic')->all();
        $this->assertSame(['order.cancelled', 'stock.release_requested'], $topics);
    }

    public function test_customer_can_cancel_payment_pending_order(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::PaymentPending, withItem: true);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(7, 'c@example.com', 'customer'))
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Cancelled->value);

        $topics = OutboxMessage::query()->orderBy('id')->pluck('topic')->all();
        $this->assertContains('stock.release_requested', $topics);
    }

    public function test_analyst_without_customer_role_cannot_cancel(): void
    {
        $order = $this->seedOrderForUser(1, OrderStatus::Created);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(5, 'analyst@example.com', 'analyst'))
            ->assertForbidden();
    }

    public function test_admin_can_cancel_another_users_order(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::Created, withItem: true);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(1, 'admin@example.com', 'admin'))
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Cancelled->value);
    }

    public function test_cannot_cancel_another_users_order(): void
    {
        $order = $this->seedOrderForUser(1, OrderStatus::Created);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(2, 'other@example.com', 'customer'))
            ->assertNotFound();
    }

    public function test_customer_cannot_cancel_after_paid(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::Paid);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(7, 'c@example.com', 'customer'))
            ->assertUnprocessable();
    }

    public function test_admin_cancel_paid_order_refunds_and_notifies(): void
    {
        Bus::fake();

        $order = $this->seedOrderForUser(7, OrderStatus::Paid, withItem: true);

        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'stripe',
            'provider_payment_id' => 'pi_admin_cancel',
            'status' => PaymentStatus::Succeeded->value,
            'amount_cents' => 500,
            'currency' => 'USD',
        ]);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(1, 'admin@example.com', 'admin'))
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Cancelled->value);

        $topics = OutboxMessage::query()->orderBy('id')->pluck('topic')->all();
        $this->assertSame(['order.cancelled', 'stock.release_requested'], $topics);

        Bus::assertDispatched(
            RefundPaymentIntentJob::class,
            fn (RefundPaymentIntentJob $job): bool => $job->providerPaymentId === 'pi_admin_cancel',
        );
    }

    public function test_cannot_cancel_after_confirmed(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::Confirmed);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(7, 'c@example.com', 'customer'))
            ->assertUnprocessable();
    }

    public function test_cancel_outbox_includes_customer_email(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::Created);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(7, 'c@example.com', 'customer'))
            ->assertOk();

        $payload = OutboxMessage::query()->value('payload');
        $this->assertSame('u@example.com', $payload['email'] ?? null);
    }

    public function test_cannot_cancel_after_shipped(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::Shipped);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(7, 'c@example.com', 'customer'))
            ->assertUnprocessable();
    }

    public function test_cannot_cancel_already_cancelled_order(): void
    {
        $order = $this->seedOrderForUser(7, OrderStatus::Cancelled);

        $this->postJson('/orders/'.$order->id.'/cancel', [], $this->gatewayHeaders(7, 'c@example.com', 'customer'))
            ->assertUnprocessable();
    }

    private function seedOrderForUser(int $userId, OrderStatus $status, bool $withItem = false): Order
    {
        $order = Order::query()->create([
            'user_id' => $userId,
            'user_email' => 'u@example.com',
            'status' => $status->value,
            'total_cents' => 500,
            'currency' => 'USD',
        ]);

        if ($withItem) {
            OrderItem::query()->create([
                'order_id' => $order->id,
                'product_id' => 10,
                'store_id' => 1,
                'product_name' => 'Widget',
                'sku' => 'W-1',
                'price_cents' => 500,
                'quantity' => 1,
            ]);
        }

        return $order;
    }
}
