<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\KafkaPublisherInterface;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductSnapshot;
use App\Repositories\Contracts\OrderIdempotencyRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\ProductSnapshotRepositoryInterface;
use App\Support\OrderEventPayload;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOrderService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly ProductSnapshotRepositoryInterface $snapshots,
        private readonly KafkaPublisherInterface $kafka,
        private readonly OrderIdempotencyRepositoryInterface $idempotency,
    ) {}

    /**
     * @param  list<array{product_id: int, quantity: int}>  $lineItems
     */
    public function create(
        int $userId,
        string $userEmail,
        string $idempotencyKey,
        string $requestFingerprint,
        array $lineItems,
        ?array $shippingAddress = null,
        string $currency = 'USD',
    ): Order {
        return DB::transaction(function () use (
            $userId,
            $userEmail,
            $idempotencyKey,
            $requestFingerprint,
            $lineItems,
            $shippingAddress,
            $currency,
        ): Order {
            $existingOrderId = $this->idempotency->lockForKey($userId, $idempotencyKey, $requestFingerprint);

            if ($existingOrderId !== null) {
                $existing = $this->orders->findById($existingOrderId);

                if ($existing !== null) {
                    $existing->setAttribute('idempotent_replay', true);

                    return $existing;
                }
            }

            $items = $this->buildOrderItems($lineItems);
            $totalCents = $this->sumLineTotalsCents($items);
            $this->assertTotalWithinLimits($totalCents);

            $order = $this->orders->create(
                $userId,
                $userEmail,
                OrderStatus::Created->value,
                $totalCents,
                $currency,
                $shippingAddress,
                $items,
            );

            $this->idempotency->attachOrderId($userId, $idempotencyKey, $order->id);

            $outboxBody = OrderEventPayload::notificationFields($order, [
                'total_cents' => $totalCents,
                'currency' => $currency,
                'items' => array_map(
                    fn (array $item): array => [
                        'product_id' => $item['product_id'],
                        'store_id' => $item['store_id'],
                        'quantity' => $item['quantity'],
                    ],
                    $items,
                ),
            ]);
            $this->assertOutboxPayloadWithinLimit($outboxBody);

            $this->kafka->publish('order.created', $outboxBody);

            $order->setAttribute('idempotent_replay', false);

            return $order;
        });
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $lineItems
     * @return list<array{product_id: int, store_id: int, product_name: string, sku: ?string, price_cents: int, quantity: int}>
     */
    private function buildOrderItems(array $lineItems): array
    {
        $lineItems = $this->mergeDuplicateProductLines($lineItems);

        $productIds = array_values(array_unique(array_map(
            fn (array $line): int => (int) $line['product_id'],
            $lineItems,
        )));

        $snapshots = $this->snapshots->findMany($productIds);
        $items = [];

        foreach ($lineItems as $line) {
            $productId = (int) $line['product_id'];
            $quantity = (int) $line['quantity'];

            if ($productId < 1 || $quantity < 1) {
                throw ValidationException::withMessages([
                    'items' => ['Each line must have a valid product_id and quantity.'],
                ]);
            }

            /** @var ProductSnapshot|null $snapshot */
            $snapshot = $snapshots->get($productId);

            if ($snapshot === null) {
                throw ValidationException::withMessages([
                    'items' => ["Product {$productId} is not available for checkout."],
                ]);
            }

            if (! $snapshot->is_published) {
                throw ValidationException::withMessages([
                    'items' => ["Product {$productId} is not published."],
                ]);
            }

            $items[] = [
                'product_id' => $productId,
                'store_id' => (int) $snapshot->store_id,
                'product_name' => $snapshot->name,
                'sku' => $snapshot->sku,
                'price_cents' => (int) $snapshot->price_cents,
                'quantity' => $quantity,
            ];
        }

        return $items;
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $lineItems
     * @return list<array{product_id: int, quantity: int}>
     */
    private function mergeDuplicateProductLines(array $lineItems): array
    {
        $merged = [];

        foreach ($lineItems as $line) {
            $productId = (int) $line['product_id'];
            $quantity = (int) $line['quantity'];

            if ($productId < 1 || $quantity < 1) {
                continue;
            }

            $merged[$productId] = ($merged[$productId] ?? 0) + $quantity;
        }

        if ($merged === []) {
            throw ValidationException::withMessages([
                'items' => ['Each line must have a valid product_id and quantity.'],
            ]);
        }

        $maxLines = max(1, (int) config('order.limits.max_line_items'));
        $maxQty = max(1, (int) config('order.limits.max_quantity_per_line'));

        if (count($merged) > $maxLines) {
            throw ValidationException::withMessages([
                'items' => ["An order may not contain more than {$maxLines} distinct products."],
            ]);
        }

        $result = [];
        foreach ($merged as $productId => $quantity) {
            if ($quantity > $maxQty) {
                throw ValidationException::withMessages([
                    'items' => ["Quantity per product may not exceed {$maxQty}."],
                ]);
            }

            $result[] = [
                'product_id' => (int) $productId,
                'quantity' => (int) $quantity,
            ];
        }

        return $result;
    }

    /**
     * @param  list<array{price_cents: int, quantity: int}>  $items
     */
    private function sumLineTotalsCents(array $items): int
    {
        $total = 0;

        foreach ($items as $item) {
            $lineTotal = (int) $item['price_cents'] * (int) $item['quantity'];

            if ($lineTotal < 0) {
                throw ValidationException::withMessages([
                    'items' => ['Order total is invalid.'],
                ]);
            }

            $next = $total + $lineTotal;

            if ($next < $total) {
                throw ValidationException::withMessages([
                    'items' => ['Order total exceeds the allowed maximum.'],
                ]);
            }

            $total = $next;
        }

        return $total;
    }

    private function assertTotalWithinLimits(int $totalCents): void
    {
        $maxTotal = max(1, (int) config('order.limits.max_total_cents'));

        if ($totalCents > $maxTotal) {
            throw ValidationException::withMessages([
                'items' => ['Order total exceeds the allowed maximum.'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertOutboxPayloadWithinLimit(array $payload): void
    {
        $maxBytes = max(1, (int) config('order.limits.max_outbox_payload_bytes'));
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);
        $size = strlen($encoded);

        if ($size > $maxBytes) {
            throw ValidationException::withMessages([
                'items' => ['This order is too large to process. Reduce items or quantities.'],
            ]);
        }
    }
}
