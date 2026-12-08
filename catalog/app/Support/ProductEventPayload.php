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
        return $product->toEventPayload();
    }

    /**
     * @return array<string, mixed>
     */
    public static function unpublished(Product $product): array
    {
        return [
            'id' => $product->id,
            'store_id' => $product->store_id,
            'is_published' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function deleted(Product $product): array
    {
        return [
            'id' => $product->id,
            'store_id' => $product->store_id,
        ];
    }
}
