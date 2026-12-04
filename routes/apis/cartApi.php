<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CartController;

Route::middleware('auth:sanctum')
    ->prefix('cart')
    ->group(function () {
        Route::get('/', [CartController::class, 'index']);

        Route::post('/merge', [CartController::class, 'merge']);

        Route::get('/{id}', [CartController::class, 'show'])
            ->whereNumber('id');

        Route::post('/', [CartController::class, 'store']);
    });