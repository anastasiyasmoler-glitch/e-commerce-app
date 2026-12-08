<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/** Reserved is updated only by StockReservationService (order saga), not via Filament mass-assignment. */
#[Fillable(['product_id', 'store_id', 'quantity'])]
class Stock extends Model
{
    protected static function booted(): void
    {
        static::saving(function (Stock $stock): void {
            if ((int) $stock->quantity < (int) $stock->reserved) {
                throw ValidationException::withMessages([
                    'quantity' => 'On-hand quantity cannot be less than reserved units.',
                ]);
            }

            $productStoreId = Product::query()->whereKey($stock->product_id)->value('store_id');

            if ($productStoreId !== null && (int) $stock->store_id !== (int) $productStoreId) {
                throw ValidationException::withMessages([
                    'store_id' => 'Stock store must match the product store.',
                ]);
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
