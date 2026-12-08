<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Http\Middleware;

use Closure;
use Ecommerce\Observability\Prometheus\HttpRequestMetricsRecorder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordHttpMetrics
{
    public function __construct(
        private readonly HttpRequestMetricsRecorder $recorder,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->is('metrics', 'up')) {
            return $response;
        }

        $this->recorder->record($request->getMethod(), $response->getStatusCode());

        return $response;
    }
}