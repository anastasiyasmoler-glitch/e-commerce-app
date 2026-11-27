<?php

namespace Tests\Unit;

use App\Models\OutboxMessage;
use App\Models\ProductSnapshot;
use App\Services\CreateOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_outbox_row_is_created_inside_the_same_database_transaction(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 88,
            'store_id' => 2,
            'name' => 'Shelf',
            'sku' => 'SH-1',
            'price_cents' => 300,
        ]);

        $service = $this->app->make(CreateOrderService::class);

        $service->create(
            1,
            'user@example.com',
            'unit-tx-key',
            hash('sha256', json_encode([
                'items' => [['product_id' => 88, 'quantity' => 3]],
                'shipping_address' => null,
            ], JSON_THROW_ON_ERROR)),
            [['product_id' => 88, 'quantity' => 3]],
        );

        $this->assertDatabaseHas('orders', ['status' => 'created', 'total_cents' => 900]);
        $outbox = OutboxMessage::query()->first();
        $this->assertNotNull($outbox);
        $this->assertSame('order.created', $outbox->topic);
        $this->assertSame('user@example.com', $outbox->payload['email'] ?? null);
        $this->assertSame(1, OutboxMessage::query()->count());
    }
}
