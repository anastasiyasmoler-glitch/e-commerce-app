<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\KafkaPublisherInterface;
use App\Kafka\ArrayKafkaPublisher;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\Stock;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeferredProductEventPublisherTest extends TestCase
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

    public function test_product_created_payload_after_commit_includes_stock_and_attributes(): void
    {
        $store = Store::query()->create(['name' => 'Shop', 'slug' => 'shop']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Cat',
            'slug' => 'cat',
        ]);
        $color = Attribute::query()->create([
            'store_id' => $store->id,
            'code' => 'color',
            'name' => 'Color',
        ]);

        $this->kafka->messages = [];

        DB::transaction(function () use ($store, $category, $color): void {
            $product = Product::query()->create([
                'store_id' => $store->id,
                'category_id' => $category->id,
                'name' => 'Sofa',
                'slug' => 'sofa',
                'price' => 1000,
                'is_published' => true,
            ]);

            Stock::query()->where('product_id', $product->id)->update(['quantity' => 5]);

            ProductAttributeValue::query()->create([
                'product_id' => $product->id,
                'attribute_id' => $color->id,
                'value' => 'beige',
            ]);
        });

        $created = $this->messagesForTopic('product.created');
        $this->assertCount(1, $created);
        $this->assertTrue($created[0]['body']['in_stock']);
        $this->assertSame(['color' => 'beige'], $created[0]['body']['attributes']);
        $this->assertCount(0, $this->messagesForTopic('product.updated'));
    }

    public function test_attribute_value_and_product_field_changes_coalesce_to_single_updated(): void
    {
        $store = Store::query()->create(['name' => 'Shop', 'slug' => 'shop']);
        $category = Category::query()->create([
            'store_id' => $store->id,
            'name' => 'Cat',
            'slug' => 'cat',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'category_id' => $category->id,
            'name' => 'Sofa',
            'slug' => 'sofa',
            'price' => 1000,
            'is_published' => false,
        ]);
        $color = Attribute::query()->create([
            'store_id' => $store->id,
            'code' => 'color',
            'name' => 'Color',
        ]);
        ProductAttributeValue::query()->create([
            'product_id' => $product->id,
            'attribute_id' => $color->id,
            'value' => 'grey',
        ]);

        $this->kafka->messages = [];

        DB::transaction(function () use ($product): void {
            $product->update(['name' => 'Corner Sofa']);
            $product->attributeValues()->firstOrFail()->update(['value' => 'sand']);
        });

        $updated = $this->messagesForTopic('product.updated');
        $this->assertCount(1, $updated);
        $this->assertSame('Corner Sofa', $updated[0]['body']['name']);
        $this->assertSame(['color' => 'sand'], $updated[0]['body']['attributes']);
    }

    /**
     * @return list<array{topic: string, body: array<string, mixed>}>
     */
    private function messagesForTopic(string $topic): array
    {
        return array_values(array_filter(
            $this->kafka->messages,
            fn (array $message): bool => ($message['topic'] ?? '') === $topic,
        ));
    }
}
