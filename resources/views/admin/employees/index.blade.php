<x-layouts.app title="Manajemen Karyawan">
    <div
        x-data="{
            createModal: false,
            editModal: false,
            editAction: '',
            editForm: {
                employee_code: '',
                nik: '',
                name: '',
                email: '',
                phone: '',
                role: 'employee',
                division: '',
                base_salary: 0,
                default_office_id: '',
                secondary_office_id: '',
                is_flexible_location: false,
                is_active: true
            },
            openEdit(user, actionUrl) {
                this.editAction = actionUrl;
                this.editForm = {
                    employee_code: user.employee_code,
                    nik: user.nik || '',
                    name: user.name,
                    email: user.email,
                    phone: user.phone || '',
                    role: user.role,
                    division: user.division,
                    base_salary: Number(user.base_salary || 0),
                    default_office_id: user.default_office_id ? String(user.default_office_id) : '',
                    secondary_office_id: user.secondary_office_id ? String(user.secondary_office_id) : '',
                    is_flexible_location: Boolean(user.is_flexible_location),
                    is_active: Boolean(user.is_active),
                };
                this.editModal = true;
            }
        }"
        @keydown.escape.window="createModal = false; editModal = false"
        class="space-y-6"
    >
        <div class="rounded-2xl bg-surface p-4 sm:p-5 border border-border flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <form method="GET" action="{{ route('admin.employees.index') }}" class="flex-1 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
                <input
                    type="search"
                    name="q"
                    aria-label="Cari karyawan"
                    value="{{ $filters['q'] }}"
                    placeholder="Cari nama, kode, NIK, no. tlp, atau email"
                    class="lg:col-span-5 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2 text-xs text-ink focus:bg-surface focus:border-primary"
                >
                <select
                    name="division"
                    aria-label="Filter divisi"
                    class="lg:col-span-3 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-primary-dark"
                >
                    <option value="">Semua Divisi</option>
                    @foreach ($divisions as $div)
                        <option value="{{ $div }}" @selected($filters['division'] === $div)>{{ $div }}</option>
                    @endforeach
                </select>
                <select
                    name="role"
                    aria-label="Filter role"
                    class="lg:col-span-2 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-primary-dark"
                >
                    <option value="">Semua Role</option>
                    @foreach ($roles as $r)
                        <option value="{{ $r->value }}" @selected($filters['role'] === $r->value)>{{ $r->label() }}</option>
                    @endforeach
                </select>
                <button
                    type="submit"
                    class="lg:col-span-2 min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                >
                    Filter
                </button>
            </form>

            <button
                type="button"
                @click="createModal = true"
                class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition shrink-0 cursor-pointer"
            >
                + Tambah Karyawan
            </button>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-xs text-danger space-y-1">
                @foreach ($errors->all() as $error)
                    <p class="font-semibold">{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <div class="rounded-2xl bg-surface border border-border overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                        <tr>
                            <th class="px-5 py-3.5 font-bold">Karyawan &amp; NIK</th>
                            <th class="px-4 py-3.5 font-bold">No. Telepon &amp; Gaji</th>
                            <th class="px-4 py-3.5 font-bold">Role &amp; Divisi</th>
                            <th class="px-4 py-3.5 font-bold">Lokasi Absen (1 &amp; 2)</th>
                            <th class="px-4 py-3.5 font-bold">Lokasi Fleksibel</th>
                            <th class="px-4 py-3.5 font-bold">Status</th>
                            <th class="px-5 py-3.5 font-bold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($users as $emp)
                            @php
                                $canManageTarget = auth()->user()->can('update', $emp);
                                $canDeleteTarget = auth()->user()->can('delete', $emp);
                                $editPayload = [
                                    'employee_code' => $emp->employee_code,
                                    'nik' => $emp->nik,
                                    'name' => $emp->name,
                                    'email' => $emp->email,
                                    'phone' => $emp->phone,
                                    'role' => $emp->role->value,
                                    'division' => $emp->division,
                                    'base_salary' => (float) $emp->base_salary,
                                    'default_office_id' => $emp->default_office_id,
                                    'secondary_office_id' => $emp->secondary_office_id,
                                    'is_flexible_location' => $emp->is_flexible_location,
                                    'is_active' => $emp->is_active,
                                ];
                                $deletePrompt = "Yakin ingin menghapus akun {$emp->name}?";
                            @endphp
                            <tr class="hover:bg-surface-subtle transition">
                                <td class="px-5 py-4">
                                    <p class="font-bold text-primary-dark">{{ $emp->name }}</p>
                                    <p class="text-xs text-ink-muted">{{ $emp->employee_code }} &middot; {{ $emp->email }}</p>
                                    @if ($emp->nik)
                                        <p class="text-[11px] font-medium text-ink-muted tabular-nums mt-0.5">NIK: {{ $emp->nik }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-xs tabular-nums">
                                    <p class="font-bold text-primary-dark">{{ $emp->formattedBaseSalary() }}</p>
                                    <p class="text-ink-muted mt-0.5">{{ $emp->phone ?: '-' }}</p>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="inline-flex rounded-md bg-primary-soft px-2 py-0.5 text-xs font-bold text-primary-dark">
                                        {{ $emp->role->label() }}
                                    </span>
                                    <p class="text-xs text-ink-muted mt-1">{{ $emp->division }}</p>
                                </td>
                                <td class="px-4 py-4 text-xs font-medium text-ink-muted">
                                    <p class="font-semibold text-primary-dark">{{ $emp->defaultOffice?->name ?? '-' }}</p>
                                    @if ($emp->secondaryOffice && $emp->secondaryOffice->id !== $emp->default_office_id)
                                        <p class="text-[11px] text-accent-strong font-semibold mt-0.5">Lokasi 2: {{ $emp->secondaryOffice->name }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-4">
                                    @if ($canManageTarget)
                                        <form method="POST" action="{{ route('admin.employees.toggle-flexible', $emp) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button
                                                type="submit"
                                                @class([
                                                    'inline-flex items-center gap-1.5 min-h-[44px] rounded-xl px-3 py-1.5 text-xs font-bold transition cursor-pointer',
                                                    'bg-accent-soft text-accent-strong hover:bg-accent hover:text-primary-dark' => $emp->is_flexible_location,
                                                    'bg-surface-muted text-ink-muted hover:bg-primary-soft hover:text-primary-dark' => ! $emp->is_flexible_location,
                                                ])
                                                title="Ubah mode lokasi fleksibel untuk tim lapangan"
                                            >
                                                <span @class(['h-2 w-2 rounded-full', 'bg-accent-strong' => $emp->is_flexible_location, 'bg-ink-muted' => ! $emp->is_flexible_location]) aria-hidden="true"></span>
                                                <span>{{ $emp->is_flexible_location ? 'Fleksibel (Lapangan)' : 'Geofence Ketat' }}</span>
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs font-medium text-ink-muted">
                                            {{ $emp->is_flexible_location ? 'Fleksibel (Lapangan)' : 'Geofence Ketat' }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-4">
                                    <div class="flex flex-col items-start gap-1">
                                        <span @class([
                                            'inline-flex rounded-full px-2.5 py-1 text-[11px] font-bold',
                                            'bg-success-soft text-success' => $emp->is_active,
                                            'bg-danger-soft text-danger' => ! $emp->is_active,
                                        ])>
                                            {{ $emp->is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                        @if ($emp->hasFaceEnrolled())
                                            <span class="inline-flex rounded-full bg-primary-soft px-2 py-0.5 text-[10px] font-bold text-primary-dark">
                                                Wajah Terdaftar ({{ $emp->faceDescriptorsCount() }}x)
                                            </span>
                                        @else
                                            <span class="inline-flex rounded-full bg-surface-muted px-2 py-0.5 text-[10px] font-semibold text-ink-muted">
                                                Belum Daftar Wajah
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-5 py-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-2">
                                        @if ($canManageTarget && $emp->hasFaceEnrolled())
                                            <form
                                                method="POST"
                                                action="{{ route('admin.employees.reset-face', $emp) }}"
                                                class="inline"
                                                x-on:submit="if (!window.confirm(@js('Reset data wajah terdaftar milik ' . $emp->name . '? Karyawan perlu daftar wajah 1x lagi sebelum absen.'))) $event.preventDefault()"
                                            >
                                                @csrf
                                                <button type="submit" class="min-h-[44px] rounded-xl bg-warning-soft hover:bg-warning hover:text-white px-3 py-2 text-xs font-bold text-warning transition cursor-pointer">
                                                    Reset Wajah
                                                </button>
                                            </form>
                                        @endif
                                        @if ($canManageTarget)
                                            <button
                                                type="button"
                                                @click="openEdit(@js($editPayload), '{{ route('admin.employees.update', $emp) }}')"
                                                class="min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                                            >
                                                Edit
                                            </button>
                                        @endif
                                        @if ($canDeleteTarget)
                                            <form
                                                method="POST"
                                                action="{{ route('admin.employees.destroy', $emp) }}"
                                                class="inline"
                                                x-on:submit="if (!window.confirm(@js($deletePrompt))) $event.preventDefault()"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger hover:text-white px-3.5 py-2 text-xs font-bold text-danger transition cursor-pointer">
                                                    Hapus
                                                </button>
                                            </form>
                                        @endif
                                        @if (! $canManageTarget && ! $canDeleteTarget)
                                            <span class="text-xs font-medium text-ink-muted">Dikelola Admin</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-10 text-center text-sm text-ink-muted">
                                    Tidak ada karyawan yang cocok dengan filter ini. Hapus kata pencarian atau tambahkan karyawan baru.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="p-4 border-t border-border">
                    {{ $users->links() }}
                </div>
            @endif
        </div>

        <div x-show="createModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="create-emp-title" class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4" @click.self="createModal = false">
            <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
                <h3 id="create-emp-title" class="text-base font-bold text-primary-dark">Tambah Karyawan Baru</h3>
                <form method="POST" action="{{ route('admin.employees.store') }}" x-data="{ submitting: false }" @submit="submitting = true" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="create-code" class="block font-bold text-primary-dark mb-1">Kode Karyawan</label>
                            <input id="create-code" type="text" name="employee_code" required placeholder="EMP-005" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                        <div>
                            <label for="create-role" class="block font-bold text-primary-dark mb-1">Role</label>
                            <select id="create-role" name="role" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                                @foreach ($assignableRoles as $r)
                                    <option value="{{ $r->value }}" @selected($r->value === 'employee')>{{ $r->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="create-name" class="block font-bold text-primary-dark mb-1">Nama Lengkap</label>
                        <input id="create-name" type="text" name="name" required placeholder="Nama lengkap karyawan" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="create-nik" class="block font-bold text-primary-dark mb-1">NIK</label>
                            <input id="create-nik" type="text" name="nik" inputmode="numeric" maxlength="32" placeholder="16 digit NIK KTP" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink tabular-nums">
                        </div>
                        <div>
                            <label for="create-phone" class="block font-bold text-primary-dark mb-1">No. Telepon</label>
                            <input id="create-phone" type="tel" name="phone" maxlength="30" placeholder="0812xxxxxxxx" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink tabular-nums">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="create-email" class="block font-bold text-primary-dark mb-1">Email</label>
                            <input id="create-email" type="email" name="email" required placeholder="email@perusahaan.co.id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                        <div>
                            <label for="create-pass" class="block font-bold text-primary-dark mb-1">Kata Sandi Awal</label>
                            <input id="create-pass" type="password" name="password" required minlength="6" placeholder="Minimal 6 karakter" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="create-div" class="block font-bold text-primary-dark mb-1">Divisi</label>
                            <input id="create-div" type="text" name="division" required placeholder="Engineering atau Operasional" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                        <div>
                            <label for="create-salary" class="block font-bold text-primary-dark mb-1">Gaji Pokok (Rp)</label>
                            <input id="create-salary" type="number" name="base_salary" inputmode="numeric" min="0" step="1" value="{{ old('base_salary', 0) }}" placeholder="Contoh: 5500000" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink tabular-nums">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="create-office" class="block font-bold text-primary-dark mb-1">Lokasi Kantor 1 (Utama)</label>
                            <select id="create-office" name="default_office_id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                                <option value="">Pilih kantor utama</option>
                                @foreach ($offices as $office)
                                    <option value="{{ $office->id }}">{{ $office->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="create-secondary-office" class="block font-bold text-primary-dark mb-1">Lokasi Kantor 2 (Opsional)</label>
                            <select id="create-secondary-office" name="secondary_office_id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                                <option value="">Tidak ada lokasi kedua</option>
                                @foreach ($offices as $office)
                                    <option value="{{ $office->id }}">{{ $office->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-5 pt-1">
                        <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                            <input type="checkbox" name="is_flexible_location" value="1" class="rounded border-border-strong text-primary">
                            <span class="font-semibold text-primary-dark">Lokasi Fleksibel (Tim Lapangan)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" checked class="rounded border-border-strong text-primary">
                            <span class="font-semibold text-primary-dark">Akun Aktif</span>
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 pt-3">
                        <button type="button" @click="createModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" :disabled="submitting" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover disabled:opacity-60 px-5 py-2.5 font-bold text-white cursor-pointer">
                            <span x-text="submitting ? 'Menyimpan...' : 'Simpan Karyawan'">Simpan Karyawan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div x-show="editModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="edit-emp-title" class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4" @click.self="editModal = false">
            <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
                <h3 id="edit-emp-title" class="text-base font-bold text-primary-dark">Edit Data Karyawan</h3>
                <form method="POST" :action="editAction" x-data="{ submitting: false }" @submit="submitting = true" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-code" class="block font-bold text-primary-dark mb-1">Kode Karyawan</label>
                            <input id="edit-code" type="text" name="employee_code" x-model="editForm.employee_code" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                        <div>
                            <label for="edit-role" class="block font-bold text-primary-dark mb-1">Role</label>
                            <select id="edit-role" name="role" x-model="editForm.role" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                                @foreach ($assignableRoles as $r)
                                    <option value="{{ $r->value }}">{{ $r->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="edit-name" class="block font-bold text-primary-dark mb-1">Nama Lengkap</label>
                        <input id="edit-name" type="text" name="name" x-model="editForm.name" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-nik" class="block font-bold text-primary-dark mb-1">NIK</label>
                            <input id="edit-nik" type="text" name="nik" x-model="editForm.nik" inputmode="numeric" maxlength="32" placeholder="16 digit NIK KTP" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink tabular-nums">
                        </div>
                        <div>
                            <label for="edit-phone" class="block font-bold text-primary-dark mb-1">No. Telepon</label>
                            <input id="edit-phone" type="tel" name="phone" x-model="editForm.phone" maxlength="30" placeholder="0812xxxxxxxx" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink tabular-nums">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-email" class="block font-bold text-primary-dark mb-1">Email</label>
                            <input id="edit-email" type="email" name="email" x-model="editForm.email" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                        <div>
                            <label for="edit-pass" class="block font-bold text-primary-dark mb-1">Kata Sandi Baru (Opsional)</label>
                            <input id="edit-pass" type="password" name="password" placeholder="Kosongkan jika tetap" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-div" class="block font-bold text-primary-dark mb-1">Divisi</label>
                            <input id="edit-div" type="text" name="division" x-model="editForm.division" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                        <div>
                            <label for="edit-salary" class="block font-bold text-primary-dark mb-1">Gaji Pokok (Rp)</label>
                            <input id="edit-salary" type="number" name="base_salary" x-model="editForm.base_salary" inputmode="numeric" min="0" step="1" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink tabular-nums">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="edit-office" class="block font-bold text-primary-dark mb-1">Lokasi Kantor 1 (Utama)</label>
                            <select id="edit-office" name="default_office_id" x-model="editForm.default_office_id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                                <option value="">Pilih kantor utama</option>
                                @foreach ($offices as $office)
                                    <option value="{{ $office->id }}">{{ $office->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="edit-secondary-office" class="block font-bold text-primary-dark mb-1">Lokasi Kantor 2 (Opsional)</label>
                            <select id="edit-secondary-office" name="secondary_office_id" x-model="editForm.secondary_office_id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                                <option value="">Tidak ada lokasi kedua</option>
                                @foreach ($offices as $office)
                                    <option value="{{ $office->id }}">{{ $office->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-5 pt-1">
                        <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                            <input type="checkbox" name="is_flexible_location" value="1" x-model="editForm.is_flexible_location" class="rounded border-border-strong text-primary">
                            <span class="font-semibold text-primary-dark">Lokasi Fleksibel (Tim Lapangan)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" x-model="editForm.is_active" class="rounded border-border-strong text-primary">
                            <span class="font-semibold text-primary-dark">Akun Aktif</span>
                        </label>
                    </div>
                    <div class="flex justify-end gap-2 pt-3">
                        <button type="button" @click="editModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" :disabled="submitting" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover disabled:opacity-60 px-5 py-2.5 font-bold text-white cursor-pointer">
                            <span x-text="submitting ? 'Menyimpan...' : 'Simpan Perubahan'">Simpan Perubahan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
