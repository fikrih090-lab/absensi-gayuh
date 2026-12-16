<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEmployeeRequest;
use App\Http\Requests\Admin\UpdateEmployeeRequest;
use App\Models\OfficeLocation;
use App\Models\User;
use App\Services\FaceRecognitionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('q', ''));
        $division = trim((string) $request->query('division', ''));
        $role = trim((string) $request->query('role', ''));

        $query = User::query()->with(['defaultOffice:id,name', 'secondaryOffice:id,name'])->orderBy('employee_code');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($division !== '') {
            $query->where('division', $division);
        }

        if (in_array($role, UserRole::values(), true)) {
            $query->where('role', $role);
        }

        $divisions = User::query()
            ->select('division')
            ->distinct()
            ->orderBy('division')
            ->pluck('division');

        $assignableRoles = $request->user()?->isAdmin()
            ? UserRole::cases()
            : [UserRole::Hrd, UserRole::AdminFinance, UserRole::Employee, UserRole::Intern];

        return view('admin.employees.index', [
            'users' => $query->paginate(12)->withQueryString(),
            'offices' => OfficeLocation::query()->orderBy('name')->get(['id', 'name']),
            'roles' => UserRole::cases(),
            'assignableRoles' => $assignableRoles,
            'divisions' => $divisions,
            'filters' => [
                'q' => $search,
                'division' => $division,
                'role' => $role,
            ],
        ]);
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $nik = trim((string) ($validated['nik'] ?? ''));
        $phone = trim((string) ($validated['phone'] ?? ''));

        $defaultOfficeId = ! empty($validated['default_office_id']) ? (int) $validated['default_office_id'] : null;
        $secondaryOfficeId = ! empty($validated['secondary_office_id']) ? (int) $validated['secondary_office_id'] : null;
        if ($secondaryOfficeId !== null && $secondaryOfficeId === $defaultOfficeId) {
            $secondaryOfficeId = null;
        }

        User::query()->create([
            'employee_code' => Str::upper(trim($validated['employee_code'])),
            'nik' => $nik !== '' ? $nik : null,
            'name' => trim($validated['name']),
            'email' => Str::lower(trim($validated['email'])),
            'phone' => $phone !== '' ? $phone : null,
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'division' => trim($validated['division']),
            'base_salary' => round((float) ($validated['base_salary'] ?? 0), 2),
            'default_office_id' => $defaultOfficeId,
            'secondary_office_id' => $secondaryOfficeId,
            'is_flexible_location' => $request->boolean('is_flexible_location'),
            'is_active' => $request->boolean('is_active', true),
            'email_verified_at' => now(),
        ]);

        return redirect()
            ->route('admin.employees.index')
            ->with('success', 'Data karyawan baru berhasil ditambahkan.');
    }

    public function update(UpdateEmployeeRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $nik = trim((string) ($validated['nik'] ?? ''));
        $phone = trim((string) ($validated['phone'] ?? ''));

        $defaultOfficeId = ! empty($validated['default_office_id']) ? (int) $validated['default_office_id'] : null;
        $secondaryOfficeId = ! empty($validated['secondary_office_id']) ? (int) $validated['secondary_office_id'] : null;
        if ($secondaryOfficeId !== null && $secondaryOfficeId === $defaultOfficeId) {
            $secondaryOfficeId = null;
        }

        $payload = [
            'employee_code' => Str::upper(trim($validated['employee_code'])),
            'nik' => $nik !== '' ? $nik : null,
            'name' => trim($validated['name']),
            'email' => Str::lower(trim($validated['email'])),
            'phone' => $phone !== '' ? $phone : null,
            'role' => $validated['role'],
            'division' => trim($validated['division']),
            'base_salary' => round((float) ($validated['base_salary'] ?? 0), 2),
            'default_office_id' => $defaultOfficeId,
            'secondary_office_id' => $secondaryOfficeId,
            'is_flexible_location' => $request->boolean('is_flexible_location'),
            'is_active' => $request->boolean('is_active'),
        ];

        if (! empty($validated['password'])) {
            $payload['password'] = Hash::make($validated['password']);
        }

        $user->update($payload);

        return redirect()
            ->route('admin.employees.index')
            ->with('success', "Data {$user->name} berhasil diperbarui.");
    }

    public function toggleFlexible(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $user->update([
            'is_flexible_location' => ! $user->is_flexible_location,
        ]);

        $label = $user->is_flexible_location ? 'diaktifkan (Tim Lapangan)' : 'dinonaktifkan (Geofence Ketat)';

        return redirect()
            ->route('admin.employees.index')
            ->with('success', "Mode lokasi fleksibel untuk {$user->name} {$label}.");
    }

    public function resetFace(User $user, FaceRecognitionService $faceRecognitionService): RedirectResponse
    {
        Gate::authorize('update', $user);

        $faceRecognitionService->reset($user);

        return redirect()
            ->route('admin.employees.index')
            ->with('success', "Data wajah {$user->name} berhasil direset. Karyawan dapat mendaftar ulang wajah pada absensi berikutnya.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return redirect()
                ->route('admin.employees.index')
                ->with('error', 'Anda tidak dapat menghapus akun yang sedang aktif digunakan.');
        }

        Gate::authorize('delete', $user);

        $name = $user->name;
        $user->delete();

        return redirect()
            ->route('admin.employees.index')
            ->with('success', "Akun {$name} berhasil dihapus.");
    }
}
