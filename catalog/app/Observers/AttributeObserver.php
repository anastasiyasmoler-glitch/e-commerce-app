<?php

declare(strict_types=1);

namespace App\Observers;

use App\Contracts\KafkaPublisherInterface;
use App\Models\Attribute;
use App\Models\Product;
use App\Services\CatalogReadService;
use App\Support\ProductEventPayload;
use Illuminate\Support\Facades\DB;

class AttributeObserver
{
    public function __construct(
        private readonly KafkaPublisherInterface $kafka,
        private readonly CatalogReadService $cache,
    ) {}

    public function updated(Attribute $attribute): void
    {
        if (! $attribute->wasChanged(['code', 'name'])) {
            return;
        }

        $this->republishAffectedProducts($attribute);
    }

    public function deleting(Attribute $attribute): void
    {
        $this->republishAffectedProducts($attribute);
    }

    private function republishAffectedProducts(Attribute $attribute): void
    {
        Product::query()
            ->where('store_id', $attribute->store_id)
            ->whereHas(
                'attributeValues',
                fn ($query) => $query->where('attribute_id', $attribute->id),
            )
            ->orderBy('id')
            ->each(function (Product $product): void {
                $product->refresh();
                $storeId = $product->store_id;
                $productId = $product->id;
                DB::afterCommit(fn () => $this->cache->invalidateProduct($storeId, $productId));
                $this->kafka->publish('product.updated', ProductEventPayload::full($product));
            });
    }
}
