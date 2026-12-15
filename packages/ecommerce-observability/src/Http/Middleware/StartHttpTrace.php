<?php

declare(strict_types=1);

namespace Ecommerce\Observability\Http\Middleware;

use Closure;
use Ecommerce\Observability\Tracing\Tracer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StartHttpTrace
{
    public function __construct(
        private readonly Tracer $tracer,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('metrics', 'up')) {
            return $next($request);
        }

        $this->tracer->extractTraceparent($request->headers->get('traceparent'));

        return $this->tracer->run(
            'HTTP '.$request->method().' /'.$request->path(),
            fn (): Response => $next($request),
        );
    }
}