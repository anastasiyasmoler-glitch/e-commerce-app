<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:auth-refresh');

Route::middleware(['auth:api', 'auth.access'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
    Route::post('/profile/email-verification', [ProfileController::class, 'sendEmailVerification'])
        ->middleware('throttle:auth-email-verification');
    Route::post('/profile/verify-email', [ProfileController::class, 'verifyEmail'])
        ->middleware('throttle:auth-verify-email');
    Route::delete('/profile', [ProfileController::class, 'destroy']);

    Route::get('/admin/users', [AdminUserController::class, 'index']);
    Route::patch('/admin/users/{user}/analyst', [AdminUserController::class, 'updateAnalyst']);
});

Route::get('/_gateway/staff', [AuthController::class, 'gatewayStaff']);
Route::get('/_gateway/admin', [AuthController::class, 'gatewayAdmin']);
Route::get('/_gateway/customer', [AuthController::class, 'gatewayCustomer']);
