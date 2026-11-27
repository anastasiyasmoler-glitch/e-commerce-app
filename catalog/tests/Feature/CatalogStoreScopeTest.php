<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CatalogStoreScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_slug_may_repeat_across_stores(): void
    {
        $a = Store::query()->create(['name' => 'Store A', 'slug' => 'store-a']);
        $b = Store::query()->create(['name' => 'Store B', 'slug' => 'store-b']);

        Category::query()->create([
            'store_id' => $a->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        Category::query()->create([
            'store_id' => $b->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $this->assertDatabaseCount('categories', 2);
    }

    public function test_category_slug_must_be_unique_within_store(): void
    {
        $store = Store::query()->create(['name' => 'Store A', 'slug' => 'store-a']);

        Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $this->expectException(QueryException::class);

        Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas duplicate',
            'slug' => 'sofas',
        ]);
    }

    public function test_category_parent_must_be_in_same_store(): void
    {
        $a = Store::query()->create(['name' => 'Store A', 'slug' => 'store-a']);
        $b = Store::query()->create(['name' => 'Store B', 'slug' => 'store-b']);

        $parent = Category::query()->create([
            'store_id' => $a->id,
            'name' => 'Furniture',
            'slug' => 'furniture',
        ]);

        $this->expectException(ValidationException::class);

        Category::query()->create([
            'store_id' => $b->id,
            'parent_id' => $parent->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);
    }

    public function test_product_created_without_stock_row_gets_zero_quantity_stock(): void
    {
        $store = Store::query()->create(['name' => 'Store A', 'slug' => 'store-a']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Linen sofa',
            'slug' => 'linen-sofa',
            'price' => 10000,
            'is_published' => true,
        ]);

        $product->load('stock');

        $this->assertNotNull($product->stock);
        $this->assertSame($store->id, $product->stock->store_id);
        $this->assertSame(0, $product->stock->quantity);
        $this->assertFalse($product->isInStock());
    }

    public function test_product_category_must_belong_to_same_store(): void
    {
        $a = Store::query()->create(['name' => 'Store A', 'slug' => 'store-a']);
        $b = Store::query()->create(['name' => 'Store B', 'slug' => 'store-b']);

        $category = Category::query()->create([
            'store_id' => $a->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $this->expectException(ValidationException::class);

        Product::query()->create([
            'store_id' => $b->id,
            'category_id' => $category->id,
            'name' => 'Linen sofa',
            'slug' => 'linen-sofa',
            'price' => 10000,
            'is_published' => true,
        ]);
    }
}
