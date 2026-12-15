<?php

namespace Tests\Unit;

use App\Models\ProductSnapshot;
use App\Services\ProductSnapshotSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSnapshotSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_created_upserts_snapshot(): void
    {
        $service = $this->app->make(ProductSnapshotSyncService::class);

        $service->handle('product.created', [
            'id' => 501,
            'store_id' => 3,
            'name' => 'Desk',
            'sku' => 'DSK-1',
            'price' => 19900,
        ]);

        $this->assertDatabaseHas('product_snapshots', [
            'product_id' => 501,
            'store_id' => 3,
            'name' => 'Desk',
            'sku' => 'DSK-1',
            'price_cents' => 19900,
            'is_published' => false,
        ]);
    }

    public function test_product_updated_overwrites_existing_snapshot(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 9,
            'store_id' => 1,
            'name' => 'Old name',
            'sku' => null,
            'price_cents' => 100,
        ]);

        $service = $this->app->make(ProductSnapshotSyncService::class);

        $service->handle('product.updated', [
            'id' => 9,
            'store_id' => 1,
            'name' => 'New name',
            'sku' => 'X',
            'price' => 250,
        ]);

        $this->assertSame('New name', ProductSnapshot::query()->find(9)?->name);
        $this->assertSame(250, ProductSnapshot::query()->find(9)?->price_cents);
    }

    public function test_stale_product_updated_is_ignored_when_catalog_version_is_older(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 11,
            'store_id' => 1,
            'name' => 'Fresh',
            'sku' => null,
            'price_cents' => 500,
            'is_published' => true,
            'catalog_version' => 200,
        ]);

        $service = $this->app->make(ProductSnapshotSyncService::class);

        $service->handle('product.updated', [
            'id' => 11,
            'store_id' => 1,
            'name' => 'Stale overwrite',
            'price' => 1,
            'catalog_version' => 100,
        ]);

        $snapshot = ProductSnapshot::query()->find(11);
        $this->assertSame('Fresh', $snapshot?->name);
        $this->assertSame(500, $snapshot?->price_cents);
        $this->assertSame(200, $snapshot?->catalog_version);
    }

    public function test_product_deleted_removes_snapshot(): void
    {
        ProductSnapshot::query()->create([
            'product_id' => 88,
            'store_id' => 1,
            'name' => 'Gone',
            'sku' => null,
            'price_cents' => 10,
            'is_published' => true,
        ]);

        $service = $this->app->make(ProductSnapshotSyncService::class);
        $service->handle('product.deleted', ['id' => 88]);

        $this->assertDatabaseMissing('product_snapshots', ['product_id' => 88]);
    }
}
