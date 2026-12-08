<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Order;

final class OrderEventPayload
{
    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function notificationFields(Order $order, array $extra = []): array
    {
        return array_merge([
            'order_id' => $order->id,
            'email' => $order->user_email,
        ], $extra);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fulfillmentFields(Order $order): array
    {
        return self::notificationFields($order, [
            'total_cents' => (int) $order->total_cents,
            'currency' => (string) $order->currency,
        ]);
    }

    /**
     * Catalog stock saga payload (reserve / release / commit).
     *
     * @return array<string, mixed>
     */
    public static function stockInventoryMessage(Order $order): array
    {
        $order->loadMissing('items');

        return [
            'order_id' => $order->id,
            'items' => $order->items->map(fn ($item): array => [
                'product_id' => $item->product_id,
                'store_id' => $item->store_id,
                'quantity' => $item->quantity,
            ])->values()->all(),
        ];
    }
}
