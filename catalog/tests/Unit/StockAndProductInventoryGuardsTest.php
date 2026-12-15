<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Product;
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

    public function test_product_rejects_category_from_another_store(): void
    {
        $store = Store::query()->create(['name' => 'Main', 'slug' => 'main']);
        $otherStore = Store::query()->create(['name' => 'Other', 'slug' => 'other']);
        $ownCategory = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Own',
            'slug' => 'own',
        ]);
        $foreignCategory = Category::query()->create([
            'store_id' => $otherStore->id,
            'name' => 'Foreign',
            'slug' => 'foreign',
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $ownCategory->id,
            'name' => 'Scoped',
            'slug' => 'scoped',
            'price' => 100,
            'is_published' => true,
        ]);

        $product->category_id = $foreignCategory->id;

        $this->expectException(ValidationException::class);
        $product->save();
    }

    public function test_category_rejects_parent_from_another_store(): void
    {
        $store = Store::query()->create(['name' => 'Main', 'slug' => 'main']);
        $otherStore = Store::query()->create(['name' => 'Other', 'slug' => 'other']);
        $foreignParent = Category::query()->create([
            'store_id' => $otherStore->id,
            'name' => 'Foreign',
            'slug' => 'foreign',
        ]);

        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Child',
            'slug' => 'child',
        ]);

        $category->parent_id = $foreignParent->id;

        $this->expectException(ValidationException::class);
        $category->save();
    }

    public function test_stock_rejects_store_id_mismatch_with_product(): void
    {
        $product = $this->seedProductWithStock(quantity: 10, reserved: 0);
        $otherStore = Store::query()->create(['name' => 'Other', 'slug' => 'other']);

        $stock = $product->stock;
        $this->assertNotNull($stock);
        $stock->store_id = $otherStore->id;

        $this->expectException(ValidationException::class);
        $stock->save();
    }

    public function test_product_rejects_svg_image_path(): void
    {
        $product = $this->seedProductWithStock(quantity: 1, reserved: 0);
        $product->image = 'evil.svg';

        $this->expectException(ValidationException::class);
        $product->save();
    }

    public function test_category_rejects_self_parent(): void
    {
        $store = Store::query()->create(['name' => 'Main', 'slug' => 'main']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Root',
            'slug' => 'root',
        ]);

        $category->parent_id = $category->id;

        $this->expectException(ValidationException::class);
        $category->save();
    }

    public function test_category_rejects_cyclic_parent_chain(): void
    {
        $store = Store::query()->create(['name' => 'Main', 'slug' => 'main']);
        $parent = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Parent',
            'slug' => 'parent',
        ]);
        $child = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Child',
            'slug' => 'child',
            'parent_id' => $parent->id,
        ]);

        $parent->parent_id = $child->id;

        $this->expectException(ValidationException::class);
        $parent->save();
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
