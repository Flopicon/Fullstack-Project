<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BrandController;

Route::prefix('brands')->group(function () {
    Route::get('/', [BrandController::class, 'index']);
    Route::get('/{id}', [BrandController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'admin'])
    ->prefix('admin/brands')
    ->group(function () {
        Route::post('/', [BrandController::class, 'store']);
        Route::put('/{id}', [BrandController::class, 'update']);
        Route::delete('/{id}', [BrandController::class, 'destroy']);
    });