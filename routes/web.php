<?php

use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Admin\AuthenticatedSessionController;
use App\Http\Controllers\Admin\StaffController as AdminStaffController;
use App\Http\Controllers\Admin\StampCorrectionRequestController as AdminStampCorrectionRequestController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceReportController;
use App\Http\Controllers\AttendanceStampController;
use App\Http\Controllers\StampCorrectionRequestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['prefer-admin-guard', 'auth', 'verified'])->group(function () {
    Route::get('attendance', [AttendanceStampController::class, 'index'])->name('attendance.index');
    Route::post('attendance', [AttendanceStampController::class, 'store']);
    Route::get('attendance/list', [AttendanceController::class, 'list'])->name('attendance.list');
    Route::get('attendance/detail/{attendanceRecord}', [AttendanceController::class, 'detail'])->name('attendance.detail');
    Route::get('attendance/report', [AttendanceReportController::class, 'index'])->name('attendance.report');
    Route::get('attendance/{attendanceRecord}', [AttendanceController::class, 'show'])->whereNumber('attendanceRecord');
    Route::post('attendance/{attendanceRecord}', [AttendanceController::class, 'update'])->name('attendance.update');
    Route::get('stamp_correction_request/list', [StampCorrectionRequestController::class, 'list'])
        ->name('stamp-correction-request.list');
    Route::get('application/{application}', [StampCorrectionRequestController::class, 'show'])
        ->name('application.show');
    Route::get('stamp_correction_request/approve/{application}', [AdminStampCorrectionRequestController::class, 'show'])
        ->name('stamp-correction-request.approve.show');
    Route::post('stamp_correction_request/approve/{application}', [AdminStampCorrectionRequestController::class, 'approve'])
        ->name('stamp-correction-request.approve');
});

Route::prefix('admin')->middleware('prefer-admin-guard')->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('admin.login');
        Route::post('login', [AuthenticatedSessionController::class, 'store']);
    });

    Route::middleware('auth:admin')->group(function () {
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
            ->name('admin.logout');
        Route::get('attendance/list', [AdminAttendanceController::class, 'list'])
            ->name('admin.attendance.list');
        Route::get('staff/list', [AdminStaffController::class, 'list'])
            ->name('admin.staff.list');
        Route::get('attendance/staff/{user}', [AdminStaffController::class, 'attendanceList'])
            ->name('admin.attendance.staff');
    });
});

Route::post('export', [AdminStaffController::class, 'exportCsv'])
    ->middleware(['prefer-admin-guard', 'auth:admin'])
    ->name('admin.staff.export');
