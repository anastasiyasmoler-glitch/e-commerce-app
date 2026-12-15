<?php

declare(strict_types=1);

namespace Ecommerce\Observability;

use Ecommerce\Observability\Http\Controllers\OperationalHealthController;
use Ecommerce\Observability\Http\MetricsController;
use Ecommerce\Observability\Http\Middleware\RestrictMetricsToInternalClients;
use Ecommerce\Observability\Prometheus\HttpRequestMetricsRecorder;
use Ecommerce\Observability\Tracing\Tracer;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ObservabilityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/tracing.php', 'tracing');

        $this->app->singleton(HttpRequestMetricsRecorder::class);
        $this->app->singleton(Tracer::class);
    }

    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::get('/healthz', [OperationalHealthController::class, 'healthz']);
        Route::get('/readyz', [OperationalHealthController::class, 'readyz']);
        Route::get('/metrics', [MetricsController::class, '__invoke'])
            ->middleware(RestrictMetricsToInternalClients::class);
    }
}