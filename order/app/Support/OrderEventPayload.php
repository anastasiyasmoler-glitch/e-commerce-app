<?php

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
        return KafkaEventEnvelope::stamp(array_merge([
            'order_id' => $order->id,
            'email' => $order->user_email,
        ], $extra));
    }
}
