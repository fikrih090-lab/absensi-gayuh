<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Enums\OvertimeStatus;
use App\Models\Attendance;
use App\Models\AttendancePenalty;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceReportService
{
    /**
     * Build a deterministic query for daily attendance rows used by pagination and streaming Excel export.
     *
     * @return Builder<Attendance>
     */
    public function detailQuery(
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        ?string $division = null,
        ?int $userId = null,
        bool $onlyMissingClockOut = false
    ): Builder {
        $query = Attendance::query()
            ->with([
                'user:id,employee_code,name,division',
                'office:id,name',
                'clockOutOffice:id,name',
                'checkout.office:id,name',
                'midnightCheck1Office:id,name',
                'midnightCheck2Office:id,name',
                'shift:id,name,start_time,end_time,is_overnight',
                'penalties' => fn ($q) => $q
                    ->where('is_waived', false)
                    ->select(['id', 'attendance_id', 'amount', 'leave_deduction_days', 'penalty_type']),
                'overtimeRequests' => fn ($q) => $q
                    ->where('status', OvertimeStatus::Approved)
                    ->select(['id', 'attendance_id', 'user_id', 'overtime_date', 'requested_minutes', 'approved_minutes', 'status']),
            ])
            ->betweenDates($startDate, $endDate)
            ->orderBy('work_date')
            ->orderBy('clock_in_at')
            ->orderBy('id');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        } elseif ($division !== null && $division !== '') {
            $query->whereHas('user', fn (Builder $q): Builder => $q->where('division', $division));
        }

        if ($onlyMissingClockOut) {
            $query->missingClockOut();
        }

        return $query;
    }

    /**
     * @return array{
     *     start_date: CarbonImmutable,
     *     end_date: CarbonImmutable,
     *     summary_rows: Collection<int, array<string, mixed>>,
     *     overtime_summary_rows: Collection<int, array<string, mixed>>,
     *     detail_rows: Collection<int, Attendance>,
     *     totals: array<string, int|float|string>
     * }
     */
    public function generate(
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        ?string $division = null,
        ?int $userId = null,
        bool $includeDetails = true,
        bool $onlyMissingClockOut = false
    ): array {
        $startStr = $startDate->toDateString();
        $endStr = $endDate->toDateString();

        $users = $this->fetchTrackedUsers($division, $userId);
        $userIds = $users->pluck('id');

        $attendancesByUser = Attendance::query()
            ->with([
                'checkout:id,attendance_id,checked_out_at,office_id,distance_out_meters,is_late,late_minutes',
                'shift:id,name,start_time,end_time,is_overnight',
            ])
            ->whereIn('user_id', $userIds)
            ->betweenDates($startStr, $endStr)
            ->get(['id', 'user_id', 'shift_id', 'work_date', 'status', 'clock_in_at', 'clock_out_at', 'is_missing_clock_out', 'late_minutes', 'is_flagged'])
            ->groupBy('user_id');

        $approvedLeaves = LeaveRequest::query()
            ->approved()
            ->whereIn('user_id', $userIds)
            ->where('start_date', '<=', $endStr)
            ->where('end_date', '>=', $startStr)
            ->get(['user_id', 'type', 'start_date', 'end_date'])
            ->groupBy('user_id');

        $penaltiesByUser = AttendancePenalty::query()
            ->active()
            ->whereIn('user_id', $userIds)
            ->whereBetween('penalty_date', [$startStr, $endStr])
            ->select(
                'user_id',
                DB::raw('SUM(amount) as total_penalty'),
                DB::raw('SUM(leave_deduction_days) as total_leave_deduction_days')
            )
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $overtimesByUser = OvertimeRequest::query()
            ->approved()
            ->whereIn('user_id', $userIds)
            ->whereBetween('overtime_date', [$startStr, $endStr])
            ->select(
                'user_id',
                DB::raw('COUNT(*) as overtime_count'),
                DB::raw('SUM(COALESCE(approved_minutes, requested_minutes)) as total_overtime_minutes')
            )
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $summaryRows = $users->map(fn (User $user): array => $this->buildUserSummaryRow(
            user: $user,
            userAttendances: $attendancesByUser->get($user->id, collect()),
            userLeaves: $approvedLeaves->get($user->id, collect()),
            penaltyMetric: $penaltiesByUser->get($user->id),
            overtimeMetric: $overtimesByUser->get($user->id),
            startDate: $startDate,
            endDate: $endDate,
        ));

        if ($onlyMissingClockOut) {
            $summaryRows = $summaryRows->filter(fn (array $row): bool => $row['missing_clock_out'] > 0);
        }

        $summaryRows = $summaryRows->values();

        $overtimeSummaryRows = $summaryRows
            ->map(static fn (array $row): array => [
                'user_id' => $row['user_id'],
                'employee_code' => $row['employee_code'],
                'name' => $row['name'],
                'division' => $row['division'],
                'overtime_count' => $row['overtime_count'],
                'total_overtime_minutes' => $row['total_overtime_minutes'],
                'formatted_overtime_hours' => $row['formatted_overtime_hours'],
            ])
            ->values();

        $detailRows = $includeDetails
            ? $this->detailQuery($startDate, $endDate, $division, $userId, $onlyMissingClockOut)->get()
            : collect();

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'summary_rows' => $summaryRows,
            'overtime_summary_rows' => $overtimeSummaryRows,
            'overtime_by_user_date' => $includeDetails
                ? $this->buildApprovedOvertimeByUserDate($startStr, $endStr, $userIds)
                : [],
            'detail_rows' => $detailRows,
            'totals' => $this->buildTotals($summaryRows),
        ];
    }

    /**
     * Map approved overtime minutes by "user_id|YYYY-MM-DD" for quick daily log lookup without N+1 queries.
     *
     * @param  Collection<int, int>  $userIds
     * @return array<string, int>
     */
    public function buildApprovedOvertimeByUserDate(string $startStr, string $endStr, Collection $userIds): array
    {
        if ($userIds->isEmpty()) {
            return [];
        }

        $rows = OvertimeRequest::query()
            ->approved()
            ->whereIn('user_id', $userIds)
            ->whereBetween('overtime_date', [$startStr, $endStr])
            ->get(['user_id', 'overtime_date', 'requested_minutes', 'approved_minutes', 'status']);

        $map = [];
        foreach ($rows as $row) {
            $key = $row->user_id.'|'.$row->overtime_date->toDateString();
            $map[$key] = ($map[$key] ?? 0) + $row->effectiveMinutes();
        }

        return $map;
    }

    /**
     * @return Collection<int, User>
     */
    private function fetchTrackedUsers(?string $division, ?int $userId): Collection
    {
        $query = User::query()
            ->attendanceTracked()
            ->orderBy('division')
            ->orderBy('employee_code');

        if ($division !== null && $division !== '') {
            $query->where('division', $division);
        }

        if ($userId !== null) {
            $query->where('id', $userId);
        }

        return $query->get(['id', 'employee_code', 'name', 'division']);
    }

    /**
     * @param  Collection<int, Attendance>  $userAttendances
     * @param  Collection<int, LeaveRequest>  $userLeaves
     * @return array<string, mixed>
     */
    private function buildUserSummaryRow(
        User $user,
        Collection $userAttendances,
        Collection $userLeaves,
        ?object $penaltyMetric,
        ?object $overtimeMetric,
        CarbonImmutable $startDate,
        CarbonImmutable $endDate
    ): array {
        $leaveDays = $this->countLeaveDaysInWindow($userLeaves, $startDate, $endDate);

        $presentCount = $userAttendances->where('status', AttendanceStatus::Present)->count();
        $lateCount = $userAttendances->where('status', AttendanceStatus::Late)->count();
        $fieldDutyCount = $userAttendances->where('status', AttendanceStatus::FieldDuty)->count();
        $absentRecords = $userAttendances->where('status', AttendanceStatus::Absent)->count();
        $alphaCount = max(0, $absentRecords - array_sum($leaveDays));

        $totalWorkMinutes = (int) $userAttendances->sum(fn (Attendance $att): int => $att->workDurationMinutes() ?? 0);
        $totalPenaltyAmount = (float) ($penaltyMetric->total_penalty ?? 0);
        $leaveDeductionDays = (int) ($penaltyMetric->total_leave_deduction_days ?? 0);
        $overtimeCount = (int) ($overtimeMetric->overtime_count ?? 0);
        $overtimeMinutes = (int) ($overtimeMetric->total_overtime_minutes ?? 0);

        return [
            'user_id' => $user->id,
            'employee_code' => $user->employee_code,
            'name' => $user->name,
            'division' => $user->division,
            'total_attended' => $presentCount + $lateCount + $fieldDutyCount,
            'present' => $presentCount,
            'late' => $lateCount,
            'field_duty' => $fieldDutyCount,
            'total_late_minutes' => (int) $userAttendances->sum('late_minutes'),
            'sakit' => $leaveDays[LeaveType::Sakit->value],
            'izin' => $leaveDays[LeaveType::Izin->value],
            'cuti' => $leaveDays[LeaveType::Cuti->value],
            'absent' => $alphaCount,
            'total_work_minutes' => $totalWorkMinutes,
            'formatted_work_hours' => sprintf('%dj %dm', intdiv($totalWorkMinutes, 60), $totalWorkMinutes % 60),
            'overtime_count' => $overtimeCount,
            'total_overtime_minutes' => $overtimeMinutes,
            'formatted_overtime_hours' => sprintf('%dj %dm', intdiv($overtimeMinutes, 60), $overtimeMinutes % 60),
            'missing_clock_out' => $userAttendances
                ->filter(fn (Attendance $att): bool => $att->isEffectivelyMissingClockOut())
                ->count(),
            'total_penalty_amount' => $totalPenaltyAmount,
            'formatted_penalty' => 'Rp '.number_format($totalPenaltyAmount, 0, ',', '.'),
            'leave_deduction_days' => $leaveDeductionDays,
            'flagged' => $userAttendances->where('is_flagged', true)->count(),
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $summaryRows
     * @return array<string, int|float|string>
     */
    private function buildTotals(Collection $summaryRows): array
    {
        $grandWorkMinutes = (int) $summaryRows->sum('total_work_minutes');
        $grandOvertimeMinutes = (int) $summaryRows->sum('total_overtime_minutes');
        $grandPenaltyAmount = (float) $summaryRows->sum('total_penalty_amount');

        return [
            'employees' => $summaryRows->count(),
            'attended' => (int) $summaryRows->sum('total_attended'),
            'late' => (int) $summaryRows->sum('late'),
            'late_minutes' => (int) $summaryRows->sum('total_late_minutes'),
            'leave_days' => (int) ($summaryRows->sum('sakit') + $summaryRows->sum('izin') + $summaryRows->sum('cuti')),
            'overtime_count' => (int) $summaryRows->sum('overtime_count'),
            'overtime_minutes' => $grandOvertimeMinutes,
            'formatted_overtime_hours' => sprintf('%dj %dm', intdiv($grandOvertimeMinutes, 60), $grandOvertimeMinutes % 60),
            'missing_clock_out' => (int) $summaryRows->sum('missing_clock_out'),
            'penalty_amount' => $grandPenaltyAmount,
            'formatted_penalty' => 'Rp '.number_format($grandPenaltyAmount, 0, ',', '.'),
            'leave_deduction_days' => (int) $summaryRows->sum('leave_deduction_days'),
            'flagged' => (int) $summaryRows->sum('flagged'),
            'formatted_work_hours' => sprintf('%dj %dm', intdiv($grandWorkMinutes, 60), $grandWorkMinutes % 60),
        ];
    }

    /**
     * @param  Collection<int, LeaveRequest>  $userLeaves
     * @return array<string, int>
     */
    private function countLeaveDaysInWindow(Collection $userLeaves, CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $leaveDays = [
            LeaveType::Sakit->value => 0,
            LeaveType::Izin->value => 0,
            LeaveType::Cuti->value => 0,
        ];

        foreach ($userLeaves as $leave) {
            $effectiveStart = $leave->start_date->greaterThan($startDate)
                ? $leave->start_date->startOfDay()
                : $startDate->startOfDay();
            $effectiveEnd = $leave->end_date->lessThan($endDate)
                ? $leave->end_date->startOfDay()
                : $endDate->startOfDay();

            if ($effectiveEnd->greaterThanOrEqualTo($effectiveStart)) {
                $leaveDays[$leave->type->value] += (int) $effectiveStart->diffInDays($effectiveEnd) + 1;
            }
        }

        return $leaveDays;
    }
}
