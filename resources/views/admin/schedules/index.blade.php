<x-layouts.app title="Jadwal Shift Karyawan">
    @php
    $selectedDivisionsOld = collect(old('divisions', []))->map(fn ($d) => (string) $d)->all();
    $selectedDaysOld = collect(old('days_of_week', []))->map(fn ($d) => (int) $d)->all();
    $allDivisionNames = $divisionGroups->pluck('name')->values()->all();
    $dayOptions = [
        1 => 'Sen',
        2 => 'Sel',
        3 => 'Rab',
        4 => 'Kam',
        5 => 'Jum',
        6 => 'Sab',
        7 => 'Min',
    ];
    @endphp

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-4">
            <div
                x-data="{
                    targetMode: @js(old('target_mode', 'division')),
                    selectedDivisions: @js($selectedDivisionsOld),
                    allDivisions: @js($allDivisionNames),
                    skipWeekends: @js((bool) old('skip_weekends', false)),
                    selectAllDivisions() {
                        this.selectedDivisions = [...this.allDivisions];
                    },
                    clearDivisions() {
                        this.selectedDivisions = [];
                    },
                }"
                class="rounded-2xl bg-surface p-5 border border-border">
                <h2 class="text-base font-bold text-primary-dark">Tetapkan Jadwal Shift</h2>
                <p class="text-xs text-ink-muted mt-0.5">Terapkan jadwal shift sekaligus ke satu/beberapa divisi atau sesuaikan untuk karyawan tertentu.</p>

                <div class="mt-4 grid grid-cols-2 rounded-xl bg-surface-muted p-1 gap-1 border border-border" role="tablist" aria-label="Mode target penetapan jadwal shift">
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="(targetMode === 'division').toString()"
                        @click="targetMode = 'division'"
                        :class="targetMode === 'division' ? 'bg-primary text-white shadow-xs' : 'text-ink-muted hover:text-primary-dark'"
                        class="min-h-[44px] rounded-lg px-3 py-2 text-xs font-bold transition cursor-pointer">
                        Per Divisi
                    </button>
                    <button
                        type="button"
                        role="tab"
                        :aria-selected="(targetMode === 'employee').toString()"
                        @click="targetMode = 'employee'"
                        :class="targetMode === 'employee' ? 'bg-primary text-white shadow-xs' : 'text-ink-muted hover:text-primary-dark'"
                        class="min-h-[44px] rounded-lg px-3 py-2 text-xs font-bold transition cursor-pointer">
                        Karyawan Tertentu
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.schedules.store') }}" class="mt-4 space-y-4 text-xs">
                    @csrf
                    <input type="hidden" name="target_mode" :value="targetMode">

                    <div x-show="targetMode === 'division'" class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-primary-dark">Pilih Divisi Target</span>
                            <div class="flex items-center gap-2 text-[11px] font-bold">
                                <button type="button" @click="selectAllDivisions()" class="text-primary hover:underline cursor-pointer">Pilih Semua</button>
                                <span class="text-border">|</span>
                                <button type="button" @click="clearDivisions()" class="text-ink-muted hover:text-danger cursor-pointer">Reset</button>
                            </div>
                        </div>

                        @if ($divisionGroups->isNotEmpty())
                        <div class="max-h-52 overflow-y-auto rounded-xl bg-surface-muted border border-border p-2.5 space-y-1.5">
                            @foreach ($divisionGroups as $divGroup)
                            <label class="flex items-center justify-between gap-2 rounded-lg px-2.5 py-2 hover:bg-surface transition cursor-pointer">
                                <span class="flex items-center gap-2.5 min-w-0">
                                    <input
                                        type="checkbox"
                                        name="divisions[]"
                                        value="{{ $divGroup['name'] }}"
                                        x-model="selectedDivisions"
                                        :disabled="targetMode !== 'division'"
                                        class="h-4 w-4 rounded accent-primary shrink-0">
                                    <span class="font-bold text-primary-dark truncate">{{ $divGroup['name'] }}</span>
                                </span>
                                <span class="rounded-full bg-primary-soft px-2 py-0.5 text-[11px] font-bold text-primary-dark shrink-0 tabular-nums">
                                    {{ $divGroup['count'] }} staf
                                </span>
                            </label>
                            @endforeach
                        </div>
                        <p class="text-[11px] text-ink-muted">
                            Jadwal otomatis diterapkan ke seluruh karyawan aktif pada divisi terpilih (termasuk Shift Malam NOC &amp; Helpdesk).
                        </p>
                        @else
                        <p class="rounded-xl bg-surface-muted border border-border p-3 text-xs text-ink-muted">
                            Belum ada divisi karyawan aktif yang terdaftar.
                        </p>
                        @endif
                    </div>

                    <div x-show="targetMode === 'employee'" x-cloak>
                        <label for="sched-user" class="block font-bold text-primary-dark mb-1">Karyawan</label>
                        <select
                            id="sched-user"
                            name="user_id"
                            :required="targetMode === 'employee'"
                            :disabled="targetMode !== 'employee'"
                            class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                            <option value="">Pilih Karyawan</option>
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->id }}" @selected((string) old('user_id') === (string) $emp->id)>
                                    {{ $emp->name }} ({{ $emp->employee_code }} - {{ $emp->division }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="sched-shift" class="block font-bold text-primary-dark mb-1">Shift Kerja</label>
                        <select id="sched-shift" name="shift_id" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                            @foreach ($shifts as $shift)
                                <option value="{{ $shift->id }}" @selected((string) old('shift_id') === (string) $shift->id)>
                                    {{ $shift->name }} ({{ $shift->formattedTimeRange() }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="sched-start" class="block font-bold text-primary-dark mb-1">Dari Tanggal</label>
                            <input
                                id="sched-start"
                                type="date"
                                name="start_date"
                                required
                                value="{{ old('start_date', now()->toDateString()) }}"
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                        <div>
                            <label for="sched-end" class="block font-bold text-primary-dark mb-1">Sampai Tanggal</label>
                            <input
                                id="sched-end"
                                type="date"
                                name="end_date"
                                required
                                value="{{ old('end_date', now()->addDays(6)->toDateString()) }}"
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink">
                        </div>
                    </div>

                    <div class="rounded-xl bg-surface-muted border border-border p-3 space-y-2.5">
                        <label class="flex items-center gap-2.5 cursor-pointer">
                            <input
                                type="checkbox"
                                name="skip_weekends"
                                value="1"
                                x-model="skipWeekends"
                                class="h-4 w-4 rounded accent-primary shrink-0">
                            <span class="font-bold text-primary-dark">Lewati Akhir Pekan (Sabtu &amp; Minggu)</span>
                        </label>

                        <div class="pt-1 border-t border-border/70">
                            <p class="text-[11px] font-semibold text-ink-muted mb-1.5">Filter Hari Tertentu (Opsional, kosong = semua hari)</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($dayOptions as $isoDay => $dayLabel)
                                <label class="inline-flex items-center gap-1 rounded-lg bg-surface border border-border px-2 py-1 text-[11px] font-bold text-primary-dark cursor-pointer">
                                    <input
                                        type="checkbox"
                                        name="days_of_week[]"
                                        value="{{ $isoDay }}"
                                        @checked(in_array($isoDay, $selectedDaysOld, true))
                                        class="h-3.5 w-3.5 accent-primary">
                                    <span>{{ $dayLabel }}</span>
                                </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="w-full min-h-[48px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-3 text-sm font-bold text-white transition cursor-pointer">
                        <span x-text="targetMode === 'division' ? 'Terapkan Jadwal ke Divisi' : 'Simpan Jadwal Karyawan'">Terapkan Jadwal ke Divisi</span>
                    </button>
                </form>
            </div>
        </div>

        <div
            class="lg:col-span-8 space-y-4"
            x-data="{
                deleteModalOpen: false,
                deleteTarget: null,
                openDeleteModal(target) {
                    this.deleteTarget = target;
                    this.deleteModalOpen = true;
                },
                closeDeleteModal() {
                    this.deleteModalOpen = false;
                    this.deleteTarget = null;
                },
            }"
            @keydown.escape.window="if (deleteModalOpen) closeDeleteModal()">
            <form method="GET" action="{{ route('admin.schedules.index') }}" class="rounded-2xl bg-surface p-4 border border-border grid grid-cols-1 sm:grid-cols-12 gap-3">
                <div class="sm:col-span-3">
                    <label for="filter-start" class="block text-xs font-bold text-ink-muted mb-1">Mulai Minggu</label>
                    <input id="filter-start" type="date" name="start_date" value="{{ $weekStart->toDateString() }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>
                <div class="sm:col-span-3">
                    <label for="filter-division" class="block text-xs font-bold text-ink-muted mb-1">Filter Divisi</label>
                    <select id="filter-division" name="division" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        <option value="">Semua Divisi</option>
                        @foreach ($divisionGroups as $divGroup)
                            <option value="{{ $divGroup['name'] }}" @selected(strtolower($divisionFilter) === strtolower($divGroup['name']))>
                                {{ $divGroup['name'] }} ({{ $divGroup['count'] }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-4">
                    <label for="filter-user" class="block text-xs font-bold text-ink-muted mb-1">Filter Karyawan</label>
                    <select id="filter-user" name="user_id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        <option value="">Semua Karyawan</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}" @selected((string) $userIdFilter === (string) $emp->id)>
                                {{ $emp->name }} ({{ $emp->division }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2 flex items-end">
                    <button type="submit" class="w-full min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                        Tampilkan
                    </button>
                </div>
            </form>

            <div class="rounded-2xl bg-surface border border-border overflow-hidden">
                <div class="px-5 py-3.5 border-b border-border flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold text-primary-dark">
                            Periode {{ $weekStart->format('d M Y') }} s.d. {{ $weekEnd->format('d M Y') }}
                        </span>
                        @if ($divisionFilter !== '')
                        <span class="rounded-full bg-accent-soft px-2.5 py-0.5 text-[11px] font-bold text-primary-dark">
                            Divisi: {{ $divisionFilter }}
                        </span>
                        @endif
                    </div>
                    <span class="font-medium text-ink-muted tabular-nums">{{ $schedules->total() }} slot jadwal</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                            <tr>
                                <th class="px-5 py-3 font-bold">Tanggal</th>
                                <th class="px-5 py-3 font-bold">Karyawan &amp; Divisi</th>
                                <th class="px-5 py-3 font-bold">Shift</th>
                                <th class="px-5 py-3 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse ($schedules as $schedule)
                                <tr class="hover:bg-surface-subtle transition">
                                    <td class="px-5 py-3.5 text-xs font-bold text-primary-dark tabular-nums whitespace-nowrap">
                                        {{ $schedule->work_date->translatedFormat('D, d M Y') }}
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <p class="text-xs font-bold text-primary-dark">{{ $schedule->user?->name }}</p>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                            <span class="inline-flex items-center rounded-md bg-primary-soft px-2 py-0.5 text-[11px] font-bold text-primary-dark">
                                                {{ $schedule->user?->division ?? '-' }}
                                            </span>
                                            <span class="text-[11px] text-ink-muted">{{ $schedule->user?->employee_code }}</span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap">
                                        <span @class([
                                            'inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-bold',
                                            'bg-primary text-white' => $schedule->shift?->isOvernightShift(),
                                            'bg-accent-soft text-primary-dark' => ! ($schedule->shift?->isOvernightShift() ?? false),
                                        ])>
                                            {{ $schedule->shift?->name }} ({{ $schedule->shift?->formattedTimeRange() }})
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                        @php
                                            $deletePayload = [
                                                'action' => route('admin.schedules.destroy', $schedule),
                                                'employee' => $schedule->user?->name ?? 'Karyawan',
                                                'division' => $schedule->user?->division ?? '-',
                                                'date' => $schedule->work_date->translatedFormat('D, d M Y'),
                                                'shift' => trim(($schedule->shift?->name ?? 'Shift').' ('.($schedule->shift?->formattedTimeRange() ?? '-').')'),
                                            ];
                                        @endphp
                                        <button
                                            type="button"
                                            @click="openDeleteModal(@js($deletePayload))"
                                            class="min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger hover:text-white px-3 py-1.5 text-xs font-bold text-danger transition cursor-pointer">
                                            Hapus
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-5 py-8 text-center text-sm text-ink-muted">
                                        Belum ada jadwal shift pada filter ini. Tetapkan jadwal per divisi atau karyawan melalui formulir di sebelah kiri.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($schedules->hasPages())
                    <div class="p-4 border-t border-border">
                        {{ $schedules->links() }}
                    </div>
                @endif
            </div>

            <div
                x-show="deleteModalOpen"
                x-cloak
                x-transition.opacity
                role="dialog"
                aria-modal="true"
                aria-labelledby="schedule-delete-modal-title"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-primary-dark/60"
                @click.self="closeDeleteModal()">
                <div class="w-full max-w-md rounded-2xl bg-surface border border-border p-5 shadow-float space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 id="schedule-delete-modal-title" class="text-base font-bold text-primary-dark">Hapus Jadwal Shift?</h3>
                            <p class="text-xs text-ink-muted mt-1">Slot jadwal ini akan dihapus dari daftar kerja periode berjalan.</p>
                        </div>
                        <button
                            type="button"
                            @click="closeDeleteModal()"
                            aria-label="Tutup dialog"
                            class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center rounded-xl bg-surface-muted hover:bg-border text-ink-muted hover:text-primary-dark transition cursor-pointer">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="18" y1="6" x2="6" y2="18" />
                                <line x1="6" y1="6" x2="18" y2="18" />
                            </svg>
                        </button>
                    </div>

                    <div class="rounded-xl bg-surface-muted border border-border p-3.5 space-y-1 text-xs" x-show="deleteTarget">
                        <p class="font-bold text-primary-dark" x-text="deleteTarget?.employee"></p>
                        <p class="text-ink-muted">
                            <span x-text="deleteTarget?.division"></span> · <span x-text="deleteTarget?.date"></span>
                        </p>
                        <p class="font-semibold text-primary-dark pt-0.5" x-text="deleteTarget?.shift"></p>
                    </div>

                    <form method="POST" :action="deleteTarget?.action || '#'" class="flex items-center justify-end gap-2.5 pt-1">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="filter_start_date" value="{{ $weekStart->toDateString() }}">
                        <input type="hidden" name="filter_division" value="{{ $divisionFilter }}">
                        <input type="hidden" name="filter_user_id" value="{{ $userIdFilter ?? '' }}">

                        <button
                            type="button"
                            @click="closeDeleteModal()"
                            class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-border px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="min-h-[44px] rounded-xl bg-danger hover:opacity-90 px-4 py-2 text-xs font-bold text-white transition cursor-pointer">
                            Ya, Hapus Jadwal
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
