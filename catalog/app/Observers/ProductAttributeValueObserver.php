<?php

declare(strict_types=1);

namespace App\Observers;

use App\Contracts\KafkaPublisherInterface;
use App\Models\ProductAttributeValue;
use App\Services\CatalogReadService;
use App\Support\ProductEventPayload;
use Illuminate\Support\Facades\DB;

class ProductAttributeValueObserver
{
    public function __construct(
        private readonly KafkaPublisherInterface $kafka,
        private readonly CatalogReadService $cache,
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
        $this->kafka->publish('product.updated', ProductEventPayload::full($product));
    }
}
