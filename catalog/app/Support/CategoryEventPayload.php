<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Category;

final class CategoryEventPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function full(Category $category): array
    {
        return [
            'id' => $category->id,
            'store_id' => $category->store_id,
            'parent_id' => $category->parent_id,
            'name' => $category->name,
            'slug' => $category->slug,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function deleted(Category $category): array
    {
        return [
            'id' => $category->id,
            'store_id' => $category->store_id,
        ];
    }
}
