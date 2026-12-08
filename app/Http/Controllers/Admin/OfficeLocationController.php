<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreOfficeLocationRequest;
use App\Models\OfficeLocation;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class OfficeLocationController extends Controller
{
    public function index(): View
    {
        return view('admin.offices.index', [
            'offices' => OfficeLocation::query()->withCount(['users', 'secondaryUsers'])->orderBy('name')->get(),
        ]);
    }

    public function store(StoreOfficeLocationRequest $request): RedirectResponse
    {
        OfficeLocation::query()->create([
            ...$request->validated(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('admin.offices.index')
            ->with('success', 'Lokasi kantor baru berhasil ditambahkan.');
    }

    public function update(StoreOfficeLocationRequest $request, OfficeLocation $officeLocation): RedirectResponse
    {
        $officeLocation->update([
            ...$request->validated(),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.offices.index')
            ->with('success', "Lokasi {$officeLocation->name} berhasil diperbarui.");
    }

    public function destroy(OfficeLocation $officeLocation): RedirectResponse
    {
        $name = $officeLocation->name;
        $officeLocation->delete();

        return redirect()
            ->route('admin.offices.index')
            ->with('success', "Lokasi {$name} berhasil dihapus.");
    }
}
