<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SkinClassificationController;

Route::get('/skin-types', [
    SkinClassificationController::class,
    'skinTypes'
]);

Route::get('/skin-concerns', [
    SkinClassificationController::class,
    'skinConcerns'
]);