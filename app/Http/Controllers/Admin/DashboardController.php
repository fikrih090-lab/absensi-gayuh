<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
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
            ->employees()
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

        $badges = Cache::remember('admin.nav.badges', 30, function () use ($today): array {
            return [
                'pending' => LeaveRequest::query()->pending()->count(),
                'flagged' => Attendance::query()
                    ->flagged()
                    ->where('work_date', '>=', $today->subDays(7)->toDateString())
                    ->count(),
                'missing_clock_out' => Attendance::query()
                    ->missingClockOut()
                    ->where('work_date', '>=', $today->subDays(30)->toDateString())
                    ->count(),
            ];
        });

        $flaggedRecentCount = $badges['flagged'];
        $missingClockOutRecentCount = $badges['missing_clock_out'] ?? 0;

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
            ->with(['user:id,employee_code,name,division', 'office:id,name', 'shift:id,name'])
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
