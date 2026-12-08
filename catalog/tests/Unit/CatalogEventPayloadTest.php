<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Support\CategoryEventPayload;
use App\Support\ProductEventPayload;
use App\Support\StockEventPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogEventPayloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_full_payload_includes_catalog_version_and_stock_flags(): void
    {
        $product = $this->seedProduct(quantity: 5, reserved: 2);

        $payload = ProductEventPayload::full($product);

        $this->assertSame($product->id, $payload['id']);
        $this->assertArrayHasKey('catalog_version', $payload);
        $this->assertTrue($payload['is_published']);
        $this->assertTrue($payload['in_stock']);
        $this->assertArrayHasKey('image_url', $payload);
    }

    public function test_category_deleted_payload_is_minimal(): void
    {
        $store = Store::query()->create(['name' => 'S', 'slug' => 's-'.uniqid()]);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'C',
            'slug' => 'c',
        ]);

        $payload = CategoryEventPayload::deleted($category);

        $this->assertSame(['id', 'store_id'], array_keys($payload));
    }

    public function test_stock_changed_payload_matches_observer_contract(): void
    {
        $product = $this->seedProduct(quantity: 10, reserved: 1);
        $stock = $product->stock()->firstOrFail();

        $payload = StockEventPayload::changed($stock);

        $this->assertSame([
            'product_id',
            'store_id',
            'quantity',
            'reserved',
            'catalog_version',
        ], array_keys($payload));
        $this->assertSame($product->id, $payload['product_id']);
        $this->assertSame($stock->quantity, $payload['quantity']);
    }

    private function seedProduct(int $quantity, int $reserved): Product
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
        $stock->update(['quantity' => $quantity, 'reserved' => $reserved]);

        return $product->fresh(['stock']) ?? $product;
    }
}
