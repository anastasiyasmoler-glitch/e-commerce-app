<?php

declare(strict_types=1);

namespace App\Observers;

use App\Contracts\KafkaPublisherInterface;
use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Services\CatalogReadService;
use App\Support\DeferredProductEventPublisher;
use App\Support\ProductEventPayload;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductObserver
{
    public function __construct(
        private readonly KafkaPublisherInterface $kafka,
        private readonly CatalogReadService $cache,
        private readonly DeferredProductEventPublisher $productEvents,
    ) {}

    public function saving(Product $product): void
    {
        if ($product->image !== null && preg_match('/\.svgz?$/i', (string) $product->image) === 1) {
            throw ValidationException::withMessages([
                'image' => 'SVG uploads are not allowed. Use JPEG, PNG, or WebP.',
            ]);
        }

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
        $this->productEvents->deferCreated($productId);
    }

    public function updated(Product $product): void
    {
        $storeId = $product->store_id;
        $productId = $product->id;
        DB::afterCommit(fn () => $this->cache->invalidateProduct($storeId, $productId));

        if ($product->wasChanged('is_published')) {
            $topic = $product->is_published ? 'product.published' : 'product.unpublished';
            $this->productEvents->deferLifecycle($productId, $topic);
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
            $this->productEvents->deferUpdated($productId);
        }
    }

    public function deleted(Product $product): void
    {
        $storeId = $product->store_id;
        $productId = $product->id;
        DB::afterCommit(fn () => $this->cache->invalidateProduct($storeId, $productId));
        $this->kafka->publish('product.deleted', ProductEventPayload::deleted($product));
    }
}
