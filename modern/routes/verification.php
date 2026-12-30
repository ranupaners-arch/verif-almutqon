<?php
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;
Route::get('/',VerificationController::class);
Route::get('/index.php',VerificationController::class)->name('verify');

Route::get('/download.php',\App\Http\Controllers\DownloadController::class)->name('download');
Route::any('/api/v1/dokumen.php',\App\Http\Controllers\DocumentApiController::class)->middleware(\App\Http\Middleware\ApiV1::class);

Route::any('/api/v1/staf.php',\App\Http\Controllers\StaffApiController::class)->middleware(\App\Http\Middleware\ApiV1::class);
