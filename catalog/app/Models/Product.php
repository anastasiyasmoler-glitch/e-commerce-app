<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\ProductPublicImageUrl;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

/**
 * @property-read Stock|null $stock
 */
#[Fillable(['store_id', 'category_id', 'name', 'slug', 'description', 'sku', 'price', 'image', 'is_published'])]
class Product extends Model
{
    protected static function booted(): void
    {
        static::updating(function (Product $product): void {
            if (! $product->isDirty('store_id')) {
                return;
            }

            $product->loadMissing('stock');

            if ($product->stock !== null && (int) $product->stock->reserved > 0) {
                throw ValidationException::withMessages([
                    'store_id' => 'Cannot change store while units are reserved for open orders.',
                ]);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'is_published' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function stock(): HasOne
    {
        return $this->hasOne(Stock::class);
    }

    /**
     * @return HasMany<ProductAttributeValue, $this>
     */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    /**
     * @return array<string, string>
     */
    public function attributesMap(): array
    {
        $this->loadMissing('attributeValues.attribute');

        $map = [];
        foreach ($this->attributeValues as $row) {
            $code = $row->attribute?->code;
            if ($code === null || $code === '') {
                continue;
            }

            $map[$code] = $row->value;
        }

        return $map;
    }

    /**
     * @return array<string, mixed>
     */
    public function toEventPayload(): array
    {
        $version = $this->updated_at?->getTimestamp() ?? time();

        return [
            'id' => $this->id,
            'store_id' => $this->store_id,
            'catalog_version' => $version,
            'category_id' => $this->category_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'sku' => $this->sku,
            'price' => $this->price,
            'attributes' => $this->attributesMap(),
            'image' => $this->image,
            'image_url' => ProductPublicImageUrl::fromStoragePath($this->image),
            'is_published' => (bool) $this->is_published,
            'in_stock' => $this->isInStock(),
        ];
    }

    public function isInStock(): bool
    {
        $this->loadMissing('stock');
        $stock = $this->stock;
        if ($stock === null) {
            return false;
        }

        return max(0, (int) $stock->quantity - (int) $stock->reserved) > 0;
    }
}
