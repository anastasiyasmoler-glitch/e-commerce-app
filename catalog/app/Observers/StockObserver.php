<?php

declare(strict_types=1);

namespace App\Observers;

use App\Contracts\KafkaPublisherInterface;
use App\Models\Product;
use App\Models\Stock;
use App\Services\CatalogReadService;
use Illuminate\Support\Facades\DB;

class StockObserver
{
    public function __construct(
        private readonly KafkaPublisherInterface $kafka,
        private readonly CatalogReadService $cache,
    ) {}

    public function updated(Stock $stock): void
    {
        if (! $stock->wasChanged(['quantity', 'reserved'])) {
            return;
        }

        $stock->loadMissing('product');
        $product = $stock->product;
        $version = $product instanceof Product && $product->updated_at !== null
            ? $product->updated_at->getTimestamp()
            : time();

        DB::afterCommit(function () use ($stock, $version): void {
            $this->cache->invalidateProduct($stock->store_id, $stock->product_id);

            $this->kafka->publish('stock.changed', [
                'product_id' => $stock->product_id,
                'store_id' => $stock->store_id,
                'quantity' => $stock->quantity,
                'reserved' => $stock->reserved,
                'catalog_version' => $version,
            ]);
        });
    }
}
