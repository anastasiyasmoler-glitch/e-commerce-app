<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\KafkaPublisherInterface;
use App\Models\Product;
use App\Support\ProductEventPayload;
use Illuminate\Console\Command;

class RepublishProductUpdatesCommand extends Command
{
    protected $signature = 'catalog:republish-product-updates';

    protected $description = 'Emit product.updated for every product (Kafka outbox) to refresh downstream projections';

    public function handle(KafkaPublisherInterface $kafka): int
    {
        $count = 0;

        Product::query()
            ->with(['stock', 'attributeValues.attribute'])
            ->orderBy('id')
            ->chunkById(100, function ($products) use (&$count, $kafka): void {
                foreach ($products as $product) {
                    if (! $product->is_published) {
                        continue;
                    }

                    $kafka->publish('product.updated', ProductEventPayload::full($product));
                    $count++;
                }
            });

        $this->info("Queued {$count} product.updated outbox row(s). Ensure the catalog outbox relay is running.");

        return self::SUCCESS;
    }
}
