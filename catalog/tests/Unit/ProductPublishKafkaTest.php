<?php

namespace Tests\Unit;

use App\Contracts\KafkaPublisherInterface;
use App\Kafka\ArrayKafkaPublisher;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPublishKafkaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(ArrayKafkaPublisher::class, $kafka);
        $this->app->instance(KafkaPublisherInterface::class, $kafka);
        $this->kafka = $kafka;
    }

    private ArrayKafkaPublisher $kafka;

    public function test_publish_toggle_emits_published_and_unpublished_events(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Draft Sofa',
            'slug' => 'draft-sofa',
            'price' => 1000,
            'is_published' => false,
        ]);

        $this->kafka->messages = [];

        $product->update(['name' => 'Renamed draft']);
        $this->assertSame([], $this->kafka->messages, 'Unpublished drafts must not emit product.updated (CATA-4)');

        $this->kafka->messages = [];

        $product->update(['is_published' => true]);

        $topics = array_column($this->kafka->messages, 'topic');
        $this->assertSame(['product.published'], $topics);

        $this->kafka->messages = [];

        $product->update(['name' => 'Published Sofa']);

        $topics = array_column($this->kafka->messages, 'topic');
        $this->assertSame(['product.updated'], $topics);

        $this->kafka->messages = [];

        $product->update(['is_published' => false]);

        $topics = array_column($this->kafka->messages, 'topic');
        $this->assertSame(['product.unpublished'], $topics);
        $this->assertArrayHasKey('catalog_version', $this->kafka->messages[0]['body']);
    }

    public function test_save_without_dirty_fields_emits_no_spurious_events(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);
        $color = Attribute::query()->create([
            'store_id' => $store->id,
            'code' => 'color',
            'name' => 'Color',
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Sofa',
            'slug' => 'sofa',
            'price' => 1000,
            'is_published' => false,
        ]);

        ProductAttributeValue::query()->create([
            'product_id' => $product->id,
            'attribute_id' => $color->id,
            'value' => 'grey',
        ]);

        $product->refresh();
        $this->kafka->messages = [];

        $product->save();
        $product->stock?->save();
        foreach ($product->attributeValues as $attributeValue) {
            $attributeValue->save();
        }

        $this->assertSame([], array_column($this->kafka->messages, 'topic'));
    }

    public function test_event_payload_includes_publish_and_stock_flags(): void
    {
        $store = Store::query()->create(['name' => 'Nordic Home', 'slug' => 'nordic-home']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Sofas',
            'slug' => 'sofas',
        ]);

        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Sofa',
            'slug' => 'sofa',
            'price' => 1000,
            'is_published' => true,
        ]);

        config(['app.gateway_url' => 'https://gateway.test']);
        $product->image = 'linen-sofa.jpg';

        $payload = $product->toEventPayload();
        $this->assertTrue($payload['is_published']);
        $this->assertFalse($payload['in_stock']);
        $this->assertSame('https://gateway.test/product-images/linen-sofa.jpg', $payload['image_url']);
    }
}
