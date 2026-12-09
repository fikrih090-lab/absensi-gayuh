<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreShiftScheduleRequest;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ShiftScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $startParam = (string) $request->query('start_date', now()->startOfWeek()->toDateString());
        $userIdFilter = $request->query('user_id');
        $divisionFilter = trim((string) $request->query('division', ''));

        try {
            $weekStart = CarbonImmutable::parse($startParam)->startOfDay();
        } catch (\Throwable) {
            $weekStart = CarbonImmutable::now()->startOfWeek();
        }

        $weekEnd = $weekStart->addDays(6);

        $query = ShiftSchedule::query()
            ->with(['user:id,employee_code,name,division', 'shift:id,name,start_time,end_time,is_overnight'])
            ->whereBetween('work_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->orderBy('work_date')
            ->orderBy('user_id');

        if ($divisionFilter !== '') {
            $driver = DB::connection()->getDriverName();
            $normalizedFilter = strtolower($divisionFilter);

            $query->whereHas('user', function (Builder $userQuery) use ($driver, $divisionFilter, $normalizedFilter): void {
                // MariaDB/MySQL utf8mb4_unicode_ci is case-insensitive and uses users_active_role_division_idx.
                if (in_array($driver, ['mysql', 'mariadb'], true)) {
                    $userQuery->where('division', $divisionFilter);

                    return;
                }

                $userQuery->whereRaw('LOWER(TRIM(division)) = ?', [$normalizedFilter]);
            });
        }

        if ($userIdFilter !== null && $userIdFilter !== '') {
            $query->where('user_id', (int) $userIdFilter);
        }

        $trackedActiveUsers = User::query()
            ->active()
            ->attendanceTracked()
            ->orderBy('name')
            ->get(['id', 'employee_code', 'name', 'division']);

        $divisionGroups = $trackedActiveUsers
            ->filter(fn (User $user): bool => trim((string) $user->division) !== '')
            ->groupBy(fn (User $user): string => strtolower(trim((string) $user->division)))
            ->map(fn ($members): array => [
                'name' => trim((string) $members->first()->division),
                'count' => $members->count(),
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return view('admin.schedules.index', [
            'schedules' => $query->paginate(25)->withQueryString(),
            'employees' => $trackedActiveUsers,
            'divisionGroups' => $divisionGroups,
            'shifts' => Shift::query()->orderBy('start_time')->orderBy('id')->get(),
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'userIdFilter' => $userIdFilter,
            'divisionFilter' => $divisionFilter,
        ]);
    }

    public function store(StoreShiftScheduleRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $targetMode = $request->resolvedTargetMode();
        $shift = Shift::query()->findOrFail((int) $validated['shift_id']);

        $selectedDivisionLabels = [];
        if ($targetMode === 'division') {
            $normalizedDivisions = collect($validated['divisions'] ?? [])
                ->map(fn (mixed $div): string => strtolower(trim((string) $div)))
                ->filter(fn (string $div): bool => $div !== '')
                ->unique()
                ->values();

            $targetUsers = User::query()
                ->active()
                ->attendanceTracked()
                ->get(['id', 'name', 'division'])
                ->filter(fn (User $user): bool => $normalizedDivisions->contains(strtolower(trim((string) $user->division))))
                ->values();

            if ($targetUsers->isEmpty()) {
                throw ValidationException::withMessages([
                    'divisions' => 'Tidak ditemukan karyawan aktif pada divisi yang dipilih.',
                ]);
            }

            $selectedDivisionLabels = $targetUsers
                ->pluck('division')
                ->map(fn (?string $d): string => trim((string) $d))
                ->filter()
                ->unique(fn (string $d): string => strtolower($d))
                ->values()
                ->all();
        } else {
            $targetUsers = User::query()->whereKey((int) $validated['user_id'])->get(['id', 'name', 'division']);
        }

        $skipWeekends = $request->boolean('skip_weekends');
        $allowedDaysOfWeek = collect($validated['days_of_week'] ?? [])
            ->map(fn (mixed $day): int => (int) $day)
            ->filter(fn (int $day): bool => $day >= 1 && $day <= 7)
            ->unique()
            ->values();

        $period = CarbonPeriod::create(
            CarbonImmutable::parse((string) $validated['start_date'])->startOfDay(),
            CarbonImmutable::parse((string) $validated['end_date'])->startOfDay()
        );

        $targetDates = [];
        foreach ($period as $date) {
            $isoDay = (int) $date->dayOfWeekIso;
            if ($skipWeekends && $isoDay >= 6) {
                continue;
            }
            if ($allowedDaysOfWeek->isNotEmpty() && ! $allowedDaysOfWeek->contains($isoDay)) {
                continue;
            }
            $targetDates[] = $date->toDateString();
        }

        if ($targetDates === []) {
            throw ValidationException::withMessages([
                'start_date' => 'Tidak ada tanggal yang cocok dengan rentang tanggal dan filter hari kerja yang dipilih.',
            ]);
        }

        $now = now();
        $rows = [];
        foreach ($targetUsers as $user) {
            foreach ($targetDates as $workDate) {
                $rows[] = [
                    'user_id' => $user->id,
                    'shift_id' => $shift->id,
                    'work_date' => $workDate,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, 500) as $chunk) {
                ShiftSchedule::query()->upsert(
                    $chunk,
                    ['user_id', 'work_date'],
                    ['shift_id', 'updated_at']
                );
            }
        });

        $dayCount = count($targetDates);
        $userCount = $targetUsers->count();
        $slotCount = count($rows);

        $redirectQuery = ['start_date' => $validated['start_date']];
        if ($targetMode === 'division' && count($selectedDivisionLabels) === 1) {
            $redirectQuery['division'] = $selectedDivisionLabels[0];
        }

        $message = $targetMode === 'division'
            ? sprintf(
                'Jadwal Shift %s berhasil diterapkan ke divisi %s (%d karyawan x %d hari = %d slot).',
                $shift->name,
                implode(', ', $selectedDivisionLabels),
                $userCount,
                $dayCount,
                $slotCount
            )
            : "Jadwal Shift {$shift->name} berhasil disimpan untuk {$targetUsers->first()?->name} ({$dayCount} hari kerja).";

        return redirect()
            ->route('admin.schedules.index', $redirectQuery)
            ->with('success', $message);
    }

    public function destroy(Request $request, ShiftSchedule $shiftSchedule): RedirectResponse
    {
        $shiftSchedule->delete();

        $query = array_filter([
            'start_date' => $request->input('filter_start_date', $request->query('start_date')),
            'division' => $request->input('filter_division', $request->query('division')),
            'user_id' => $request->input('filter_user_id', $request->query('user_id')),
        ], static fn (mixed $v): bool => $v !== null && $v !== '');

        return redirect()
            ->route('admin.schedules.index', $query)
            ->with('success', 'Jadwal shift berhasil dihapus.');
    }
}
