<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\Contracts\ProductSnapshotRepositoryInterface;

class ProductSnapshotSyncService
{
    public function __construct(
        private readonly ProductSnapshotRepositoryInterface $snapshots,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $topic, array $payload): void
    {
        if ($topic === 'product.deleted' || $topic === 'product.unpublished') {
            $this->snapshots->deleteByProductId((int) ($payload['id'] ?? 0));

            return;
        }

        if ($topic !== 'product.created' && $topic !== 'product.updated' && $topic !== 'product.published') {
            return;
        }

        $this->snapshots->upsertFromCatalogEvent($payload);
    }
}
