<?php

declare(strict_types=1);

namespace App\Observers;

use App\Contracts\KafkaPublisherInterface;
use App\Models\Stock;
use App\Services\CatalogReadService;
use App\Support\StockEventPayload;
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

        DB::afterCommit(function () use ($stock): void {
            $this->cache->invalidateProduct($stock->store_id, $stock->product_id);
            $this->kafka->publish('stock.changed', StockEventPayload::changed($stock));
        });
    }
}
