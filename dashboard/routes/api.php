<?php

use App\Http\Controllers\ProcessingController;
use Illuminate\Support\Facades\Route;

Route::post('/processing', [ProcessingController::class, 'report']);
Route::get('/activity', [ProcessingController::class, 'activity']);
