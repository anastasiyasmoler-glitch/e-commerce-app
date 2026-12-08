<?php

declare(strict_types=1);

namespace App\Observers;

use App\Contracts\KafkaPublisherInterface;
use App\Models\Category;
use App\Services\CatalogReadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryObserver
{
    public function __construct(
        private readonly KafkaPublisherInterface $kafka,
        private readonly CatalogReadService $cache,
    ) {}

    public function saving(Category $category): void
    {
        if ($category->parent_id === null) {
            return;
        }

        if ($category->exists && $category->parent_id === $category->id) {
            throw ValidationException::withMessages([
                'parent_id' => 'A category cannot be its own parent.',
            ]);
        }

        $parent = Category::query()->find($category->parent_id);

        if ($parent === null) {
            return;
        }

        if ($parent->store_id !== $category->store_id) {
            throw ValidationException::withMessages([
                'parent_id' => 'Parent category must belong to the same store.',
            ]);
        }

        if ($category->exists) {
            $this->assertParentChainAcyclic($category);
        }
    }

    private function assertParentChainAcyclic(Category $category): void
    {
        $ancestorId = $category->parent_id;
        $visited = [(int) $category->id];

        while ($ancestorId !== null) {
            $ancestorId = (int) $ancestorId;

            if (in_array($ancestorId, $visited, true)) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Category parent chain cannot form a cycle.',
                ]);
            }

            $visited[] = $ancestorId;
            $ancestor = Category::query()->find($ancestorId);
            $ancestorId = $ancestor?->parent_id;
        }
    }

    private function invalidateStoreAfterCommit(int $storeId): void
    {
        DB::afterCommit(fn () => $this->cache->invalidateStore($storeId));
    }

    public function deleting(Category $category): void
    {
        Category::query()
            ->where('parent_id', $category->id)
            ->orderBy('id')
            ->each(function (Category $child): void {
                $child->parent_id = null;
                $child->save();
            });
    }

    public function created(Category $category): void
    {
        $this->invalidateStoreAfterCommit($category->store_id);
        $this->kafka->publish('category.created', $this->body($category));
    }

    public function updated(Category $category): void
    {
        $this->invalidateStoreAfterCommit($category->store_id);
        $this->kafka->publish('category.updated', $this->body($category));
    }

    public function deleted(Category $category): void
    {
        $this->invalidateStoreAfterCommit($category->store_id);
        $this->kafka->publish('category.deleted', [
            'id' => $category->id,
            'store_id' => $category->store_id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(Category $category): array
    {
        return [
            'id' => $category->id,
            'store_id' => $category->store_id,
            'parent_id' => $category->parent_id,
            'name' => $category->name,
            'slug' => $category->slug,
        ];
    }
}
