<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Http;

use Ecommerce\Observability\Prometheus\HttpRequestMetricsRecorder;
use Ecommerce\Observability\Prometheus\PrometheusLabel;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class MetricsController
{
    public function __invoke(HttpRequestMetricsRecorder $recorder): Response
    {
        $service = PrometheusLabel::sanitize((string) config('app.name', 'app'));
        try {
            $counts = Cache::get(HttpRequestMetricsRecorder::CACHE_KEY, []);
        } catch (\Throwable) {
            $counts = [];
        }
        if (! is_array($counts)) {
            $counts = [];
        }

        $lines = [
            '# HELP app_up 1 if this service can serve Prometheus metrics.',
            '# TYPE app_up gauge',
            'app_up{service="'.$service.'"} 1',
            '# HELP app_memory_bytes PHP memory in use.',
            '# TYPE app_memory_bytes gauge',
            'app_memory_bytes{service="'.$service.'"} '.memory_get_usage(true),
            '# HELP metrics_cache_backend_failures_total Cache store errors while recording HTTP metrics (per PHP worker).',
            '# TYPE metrics_cache_backend_failures_total counter',
            'metrics_cache_backend_failures_total{service="'.$service.'"} '.$recorder->cacheBackendFailures(),
            '# HELP http_requests_total HTTP requests handled by this process group.',
            '# TYPE http_requests_total counter',
        ];

        foreach ($counts as $key => $value) {
            if (! is_string($key) || ! str_contains($key, ':')) {
                continue;
            }
            [$method, $status] = explode(':', $key, 2);
            $lines[] = sprintf(
                'http_requests_total{service="%s",method="%s",status="%s"} %d',
                $service,
                PrometheusLabel::sanitize($method),
                PrometheusLabel::sanitize($status),
                (int) $value,
            );
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }
}
