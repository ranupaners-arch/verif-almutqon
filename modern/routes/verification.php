<?php
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\StaffPortalController;
use Illuminate\Support\Facades\Route;
Route::middleware('web')->group(function (): void {
    Route::get('/',VerificationController::class);
    Route::get('/index.php',VerificationController::class)->name('verify');
});

Route::get('/download.php',\App\Http\Controllers\DownloadController::class)->name('download');
Route::any('/api/v1/dokumen.php',\App\Http\Controllers\DocumentApiController::class)->middleware(\App\Http\Middleware\ApiV1::class);

Route::any('/api/v1/staf.php',\App\Http\Controllers\StaffApiController::class)->middleware(\App\Http\Middleware\ApiV1::class);

Route::middleware('web')->group(function (): void {
    Route::view('/staff.php', 'staff.login')->name('staff.login');
    Route::post('/staff.php', [StaffPortalController::class, 'login']);
    Route::get('/dashboard.php', [StaffPortalController::class, 'dashboard'])->name('staff.dashboard');
    Route::get('/assets/avatars/{filename}', [StaffPortalController::class, 'avatarFile'])->where('filename', 'av_[0-9]+_[a-f0-9]{12}\\.(jpg|jpeg|png|webp)')->name('staff.avatar.file');
    Route::get('/profil.php', [StaffPortalController::class, 'profile'])->name('staff.profile');
    Route::post('/profil.php', [StaffPortalController::class, 'profile']);
    Route::post('/api/avatar.php', [StaffPortalController::class, 'avatar'])->name('staff.avatar');
    Route::get('/change_password.php', [StaffPortalController::class, 'changePassword'])->name('staff.password');
    Route::post('/change_password.php', [StaffPortalController::class, 'changePassword']);
    Route::get('/lupa_password.php', [StaffPortalController::class, 'forgotPassword'])->name('staff.recovery');
    Route::post('/lupa_password.php', [StaffPortalController::class, 'forgotPassword']);
    Route::get('/reset_password.php', [StaffPortalController::class, 'resetPassword'])->name('staff.reset');
    Route::post('/reset_password.php', [StaffPortalController::class, 'resetPassword']);
    Route::post('/dashboard.php', [StaffPortalController::class, 'manageDocuments'])->name('staff.documents.manage');
    Route::get('/data_invoice.php', [StaffPortalController::class, 'invoices'])->name('staff.invoices');
    Route::get('/rekap_nomor.php', [StaffPortalController::class, 'numberRecap'])->name('staff.number-recap');
    Route::post('/data_invoice.php', [StaffPortalController::class, 'deleteInvoice'])->name('staff.invoices.delete');
    Route::get('/audit_log.php', [StaffPortalController::class, 'audit'])->name('staff.audit');
    Route::get('/manage_staff.php', [StaffPortalController::class, 'staffManagement'])->name('staff.manage');
    Route::post('/manage_staff.php', [StaffPortalController::class, 'staffManagement'])->name('staff.manage.action');
});
