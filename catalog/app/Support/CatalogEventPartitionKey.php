<?php

namespace App\Support;

final class CatalogEventPartitionKey
{
    /**
     * Kafka partition key for catalog facts (MESS-24).
     *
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

        if (isset($body['order_id']) && $body['order_id'] !== '') {
            return (string) $body['order_id'];
        }

        return null;
    }
}
