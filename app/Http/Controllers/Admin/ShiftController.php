<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreShiftRequest;
use App\Http\Requests\Admin\UpdateDynamicShiftsRequest;
use App\Models\Shift;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
    ) {}

    public function index(): View
    {
        $dynamicShifts = $this->attendanceService->resolveDynamicRotationalShifts();

        return view('admin.shifts.index', [
            'shifts' => Shift::query()->withCount('shiftSchedules')->orderBy('start_time')->get(),
            'dynamicShifts' => $dynamicShifts,
            'dynamicShiftIds' => $dynamicShifts->pluck('id')->all(),
        ]);
    }

    public function store(StoreShiftRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $startTime = $validated['start_time'].':00';
        $endTime = $validated['end_time'].':00';

        Shift::query()->create([
            'name' => trim($validated['name']),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'late_tolerance_minutes' => (int) $validated['late_tolerance_minutes'],
            'is_overnight' => $request->boolean('is_overnight') || ($endTime <= $startTime),
        ]);

        return redirect()
            ->route('admin.shifts.index')
            ->with('success', 'Master shift berhasil ditambahkan.');
    }

    public function update(StoreShiftRequest $request, Shift $shift): RedirectResponse
    {
        $validated = $request->validated();
        $startTime = $validated['start_time'].':00';
        $endTime = $validated['end_time'].':00';

        $shift->update([
            'name' => trim($validated['name']),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'late_tolerance_minutes' => (int) $validated['late_tolerance_minutes'],
            'is_overnight' => $request->boolean('is_overnight') || ($endTime <= $startTime),
        ]);

        return redirect()
            ->route('admin.shifts.index')
            ->with('success', "Shift {$shift->name} berhasil diperbarui.");
    }

    public function updateDynamic(UpdateDynamicShiftsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $allowedShifts = $this->attendanceService->resolveDynamicRotationalShifts()->keyBy('id');

        $updatedCount = DB::transaction(function () use ($validated, $allowedShifts): int {
            $count = 0;

            foreach ($validated['shifts'] as $shiftId => $payload) {
                $shift = $allowedShifts->get((int) $shiftId);

                if ($shift === null) {
                    continue;
                }

                $startTime = $payload['start_time'].':00';
                $endTime = $payload['end_time'].':00';

                $shift->update([
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'late_tolerance_minutes' => (int) $payload['late_tolerance_minutes'],
                    'is_overnight' => ((bool) ($payload['is_overnight'] ?? false)) || ($endTime <= $startTime),
                ]);

                $count++;
            }

            return $count;
        });

        if ($updatedCount === 0) {
            return redirect()
                ->route('admin.shifts.index')
                ->with('error', 'Tidak ditemukan shift rotasi (Pagi, Siang, Malam) yang valid untuk diperbarui.');
        }

        return redirect()
            ->route('admin.shifts.index')
            ->with('success', "Jam {$updatedCount} shift dinamis (Divisi NOC, Admin & Helpdesk) berhasil diperbarui.");
    }

    public function destroy(Shift $shift): RedirectResponse
    {
        if ($shift->shiftSchedules()->exists()) {
            return redirect()
                ->route('admin.shifts.index')
                ->with('error', "Shift {$shift->name} masih digunakan pada jadwal karyawan dan tidak dapat dihapus.");
        }

        $name = $shift->name;
        $shift->delete();

        return redirect()
            ->route('admin.shifts.index')
            ->with('success', "Shift {$name} berhasil dihapus.");
    }
}
