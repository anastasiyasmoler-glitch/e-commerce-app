<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a store through Eloquent so product/category observers emit Kafka events (MESS-15).
 */
class DeleteStoreService
{
    public function delete(Store $store): void
    {
        DB::transaction(function () use ($store): void {
            Product::query()
                ->where('store_id', $store->id)
                ->orderBy('id')
                ->each(fn (Product $product) => $product->delete());

            while (Category::query()->where('store_id', $store->id)->exists()) {
                Category::query()
                    ->where('store_id', $store->id)
                    ->whereDoesntHave('children')
                    ->orderByDesc('id')
                    ->each(fn (Category $category) => $category->delete());
            }

            Attribute::query()
                ->where('store_id', $store->id)
                ->orderBy('id')
                ->each(fn (Attribute $attribute) => $attribute->delete());

            $store->delete();
        });
    }
}
