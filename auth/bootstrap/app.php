<?php

use App\Exceptions\AuthTokenStoreUnavailableException;
use App\Exceptions\InvalidRefreshTokenException;
use App\Http\Middleware\RequireAccessToken;
use Ecommerce\Observability\Http\Middleware\RecordHttpMetrics;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Tymon\JWTAuth\Exceptions\JWTException;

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
            'auth.access' => RequireAccessToken::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isJwtJson = function (Request $request): bool {
            return $request->expectsJson()
                || $request->is([
                    'login',
                    'register',
                    'refresh',
                    'logout',
                    'me',
                    'profile',
                    'profile/*',
                    'admin/*',
                    '_gateway/*',
                ]);
        };

        $exceptions->shouldRenderJsonWhen($isJwtJson);

        $exceptions->render(function (InvalidRefreshTokenException $e) {
            return response()->json(['message' => $e->getMessage()], 401);
        });

        $exceptions->render(function (AuthTokenStoreUnavailableException $e, Request $request) use ($isJwtJson) {
            if ($isJwtJson($request)) {
                return response()->json(['message' => $e->getMessage()], 503);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isJwtJson) {
            if ($isJwtJson($request)) {
                return response()->json(['message' => $e->getMessage() ?: 'Unauthenticated.'], 401);
            }
        });

        $exceptions->render(function (JWTException $e, Request $request) use ($isJwtJson) {
            if ($isJwtJson($request)) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });
    })->create();
