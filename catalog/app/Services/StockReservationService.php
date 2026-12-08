<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\KafkaPublisherInterface;
use App\Exceptions\Stock\InsufficientStockException;
use App\Exceptions\Stock\InvalidReservationItemException;
use App\Exceptions\Stock\ReservationConflictException;
use App\Models\Product;
use App\Models\StockReservation;
use App\Repositories\Contracts\StockRepositoryInterface;
use App\Support\StockReservationFailure;
use Illuminate\Support\Facades\DB;
use Throwable;

class StockReservationService
{
    public function __construct(
        private readonly KafkaPublisherInterface $kafka,
        private readonly StockRepositoryInterface $stocks,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $topic, array $payload): void
    {
        if ($topic === 'order.created') {
            $this->reserve($payload);

            return;
        }

        if ($topic === 'stock.release_requested') {
            $this->release($payload);

            return;
        }

        if ($topic === 'stock.commit_requested') {
            $this->commit($payload);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function reserve(array $payload): void
    {
        $orderId = $payload['order_id'] ?? null;
        $items = $payload['items'] ?? [];

        if (! is_array($items) || $items === [] || $orderId === null || ! is_numeric($orderId)) {
            $this->publishReservationFailed($orderId, 'invalid_payload', 'validation');

            return;
        }

        $orderId = (int) $orderId;

        try {
            DB::transaction(function () use ($items, $orderId): void {
                $didReserve = false;

                foreach ($items as $item) {
                    $productId = (int) ($item['product_id'] ?? 0);
                    $storeId = (int) ($item['store_id'] ?? 0);
                    $qty = (int) ($item['quantity'] ?? 0);

                    if ($productId < 1 || $storeId < 1 || $qty < 1) {
                        throw new InvalidReservationItemException('invalid_item');
                    }

                    $published = Product::query()
                        ->whereKey($productId)
                        ->where('store_id', $storeId)
                        ->where('is_published', true)
                        ->exists();

                    if (! $published) {
                        throw new InsufficientStockException('unpublished_or_missing');
                    }

                    $reservation = StockReservation::query()
                        ->where('order_id', $orderId)
                        ->where('product_id', $productId)
                        ->where('store_id', $storeId)
                        ->lockForUpdate()
                        ->first();

                    if ($reservation !== null) {
                        if ($reservation->status === StockReservation::STATUS_RELEASED) {
                            throw new InsufficientStockException('released_reservation');
                        }

                        if ((int) $reservation->quantity !== $qty) {
                            throw new ReservationConflictException('reservation_conflict');
                        }

                        continue;
                    }

                    $didReserve = true;

                    $stock = $this->stocks->lockForUpdate($productId, $storeId);
                    $available = $stock === null ? 0 : ($stock->quantity - $stock->reserved);

                    if ($stock === null || $available < $qty) {
                        throw new InsufficientStockException('not_enough_available');
                    }

                    $stock->reserved += $qty;
                    $this->stocks->save($stock);

                    StockReservation::query()->create([
                        'order_id' => $orderId,
                        'product_id' => $productId,
                        'store_id' => $storeId,
                        'quantity' => $qty,
                        'status' => StockReservation::STATUS_ACTIVE,
                    ]);
                }

                if ($didReserve) {
                    $this->kafka->publish('stock.reserved', ['order_id' => $orderId]);
                }
            });
        } catch (InsufficientStockException|InvalidReservationItemException|ReservationConflictException $exception) {
            $failure = StockReservationFailure::fromThrowable($exception);
            $this->publishReservationFailed($orderId, $failure['reason'], $failure['failure_kind']);
        } catch (Throwable $exception) {
            report($exception);

            throw $exception;
        }
    }

    private function publishReservationFailed(int $orderId, string $reason, string $failureKind): void
    {
        $this->kafka->publish('stock.reservation_failed', [
            'order_id' => $orderId,
            'reason' => $reason,
            'failure_kind' => $failureKind,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function commit(array $payload): void
    {
        $orderId = $payload['order_id'] ?? null;
        $items = $payload['items'] ?? [];
        if (! is_array($items) || $items === [] || $orderId === null || ! is_numeric($orderId)) {
            return;
        }

        $orderId = (int) $orderId;

        DB::transaction(function () use ($items, $orderId): void {
            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $storeId = (int) ($item['store_id'] ?? 0);

                if ($productId < 1 || $storeId < 1) {
                    continue;
                }

                $reservation = StockReservation::query()
                    ->where('order_id', $orderId)
                    ->where('product_id', $productId)
                    ->where('store_id', $storeId)
                    ->lockForUpdate()
                    ->first();

                if ($reservation === null || $reservation->status !== StockReservation::STATUS_ACTIVE) {
                    continue;
                }

                $qty = (int) $reservation->quantity;
                $stock = $this->stocks->lockForUpdate($productId, $storeId);

                if ($stock !== null && $qty > 0) {
                    $stock->reserved = max(0, $stock->reserved - $qty);
                    $stock->quantity = max(0, $stock->quantity - $qty);
                    $this->stocks->save($stock);
                }

                $reservation->status = StockReservation::STATUS_COMMITTED;
                $reservation->save();
            }
        });
    }

    public function release(array $payload): void
    {
        $orderId = $payload['order_id'] ?? null;
        $items = $payload['items'] ?? [];
        if (! is_array($items) || $items === [] || $orderId === null || ! is_numeric($orderId)) {
            return;
        }

        $orderId = (int) $orderId;

        DB::transaction(function () use ($items, $orderId): void {
            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);
                $storeId = (int) ($item['store_id'] ?? 0);

                if ($productId < 1 || $storeId < 1) {
                    continue;
                }

                $reservation = StockReservation::query()
                    ->where('order_id', $orderId)
                    ->where('product_id', $productId)
                    ->where('store_id', $storeId)
                    ->lockForUpdate()
                    ->first();

                if ($reservation === null || $reservation->status === StockReservation::STATUS_RELEASED) {
                    continue;
                }

                $qty = (int) $reservation->quantity;
                $stock = $this->stocks->lockForUpdate($productId, $storeId);

                if ($reservation->status === StockReservation::STATUS_COMMITTED) {
                    if ($stock !== null && $qty > 0) {
                        $stock->quantity += $qty;
                        $this->stocks->save($stock);
                    }

                    $reservation->status = StockReservation::STATUS_RELEASED;
                    $reservation->save();

                    continue;
                }

                if ($stock === null || $qty < 1) {
                    $reservation->status = StockReservation::STATUS_RELEASED;
                    $reservation->save();

                    continue;
                }

                $stock->reserved = max(0, $stock->reserved - $qty);
                $this->stocks->save($stock);

                $reservation->status = StockReservation::STATUS_RELEASED;
                $reservation->save();
            }
        });
    }
}
