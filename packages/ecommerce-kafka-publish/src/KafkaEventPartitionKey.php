<?php

declare(strict_types=1);

namespace Ecommerce\KafkaPublish;

final class KafkaEventPartitionKey
{
    /**
     * @param  array<string, mixed>  $body
     */
    public static function for(string $topic, array $body): ?string
    {
        if (str_starts_with($topic, 'product.')) {
            $id = $body['id'] ?? $body['product_id'] ?? null;

            return $id !== null && $id !== '' ? (string) $id : null;
        }

        if (str_starts_with($topic, 'category.')) {
            $id = $body['id'] ?? $body['category_id'] ?? null;

            return $id !== null && $id !== '' ? (string) $id : null;
        }

        if (str_starts_with($topic, 'stock.')) {
            $productId = $body['product_id'] ?? null;

            if ($productId !== null && $productId !== '') {
                return (string) $productId;
            }
        }

        if (str_starts_with($topic, 'order.')) {
            $orderId = $body['order_id'] ?? null;

            if ($orderId !== null && $orderId !== '') {
                return (string) $orderId;
            }
        }

        if (isset($body['order_id']) && $body['order_id'] !== '') {
            return (string) $body['order_id'];
        }

        if (isset($body['user_id']) && $body['user_id'] !== '') {
            return (string) $body['user_id'];
        }

        return null;
    }
}