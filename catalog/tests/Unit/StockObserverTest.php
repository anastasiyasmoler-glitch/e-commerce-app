<?php

namespace Tests\Unit;

use App\Kafka\ArrayKafkaPublisher;
use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Store;
use App\Observers\StockObserver;
use App\Services\CatalogReadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_cache_invalidation_is_deferred_until_transaction_commit(): void
    {
        $stock = $this->seedStock(5, 0);
        $kafka = new ArrayKafkaPublisher;
        $invalidations = 0;

        $cache = $this->createMock(CatalogReadService::class);
        $cache->method('invalidateProduct')->willReturnCallback(
            function () use (&$invalidations): void {
                $invalidations++;
            },
        );

        $observer = new StockObserver($kafka, $cache);

        DB::beginTransaction();
        $stock->quantity = 3;
        $stock->syncChanges();
        $observer->updated($stock);
        $this->assertSame(0, $invalidations);
        DB::rollBack();
        $this->assertSame(0, $invalidations);

        DB::transaction(function () use ($stock, $observer): void {
            $stock->quantity = 4;
            $stock->syncChanges();
            $observer->updated($stock);
        });

        $this->assertSame(1, $invalidations);
        $this->assertNotEmpty($kafka->messages);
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
