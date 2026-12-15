<?php

namespace Tests\Unit;

use App\Contracts\KafkaPublisherInterface;
use App\Kafka\ArrayKafkaPublisher;
use App\Kafka\OutboxKafkaPublisher;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Repositories\EloquentOutboxMessageRepository;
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

    public function test_delete_store_enqueues_outbox_messages_after_commit(): void
    {
        $this->app->bind(
            KafkaPublisherInterface::class,
            fn () => new OutboxKafkaPublisher(new EloquentOutboxMessageRepository),
        );

        $store = Store::query()->create(['name' => 'To remove', 'slug' => 'to-remove']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Cat',
            'slug' => 'cat',
        ]);
        Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Item',
            'slug' => 'item',
            'price' => 100,
            'is_published' => false,
        ]);

        $this->app->make(DeleteStoreService::class)->delete($store);

        $this->assertDatabaseHas('outbox_messages', [
            'topic' => 'product.deleted',
            'published_at' => null,
        ]);
        $this->assertDatabaseHas('outbox_messages', [
            'topic' => 'category.deleted',
            'published_at' => null,
        ]);
    }

    public function test_direct_product_delete_enqueues_outbox_after_commit(): void
    {
        $this->app->bind(
            KafkaPublisherInterface::class,
            fn () => new OutboxKafkaPublisher(new EloquentOutboxMessageRepository),
        );

        $store = Store::query()->create(['name' => 'Main', 'slug' => 'main']);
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

        $product->delete();

        $this->assertDatabaseHas('outbox_messages', [
            'topic' => 'product.deleted',
            'key' => (string) $product->id,
            'published_at' => null,
        ]);
    }

    public function test_direct_category_delete_enqueues_outbox_after_commit(): void
    {
        $this->app->bind(
            KafkaPublisherInterface::class,
            fn () => new OutboxKafkaPublisher(new EloquentOutboxMessageRepository),
        );

        $store = Store::query()->create(['name' => 'Main', 'slug' => 'main']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Cat',
            'slug' => 'cat',
        ]);

        $category->delete();

        $this->assertDatabaseHas('outbox_messages', [
            'topic' => 'category.deleted',
            'key' => (string) $category->id,
            'published_at' => null,
        ]);
    }
}
