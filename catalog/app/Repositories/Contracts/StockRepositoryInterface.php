<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Stock;

interface StockRepositoryInterface
{
    public function lockForUpdate(int $productId, int $storeId): ?Stock;

    public function save(Stock $stock): void;
}
