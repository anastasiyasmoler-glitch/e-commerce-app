<?php

namespace Tests\Unit;

use App\Kafka\ArrayKafkaPublisher;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Services\DeleteStoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteStoreServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_delete_store_emits_product_and_category_deleted_events(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(ArrayKafkaPublisher::class, $kafka);

        $store = Store::query()->create(['name' => 'To remove', 'slug' => 'to-remove']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Cat',
            'slug' => 'cat',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Item',
            'slug' => 'item',
            'price' => 100,
            'is_published' => false,
        ]);

        $this->app->make(DeleteStoreService::class)->delete($store);

        $topics = array_column($kafka->messages, 'topic');
        $this->assertContains('product.deleted', $topics);
        $this->assertContains('category.deleted', $topics);
        $this->assertDatabaseMissing('stores', ['id' => $store->id]);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }
}
