<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\Stock;
use App\Support\ProductPublicImageUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;
        $stock = $product->stock;

        return [
            'id' => $product->id,
            'store_id' => $product->store_id,
            'category_id' => $product->category_id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'sku' => $product->sku,
            'price' => $product->price,
            'attributes' => $product->attributesMap(),
            'image_url' => ProductPublicImageUrl::fromStoragePath($product->image),
            'stock' => [
                'available' => $this->availableStock($stock),
            ],
        ];
    }

    private function availableStock(?Stock $stock): int
    {
        if ($stock === null) {
            return 0;
        }

        return max(0, $stock->quantity - $stock->reserved);
    }
}
