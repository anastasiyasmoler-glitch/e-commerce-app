<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/docs');

Route::get('/docs', function () {
    return response()->file(public_path('docs/index.html'));
});

Route::get('/docs/openapi.yaml', function () {
    return response()->file(base_path('docs/openapi.yaml'), [
        'Content-Type' => 'application/yaml',
    ]);
});
