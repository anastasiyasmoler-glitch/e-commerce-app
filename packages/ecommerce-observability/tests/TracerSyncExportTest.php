<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Tests;

use Ecommerce\Observability\Tracing\Tracer;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\TestCase;

class TracerSyncExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = new Application(dirname(__DIR__));
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);

        $app->singleton('config', fn (): Repository => new Repository([
            'tracing' => [
                'endpoint' => 'http://jaeger:4318',
                'service_name' => 'test',
                'sync_export' => false,
            ],
        ]));
        $app->singleton(HttpFactory::class, fn (): HttpFactory => new HttpFactory);
        $app->boot();
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();

        parent::tearDown();
    }

    public function test_flush_skips_http_when_sync_export_is_disabled(): void
    {
        Http::fake();

        $tracer = new Tracer;
        $tracer->run('HTTP GET /health', function (): string {
            return 'ok';
        });

        Http::assertNothingSent();
        $this->assertFalse($tracer->exportEnabled());
    }

    public function test_flush_posts_when_sync_export_is_enabled(): void
    {
        Config::set('tracing.sync_export', true);
        Http::fake();

        $tracer = new Tracer;
        $tracer->run('HTTP GET /orders', function (): string {
            return 'ok';
        });

        Http::assertSentCount(1);
        $this->assertTrue($tracer->exportEnabled());
    }
}
