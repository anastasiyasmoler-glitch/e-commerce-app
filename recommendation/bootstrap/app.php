<?php

use App\Http\Middleware\TrustGatewayUser;
use Ecommerce\Observability\Http\Middleware\RecordHttpMetrics;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trusted = (string) env('TRUSTED_PROXIES', '');
        $appEnv = (string) env('APP_ENV', 'production');
        $at = match (true) {
            $trusted === '*' => '*',
            $trusted !== '' => array_values(array_filter(array_map('trim', explode(',', $trusted)))),
            default => in_array($appEnv, ['local', 'testing'], true) ? '*' : [],
        };
        $middleware->trustProxies(
            at: $at,
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->append(RecordHttpMetrics::class);
        $middleware->alias([
            'gateway.user' => TrustGatewayUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('recommendations/*') || $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
