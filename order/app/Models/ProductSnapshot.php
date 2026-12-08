<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['product_id', 'store_id', 'name', 'sku', 'price_cents', 'is_published', 'catalog_version'])]
class ProductSnapshot extends Model
{
    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    protected $primaryKey = 'product_id';

    public $incrementing = false;
}
