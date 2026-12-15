<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;

interface CatalogReadRepositoryInterface
{
    /**
     * @return Collection<int, Category>
     */
    public function categoriesForStore(int $storeId, ?int $parentId): Collection;

    public function findCategoryByStoreAndSlug(int $storeId, string $slug): ?Category;

    /**
     * @return list<int>
     */
    public function categoryIdsInSubtree(int $storeId, int $rootCategoryId): array;

    /**
     * @return Collection<int, Product>
     */
    public function productsForStore(
        int $storeId,
        ?int $categoryId,
        int $page,
        int $perPage,
        bool $includeDescendants = true,
    ): Collection;

    public function countProductsForStore(
        int $storeId,
        ?int $categoryId,
        bool $includeDescendants = true,
    ): int;

    public function findProductInStore(int $storeId, int $productId): ?Product;
}
