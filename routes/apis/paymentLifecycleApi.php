<?php

use App\Http\Controllers\PaymentLifecycleController;
use App\Http\Controllers\PaymentReceiptController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::post(
        '/orders/{id}/payment/submit',
        [PaymentLifecycleController::class, 'submit']
    )->whereNumber('id');

    Route::get(
        '/orders/{id}/payment/receipt',
        [PaymentReceiptController::class, 'download']
    )->whereNumber('id');

    Route::post(
        '/orders/{id}/cancel',
        [PaymentLifecycleController::class, 'cancel']
    )->whereNumber('id');
});

Route::middleware(['auth:sanctum', 'admin'])
    ->prefix('admin/orders')
    ->group(function () {
        Route::post(
            '/{id}/payment/verify',
            [PaymentLifecycleController::class, 'verify']
        )->whereNumber('id');

        Route::post(
            '/{id}/payment/reject',
            [PaymentLifecycleController::class, 'reject']
        )->whereNumber('id');

        Route::patch(
            '/{id}/status',
            [PaymentLifecycleController::class, 'updateStatus']
        )->whereNumber('id');

        Route::post(
            '/{id}/cancel',
            [PaymentLifecycleController::class, 'cancel']
        )->whereNumber('id');

        Route::post(
            '/{id}/payment/refund',
            [PaymentLifecycleController::class, 'refund']
        )->whereNumber('id');
    });