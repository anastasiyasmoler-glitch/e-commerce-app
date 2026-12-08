<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Attribute;
use App\Models\Product;
use App\Services\CatalogReadService;
use App\Support\DeferredProductEventPublisher;
use Illuminate\Support\Facades\DB;

class AttributeObserver
{
    public function __construct(
        private readonly CatalogReadService $cache,
        private readonly DeferredProductEventPublisher $productEvents,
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
                $this->productEvents->deferUpdated($productId);
            });
    }
}
