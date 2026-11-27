<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use App\Models\ProductSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_order_persists_order_and_outbox_in_one_flow(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 101,
            'store_id' => 1,
            'name' => 'Test chair',
            'sku' => 'CH-001',
            'price_cents' => 2500,
        ]);

        $response = $this->postJson('/orders', [
            'items' => [
                ['product_id' => 101, 'quantity' => 2],
            ],
        ], array_merge($this->gatewayHeaders(42, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'checkout-attempt-1',
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'created')
            ->assertJsonPath('data.total_cents', 5000)
            ->assertJsonPath('data.items.0.product_name', 'Test chair');

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseCount('order_idempotency_keys', 1);

        $outbox = OutboxMessage::query()->first();
        $this->assertNotNull($outbox);
        $this->assertSame('order.created', $outbox->topic);
        $this->assertSame('1', $outbox->key);
        $this->assertSame(1, $outbox->payload['order_id']);
        $this->assertSame('buyer@example.com', $outbox->payload['email'] ?? null);
        $this->assertSame(101, $outbox->payload['items'][0]['product_id']);
        $this->assertNull($outbox->published_at);
    }

    public function test_create_order_rejects_client_currency_field(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 201,
            'store_id' => 1,
            'name' => 'Coin',
            'sku' => null,
            'price_cents' => 100,
            'is_published' => true,
        ]);

        $this->postJson('/orders', [
            'currency' => 'EUR',
            'items' => [['product_id' => 201, 'quantity' => 1]],
        ], array_merge($this->gatewayHeaders(1, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'client-currency',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['currency']);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_create_order_merges_duplicate_product_lines(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 202,
            'store_id' => 1,
            'name' => 'Pair',
            'sku' => null,
            'price_cents' => 50,
            'is_published' => true,
        ]);

        $this->postJson('/orders', [
            'items' => [
                ['product_id' => 202, 'quantity' => 2],
                ['product_id' => 202, 'quantity' => 3],
            ],
        ], array_merge($this->gatewayHeaders(1, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'merge-lines',
        ]))->assertCreated()
            ->assertJsonPath('data.total_cents', 250)
            ->assertJsonPath('data.items.0.quantity', 5);

        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_create_order_rejects_total_above_configured_max(): void
    {
        config(['order.limits.max_total_cents' => 100]);

        ProductSnapshot::query()->create([
            'product_id' => 203,
            'store_id' => 1,
            'name' => 'Pricy',
            'sku' => null,
            'price_cents' => 60,
            'is_published' => true,
        ]);

        $this->postJson('/orders', [
            'items' => [['product_id' => 203, 'quantity' => 2]],
        ], array_merge($this->gatewayHeaders(1, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'max-total',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_create_order_rejects_oversized_outbox_payload(): void
    {
        config(['order.limits.max_outbox_payload_bytes' => 80]);

        ProductSnapshot::query()->create([
            'product_id' => 204,
            'store_id' => 1,
            'name' => 'Small',
            'sku' => null,
            'price_cents' => 1,
            'is_published' => true,
        ]);

        $this->postJson('/orders', [
            'items' => [['product_id' => 204, 'quantity' => 1]],
        ], array_merge($this->gatewayHeaders(1, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'big-outbox',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_create_order_uses_server_currency_not_client_body(): void
    {
        config(['order.default_currency' => 'USD']);

        ProductSnapshot::query()->create([
            'product_id' => 55,
            'store_id' => 1,
            'name' => 'Desk',
            'sku' => 'D-1',
            'price_cents' => 1000,
            'is_published' => true,
        ]);

        $this->postJson('/orders', [
            'items' => [['product_id' => 55, 'quantity' => 1]],
        ], array_merge($this->gatewayHeaders(3, 'usd@example.com', 'customer'), [
            'Idempotency-Key' => 'server-currency',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.currency', 'USD')
            ->assertJsonPath('data.total_cents', 1000);
    }

    public function test_idempotency_key_returns_same_order_without_duplicates(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 5,
            'store_id' => 1,
            'name' => 'Lamp',
            'sku' => null,
            'price_cents' => 1000,
        ]);

        $headers = array_merge($this->gatewayHeaders(7, 'repeat@example.com', 'customer'), [
            'Idempotency-Key' => 'same-key',
        ]);

        $first = $this->postJson('/orders', [
            'items' => [['product_id' => 5, 'quantity' => 1]],
        ], $headers);

        $second = $this->postJson('/orders', [
            'items' => [['product_id' => 5, 'quantity' => 1]],
        ], $headers);

        $first->assertCreated();
        $second->assertCreated();
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('outbox_messages', 1);
        $this->assertDatabaseCount('order_idempotency_keys', 1);
    }

    public function test_idempotency_key_rejects_different_request_body(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 8,
            'store_id' => 1,
            'name' => 'Mug',
            'sku' => null,
            'price_cents' => 500,
        ]);

        $headers = array_merge($this->gatewayHeaders(9, 'mug@example.com', 'customer'), [
            'Idempotency-Key' => 'shared-key',
        ]);

        $this->postJson('/orders', [
            'items' => [['product_id' => 8, 'quantity' => 1]],
        ], $headers)->assertCreated();

        $this->postJson('/orders', [
            'items' => [['product_id' => 8, 'quantity' => 2]],
        ], $headers)->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_idempotency_key_with_different_body_returns_conflict(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 9,
            'store_id' => 1,
            'name' => 'Mug',
            'sku' => null,
            'price_cents' => 500,
        ]);

        ProductSnapshot::query()->create([
            'product_id' => 10,
            'store_id' => 1,
            'name' => 'Plate',
            'sku' => null,
            'price_cents' => 700,
        ]);

        $headers = array_merge($this->gatewayHeaders(3, 'mix@example.com', 'customer'), [
            'Idempotency-Key' => 'reused-key',
        ]);

        $this->postJson('/orders', [
            'items' => [['product_id' => 9, 'quantity' => 1]],
        ], $headers)->assertCreated();

        $this->postJson('/orders', [
            'items' => [['product_id' => 10, 'quantity' => 1]],
        ], $headers)->assertStatus(409);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_cannot_order_unpublished_product(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 77,
            'store_id' => 1,
            'name' => 'Draft',
            'sku' => null,
            'price_cents' => 100,
            'is_published' => false,
        ]);

        $this->postJson('/orders', [
            'items' => [['product_id' => 77, 'quantity' => 1]],
        ], array_merge($this->gatewayHeaders(1, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'draft-item',
        ]))->assertUnprocessable();
    }

    public function test_create_order_rejects_oversized_shipping_address(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 2,
            'store_id' => 1,
            'name' => 'Item',
            'sku' => null,
            'price_cents' => 100,
            'is_published' => true,
        ]);

        $shipping = [];
        for ($i = 0; $i < 25; $i++) {
            $shipping['line_'.$i] = 'x';
        }

        $this->postJson('/orders', [
            'items' => [['product_id' => 2, 'quantity' => 1]],
            'shipping_address' => $shipping,
        ], array_merge($this->gatewayHeaders(1, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'big-shipping',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_create_order_rejects_too_many_line_items(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 88,
            'store_id' => 1,
            'name' => 'Bulk',
            'sku' => null,
            'price_cents' => 1,
            'is_published' => true,
        ]);

        $items = [];
        for ($i = 0; $i < 101; $i++) {
            $items[] = ['product_id' => 88, 'quantity' => 1];
        }

        $this->postJson('/orders', [
            'items' => $items,
        ], array_merge($this->gatewayHeaders(1, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'too-many-lines',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_create_order_rejects_excessive_quantity_per_line(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 89,
            'store_id' => 1,
            'name' => 'Qty cap',
            'sku' => null,
            'price_cents' => 1,
            'is_published' => true,
        ]);

        $this->postJson('/orders', [
            'items' => [['product_id' => 89, 'quantity' => 1000]],
        ], array_merge($this->gatewayHeaders(1, 'buyer@example.com', 'customer'), [
            'Idempotency-Key' => 'too-much-qty',
        ]))->assertUnprocessable();

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_create_order_requires_customer_role(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 1,
            'store_id' => 1,
            'name' => 'Item',
            'sku' => null,
            'price_cents' => 100,
        ]);

        $this->postJson('/orders', [
            'items' => [['product_id' => 1, 'quantity' => 1]],
        ], array_merge($this->gatewayHeaders(1, 'admin@example.com', 'admin'), [
            'Idempotency-Key' => 'admin-attempt',
        ]))->assertForbidden();

        $this->assertDatabaseCount('orders', 0);
    }
}
