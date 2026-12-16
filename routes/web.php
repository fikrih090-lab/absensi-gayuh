<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EmployeeController as AdminEmployeeController;
use App\Http\Controllers\Admin\LeaveApprovalController as AdminLeaveApprovalController;
use App\Http\Controllers\Admin\OfficeLocationController as AdminOfficeLocationController;
use App\Http\Controllers\Admin\OvertimeController as AdminOvertimeController;
use App\Http\Controllers\Admin\PenaltyController as AdminPenaltyController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\ShiftController as AdminShiftController;
use App\Http\Controllers\Admin\ShiftScheduleController as AdminShiftScheduleController;
use App\Http\Controllers\Admin\TelegramSettingController as AdminTelegramSettingController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Employee\AttendanceController as EmployeeAttendanceController;
use App\Http\Controllers\Employee\DashboardController as EmployeeDashboardController;
use App\Http\Controllers\Employee\LeaveRequestController as EmployeeLeaveRequestController;
use App\Http\Controllers\Employee\OvertimeController as EmployeeOvertimeController;
use App\Http\Controllers\Employee\PenaltyController as EmployeePenaltyController;
use App\Http\Controllers\MediaController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $user = $request->user();

    if ($user === null) {
        return redirect()->route('login');
    }

    return $user->isManagement()
        ? redirect()->route('admin.dashboard')
        : redirect()->route('employee.dashboard');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/shortcut/absensi', function (Request $request) {
        $user = $request->user();

        if ($user->isHrd()) {
            return redirect()->route('admin.attendance.self');
        }

        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->route('employee.attendance.index');
    })->name('pwa.shortcut.attendance');

    Route::get('/shortcut/riwayat', function (Request $request) {
        $user = $request->user();

        if ($user->isHrd()) {
            return redirect()->route('admin.attendance.history');
        }

        if ($user->isAdmin()) {
            return redirect()->route('admin.reports.index');
        }

        return redirect()->route('employee.attendance.history');
    })->name('pwa.shortcut.history');

    Route::get('/media/absensi/{attendance}/{type}', [MediaController::class, 'attendancePhoto'])
        ->whereIn('type', ['in', 'out', 'midnight_1', 'midnight_2'])
        ->name('media.attendance');

    Route::get('/media/lampiran/{leaveRequest}', [MediaController::class, 'leaveAttachment'])
        ->name('media.leave');

    Route::get('/media/lembur/{overtimeRequest}', [MediaController::class, 'overtimeAttachment'])
        ->name('media.overtime');

    // Any active authenticated role (Employee, Intern, Admin Finance, HRD, Admin) can submit overtime requests.
    Route::get('/lembur', [EmployeeOvertimeController::class, 'index'])->name('employee.overtimes.index');
    Route::post('/lembur', [EmployeeOvertimeController::class, 'store'])
        ->middleware('throttle:15,1')
        ->name('employee.overtimes.store');

    Route::middleware('role:employee,intern,admin_finance')->group(function (): void {
        Route::get('/cuti', [EmployeeLeaveRequestController::class, 'index'])->name('employee.leaves.index');
        Route::post('/cuti', [EmployeeLeaveRequestController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('employee.leaves.store');
        Route::get('/denda', [EmployeePenaltyController::class, 'index'])->name('employee.penalties.index');

        Route::prefix('karyawan')->name('employee.')->group(function (): void {
            Route::get('/beranda', EmployeeDashboardController::class)->name('dashboard');
            Route::get('/absensi', [EmployeeAttendanceController::class, 'index'])->name('attendance.index');
            Route::post('/absensi/clock-in', [EmployeeAttendanceController::class, 'clockIn'])
                ->middleware('throttle:20,1')
                ->name('attendance.clock-in');
            Route::post('/absensi/clock-out', [EmployeeAttendanceController::class, 'clockOut'])
                ->middleware('throttle:20,1')
                ->name('attendance.clock-out');
            Route::post('/absensi/tengah-malam', [EmployeeAttendanceController::class, 'midnightCheck'])
                ->middleware('throttle:20,1')
                ->name('attendance.midnight-check');
            Route::post('/absensi/daftar-wajah', [EmployeeAttendanceController::class, 'enrollFace'])
                ->middleware('throttle:10,1')
                ->name('attendance.enroll-face');
            Route::get('/riwayat', [EmployeeAttendanceController::class, 'history'])->name('attendance.history');
            Route::redirect('/izin-cuti', '/cuti');
        });
    });

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:admin,hrd')
        ->group(function (): void {
            Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');
            Route::get('/dashboard/stat-details', [AdminDashboardController::class, 'statDetails'])->name('dashboard.stat-details');

            Route::middleware('role:hrd')->group(function (): void {
                Route::get('/absensi-saya', [EmployeeAttendanceController::class, 'index'])->name('attendance.self');
                Route::post('/absensi-saya/clock-in', [EmployeeAttendanceController::class, 'clockIn'])
                    ->middleware('throttle:20,1')
                    ->name('attendance.clock-in');
                Route::post('/absensi-saya/clock-out', [EmployeeAttendanceController::class, 'clockOut'])
                    ->middleware('throttle:20,1')
                    ->name('attendance.clock-out');
                Route::post('/absensi-saya/tengah-malam', [EmployeeAttendanceController::class, 'midnightCheck'])
                    ->middleware('throttle:20,1')
                    ->name('attendance.midnight-check');
                Route::post('/absensi-saya/daftar-wajah', [EmployeeAttendanceController::class, 'enrollFace'])
                    ->middleware('throttle:10,1')
                    ->name('attendance.enroll-face');
                Route::get('/absensi-saya/riwayat', [EmployeeAttendanceController::class, 'history'])->name('attendance.history');
            });

            Route::get('/karyawan', [AdminEmployeeController::class, 'index'])->name('employees.index');
            Route::post('/karyawan', [AdminEmployeeController::class, 'store'])->name('employees.store');
            Route::put('/karyawan/{user}', [AdminEmployeeController::class, 'update'])->name('employees.update');
            Route::patch('/karyawan/{user}/toggle-flexible', [AdminEmployeeController::class, 'toggleFlexible'])->name('employees.toggle-flexible');
            Route::post('/karyawan/{user}/reset-wajah', [AdminEmployeeController::class, 'resetFace'])->name('employees.reset-face');
            Route::delete('/karyawan/{user}', [AdminEmployeeController::class, 'destroy'])->name('employees.destroy');

            Route::get('/lokasi-kantor', [AdminOfficeLocationController::class, 'index'])->name('offices.index');
            Route::post('/lokasi-kantor', [AdminOfficeLocationController::class, 'store'])->name('offices.store');
            Route::put('/lokasi-kantor/{officeLocation}', [AdminOfficeLocationController::class, 'update'])->name('offices.update');
            Route::delete('/lokasi-kantor/{officeLocation}', [AdminOfficeLocationController::class, 'destroy'])->name('offices.destroy');

            Route::get('/shift', [AdminShiftController::class, 'index'])->name('shifts.index');
            Route::put('/shift/rotasi-dinamis', [AdminShiftController::class, 'updateDynamic'])->name('shifts.update-dynamic');
            Route::post('/shift', [AdminShiftController::class, 'store'])->name('shifts.store');
            Route::put('/shift/{shift}', [AdminShiftController::class, 'update'])->name('shifts.update');
            Route::delete('/shift/{shift}', [AdminShiftController::class, 'destroy'])->name('shifts.destroy');

            Route::get('/lembur', [AdminOvertimeController::class, 'index'])->name('overtimes.index');
            Route::post('/lembur/ajukan', [AdminOvertimeController::class, 'storeSelf'])
                ->middleware('throttle:15,1')
                ->name('overtimes.store-self');
            Route::post('/lembur/catat', [AdminOvertimeController::class, 'storeDirect'])
                ->middleware('throttle:15,1')
                ->name('overtimes.store-direct');
            Route::post('/lembur/{overtimeRequest}/approve', [AdminOvertimeController::class, 'approve'])->name('overtimes.approve');
            Route::post('/lembur/{overtimeRequest}/reject', [AdminOvertimeController::class, 'reject'])->name('overtimes.reject');
            Route::delete('/lembur/{overtimeRequest}', [AdminOvertimeController::class, 'destroy'])->name('overtimes.destroy');

            Route::get('/jadwal-shift', [AdminShiftScheduleController::class, 'index'])->name('schedules.index');
            Route::post('/jadwal-shift', [AdminShiftScheduleController::class, 'store'])->name('schedules.store');
            Route::delete('/jadwal-shift/{shiftSchedule}', [AdminShiftScheduleController::class, 'destroy'])->name('schedules.destroy');

            Route::get('/cuti', [AdminLeaveApprovalController::class, 'index'])->name('leaves.index');
            Route::post('/cuti/{leaveRequest}/approve', [AdminLeaveApprovalController::class, 'approve'])->name('leaves.approve');
            Route::post('/cuti/{leaveRequest}/reject', [AdminLeaveApprovalController::class, 'reject'])->name('leaves.reject');
            Route::post('/cuti/kuota/generate', [AdminLeaveApprovalController::class, 'generateBalances'])->name('leaves.balances.generate');
            Route::put('/cuti/kuota/{leaveBalance}', [AdminLeaveApprovalController::class, 'updateBalance'])->name('leaves.balances.update');
            Route::redirect('/approval-izin', '/admin/cuti');

            Route::get('/denda', [AdminPenaltyController::class, 'index'])->name('penalties.index');
            Route::post('/denda/aturan', [AdminPenaltyController::class, 'storeRule'])->name('penalties.rules.store');
            Route::put('/denda/aturan/{penaltyRule}', [AdminPenaltyController::class, 'updateRule'])->name('penalties.rules.update');
            Route::patch('/denda/aturan/{penaltyRule}/toggle', [AdminPenaltyController::class, 'toggleRule'])->name('penalties.rules.toggle');
            Route::delete('/denda/aturan/{penaltyRule}', [AdminPenaltyController::class, 'destroyRule'])->name('penalties.rules.destroy');
            Route::post('/denda/{attendancePenalty}/potong-cuti', [AdminPenaltyController::class, 'applyLeaveDeduction'])->name('penalties.deduct-leave');
            Route::post('/denda/{attendancePenalty}/waive', [AdminPenaltyController::class, 'waive'])->name('penalties.waive');

            Route::post('/laporan/records', [AdminReportController::class, 'store'])->name('reports.records.store');
            Route::put('/laporan/records/{attendance}', [AdminReportController::class, 'update'])->name('reports.records.update');
            Route::delete('/laporan/records/{attendance}', [AdminReportController::class, 'destroy'])->name('reports.records.destroy');
            Route::delete('/laporan/clear-all', [AdminReportController::class, 'clearAll'])
                ->middleware('throttle:10,1')
                ->name('reports.clear-all');

            Route::get('/telegram', [AdminTelegramSettingController::class, 'index'])->name('telegram.index');
            Route::post('/telegram', [AdminTelegramSettingController::class, 'store'])->name('telegram.store');
            Route::put('/telegram/{telegramGroup}', [AdminTelegramSettingController::class, 'update'])->name('telegram.update');
            Route::post('/telegram/{telegramGroup}/test', [AdminTelegramSettingController::class, 'testSend'])
                ->middleware('throttle:15,1')
                ->name('telegram.test');
            Route::delete('/telegram/{telegramGroup}', [AdminTelegramSettingController::class, 'destroy'])->name('telegram.destroy');
        });

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:admin,hrd,admin_finance')
        ->group(function (): void {
            Route::get('/laporan', [AdminReportController::class, 'index'])->name('reports.index');
            Route::get('/laporan/export/excel', [AdminReportController::class, 'exportExcel'])
                ->middleware('throttle:30,1')
                ->name('reports.export.excel');
            Route::get('/laporan/export/pdf', [AdminReportController::class, 'exportPdf'])
                ->middleware('throttle:30,1')
                ->name('reports.export.pdf');
        });
});
