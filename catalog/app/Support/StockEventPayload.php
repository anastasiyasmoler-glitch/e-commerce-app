<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use App\Models\Stock;

final class StockEventPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function changed(Stock $stock): array
    {
        $stock->loadMissing('product');
        $product = $stock->product;
        $version = $product instanceof Product && $product->updated_at !== null
            ? $product->updated_at->getTimestamp()
            : time();

        return [
            'product_id' => $stock->product_id,
            'store_id' => $stock->store_id,
            'quantity' => $stock->quantity,
            'reserved' => $stock->reserved,
            'catalog_version' => $version,
        ];
    }
}
