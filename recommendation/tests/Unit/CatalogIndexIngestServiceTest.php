<?php

namespace Tests\Unit;

use App\Jobs\EmbedProductJob;
use App\Repositories\Contracts\CatalogProductProjectionRepositoryInterface;
use App\Repositories\Contracts\ProductVectorIndexInterface;
use App\Services\CatalogIndexIngestService;
use App\Services\ProductEmbeddingTextBuilder;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class CatalogIndexIngestServiceTest extends TestCase
{
    public function test_product_created_upserts_projection_and_dispatches_embed_job(): void
    {
        Queue::fake();

        $payload = [
            'id' => 42,
            'store_id' => 1,
            'name' => 'Pink sofa',
            'description' => 'Soft fabric',
        ];

        $projections = Mockery::mock(CatalogProductProjectionRepositoryInterface::class);
        $projections->shouldReceive('findStoredPayload')->once()->with(42, 1)->andReturn(null);
        $projections->shouldReceive('upsertFromCatalogEvent')->once()->with($payload);

        $vectors = Mockery::mock(ProductVectorIndexInterface::class);
        $vectors->shouldNotReceive('upsertProductVector');

        $service = new CatalogIndexIngestService(
            $projections,
            $vectors,
            new ProductEmbeddingTextBuilder,
        );
        $service->handle('product.created', $payload);

        Queue::assertPushed(EmbedProductJob::class, function (EmbedProductJob $job) use ($payload): bool {
            return $job->productId === 42
                && $job->storeId === 1
                && $job->catalogPayload === $payload;
        });
    }

    public function test_product_deleted_removes_projection_and_vector(): void
    {
        $projections = Mockery::mock(CatalogProductProjectionRepositoryInterface::class);
        $projections->shouldReceive('deleteByProductAndStore')->once()->with(42, 1);

        $vectors = Mockery::mock(ProductVectorIndexInterface::class);
        $vectors->shouldReceive('deleteProductVector')->once()->with(42, 1);

        $service = new CatalogIndexIngestService(
            $projections,
            $vectors,
            new ProductEmbeddingTextBuilder,
        );
        $service->handle('product.deleted', [
            'id' => 42,
            'store_id' => 1,
        ]);
    }

    public function test_stock_changed_updates_metadata_without_embed(): void
    {
        $projections = Mockery::mock(CatalogProductProjectionRepositoryInterface::class);
        $projections->shouldReceive('syncStockAvailability')
            ->once()
            ->with(42, 1, false, null)
            ->andReturn(['is_published' => true, 'in_stock' => false]);

        $vectors = Mockery::mock(ProductVectorIndexInterface::class);
        $vectors->shouldReceive('updateProductVectorMetadata')
            ->once()
            ->with(42, 1, true, false);
        $vectors->shouldNotReceive('upsertProductVector');

        $service = new CatalogIndexIngestService(
            $projections,
            $vectors,
            new ProductEmbeddingTextBuilder,
        );
        $service->handle('stock.changed', [
            'product_id' => 42,
            'store_id' => 1,
            'quantity' => 0,
            'reserved' => 0,
        ]);
    }

    public function test_product_unpublished_updates_metadata_only(): void
    {
        $projections = Mockery::mock(CatalogProductProjectionRepositoryInterface::class);
        $projections->shouldReceive('syncPublicationFlag')
            ->once()
            ->with(42, 1, false, null)
            ->andReturn(['is_published' => false, 'in_stock' => true]);

        $vectors = Mockery::mock(ProductVectorIndexInterface::class);
        $vectors->shouldReceive('updateProductVectorMetadata')
            ->once()
            ->with(42, 1, false, true);

        $service = new CatalogIndexIngestService(
            $projections,
            $vectors,
            new ProductEmbeddingTextBuilder,
        );
        $service->handle('product.unpublished', [
            'id' => 42,
            'store_id' => 1,
            'is_published' => false,
        ]);
    }

    public function test_product_published_with_full_payload_dispatches_embed_job(): void
    {
        Queue::fake();

        $payload = [
            'id' => 42,
            'store_id' => 1,
            'name' => 'Pink sofa',
            'is_published' => true,
            'in_stock' => true,
        ];

        $projections = Mockery::mock(CatalogProductProjectionRepositoryInterface::class);
        $projections->shouldReceive('findStoredPayload')->once()->with(42, 1)->andReturn(null);
        $projections->shouldReceive('upsertFromCatalogEvent')->once()->with($payload);

        $vectors = Mockery::mock(ProductVectorIndexInterface::class);
        $vectors->shouldNotReceive('upsertProductVector');

        $service = new CatalogIndexIngestService(
            $projections,
            $vectors,
            new ProductEmbeddingTextBuilder,
        );
        $service->handle('product.published', $payload);

        Queue::assertPushed(EmbedProductJob::class);
    }

    public function test_reindex_from_projections_dispatches_embed_jobs(): void
    {
        Queue::fake();

        $rows = [
            [
                'product_id' => 10,
                'store_id' => 2,
                'is_published' => true,
                'in_stock' => true,
                'payload' => [
                    'name' => 'Dining table',
                    'description' => 'Oak extendable',
                ],
            ],
            [
                'product_id' => 11,
                'store_id' => 2,
                'is_published' => false,
                'in_stock' => false,
                'payload' => [
                    'name' => 'Stool',
                    'description' => 'Bar height',
                ],
            ],
        ];

        $projections = Mockery::mock(CatalogProductProjectionRepositoryInterface::class);
        $projections->shouldReceive('allForReindex')
            ->once()
            ->with(2)
            ->andReturn($rows);
        $projections->shouldReceive('findStoredPayload')->twice()->andReturn(null);
        $projections->shouldReceive('upsertFromCatalogEvent')->twice();

        $vectors = Mockery::mock(ProductVectorIndexInterface::class);
        $vectors->shouldNotReceive('upsertProductVector');

        $service = new CatalogIndexIngestService(
            $projections,
            $vectors,
            new ProductEmbeddingTextBuilder,
        );

        $stats = $service->reindexFromProjections(2);

        $this->assertSame([
            'processed' => 2,
            'vectors_indexed' => 2,
            'vector_failures' => 0,
        ], $stats);
        Queue::assertPushed(EmbedProductJob::class, 2);
    }

    public function test_product_updated_skips_embed_when_embedding_text_unchanged(): void
    {
        Queue::fake();

        $payload = [
            'id' => 42,
            'store_id' => 1,
            'name' => 'Pink sofa',
            'description' => 'Soft fabric',
            'is_published' => true,
            'in_stock' => true,
        ];

        $projections = Mockery::mock(CatalogProductProjectionRepositoryInterface::class);
        $projections->shouldReceive('findStoredPayload')->once()->with(42, 1)->andReturn([
            'id' => 42,
            'store_id' => 1,
            'name' => 'Pink sofa',
            'description' => 'Soft fabric',
            'is_published' => true,
            'in_stock' => true,
        ]);
        $projections->shouldReceive('upsertFromCatalogEvent')->once()->with($payload);

        $vectors = Mockery::mock(ProductVectorIndexInterface::class);
        $vectors->shouldReceive('updateProductVectorMetadata')->once()->with(42, 1, true, true);
        $vectors->shouldNotReceive('upsertProductVector');

        $service = new CatalogIndexIngestService(
            $projections,
            $vectors,
            new ProductEmbeddingTextBuilder,
        );
        $service->handle('product.updated', $payload);

        Queue::assertNothingPushed();
    }

    public function test_unknown_topic_is_ignored(): void
    {
        $projections = Mockery::mock(CatalogProductProjectionRepositoryInterface::class);
        $projections->shouldNotReceive('upsertFromCatalogEvent');
        $projections->shouldNotReceive('deleteByProductAndStore');
        $projections->shouldNotReceive('syncStockAvailability');
        $projections->shouldNotReceive('syncPublicationFlag');

        $vectors = Mockery::mock(ProductVectorIndexInterface::class);
        $vectors->shouldNotReceive('upsertProductVector');
        $vectors->shouldNotReceive('deleteProductVector');
        $vectors->shouldNotReceive('updateProductVectorMetadata');

        $service = new CatalogIndexIngestService(
            $projections,
            $vectors,
            new ProductEmbeddingTextBuilder,
        );
        $service->handle('category.updated', [
            'id' => 42,
            'store_id' => 1,
        ]);
    }
}
