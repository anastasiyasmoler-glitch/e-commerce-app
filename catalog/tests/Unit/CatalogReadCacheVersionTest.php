<?php

namespace Tests\Unit;

use App\Services\CatalogReadService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CatalogReadCacheVersionTest extends TestCase
{
    public function test_first_store_invalidation_bumps_listing_cache_version(): void
    {
        Cache::flush();

        $service = $this->app->make(CatalogReadService::class);

        $service->invalidateStore(7);

        $this->assertSame(2, (int) Cache::get('catalog:store:7:v'));
    }
}
