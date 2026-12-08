<?php

namespace Tests\Unit;

use App\Contracts\KafkaPublisherInterface;
use App\Kafka\ArrayKafkaPublisher;
use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Store;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Services\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockReservationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reserve_succeeds_and_release_restores_reserved(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(ArrayKafkaPublisher::class, $kafka);
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $stock = $this->seedStock(5, 0);
        $service = $this->app->make(StockReservationService::class);

        $payload = [
            'order_id' => 10,
            'items' => [[
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => 2,
            ]],
        ];

        $service->reserve($payload);

        $this->assertSame(2, $stock->fresh()->reserved);
        $reservedEvents = array_filter($kafka->messages, fn (array $m): bool => $m['topic'] === 'stock.reserved');
        $this->assertNotEmpty($reservedEvents);

        $service->release($payload);
        $this->assertSame(0, $stock->fresh()->reserved);
    }

    public function test_reserve_fails_when_not_enough_stock(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $stock = $this->seedStock(1, 0);
        $service = $this->app->make(StockReservationService::class);

        $service->reserve([
            'order_id' => 11,
            'items' => [[
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => 5,
            ]],
        ]);

        $this->assertSame(0, $stock->fresh()->reserved);
        $failed = $kafka->messages[array_key_last($kafka->messages)];
        $this->assertSame('stock.reservation_failed', $failed['topic']);
        $this->assertSame('not_enough_available', $failed['body']['reason']);
        $this->assertSame('inventory', $failed['body']['failure_kind']);
    }

    public function test_reserve_publishes_failed_for_invalid_payload(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $service = $this->app->make(StockReservationService::class);
        $service->reserve(['order_id' => 1, 'items' => []]);

        $this->assertSame('stock.reservation_failed', $kafka->messages[0]['topic']);
        $this->assertSame('invalid_payload', $kafka->messages[0]['body']['reason']);
    }

    public function test_reserve_reports_specific_failure_reason_for_unpublished_product(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $store = Store::query()->create(['name' => 'S', 'slug' => 's-'.uniqid()]);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'C',
            'slug' => 'c',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Draft',
            'slug' => 'draft',
            'is_published' => false,
        ]);
        $product->stock()->update(['quantity' => 10, 'reserved' => 0]);

        $service = $this->app->make(StockReservationService::class);
        $service->reserve([
            'order_id' => 88,
            'items' => [[
                'product_id' => $product->id,
                'store_id' => $store->id,
                'quantity' => 1,
            ]],
        ]);

        $failed = $kafka->messages[array_key_last($kafka->messages)];
        $this->assertSame('stock.reservation_failed', $failed['topic']);
        $this->assertSame('unpublished_or_missing', $failed['body']['reason']);
    }

    public function test_reserve_is_idempotent_for_the_same_order(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $stock = $this->seedStock(5, 0);
        $service = $this->app->make(StockReservationService::class);

        $payload = [
            'order_id' => 30,
            'items' => [[
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => 2,
            ]],
        ];

        $service->reserve($payload);
        $service->reserve($payload);

        $this->assertSame(2, $stock->fresh()->reserved);
        $reservedTopics = array_values(array_filter(
            $kafka->messages,
            fn (array $message): bool => $message['topic'] === 'stock.reserved',
        ));
        $this->assertCount(1, $reservedTopics);
    }

    public function test_release_is_idempotent_for_the_same_order(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $stock = $this->seedStock(5, 0);
        $service = $this->app->make(StockReservationService::class);

        $payload = [
            'order_id' => 31,
            'items' => [[
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => 2,
            ]],
        ];

        $service->reserve($payload);
        $service->release($payload);
        $service->release($payload);

        $this->assertSame(0, $stock->fresh()->reserved);
    }

    public function test_commit_reduces_quantity_and_reserved(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $stock = $this->seedStock(10, 0);
        $service = $this->app->make(StockReservationService::class);

        $payload = [
            'order_id' => 40,
            'items' => [[
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => 3,
            ]],
        ];

        $service->reserve($payload);
        $service->commit($payload);

        $fresh = $stock->fresh();
        $this->assertSame(7, $fresh->quantity);
        $this->assertSame(0, $fresh->reserved);
    }

    public function test_handle_routes_order_created_and_release_topics(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $stock = $this->seedStock(5, 0);
        $service = $this->app->make(StockReservationService::class);

        $payload = [
            'order_id' => 20,
            'items' => [[
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => 1,
            ]],
        ];

        $service->handle('order.created', $payload);
        $this->assertSame(1, $stock->fresh()->reserved);

        $service->handle('stock.release_requested', $payload);
        $this->assertSame(0, $stock->fresh()->reserved);
    }

    public function test_reserve_rethrows_infrastructure_errors_without_cancelling_order(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $mockStocks = $this->createMock(StockRepositoryInterface::class);
        $mockStocks->method('lockForUpdate')->willThrowException(new \PDOException('connection lost'));
        $this->app->instance(StockRepositoryInterface::class, $mockStocks);

        $store = Store::query()->create(['name' => 'S', 'slug' => 's-infra']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'C',
            'slug' => 'c',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'P',
            'slug' => 'p',
            'is_published' => true,
        ]);

        $service = $this->app->make(StockReservationService::class);

        $this->expectException(\PDOException::class);

        $service->reserve([
            'order_id' => 77,
            'items' => [[
                'product_id' => $product->id,
                'store_id' => $store->id,
                'quantity' => 1,
            ]],
        ]);

        $this->assertSame([], array_filter(
            $kafka->messages,
            fn (array $m): bool => $m['topic'] === 'stock.reservation_failed',
        ));
    }

    public function test_release_after_commit_restock_quantity(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $stock = $this->seedStock(10, 0);
        $service = $this->app->make(StockReservationService::class);

        $payload = [
            'order_id' => 60,
            'items' => [[
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => 2,
            ]],
        ];

        $service->handle('order.created', $payload);
        $service->handle('stock.commit_requested', $payload);
        $this->assertSame(8, $stock->fresh()->quantity);

        $service->handle('stock.release_requested', $payload);
        $this->assertSame(10, $stock->fresh()->quantity);
        $this->assertSame(0, $stock->fresh()->reserved);
    }

    public function test_handle_routes_stock_commit_requested(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

        $stock = $this->seedStock(10, 0);
        $service = $this->app->make(StockReservationService::class);

        $payload = [
            'order_id' => 50,
            'items' => [[
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => 2,
            ]],
        ];

        $service->handle('order.created', $payload);
        $service->handle('stock.commit_requested', $payload);

        $fresh = $stock->fresh();
        $this->assertSame(8, $fresh->quantity);
        $this->assertSame(0, $fresh->reserved);
    }

    private function seedStock(int $quantity, int $reserved): Stock
    {
        $store = Store::query()->create(['name' => 'S', 'slug' => 's-'.uniqid()]);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'C',
            'slug' => 'c',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'P',
            'slug' => 'p',
            'is_published' => true,
        ]);

        $stock = $product->stock()->firstOrFail();
        $stock->update([
            'quantity' => $quantity,
            'reserved' => $reserved,
        ]);

        return $stock->fresh();
    }
}
