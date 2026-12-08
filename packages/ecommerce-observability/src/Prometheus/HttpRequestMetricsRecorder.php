<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Prometheus;

use Illuminate\Support\Facades\Cache;

final class HttpRequestMetricsRecorder
{
    public const CACHE_KEY = 'prometheus:http_requests_total';

    private static int $cacheBackendFailures = 0;

    public function record(string $method, int $statusCode): void
    {
        try {
            $key = strtoupper($method).':'.(string) $statusCode;

            $counts = Cache::get(self::CACHE_KEY, []);
            if (! is_array($counts)) {
                $counts = [];
            }
            $counts[$key] = (int) ($counts[$key] ?? 0) + 1;
            Cache::put(self::CACHE_KEY, $counts, now()->addDays(7));
        } catch (\Throwable) {
            // Metrics must not break successful responses (e.g. Redis unavailable).
            self::$cacheBackendFailures++;
        }
    }

    public function cacheBackendFailures(): int
    {
        return self::$cacheBackendFailures;
    }
}
