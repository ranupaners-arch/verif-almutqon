<?php
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\StaffPortalController;
use Illuminate\Support\Facades\Route;
Route::get('/',VerificationController::class);
Route::get('/index.php',VerificationController::class)->name('verify');

Route::get('/download.php',\App\Http\Controllers\DownloadController::class)->name('download');
Route::any('/api/v1/dokumen.php',\App\Http\Controllers\DocumentApiController::class)->middleware(\App\Http\Middleware\ApiV1::class);

Route::any('/api/v1/staf.php',\App\Http\Controllers\StaffApiController::class)->middleware(\App\Http\Middleware\ApiV1::class);

Route::middleware('web')->group(function (): void {
    Route::view('/staff.php', 'staff.login')->name('staff.login');
    Route::post('/staff.php', [StaffPortalController::class, 'login']);
    Route::get('/dashboard.php', [StaffPortalController::class, 'dashboard'])->name('staff.dashboard');
    Route::post('/dashboard.php', [StaffPortalController::class, 'manageDocuments'])->name('staff.documents.manage');
    Route::get('/data_invoice.php', [StaffPortalController::class, 'invoices'])->name('staff.invoices');
    Route::post('/data_invoice.php', [StaffPortalController::class, 'deleteInvoice'])->name('staff.invoices.delete');
    Route::get('/audit_log.php', [StaffPortalController::class, 'audit'])->name('staff.audit');
    Route::get('/manage_staff.php', [StaffPortalController::class, 'staffManagement'])->name('staff.manage');
    Route::post('/manage_staff.php', [StaffPortalController::class, 'staffManagement'])->name('staff.manage.action');
});
