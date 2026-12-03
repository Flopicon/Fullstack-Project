<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PaymentController;

Route::middleware('auth:sanctum')
    ->prefix('payment')
    ->group(function () {
        Route::get('/', [PaymentController::class, 'index']);

        Route::get('/{id}', [PaymentController::class, 'show'])
            ->whereNumber('id');
    });