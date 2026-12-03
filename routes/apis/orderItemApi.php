<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\OrderItemController;

Route::middleware(['auth:sanctum', 'admin'])
    ->prefix('orderItem')
    ->group(function () {
        Route::get('/', [OrderItemController::class, 'index']);

        Route::get('/{id}', [OrderItemController::class, 'show'])
            ->whereNumber('id');
    });