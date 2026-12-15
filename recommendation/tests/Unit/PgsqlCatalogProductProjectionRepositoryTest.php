<?php

namespace Tests\Unit;

use App\Repositories\PgsqlCatalogProductProjectionRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PgsqlCatalogProductProjectionRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_publication_skips_stale_catalog_version(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL projection tests require pgsql.');
        }

        $this->createProjectionRow(6, 1, 300, true);

        $repository = new PgsqlCatalogProductProjectionRepository;
        $result = $repository->syncPublicationFlag(6, 1, false, 100);

        $this->assertNull($result);

        $row = DB::table('catalog_product_projections')
            ->where('product_id', 6)
            ->where('store_id', 1)
            ->first();

        $this->assertTrue((bool) $row->is_published);
    }

    public function test_upsert_skips_stale_catalog_version(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL projection tests require pgsql.');
        }

        $this->createProjectionRow(5, 1, 200, true);

        $repository = new PgsqlCatalogProductProjectionRepository;
        $repository->upsertFromCatalogEvent([
            'id' => 5,
            'store_id' => 1,
            'name' => 'Stale update',
            'catalog_version' => 100,
            'is_published' => true,
            'in_stock' => false,
        ]);

        $row = DB::table('catalog_product_projections')
            ->where('product_id', 5)
            ->where('store_id', 1)
            ->first();

        $this->assertNotNull($row);
        $payload = json_decode((string) $row->payload, true);
        $this->assertSame(200, $payload['catalog_version'] ?? null);
        $this->assertTrue($row->in_stock);
    }

    private function createProjectionRow(int $productId, int $storeId, int $catalogVersion, bool $inStock): void
    {
        $payload = [
            'id' => $productId,
            'store_id' => $storeId,
            'name' => 'Original',
            'catalog_version' => $catalogVersion,
            'is_published' => true,
            'in_stock' => $inStock,
        ];
        $now = now();

        DB::table('catalog_product_projections')->insert([
            'product_id' => $productId,
            'store_id' => $storeId,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'is_published' => true,
            'in_stock' => $inStock,
            'indexed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
