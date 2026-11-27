<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StockAndProductInventoryGuardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_save_rejects_quantity_below_reserved(): void
    {
        $product = $this->seedProductWithStock(quantity: 10, reserved: 4);

        $stock = $product->stock;
        $this->assertNotNull($stock);

        $stock->quantity = 2;

        $this->expectException(ValidationException::class);
        $stock->save();
    }

    public function test_product_rejects_store_change_when_stock_has_reserved_units(): void
    {
        $product = $this->seedProductWithStock(quantity: 10, reserved: 2);
        $otherStore = Store::query()->create(['name' => 'Other', 'slug' => 'other']);

        $product->store_id = $otherStore->id;

        $this->expectException(ValidationException::class);
        $product->save();
    }

    private function seedProductWithStock(int $quantity, int $reserved): Product
    {
        $store = Store::query()->create(['name' => 'Main', 'slug' => 'main']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'General',
            'slug' => 'general',
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Guarded',
            'slug' => 'guarded',
            'description' => null,
            'sku' => 'G-1',
            'price' => 100,
            'is_published' => true,
        ]);

        $stock = $product->fresh(['stock'])->stock;
        $this->assertNotNull($stock);

        $stock->forceFill([
            'quantity' => $quantity,
            'reserved' => $reserved,
        ])->save();

        return $product->fresh(['stock']);
    }
}