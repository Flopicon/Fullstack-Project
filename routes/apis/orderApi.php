<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\OrderController;

Route::middleware('auth:sanctum')
    ->prefix('orders')
    ->group(function () {
        Route::get('/', [OrderController::class, 'index']);

        Route::get('/{id}', [OrderController::class, 'show'])
            ->whereNumber('id');
    });