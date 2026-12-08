<?php

declare(strict_types=1);

namespace App\Observers;

use App\Contracts\KafkaPublisherInterface;
use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Services\CatalogReadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductObserver
{
    public function __construct(
        private readonly KafkaPublisherInterface $kafka,
        private readonly CatalogReadService $cache,
    ) {}

    public function saving(Product $product): void
    {
        $category = Category::query()->find($product->category_id);

        if ($category === null) {
            return;
        }

        if ($category->store_id !== $product->store_id) {
            throw ValidationException::withMessages([
                'category_id' => 'Category must belong to the same store.',
            ]);
        }
    }

    public function created(Product $product): void
    {
        if (! $product->stock()->exists()) {
            Stock::query()->create([
                'product_id' => $product->id,
                'store_id' => $product->store_id,
                'quantity' => 0,
                'reserved' => 0,
            ]);
            $product->unsetRelation('stock');
        }

        $storeId = $product->store_id;
        $productId = $product->id;
        DB::afterCommit(fn () => $this->cache->invalidateProduct($storeId, $productId));
        $this->kafka->publish('product.created', $this->body($product));

        if ($product->is_published) {
            $this->kafka->publish('product.published', $this->body($product));
        }
    }

    public function updated(Product $product): void
    {
        $storeId = $product->store_id;
        $productId = $product->id;
        DB::afterCommit(fn () => $this->cache->invalidateProduct($storeId, $productId));

        if ($product->wasChanged('is_published')) {
            if ($product->is_published) {
                $this->kafka->publish('product.published', $this->body($product));
            } else {
                $this->kafka->publish('product.unpublished', $this->unpublishBody($product));
            }
        }

        if ($product->wasChanged([
            'store_id',
            'category_id',
            'name',
            'slug',
            'description',
            'sku',
            'price',
            'image',
        ])) {
            $this->kafka->publish('product.updated', $this->body($product));
        }
    }

    public function deleted(Product $product): void
    {
        $storeId = $product->store_id;
        $productId = $product->id;
        DB::afterCommit(fn () => $this->cache->invalidateProduct($storeId, $productId));
        $this->kafka->publish('product.deleted', [
            'id' => $product->id,
            'store_id' => $product->store_id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Product $product): array
    {
        return $product->toEventPayload();
    }

    /**
     * @return array<string, mixed>
     */
    private function unpublishBody(Product $product): array
    {
        return [
            'id' => $product->id,
            'store_id' => $product->store_id,
            'is_published' => false,
        ];
    }
}
