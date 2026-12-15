<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\LlmClient;
use App\Repositories\Contracts\CatalogProductProjectionRepositoryInterface;
use App\Repositories\Contracts\ProductVectorIndexInterface;
use App\Services\ProductEmbeddingTextBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

class EmbedProductJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [5, 15, 45, 120, 300];

    /**
     * @param  array<string, mixed>  $catalogPayload
     */
    public function __construct(
        public int $productId,
        public int $storeId,
        public array $catalogPayload,
    ) {}

    public function handle(
        CatalogProductProjectionRepositoryInterface $projections,
        ProductVectorIndexInterface $vectors,
        ProductEmbeddingTextBuilder $embeddingText,
        LlmClient $llm,
    ): void {
        $text = $embeddingText->fromCatalogPayload($this->catalogPayload);
        if ($text === '') {
            return;
        }

        try {
            $embedding = $llm->embed($text);
            $vectors->upsertProductVector(
                $this->productId,
                $this->storeId,
                $embedding,
                (bool) ($this->catalogPayload['is_published'] ?? false),
                (bool) ($this->catalogPayload['in_stock'] ?? true),
            );
        } catch (Throwable $exception) {
            Log::warning('embed_product_job_failed', [
                'product_id' => $this->productId,
                'store_id' => $this->storeId,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }
}
