<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreShiftRequest;
use App\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ShiftController extends Controller
{
    public function index(): View
    {
        return view('admin.shifts.index', [
            'shifts' => Shift::query()->withCount('shiftSchedules')->orderBy('start_time')->get(),
        ]);
    }

    public function store(StoreShiftRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Shift::query()->create([
            'name' => trim($validated['name']),
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'late_tolerance_minutes' => (int) $validated['late_tolerance_minutes'],
            'is_overnight' => $request->boolean('is_overnight'),
        ]);

        return redirect()
            ->route('admin.shifts.index')
            ->with('success', 'Master shift berhasil ditambahkan.');
    }

    public function update(StoreShiftRequest $request, Shift $shift): RedirectResponse
    {
        $validated = $request->validated();

        $shift->update([
            'name' => trim($validated['name']),
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'late_tolerance_minutes' => (int) $validated['late_tolerance_minutes'],
            'is_overnight' => $request->boolean('is_overnight'),
        ]);

        return redirect()
            ->route('admin.shifts.index')
            ->with('success', "Shift {$shift->name} berhasil diperbarui.");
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
