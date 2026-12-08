<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\ProductSnapshot;
use Illuminate\Support\Collection;

interface ProductSnapshotRepositoryInterface
{
    /**
     * @param  list<int>  $productIds
     * @return Collection<int, ProductSnapshot>
     */
    public function findMany(array $productIds): Collection;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function upsertFromCatalogEvent(array $payload): void;

    public function deleteByProductId(int $productId): void;
}
