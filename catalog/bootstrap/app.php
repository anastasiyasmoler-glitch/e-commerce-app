<?php

use Ecommerce\Observability\Http\Middleware\RecordHttpMetrics;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
        $middleware->api(prepend: [
            'throttle:catalog-api',
        ]);
        $middleware->validateCsrfTokens(except: [
            'catalog-admin/gateway-login',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isCatalogPublicApi = fn (Request $request): bool => $request->is([
            'categories',
            'categories/*',
            'products',
            'products/*',
            'stores',
            'stores/*',
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->expectsJson() || $isCatalogPublicApi($request),
        );

        $catalogNotFound = function (Request $request, string $message) use ($isCatalogPublicApi): ?JsonResponse {
            if (! $isCatalogPublicApi($request)) {
                return null;
            }

            return response()->json(['message' => $message], 404);
        };

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) use ($catalogNotFound): ?JsonResponse {
            return $catalogNotFound($request, $exception->getMessage() ?: 'Not found.');
        });

        $exceptions->render(function (ModelNotFoundException $exception, Request $request) use ($catalogNotFound): ?JsonResponse {
            return $catalogNotFound($request, 'Not found.');
        });
    })->create();
