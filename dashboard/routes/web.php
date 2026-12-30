<?php

use App\Http\Controllers\BatchReportController;
use App\Http\Controllers\ProcessingController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'dashboard')->name('dashboard');
Route::post('/uploads', UploadController::class)->name('uploads.store');
Route::post('/batches/{batch}/cancel', [ProcessingController::class, 'cancel'])->whereUuid('batch');
Route::get('/batches/{batch}/report', BatchReportController::class)->whereUuid('batch');
