<?php

use App\Http\Controllers\PaymentLifecycleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::post(
        '/orders/{id}/payment/submit',
        [PaymentLifecycleController::class, 'submit']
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
    });