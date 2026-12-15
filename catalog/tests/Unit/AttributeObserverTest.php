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

class AttributeObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_attribute_delete_republishes_affected_products(): void
    {
        $kafka = new ArrayKafkaPublisher;
        $this->app->instance(ArrayKafkaPublisher::class, $kafka);
        $this->app->instance(KafkaPublisherInterface::class, $kafka);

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
        $color = Attribute::query()->create([
            'store_id' => $store->id,
            'code' => 'color',
            'name' => 'Color',
        ]);
        ProductAttributeValue::query()->create([
            'product_id' => $product->id,
            'attribute_id' => $color->id,
            'value' => 'beige',
        ]);

        $kafka->messages = [];

        $color->delete();

        $topics = array_column($kafka->messages, 'topic');
        $this->assertContains('product.updated', $topics);
    }
}
