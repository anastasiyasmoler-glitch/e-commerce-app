<?php

declare(strict_types=1);

use App\Http\Controllers\CatalogAdminGatewayLoginController;
use App\Http\Middleware\TrustGatewayAdmin;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

Route::middleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    TrustGatewayAdmin::class,
])->post('/catalog-admin/gateway-login', [CatalogAdminGatewayLoginController::class, 'store']);

Route::get('/docs', function () {
    return response()->file(public_path('docs/index.html'));
});

Route::get('/docs/openapi.yaml', function () {
    return response()->file(base_path('docs/openapi.yaml'), [
        'Content-Type' => 'application/yaml',
    ]);
});
