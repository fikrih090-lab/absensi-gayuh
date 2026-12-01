<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreShiftScheduleRequest;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShiftScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $startParam = (string) $request->query('start_date', now()->startOfWeek()->toDateString());
        $userIdFilter = $request->query('user_id');

        try {
            $weekStart = CarbonImmutable::parse($startParam)->startOfDay();
        } catch (\Throwable) {
            $weekStart = CarbonImmutable::now()->startOfWeek();
        }

        $weekEnd = $weekStart->addDays(6);

        $query = ShiftSchedule::query()
            ->with(['user:id,name,division', 'shift:id,name,start_time,end_time,is_overnight'])
            ->whereBetween('work_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->orderBy('work_date')
            ->orderBy('user_id');

        if ($userIdFilter !== null && $userIdFilter !== '') {
            $query->where('user_id', (int) $userIdFilter);
        }

        return view('admin.schedules.index', [
            'schedules' => $query->paginate(20)->withQueryString(),
            'employees' => User::query()->active()->orderBy('name')->get(['id', 'employee_code', 'name']),
            'shifts' => Shift::query()->orderBy('start_time')->get(),
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'userIdFilter' => $userIdFilter,
        ]);
    }

    public function store(StoreShiftScheduleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $period = CarbonPeriod::create(
            CarbonImmutable::parse($validated['start_date'])->startOfDay(),
            CarbonImmutable::parse($validated['end_date'])->startOfDay()
        );

        $rows = [];
        $now = now();
        foreach ($period as $date) {
            $rows[] = [
                'user_id' => (int) $validated['user_id'],
                'shift_id' => (int) $validated['shift_id'],
                'work_date' => $date->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        ShiftSchedule::query()->upsert(
            $rows,
            ['user_id', 'work_date'],
            ['shift_id', 'updated_at']
        );

        $count = count($rows);

        return redirect()
            ->route('admin.schedules.index', ['start_date' => $validated['start_date']])
            ->with('success', "Jadwal shift berhasil disimpan untuk {$count} hari kerja.");
    }

    public function destroy(ShiftSchedule $shiftSchedule): RedirectResponse
    {
        $shiftSchedule->delete();

        return redirect()
            ->route('admin.schedules.index')
            ->with('success', 'Jadwal shift berhasil dihapus.');
    }
}
