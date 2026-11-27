<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Order;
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

        Carbon::setTestNow();
    }
}
