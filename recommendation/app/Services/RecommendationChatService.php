<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\LlmClient;
use App\Repositories\Contracts\CatalogProductProjectionRepositoryInterface;
use App\Repositories\Contracts\ProductVectorIndexInterface;
use App\Support\ProductAttributeMatcher;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class RecommendationChatService
{
    public function __construct(
        private readonly CatalogProductProjectionRepositoryInterface $projections,
        private readonly ProductVectorIndexInterface $vectors,
        private readonly LlmClient $llm,
        private readonly ChatPromptBuilder $prompts,
        private readonly ChatFilterExtractionService $filterExtraction,
        private readonly ConversationService $conversations,
        private readonly CatalogReadModelProductVerifier $readModelVerifier,
    ) {}

    /**
     * @return array{
     *     conversation_id: string,
     *     answer: string,
     *     extracted_filters: array<string, mixed>,
     *     products: list<array<string, mixed>>
     * }
     */
    public function chat(
        int $userId,
        int $storeId,
        string $message,
        ?string $conversationId,
        int $limit,
    ): array {
        $conversation = $this->conversations->resolveForChat($userId, $storeId, $conversationId);

        $this->conversations->appendMessage($conversation['id'], 'user', $message);

        $priorHistory = $this->conversations->priorMessagesForPrompt($conversation['id']);

        $filters = $this->filterExtraction->extract($message, $priorHistory);
        $filters['store_id'] = $storeId;

        if ($filters['needs_clarification']) {
            $answer = (string) $filters['clarification_question'];

            return $this->finishTurn($conversation['id'], $answer, $filters, []);
        }

        $searchQuery = (string) ($filters['search_query'] ?? '');
        if ($searchQuery === '') {
            return $this->finishTurn(
                $conversation['id'],
                $this->prompts->noMatchAnswer(),
                $filters,
                [],
            );
        }

        try {
            $queryVector = $this->llm->embed($searchQuery, 'RETRIEVAL_QUERY');
        } catch (Throwable $exception) {
            Log::warning('recommendation_chat_embed_failed', [
                'conversation_id' => $conversation['id'],
                'store_id' => $storeId,
                'error' => $exception->getMessage(),
            ]);

            return $this->finishTurn(
                $conversation['id'],
                $this->prompts->embedUnavailableAnswer(),
                $filters,
                [],
            );
        }

        $searchLimit = $this->vectorSearchLimit($limit, $filters);

        try {
            $hits = $this->vectors->searchSimilar(
                $storeId,
                $queryVector,
                $searchLimit,
                (bool) $filters['in_stock_only'],
            );
        } catch (RuntimeException $exception) {
            Log::warning('recommendation_chat_qdrant_failed', [
                'conversation_id' => $conversation['id'],
                'store_id' => $storeId,
                'error' => $exception->getMessage(),
            ]);

            return $this->finishTurn(
                $conversation['id'],
                $this->prompts->embedUnavailableAnswer(),
                $filters,
                [],
            );
        }
        $productIds = array_values(array_unique(array_column($hits, 'product_id')));
        $rows = $this->projections->findPayloadsByStore($storeId, $productIds);
        $rows = $this->readModelVerifier->verify(
            $storeId,
            $rows,
            (bool) $filters['in_stock_only'],
        );
        $products = $this->formatProducts($storeId, $rows, $hits, $filters, $limit);

        $answer = $this->buildAnswer($message, $products, $priorHistory, $conversation['id']);

        return $this->finishTurn($conversation['id'], $answer, $filters, $products);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<array<string, mixed>>  $products
     * @return array{
     *     conversation_id: string,
     *     answer: string,
     *     extracted_filters: array<string, mixed>,
     *     products: list<array<string, mixed>>
     * }
     */
    private function finishTurn(
        string $conversationId,
        string $answer,
        array $filters,
        array $products,
    ): array {
        $this->conversations->appendMessage($conversationId, 'assistant', $answer);

        $this->conversations->touchActivity($conversationId);

        return [
            'conversation_id' => $conversationId,
            'answer' => $answer,
            'extracted_filters' => $filters,
            'products' => $products,
        ];
    }

    /**
     * @param  list<array{
     *     product_id: int,
     *     store_id: int,
     *     payload: array<string, mixed>,
     *     is_published: bool,
     *     in_stock: bool
     * }>  $rows
     * @param  list<array{product_id: int, store_id: int, score: float}>  $hits
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    /**
     * @param  array<string, mixed>  $filters
     */
    private function vectorSearchLimit(int $limit, array $filters): int
    {
        $attributeFilters = is_array($filters['attributes'] ?? null) ? $filters['attributes'] : [];
        $hasPostFilters = $filters['max_price_cents'] !== null
            || $filters['min_price_cents'] !== null
            || $attributeFilters !== [];

        if (! $hasPostFilters) {
            return $limit;
        }

        $multiplier = max(1, (int) config('recommendation.chat.search_overscan_multiplier', 5));
        $cap = max($limit, (int) config('recommendation.chat.search_overscan_max', 50));

        return min($cap, $limit * $multiplier);
    }

    private function formatProducts(int $storeId, array $rows, array $hits, array $filters, int $limit): array
    {
        if ($rows === []) {
            return [];
        }

        $scores = [];
        foreach ($hits as $hit) {
            $scores[$hit['product_id']] = $hit['score'];
        }

        $maxPrice = $filters['max_price_cents'] ?? null;
        $minPrice = $filters['min_price_cents'] ?? null;
        $attributeFilters = is_array($filters['attributes'] ?? null) ? $filters['attributes'] : [];

        $products = $this->mapFilteredProducts($storeId, $rows, $scores, $attributeFilters, $minPrice, $maxPrice);
        if ($products === [] && $attributeFilters !== []) {
            $products = $this->mapFilteredProducts($storeId, $rows, $scores, [], $minPrice, $maxPrice);
        }

        usort($products, static function (array $a, array $b): int {
            return ($b['score'] ?? 0) <=> ($a['score'] ?? 0);
        });

        if (count($products) > $limit) {
            $products = array_slice($products, 0, $limit);
        }

        return $products;
    }

    /**
     * @param  list<array{
     *     product_id: int,
     *     store_id: int,
     *     payload: array<string, mixed>,
     *     is_published: bool,
     *     in_stock: bool
     * }>  $rows
     * @param  array<int, float>  $scores
     * @param  array<string, mixed>  $attributeFilters
     * @return list<array<string, mixed>>
     */
    private function mapFilteredProducts(
        int $storeId,
        array $rows,
        array $scores,
        array $attributeFilters,
        mixed $minPrice,
        mixed $maxPrice,
    ): array {
        $products = [];
        foreach ($rows as $row) {
            $payload = $row['payload'];
            $productAttributes = is_array($payload['attributes'] ?? null) ? $payload['attributes'] : [];
            if (! ProductAttributeMatcher::matches($productAttributes, $attributeFilters)) {
                continue;
            }

            $priceCents = isset($payload['price']) && is_numeric($payload['price'])
                ? (int) $payload['price']
                : null;

            if ($maxPrice !== null && $priceCents !== null && $priceCents > $maxPrice) {
                continue;
            }

            if ($minPrice !== null && $priceCents !== null && $priceCents < $minPrice) {
                continue;
            }

            $slug = isset($payload['slug']) ? (string) $payload['slug'] : '';
            $imagePath = self::resolveImagePath($payload);
            $description = isset($payload['description']) && is_string($payload['description'])
                ? trim($payload['description'])
                : '';
            $sku = isset($payload['sku']) && is_string($payload['sku']) ? trim($payload['sku']) : '';
            $products[] = [
                'product_id' => $row['product_id'],
                'store_id' => $storeId,
                'name' => (string) ($payload['name'] ?? ''),
                'slug' => $slug,
                'sku' => $sku !== '' ? $sku : null,
                'description' => $description !== '' ? $description : null,
                'attributes' => $productAttributes,
                'in_stock' => (bool) $row['in_stock'],
                'price_cents' => $priceCents,
                'score' => $scores[$row['product_id']] ?? null,
                'url' => '/products/'.$row['product_id'],
                'image_url' => self::imagePublicUrl($imagePath),
            ];
        }

        return $products;
    }

    /**
     * @param  list<array<string, mixed>>  $products
     * @param  list<array{role: string, content: string}>  $priorHistory
     */
    private function buildAnswer(string $message, array $products, array $priorHistory, string $conversationId): string
    {
        if ($products === []) {
            return $this->prompts->noMatchAnswer();
        }

        $prompt = $this->prompts->buildAnswerPrompt($message, $products, $priorHistory);

        try {
            return trim($this->llm->generate($prompt));
        } catch (Throwable $exception) {
            Log::warning('recommendation_chat_generate_failed', [
                'conversation_id' => $conversationId,
                'error' => $exception->getMessage(),
            ]);

            return $this->prompts->fallbackAnswer($products);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function resolveImagePath(array $payload): ?string
    {
        foreach (['image', 'image_url'] as $key) {
            if (! isset($payload[$key]) || ! is_string($payload[$key])) {
                continue;
            }

            $trimmed = trim($payload[$key]);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return null;
    }

    private static function imagePublicUrl(?string $imagePath): ?string
    {
        if ($imagePath === null || trim($imagePath) === '') {
            return null;
        }

        $trimmed = trim($imagePath);

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        $base = rtrim((string) config('recommendation.product_images_public_url'), '/');
        $path = ltrim($trimmed, '/');

        if (str_starts_with($path, 'product-images/')) {
            return $base.'/'.substr($path, strlen('product-images/'));
        }

        return $base.'/'.$path;
    }
}
