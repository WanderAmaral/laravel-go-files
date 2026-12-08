<?php

use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'dashboard')->name('dashboard');
Route::post('/uploads', UploadController::class)->name('uploads.store');
