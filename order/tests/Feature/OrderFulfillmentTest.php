<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OutboxMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_ship_confirmed_order(): void
    {
        $order = $this->seedOrder(OrderStatus::Confirmed);

        $this->postJson("/orders/{$order->id}/ship", [], $this->gatewayHeaders(1, 'admin@example.com', 'admin'))
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Shipped->value);

        $outbox = OutboxMessage::query()->latest('id')->first();
        $this->assertNotNull($outbox);
        $this->assertSame('order.shipped', $outbox->topic);
        $this->assertSame('buyer@example.com', $outbox->payload['email'] ?? null);
    }

    public function test_staff_can_complete_shipped_order(): void
    {
        $order = $this->seedOrder(OrderStatus::Shipped);

        $this->postJson("/orders/{$order->id}/complete", [], $this->gatewayHeaders(1, 'admin@example.com', 'admin'))
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Completed->value);

        $this->assertSame('order.completed', OutboxMessage::query()->latest('id')->value('topic'));
    }

    public function test_analyst_cannot_ship_orders(): void
    {
        $order = $this->seedOrder(OrderStatus::Confirmed);

        $this->postJson("/orders/{$order->id}/ship", [], $this->gatewayHeaders(2, 'analyst@example.com', 'analyst'))
            ->assertForbidden();
    }

    public function test_analyst_cannot_complete_orders(): void
    {
        $order = $this->seedOrder(OrderStatus::Shipped);

        $this->postJson("/orders/{$order->id}/complete", [], $this->gatewayHeaders(2, 'analyst@example.com', 'analyst'))
            ->assertForbidden();
    }

    public function test_customer_cannot_ship_orders(): void
    {
        $order = $this->seedOrder(OrderStatus::Confirmed);

        $this->postJson("/orders/{$order->id}/ship", [], $this->gatewayHeaders(
            (int) $order->user_id,
            (string) $order->user_email,
            'customer',
        ))->assertForbidden();
    }

    private function seedOrder(OrderStatus $status): Order
    {
        return Order::query()->create([
            'user_id' => 10,
            'user_email' => 'buyer@example.com',
            'status' => $status->value,
            'total_cents' => 5000,
            'currency' => 'USD',
        ]);
    }
}
