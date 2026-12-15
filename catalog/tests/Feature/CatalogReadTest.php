<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_list_categories_and_products_for_a_store(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $other = Store::query()->create(['name' => 'Other', 'slug' => 'other']);

        $sofas = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);
        Category::query()->create([
            'store_id' => $other->id,
            'name' => 'Hidden',
            'slug' => 'hidden',
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $sofas->id,
            'name' => 'Linen Sofa',
            'slug' => 'linen-sofa',
            'sku' => 'SOFA-1',
            'price' => 45900,
            'is_published' => true,
        ]);
        $color = Attribute::query()->create([
            'store_id' => $store->id,
            'code' => 'color',
            'name' => 'Color',
        ]);
        $material = Attribute::query()->create([
            'store_id' => $store->id,
            'code' => 'material',
            'name' => 'Material',
        ]);
        ProductAttributeValue::query()->create([
            'product_id' => $product->id,
            'attribute_id' => $color->id,
            'value' => 'beige',
        ]);
        ProductAttributeValue::query()->create([
            'product_id' => $product->id,
            'attribute_id' => $material->id,
            'value' => 'linen',
        ]);
        $product->stock()->update([
            'quantity' => 4,
            'reserved' => 1,
        ]);

        $this->getJson('/categories?store_id='.$store->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'sofas');

        $this->getJson('/products?store_id='.$store->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.stock.available', 3)
            ->assertJsonMissingPath('data.0.stock.quantity')
            ->assertJsonMissingPath('data.0.is_published')
            ->assertJsonPath('data.0.price', 45900)
            ->assertJsonPath('data.0.attributes.color', 'beige');

        $this->getJson('/products/'.$product->id.'?store_id='.$store->id)
            ->assertOk()
            ->assertJsonPath('data.name', 'Linen Sofa')
            ->assertJsonPath('data.price', 45900)
            ->assertJsonPath('data.attributes.material', 'linen');

        $this->getJson('/products/'.$product->id.'?store_id='.$other->id)
            ->assertNotFound();
    }

    public function test_unpublished_products_are_hidden_from_public_api(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $sofas = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $draft = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $sofas->id,
            'name' => 'Draft Sofa',
            'slug' => 'draft-sofa',
            'price' => 1000,
            'is_published' => false,
        ]);

        $this->getJson('/products?store_id='.$store->id)
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/products/'.$draft->id.'?store_id='.$store->id)
            ->assertNotFound();
    }

    public function test_stock_change_invalidates_cached_product_and_listing(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $sofas = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $sofas->id,
            'name' => 'Linen Sofa',
            'slug' => 'linen-sofa',
            'sku' => 'SOFA-1',
            'price' => 45900,
            'is_published' => true,
        ]);
        $stock = $product->stock()->firstOrFail();
        $stock->update(['quantity' => 4, 'reserved' => 0]);

        $this->getJson('/products/'.$product->id.'?store_id='.$store->id)
            ->assertOk()
            ->assertJsonPath('data.stock.available', 4);

        $stock->update(['quantity' => 9]);

        $this->getJson('/products/'.$product->id.'?store_id='.$store->id)
            ->assertOk()
            ->assertJsonPath('data.stock.available', 9);
    }

    public function test_categories_can_be_filtered_by_parent_id(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $root = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Furniture',
            'slug' => 'furniture',
        ]);
        Category::query()->create([
            'store_id' => $store->id,
            'parent_id' => $root->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $this->getJson('/categories?store_id='.$store->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'furniture');

        $this->getJson('/categories?store_id='.$store->id.'&parent_id='.$root->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'sofas');
    }

    public function test_products_can_be_filtered_by_category_and_pagination(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $sofas = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);
        $tables = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Tables',
            'slug' => 'tables',
        ]);

        foreach (['alpha', 'beta', 'gamma'] as $index => $slug) {
            Product::query()->create([
                'store_id' => $store->id,
                'category_id' => $sofas->id,
                'name' => 'Sofa '.$slug,
                'slug' => 'sofa-'.$slug,
                'price' => 1000 + $index,
                'is_published' => true,
            ]);
        }

        Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $tables->id,
            'name' => 'Table One',
            'slug' => 'table-one',
            'price' => 2000,
            'is_published' => true,
        ]);

        $this->getJson('/products?store_id='.$store->id.'&category_id='.$sofas->id.'&page=1&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/products?store_id='.$store->id.'&category_id='.$sofas->id.'&page=2&per_page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.0.slug', 'sofa-gamma');
    }

    public function test_products_include_descendants_from_child_categories(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $sofas = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);
        $straight = Category::query()->create([
            'store_id' => $store->id,
            'parent_id' => $sofas->id,
            'name' => 'Straight sofas',
            'slug' => 'straight-sofas',
        ]);

        Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $sofas->id,
            'name' => 'Parent sofa',
            'slug' => 'parent-sofa',
            'price' => 1000,
            'is_published' => true,
        ]);
        Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $straight->id,
            'name' => 'Child sofa',
            'slug' => 'child-sofa',
            'price' => 1100,
            'is_published' => true,
        ]);

        $this->getJson('/products?store_id='.$store->id.'&category_id='.$sofas->id.'&include_descendants=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/products?store_id='.$store->id.'&category_id='.$sofas->id.'&include_descendants=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'parent-sofa');
    }

    public function test_categories_can_be_resolved_by_slug_at_any_depth(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $sofas = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);
        $straight = Category::query()->create([
            'store_id' => $store->id,
            'parent_id' => $sofas->id,
            'name' => 'Straight sofas',
            'slug' => 'straight-sofas',
        ]);

        $this->getJson('/categories?store_id='.$store->id.'&slug=straight-sofas')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $straight->id);
    }

    public function test_categories_rejects_parent_id_from_another_store(): void
    {
        $first = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $second = Store::query()->create(['name' => 'Cozy Storage', 'slug' => 'cozy-storage']);
        $sofas = Category::query()->create([
            'store_id' => $first->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $this->getJson('/categories?store_id='.$second->id.'&parent_id='.$sofas->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id']);
    }

    public function test_products_list_requires_store_id(): void
    {
        $this->getJson('/products')->assertUnprocessable();
    }

    public function test_non_numeric_product_id_returns_not_found(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);

        $this->getJson('/products/abc?store_id='.$store->id)
            ->assertNotFound()
            ->assertJsonStructure(['message'])
            ->assertJsonMissingPath('exception');
    }
}
