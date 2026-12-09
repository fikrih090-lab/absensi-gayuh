<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AdminBadgeService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AdminBadgeService $badgeService,
    ) {}

    public function __invoke(Request $request): View
    {
        $today = CarbonImmutable::now(config('app.timezone', 'Asia/Jakarta'));
        $selectedDate = $this->parseDate((string) $request->query('date', $today->toDateString()), $today);
        $selectedDateString = $selectedDate->toDateString();

        $search = trim((string) $request->query('q', ''));
        $division = trim((string) $request->query('division', ''));
        $statusFilter = trim((string) $request->query('status', 'all'));

        $activeEmployees = User::query()
            ->active()
            ->attendanceTracked()
            ->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'division']);

        $dayStatusCounts = Attendance::query()
            ->forDate($selectedDateString)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $presentCount = (int) ($dayStatusCounts->get(AttendanceStatus::Present->value, 0))
            + (int) ($dayStatusCounts->get(AttendanceStatus::FieldDuty->value, 0));
        $lateCount = (int) $dayStatusCounts->get(AttendanceStatus::Late->value, 0);

        $badges = $this->badgeService->get();

        $flaggedRecentCount = $badges['flagged'];
        $missingClockOutRecentCount = $badges['missing_clock_out'];

        $approvedLeaveUserIds = LeaveRequest::query()
            ->approved()
            ->coveringDate($selectedDateString)
            ->distinct()
            ->pluck('user_id');

        $attendedUserIds = Attendance::query()
            ->forDate($selectedDateString)
            ->distinct()
            ->pluck('user_id');

        $notCheckedInUsers = $activeEmployees
            ->reject(fn (User $emp): bool => $attendedUserIds->contains($emp->id) || $approvedLeaveUserIds->contains($emp->id))
            ->values();

        $pendingLeaves = LeaveRequest::query()
            ->with('user:id,name,employee_code,division')
            ->pending()
            ->latest()
            ->limit(3)
            ->get();

        $pendingLeavesCount = $badges['pending'];

        $monitoredAttendances = $this->buildMonitoringQuery($today, $selectedDateString, $search, $division, $statusFilter)
            ->paginate(20)
            ->withQueryString();

        $weeklyTrend = $this->buildWeeklyTrend($today);

        $divisions = $activeEmployees
            ->pluck('division')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return view('admin.dashboard', [
            'today' => $today,
            'selectedDate' => $selectedDate,
            'stats' => [
                'total_employees' => $activeEmployees->count(),
                'present' => $presentCount,
                'late' => $lateCount,
                'on_leave' => $approvedLeaveUserIds->count(),
                'not_checked_in' => $notCheckedInUsers->count(),
                'missing_clock_out' => $missingClockOutRecentCount,
                'flagged' => $flaggedRecentCount,
                'pending_leaves' => $pendingLeavesCount,
            ],
            'weeklyTrend' => $weeklyTrend,
            'monitoredAttendances' => $monitoredAttendances,
            'notCheckedInUsers' => $notCheckedInUsers,
            'pendingLeaves' => $pendingLeaves,
            'divisions' => $divisions,
            'filters' => [
                'date' => $selectedDateString,
                'q' => $search,
                'division' => $division,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function statDetails(Request $request): JsonResponse
    {
        $today = CarbonImmutable::now(config('app.timezone', 'Asia/Jakarta'));
        $selectedDate = $this->parseDate((string) $request->query('date', $today->toDateString()), $today);
        $selectedDateString = $selectedDate->toDateString();
        $category = trim((string) $request->query('category', 'present'));

        $items = match ($category) {
            'present' => Attendance::query()
                ->with(['user:id,employee_code,name,division', 'office:id,name', 'clockOutOffice:id,name', 'checkout.office:id,name', 'shift:id,name,start_time,end_time,is_overnight'])
                ->forDate($selectedDateString)
                ->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::FieldDuty->value])
                ->orderBy('clock_in_at')
                ->get()
                ->map(function (Attendance $att): array {
                    $clockOutAt = $att->resolvedClockOutAt();
                    $clockOutOffice = $att->resolvedClockOutOffice();
                    $isMissingClockOut = $att->isEffectivelyMissingClockOut();
                    $clockOutTimeText = $clockOutAt !== null
                        ? $clockOutAt->format('H:i').($clockOutAt->toDateString() !== $att->work_date->toDateString() ? ' (+1h)' : '')
                        : ($isMissingClockOut ? 'Lupa Pulang' : 'Aktif');

                    return [
                        'name' => $att->user?->name ?? '-',
                        'code' => $att->user?->employee_code ?? '-',
                        'division' => $att->user?->division ?? '-',
                        'badge' => $att->status->label(),
                        'badgeTone' => $att->status === AttendanceStatus::FieldDuty ? 'info' : 'success',
                        'timeLabel' => ($att->clock_in_at?->format('H:i') ?? '--:--').' - '.$clockOutTimeText,
                        'meta' => ($att->shift?->name ? 'Shift '.$att->shift->name : 'Shift -')
                            .' · '
                            .($att->office?->name ?? '-')
                            .($clockOutOffice && $clockOutOffice->id !== $att->office_id ? ' / Pulang: '.$clockOutOffice->name : ''),
                    ];
                })->all(),

            'late' => Attendance::query()
                ->with(['user:id,employee_code,name,division', 'office:id,name', 'shift:id,name'])
                ->forDate($selectedDateString)
                ->where('status', AttendanceStatus::Late->value)
                ->orderByDesc('late_minutes')
                ->orderBy('clock_in_at')
                ->get()
                ->map(fn (Attendance $att): array => [
                    'name' => $att->user?->name ?? '-',
                    'code' => $att->user?->employee_code ?? '-',
                    'division' => $att->user?->division ?? '-',
                    'badge' => '+'.$att->late_minutes.' mnt',
                    'badgeTone' => 'warning',
                    'timeLabel' => 'Masuk '.($att->clock_in_at?->format('H:i') ?? '--:--').' WIB',
                    'meta' => ($att->shift?->name ? 'Shift '.$att->shift->name : 'Shift -').' · '.($att->office?->name ?? '-'),
                ])->all(),

            'on_leave' => LeaveRequest::query()
                ->with('user:id,employee_code,name,division')
                ->approved()
                ->coveringDate($selectedDateString)
                ->orderBy('start_date')
                ->get()
                ->map(fn (LeaveRequest $leave): array => [
                    'name' => $leave->user?->name ?? '-',
                    'code' => $leave->user?->employee_code ?? '-',
                    'division' => $leave->user?->division ?? '-',
                    'badge' => $leave->type->label(),
                    'badgeTone' => 'accent',
                    'timeLabel' => $leave->start_date->format('d M').' - '.$leave->end_date->format('d M Y'),
                    'meta' => $leave->reason ? Str::limit($leave->reason, 80) : 'Disetujui HRD',
                ])->all(),

            'not_checked_in' => $this->buildNotCheckedInDetailRows($selectedDateString),

            default => [],
        };

        return response()->json([
            'date' => $selectedDateString,
            'date_label' => $selectedDate->translatedFormat('l, d F Y'),
            'category' => $category,
            'count' => count($items),
            'items' => $items,
        ]);
    }

    /**
     * @return list<array<string, string>>
     */
    private function buildNotCheckedInDetailRows(string $selectedDateString): array
    {
        $approvedLeaveUserIds = LeaveRequest::query()
            ->approved()
            ->coveringDate($selectedDateString)
            ->distinct()
            ->pluck('user_id');

        $attendedUserIds = Attendance::query()
            ->forDate($selectedDateString)
            ->distinct()
            ->pluck('user_id');

        $excludedIds = $approvedLeaveUserIds->merge($attendedUserIds)->unique()->values();

        return User::query()
            ->with(['defaultOffice:id,name', 'secondaryOffice:id,name'])
            ->active()
            ->attendanceTracked()
            ->when($excludedIds->isNotEmpty(), fn (Builder $q) => $q->whereNotIn('id', $excludedIds))
            ->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'division', 'default_office_id', 'secondary_office_id'])
            ->map(fn (User $emp): array => [
                'name' => $emp->name,
                'code' => $emp->employee_code,
                'division' => $emp->division,
                'badge' => 'Belum Absen',
                'badgeTone' => 'muted',
                'timeLabel' => 'Belum tercatat',
                'meta' => ($emp->defaultOffice?->name ?? 'Kantor belum diatur')
                    .($emp->secondaryOffice ? ' / '.$emp->secondaryOffice->name : ''),
            ])->all();
    }

    private function parseDate(string $value, CarbonImmutable $fallback): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($value, config('app.timezone', 'Asia/Jakarta'))->startOfDay();
        } catch (\Throwable) {
            return $fallback->startOfDay();
        }
    }

    /**
     * @return Builder<Attendance>
     */
    private function buildMonitoringQuery(
        CarbonImmutable $today,
        string $selectedDateString,
        string $search,
        string $division,
        string $statusFilter
    ) {
        $query = Attendance::query()
            ->with(['user:id,employee_code,name,division', 'office:id,name', 'clockOutOffice:id,name', 'checkout.office:id,name', 'shift:id,name,start_time,end_time,is_overnight'])
            ->latest('clock_in_at')
            ->orderByDesc('id');

        if ($statusFilter === 'flagged_recent') {
            $query->flagged()->where('work_date', '>=', $today->subDays(7)->toDateString());
        } elseif ($statusFilter === 'missing_clock_out_recent') {
            $query->missingClockOut()->where('work_date', '>=', $today->subDays(30)->toDateString());
        } else {
            $query->forDate($selectedDateString);

            if ($statusFilter === 'flagged') {
                $query->flagged();
            } elseif ($statusFilter === 'missing_clock_out') {
                $query->missingClockOut();
            } elseif ($statusFilter === 'present_all') {
                $query->whereIn('status', [AttendanceStatus::Present->value, AttendanceStatus::FieldDuty->value]);
            } elseif (in_array($statusFilter, AttendanceStatus::values(), true)) {
                $query->where('status', $statusFilter);
            }
        }

        if ($search !== '') {
            $query->whereHas('user', function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('division', 'like', "%{$search}%");
            });
        }

        if ($division !== '') {
            $query->whereHas('user', function ($q) use ($division): void {
                $q->where('division', $division);
            });
        }

        return $query;
    }

    /**
     * Single aggregate SQL query replaces 7 separate daily SELECT * calls.
     *
     * @return Collection<int, array{label: string, date: string, present: int, late: int}>
     */
    private function buildWeeklyTrend(CarbonImmutable $today): Collection
    {
        $startStr = $today->subDays(6)->toDateString();
        $endStr = $today->toDateString();

        $rows = Attendance::query()
            ->betweenDates($startStr, $endStr)
            ->select('work_date', 'status', DB::raw('COUNT(*) as total'))
            ->groupBy('work_date', 'status')
            ->get();

        $grouped = [];
        foreach ($rows as $row) {
            $dateKey = $row->work_date->toDateString();
            $statusKey = $row->status instanceof AttendanceStatus ? $row->status->value : (string) $row->status;
            $grouped[$dateKey][$statusKey] = (int) $row->total;
        }

        return collect(range(6, 0))->map(function (int $daysAgo) use ($today, $grouped): array {
            $date = $today->subDays($daysAgo);
            $key = $date->toDateString();
            $dayStats = $grouped[$key] ?? [];

            return [
                'label' => $date->translatedFormat('D'),
                'date' => $date->format('d/m'),
                'present' => ($dayStats[AttendanceStatus::Present->value] ?? 0)
                    + ($dayStats[AttendanceStatus::FieldDuty->value] ?? 0),
                'late' => $dayStats[AttendanceStatus::Late->value] ?? 0,
            ];
        });
    }
}
