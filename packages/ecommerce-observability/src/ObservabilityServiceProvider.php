<?php

declare(strict_types=1);

namespace Ecommerce\Observability;

use Ecommerce\Observability\Prometheus\HttpRequestMetricsRecorder;
use Ecommerce\Observability\Tracing\Tracer;
use Illuminate\Support\ServiceProvider;

class ObservabilityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HttpRequestMetricsRecorder::class);
        $this->app->singleton(Tracer::class);
    }
}