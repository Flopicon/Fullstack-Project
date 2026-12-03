<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CartItemController;

Route::middleware('auth:sanctum')
    ->prefix('cartItem')
    ->group(function () {
        Route::get('/', [CartItemController::class, 'index']);

        Route::get('/{id}', [CartItemController::class, 'show'])
            ->whereNumber('id');

        Route::post('/', [CartItemController::class, 'store']);

        Route::put('/{id}', [CartItemController::class, 'update'])
            ->whereNumber('id');

        Route::delete('/{id}', [CartItemController::class, 'destroy'])
            ->whereNumber('id');
    });