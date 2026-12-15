<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;

final class ProductEventPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function full(Product $product): array
    {
        $version = $product->updated_at?->getTimestamp() ?? time();

        return [
            'id' => $product->id,
            'store_id' => $product->store_id,
            'catalog_version' => $version,
            'category_id' => $product->category_id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'sku' => $product->sku,
            'price' => $product->price,
            'attributes' => $product->attributesMap(),
            'image' => $product->image,
            'image_url' => ProductPublicImageUrl::fromStoragePath($product->image),
            'is_published' => (bool) $product->is_published,
            'in_stock' => $product->isInStock(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function unpublished(Product $product): array
    {
        $version = $product->updated_at?->getTimestamp() ?? time();

        return [
            'id' => $product->id,
            'store_id' => $product->store_id,
            'is_published' => false,
            'catalog_version' => $version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function deleted(Product $product): array
    {
        $version = $product->updated_at?->getTimestamp() ?? time();

        return [
            'id' => $product->id,
            'store_id' => $product->store_id,
            'catalog_version' => $version,
        ];
    }
}
