<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OutboxMessage;
use App\Services\ExpireStaleOrdersService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExpireStaleOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_expires_old_payment_pending_orders(): void
    {
        Carbon::setTestNow('2026-01-15 12:00:00');

        $order = Order::query()->create([
            'user_id' => 3,
            'user_email' => 'buyer@example.com',
            'status' => OrderStatus::PaymentPending->value,
            'total_cents' => 400,
            'currency' => 'USD',
        ]);

        Order::query()->whereKey($order->id)->update(['updated_at' => '2026-01-15 10:00:00']);

        $this->app->make(ExpireStaleOrdersService::class)->run();

        $this->assertSame(OrderStatus::Cancelled->value, $order->fresh()->status);

        $topics = OutboxMessage::query()->orderBy('id')->pluck('topic')->all();
        $this->assertContains('order.cancelled', $topics);
        $this->assertContains('stock.release_requested', $topics);

        $cancelled = OutboxMessage::query()->where('topic', 'order.cancelled')->first();
        $this->assertNotNull($cancelled);
        $this->assertSame('buyer@example.com', $cancelled->payload['email'] ?? null);
        $this->assertSame('saga_timeout', $cancelled->payload['reason'] ?? null);

        Carbon::setTestNow();
    }
}
