<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImageController;

// Public storefront routes
Route::prefix('product')->group(function () {
    Route::get('/', [ProductController::class, 'index']);
    Route::get('/{id}', [ProductController::class, 'show']);
});

// Public product image access
Route::get(
    '/product-images/{filename}',
    [ProductImageController::class, 'show']
);

// Protected admin routes
Route::middleware(['auth:sanctum', 'admin'])
    ->prefix('admin/products')
    ->group(function () {
        Route::get('/', [ProductController::class, 'adminIndex']);
        Route::get('/{id}', [ProductController::class, 'adminShow']);

        Route::post('/', [ProductController::class, 'store']);
        Route::put('/{id}', [ProductController::class, 'update']);

        Route::patch('/{id}/archive', [ProductController::class, 'archive']);
        Route::patch('/{id}/restore', [ProductController::class, 'restore']);

        Route::post('/{id}/image', [ProductImageController::class, 'store'])
            ->whereNumber('id')
            ->middleware('throttle:20,1');
    });