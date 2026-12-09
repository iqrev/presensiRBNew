<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboard;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\FaceReferenceController;
use App\Http\Controllers\Admin\OfficeLocationController;
use App\Http\Controllers\Admin\SystemSettingController;
use App\Http\Controllers\Admin\LeaveRequestController as AdminLeaveController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Employee\DashboardController as EmployeeDashboard;
use App\Http\Controllers\Employee\AttendanceController;
use App\Http\Controllers\Employee\AttendanceHistoryController;
use App\Http\Controllers\Employee\LeaveRequestController;
use App\Http\Controllers\PhotoController;
use Illuminate\Support\Facades\Route;

// ─────────────────────────────────────────────
// Auth Routes
// ─────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.post');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Protected photo access (private storage)
    // base64 can contain "/", so allow it in the parameter
    Route::get('/photos/{path}', [PhotoController::class, 'show'])->name('photos.show')
        ->where('path', '.*');

    // Push Subscription Routes
    Route::post('/push/subscribe', [\App\Http\Controllers\PushSubscriptionController::class, 'subscribe'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [\App\Http\Controllers\PushSubscriptionController::class, 'unsubscribe'])->name('push.unsubscribe');
});

// ─────────────────────────────────────────────
// Public Kiosk Routes (No Login Required)
// ─────────────────────────────────────────────
Route::get('/', [AttendanceController::class, 'index'])->name('attendance.index');
Route::post('/absensi/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.checkin')
    ->middleware('throttle:5,10'); // 5x per 10 menit
Route::post('/absensi/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.checkout')
    ->middleware('throttle:5,10');
Route::get('/pengajuan-izin', [\App\Http\Controllers\KioskLeaveController::class, 'create'])->name('kiosk.leave.create');
Route::get('/pengajuan-izin/karyawan', [\App\Http\Controllers\KioskLeaveController::class, 'employees'])->name('kiosk.leave.employees')
    ->middleware('throttle:60,1');
Route::post('/pengajuan-izin', [\App\Http\Controllers\KioskLeaveController::class, 'store'])->name('kiosk.leave.store')
    ->middleware('throttle:10,10');
Route::post('/absensi/diagnostik', [\App\Http\Controllers\FaceDiagnosticsController::class, 'store'])
    ->name('attendance.diagnostics')
    ->middleware('throttle:20,10');

// ─────────────────────────────────────────────
// Employee Routes (Disabled for Kiosk Mode MVP)
// ─────────────────────────────────────────────
Route::middleware(['auth', 'employee.status', 'role:karyawan'])->prefix('')->group(function () {
    Route::get('/dashboard', [EmployeeDashboard::class, 'index'])->name('employee.dashboard');
    Route::get('/riwayat', [AttendanceHistoryController::class, 'index'])->name('attendance.history');
    Route::get('/izin', [LeaveRequestController::class, 'index'])->name('leave.index');
    Route::get('/izin/buat', [LeaveRequestController::class, 'create'])->name('leave.create');
    Route::post('/izin', [LeaveRequestController::class, 'store'])->name('leave.store');
    Route::get('/izin/{leaveRequest}', [LeaveRequestController::class, 'show'])->name('leave.show');
});

// ─────────────────────────────────────────────
// Admin / HR Routes
// ─────────────────────────────────────────────
Route::middleware(['auth', 'employee.status', 'role:admin|superadmin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboard::class, 'index'])->name('dashboard');

    // Employees
    Route::get('/karyawan/export', [EmployeeController::class, 'export'])->name('karyawan.export');
    Route::patch('/karyawan/{karyawan}/buka-blokir', [EmployeeController::class, 'unblockLate'])->name('karyawan.unblock');
    Route::patch('/karyawan/{karyawan}/status', [EmployeeController::class, 'toggleStatus'])->name('karyawan.status');
    Route::resource('karyawan', EmployeeController::class);
    Route::get('/karyawan/{employee}/foto-wajah', [FaceReferenceController::class, 'index'])->name('face.index');
    Route::post('/karyawan/{employee}/foto-wajah', [FaceReferenceController::class, 'store'])->name('face.store');
    Route::delete('/foto-wajah/{faceReference}', [FaceReferenceController::class, 'destroy'])->name('face.destroy');
    
    // Tes Wajah
    Route::get('/tes-wajah', [\App\Http\Controllers\Admin\FaceTestController::class, 'index'])->name('face.test');
    Route::post('/tes-wajah/match', [\App\Http\Controllers\Admin\FaceTestController::class, 'match'])->name('face.test.match');

    // Office Location & Settings
    Route::resource('lokasi', OfficeLocationController::class);
    Route::get('/pengaturan', [SystemSettingController::class, 'index'])->name('settings.index');
    Route::put('/pengaturan', [SystemSettingController::class, 'update'])->name('settings.update');

    // Leave requests
    Route::get('/izin', [AdminLeaveController::class, 'index'])->name('leave.index');
    Route::get('/izin/buat', [AdminLeaveController::class, 'create'])->name('leave.create');
    Route::post('/izin', [AdminLeaveController::class, 'store'])->name('leave.store');
    Route::patch('/izin/{leaveRequest}/approve', [AdminLeaveController::class, 'approve'])->name('leave.approve');
    Route::patch('/izin/{leaveRequest}/reject', [AdminLeaveController::class, 'reject'])->name('leave.reject');

    // Reports
    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/export-excel', [ReportController::class, 'exportExcel'])->name('reports.excel');
    Route::get('/laporan/export-pdf', [ReportController::class, 'exportPdf'])->name('reports.pdf');

    // Profile
    Route::get('/profil', [ProfileController::class, 'index'])->name('profile.index');
    Route::put('/profil/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
});
