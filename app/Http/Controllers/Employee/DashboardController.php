<?php

namespace App\Http\Controllers\Employee;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveStatus;
use App\Http\Controllers\Controller;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
    ) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $user->loadMissing([
            'defaultOffice:id,name,radius_meters',
            'secondaryOffice:id,name,radius_meters',
        ]);

        $today = CarbonImmutable::now(config('app.timezone', 'Asia/Jakarta'));
        $isDynamicShift = $user->hasDynamicShiftRotation();

        $todaySchedule = $user->shiftSchedules()
            ->with('shift:id,name,start_time,end_time,late_tolerance_minutes,is_overnight')
            ->forDate($today)
            ->first();

        $openAttendance = $user->attendances()
            ->with(['shift:id,name,start_time,end_time,late_tolerance_minutes,is_overnight', 'office:id,name', 'checkout.office:id,name'])
            ->openWithinHours(AttendanceService::OVERNIGHT_WINDOW_HOURS, $today)
            ->first();

        $todayAttendance = $openAttendance ?? $user->attendances()
            ->with(['shift:id,name,start_time,end_time,late_tolerance_minutes,is_overnight', 'office:id,name', 'checkout.office:id,name'])
            ->forDate($today)
            ->first();

        $dynamicShiftContext = null;
        if ($isDynamicShift) {
            try {
                $dynamicShiftContext = $this->attendanceService->resolveShiftContextForClockIn($user, $today);
            } catch (ValidationException) {
                $dynamicShiftContext = null;
            }
        }

        $activeShift = $todayAttendance?->shift
            ?? ($isDynamicShift ? ($dynamicShiftContext['shift'] ?? null) : $todaySchedule?->shift);

        $shiftOptions = $isDynamicShift
            ? $this->attendanceService->getDynamicShiftOptionsForMoment($today, $activeShift?->id)
            : [];

        $monthlyAttendances = $user->attendances()
            ->betweenDates($today->startOfMonth(), $today->endOfMonth())
            ->get(['id', 'status', 'late_minutes']);

        $recentAttendances = $user->attendances()
            ->with(['office:id,name', 'checkout.office:id,name', 'shift:id,name'])
            ->latest('work_date')
            ->latest('clock_in_at')
            ->limit(5)
            ->get();

        $pendingLeavesCount = $user->leaveRequests()
            ->where('status', LeaveStatus::Pending)
            ->count();

        return view('employee.dashboard', [
            'user' => $user,
            'today' => $today,
            'todaySchedule' => $todaySchedule,
            'isDynamicShift' => $isDynamicShift,
            'activeShift' => $activeShift,
            'shiftOptions' => $shiftOptions,
            'openAttendance' => $openAttendance,
            'todayAttendance' => $todayAttendance,
            'monthlySummary' => [
                'present' => $monthlyAttendances->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::FieldDuty])->count(),
                'late' => $monthlyAttendances->where('status', AttendanceStatus::Late)->count(),
                'total_late_minutes' => (int) $monthlyAttendances->sum('late_minutes'),
                'pending_leaves' => $pendingLeavesCount,
            ],
            'recentAttendances' => $recentAttendances,
        ]);
    }
}
