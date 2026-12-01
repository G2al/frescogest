<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AccountDeliveryDocumentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PromotionCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1')->middleware('store.open')->group(function (): void {
    Route::get('csrf-token', fn () => response()->json([
        'data' => ['csrf_token' => csrf_token()],
    ]));

    Route::prefix('auth')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
        Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');

        Route::middleware('auth:customer')->group(function (): void {
            Route::get('user', [AuthController::class, 'user']);
            Route::post('logout', [AuthController::class, 'logout']);
        });
    });

    Route::prefix('catalog')->group(function (): void {
        Route::get('categories', [CatalogController::class, 'categories']);
        Route::get('producers', [CatalogController::class, 'producers']);
        Route::get('filters', [CatalogController::class, 'filters']);
        Route::get('products', [CatalogController::class, 'products']);
        Route::get('products/{slug}', [CatalogController::class, 'product']);
    });

    Route::get('promotions/sticker', [PromotionCodeController::class, 'sticker'])
        ->middleware('throttle:60,1');

    Route::middleware(['auth:customer', 'active', 'customer'])->group(function (): void {
        Route::get('profile', [ProfileController::class, 'show']);
        Route::patch('profile', [ProfileController::class, 'update']);
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/commercial-terms', [OrderController::class, 'commercialTerms']);
        Route::post('promotions/validate', [PromotionCodeController::class, 'validate'])->middleware('throttle:30,1');
        Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:20,1');
        Route::get('orders/{orderNumber}', [OrderController::class, 'show']);
        Route::get('account/report', [AccountController::class, 'report']);
        Route::get('account/deliveries/{document}', AccountDeliveryDocumentController::class);
    });
});
