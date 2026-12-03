<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AddressController;

Route::middleware('auth:sanctum')->prefix('address')->group(function () {
    Route::get('/', [AddressController::class, 'index']);
    Route::get('/{id}', [AddressController::class, 'show'])->whereNumber('id');
    Route::post('/', [AddressController::class, 'store']);
    Route::put('/{id}', [AddressController::class, 'update'])->whereNumber('id');
    Route::delete('/{id}', [AddressController::class, 'destroy'])->whereNumber('id');
});
