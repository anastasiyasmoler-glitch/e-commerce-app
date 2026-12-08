<?php

declare(strict_types=1);
use App\Http\Controllers\OrderController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/up', fn () => response()->json(['status' => 'ok']));

Route::post('/webhooks/stripe', [StripeWebhookController::class, 'handle']);

Route::middleware('gateway.user')->group(function (): void {
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show'])->whereNumber('order');
    Route::get('/orders/{order}/payment', [OrderController::class, 'payment'])->whereNumber('order');
    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:order-create');
    Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel'])->whereNumber('order');
    Route::post('/orders/{order}/ship', [OrderController::class, 'ship'])->whereNumber('order');
    Route::post('/orders/{order}/complete', [OrderController::class, 'complete'])->whereNumber('order');
});
