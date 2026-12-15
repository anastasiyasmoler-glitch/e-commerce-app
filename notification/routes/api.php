<?php

declare(strict_types=1);
use App\Http\Controllers\NotificationHistoryController;
use Illuminate\Support\Facades\Route;

Route::middleware('gateway.user')->group(function (): void {
    Route::get('/notifications', [NotificationHistoryController::class, 'index']);
    Route::get('/notifications/{id}', [NotificationHistoryController::class, 'show']);
    Route::post('/notifications/{id}/replay', [NotificationHistoryController::class, 'replay']);
});
