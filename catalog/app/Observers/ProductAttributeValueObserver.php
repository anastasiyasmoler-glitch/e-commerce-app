<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\ProductAttributeValue;
use App\Services\CatalogReadService;
use App\Support\DeferredProductEventPublisher;
use Illuminate\Support\Facades\DB;

class ProductAttributeValueObserver
{
    public function __construct(
        private readonly CatalogReadService $cache,
        private readonly DeferredProductEventPublisher $productEvents,
    ) {}

    public function created(ProductAttributeValue $value): void
    {
        $this->publishProductUpdated($value);
    }

    public function updated(ProductAttributeValue $value): void
    {
        if (! $value->wasChanged(['value', 'attribute_id'])) {
            return;
        }

        $this->publishProductUpdated($value);
    }

    public function deleted(ProductAttributeValue $value): void
    {
        $this->publishProductUpdated($value);
    }

    private function publishProductUpdated(ProductAttributeValue $value): void
    {
        $product = $value->product;
        if ($product === null) {
            return;
        }

        $storeId = $product->store_id;
        $productId = $product->id;
        DB::afterCommit(fn () => $this->cache->invalidateProduct($storeId, $productId));
        $this->productEvents->deferUpdated($productId);
    }
}
