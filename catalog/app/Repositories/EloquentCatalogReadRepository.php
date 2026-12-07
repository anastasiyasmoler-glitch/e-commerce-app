<?php

namespace App\Repositories;

use App\Models\Category;
use App\Models\Product;
use App\Repositories\Contracts\CatalogReadRepositoryInterface;
use Illuminate\Support\Collection;

class EloquentCatalogReadRepository implements CatalogReadRepositoryInterface
{
    public function categoriesForStore(int $storeId, ?int $parentId): Collection
    {
        return Category::query()
            ->where('store_id', $storeId)
            ->when(
                $parentId === null,
                fn ($q) => $q->whereNull('parent_id'),
                fn ($q) => $q->where('parent_id', $parentId),
            )
            ->orderBy('name')
            ->get();
    }

    public function findCategoryByStoreAndSlug(int $storeId, string $slug): ?Category
    {
        return Category::query()
            ->where('store_id', $storeId)
            ->where('slug', $slug)
            ->first();
    }

    /**
     * @return list<int>
     */
    public function categoryIdsInSubtree(int $storeId, int $rootCategoryId): array
    {
        $categories = Category::query()
            ->where('store_id', $storeId)
            ->get(['id', 'parent_id']);

        $childrenByParent = [];

        foreach ($categories as $category) {
            $parentId = $category->parent_id;

            if ($parentId === null) {
                continue;
            }

            $childrenByParent[$parentId][] = (int) $category->id;
        }

        $ids = [$rootCategoryId];
        $queue = [$rootCategoryId];

        while ($queue !== []) {
            $parentId = array_shift($queue);

            foreach ($childrenByParent[$parentId] ?? [] as $childId) {
                $ids[] = $childId;
                $queue[] = $childId;
            }
        }

        return $ids;
    }

    public function productsForStore(
        int $storeId,
        ?int $categoryId,
        int $page,
        int $perPage,
        bool $includeDescendants = true,
    ): Collection {
        $categoryFilter = null;

        if ($categoryId !== null) {
            $categoryFilter = $includeDescendants
                ? $this->categoryIdsInSubtree($storeId, $categoryId)
                : [$categoryId];
        }

        return Product::query()
            ->with(['stock', 'attributeValues.attribute'])
            ->where('store_id', $storeId)
            ->where('is_published', true)
            ->when(
                $categoryFilter !== null,
                fn ($q) => $q->whereIn('category_id', $categoryFilter),
            )
            ->orderBy('name')
            ->forPage($page, $perPage)
            ->get();
    }

    public function findProductInStore(int $storeId, int $productId): ?Product
    {
        return Product::query()
            ->with(['stock', 'attributeValues.attribute'])
            ->where('store_id', $storeId)
            ->where('is_published', true)
            ->whereKey($productId)
            ->first();
    }
}
