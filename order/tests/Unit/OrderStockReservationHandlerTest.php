<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OutboxMessage;
use App\Models\Payment;
use App\Services\OrderStockReservationHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderStockReservationHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_reserved_moves_created_order_to_stock_reserved(): void
    {
        $order = $this->seedCreatedOrder();

        $this->app->make(OrderStockReservationHandler::class)->handle('stock.reserved', [
            'order_id' => $order->id,
        ]);

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);

        $payment = Payment::query()->where('order_id', $order->id)->first();
        $this->assertNotNull($payment);
        $this->assertSame('pi_fake_'.$order->id, $payment->provider_payment_id);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_stock_reserved_redelivery_resumes_payment_setup(): void
    {
        $order = $this->seedCreatedOrder();
        $order->update(['status' => OrderStatus::StockReserved->value]);

        $this->app->make(OrderStockReservationHandler::class)->handle('stock.reserved', [
            'order_id' => $order->id,
        ]);

        $this->assertSame(OrderStatus::PaymentPending->value, $order->fresh()->status);
        $this->assertNotNull(Payment::query()->where('order_id', $order->id)->first());
    }

    public function test_stock_reserved_for_cancelled_order_requests_release(): void
    {
        $order = $this->seedCreatedOrder(withItem: true);
        $order->update(['status' => OrderStatus::Cancelled->value]);

        $this->app->make(OrderStockReservationHandler::class)->handle('stock.reserved', [
            'order_id' => $order->id,
        ]);

        $this->assertSame(OrderStatus::Cancelled->value, $order->fresh()->status);
        $this->assertSame('stock.release_requested', OutboxMessage::query()->value('topic'));
    }

    public function test_reservation_failed_skips_cancel_for_infrastructure_failures(): void
    {
        $order = $this->seedCreatedOrder();

        $this->app->make(OrderStockReservationHandler::class)->handle('stock.reservation_failed', [
            'order_id' => $order->id,
            'reason' => 'infrastructure_error',
            'failure_kind' => 'infrastructure',
        ]);

        $this->assertSame(OrderStatus::Created->value, $order->fresh()->status);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_reservation_failed_cancels_order_and_writes_order_cancelled_outbox(): void
    {
        $order = $this->seedCreatedOrder();

        $this->app->make(OrderStockReservationHandler::class)->handle('stock.reservation_failed', [
            'order_id' => $order->id,
            'reason' => 'not_enough_available',
            'failure_kind' => 'inventory',
        ]);

        $this->assertSame(OrderStatus::Cancelled->value, $order->fresh()->status);

        $outbox = OutboxMessage::query()->first();
        $this->assertNotNull($outbox);
        $this->assertSame('order.cancelled', $outbox->topic);
        $this->assertSame($order->id, $outbox->payload['order_id']);
        $this->assertSame('u@example.com', $outbox->payload['email'] ?? null);
    }

    private function seedCreatedOrder(bool $withItem = false): Order
    {
        $order = Order::query()->create([
            'user_id' => 1,
            'user_email' => 'u@example.com',
            'status' => OrderStatus::Created->value,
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
