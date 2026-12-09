<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\KafkaPublisherInterface;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Coalesces product Kafka facts until the surrounding DB transaction commits (CATA-5, CATA-8).
 */
final class DeferredProductEventPublisher
{
    /** @var array<int, true> */
    private array $createdProductIds = [];

    /** @var array<int, true> */
    private array $updatedProductIds = [];

    /** @var array<int, array<string, true>> */
    private array $lifecycleTopicsByProduct = [];

    private bool $flushRegistered = false;

    public function __construct(
        private readonly KafkaPublisherInterface $kafka,
    ) {}

    public function deferCreated(int $productId): void
    {
        $this->createdProductIds[$productId] = true;
        unset($this->updatedProductIds[$productId]);
        $this->registerFlush();
    }

    public function deferUpdated(int $productId): void
    {
        if (isset($this->createdProductIds[$productId])) {
            return;
        }

        $this->updatedProductIds[$productId] = true;
        $this->registerFlush();
    }

    public function deferLifecycle(int $productId, string $topic): void
    {
        $this->lifecycleTopicsByProduct[$productId][$topic] = true;
        $this->registerFlush();
    }

    private function registerFlush(): void
    {
        if ($this->flushRegistered) {
            return;
        }

        $this->flushRegistered = true;
        DB::afterCommit(function (): void {
            $this->flush();
        });
    }

    private function flush(): void
    {
        $created = $this->createdProductIds;
        $updated = array_diff_key($this->updatedProductIds, $created);
        $lifecycle = $this->lifecycleTopicsByProduct;

        $this->createdProductIds = [];
        $this->updatedProductIds = [];
        $this->lifecycleTopicsByProduct = [];
        $this->flushRegistered = false;

        foreach (array_keys($created) as $productId) {
            $product = $this->loadProduct($productId);
            if ($product === null) {
                continue;
            }

            $this->kafka->publish('product.created', ProductEventPayload::full($product));
            if ($product->is_published) {
                $this->kafka->publish('product.published', ProductEventPayload::full($product));
            }

            unset($lifecycle[$productId]['product.published']);
            if (($lifecycle[$productId] ?? []) === []) {
                unset($lifecycle[$productId]);
            }
        }

        foreach ($lifecycle as $productId => $topics) {
            $product = $this->loadProduct((int) $productId);
            if ($product === null) {
                continue;
            }

            if (isset($topics['product.published'])) {
                $this->kafka->publish('product.published', ProductEventPayload::full($product));
            }

            if (isset($topics['product.unpublished'])) {
                $this->kafka->publish('product.unpublished', ProductEventPayload::unpublished($product));
            }
        }

        foreach (array_keys($updated) as $productId) {
            $product = $this->loadProduct($productId);
            if ($product === null || ! $product->is_published) {
                continue;
            }

            $this->kafka->publish('product.updated', ProductEventPayload::full($product));
        }
    }

    private function loadProduct(int $productId): ?Product
    {
        return Product::query()
            ->with(['stock', 'attributeValues.attribute'])
            ->find($productId);
    }
}
