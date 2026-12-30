<?php
use App\Http\Controllers\VerificationController;
use Illuminate\Support\Facades\Route;
Route::get('/',VerificationController::class);
Route::get('/index.php',VerificationController::class)->name('verify');
