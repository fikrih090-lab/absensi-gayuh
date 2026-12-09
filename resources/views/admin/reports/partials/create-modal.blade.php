<div
    x-show="createOpen"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="create-report-record-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4 overflow-y-auto"
    @click.self="createOpen = false">
    <div class="w-full max-w-xl rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-border my-auto">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="create-report-record-title" class="text-base font-bold text-primary-dark">Tambah Data Rekap Absensi</h3>
                <p class="text-xs text-ink-muted mt-0.5">Input absensi susulan atau koreksi manual. Jam pulang disimpan di tabel absen pulang terpisah dan tidak pernah berstatus telat.</p>
            </div>
            <button
                type="button"
                @click="createOpen = false"
                aria-label="Tutup modal tambah rekap"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted transition cursor-pointer shrink-0">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.reports.records.store') }}" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" name="filter_start_date" value="{{ $filters['start_date'] }}">
            <input type="hidden" name="filter_end_date" value="{{ $filters['end_date'] }}">
            <input type="hidden" name="filter_division" value="{{ $filters['division'] }}">
            <input type="hidden" name="filter_user_id" value="{{ $filters['user_id'] }}">
            <input type="hidden" name="filter_condition" value="{{ $filters['condition'] }}">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="sm:col-span-2">
                    <label for="create-user-id" class="block text-xs font-bold text-primary-dark mb-1">Karyawan</label>
                    <select id="create-user-id" name="user_id" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        <option value="">Pilih Karyawan</option>
                        @foreach ($employees as $emp)
                        <option value="{{ $emp->id }}" @selected((string) old('user_id') === (string) $emp->id)>
                            {{ $emp->employee_code }} - {{ $emp->name }} ({{ $emp->division }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="create-work-date" class="block text-xs font-bold text-primary-dark mb-1">Tanggal Kerja</label>
                    <input
                        id="create-work-date"
                        type="date"
                        name="work_date"
                        required
                        value="{{ old('work_date', $filters['end_date']) }}"
                        class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>

                <div>
                    <label for="create-shift-id" class="block text-xs font-bold text-primary-dark mb-1">Shift Kerja</label>
                    <select id="create-shift-id" name="shift_id" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        @foreach ($shifts as $shiftOption)
                        <option value="{{ $shiftOption->id }}" @selected((string) old('shift_id') === (string) $shiftOption->id)>
                            {{ $shiftOption->name }} ({{ $shiftOption->formattedTimeRange() }})
                        </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="create-clock-in" class="block text-xs font-bold text-primary-dark mb-1">Jam Masuk (WIB)</label>
                    <input
                        id="create-clock-in"
                        type="time"
                        name="clock_in_time"
                        value="{{ old('clock_in_time', '08:00') }}"
                        class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>

                <div>
                    <label for="create-clock-out" class="block text-xs font-bold text-primary-dark mb-1">Jam Pulang (Opsional, WIB)</label>
                    <input
                        id="create-clock-out"
                        type="time"
                        name="clock_out_time"
                        value="{{ old('clock_out_time') }}"
                        class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>

                <div>
                    <label for="create-status" class="block text-xs font-bold text-primary-dark mb-1">Status Kehadiran</label>
                    <select id="create-status" name="status" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        @foreach ($statusOptions as $st)
                        <option value="{{ $st->value }}" @selected(old('status', 'present') === $st->value)>{{ $st->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="create-late-minutes" class="block text-xs font-bold text-primary-dark mb-1">Menit Telat (Kosongkan = Otomatis)</label>
                    <input
                        id="create-late-minutes"
                        type="number"
                        min="0"
                        max="1440"
                        name="late_minutes"
                        value="{{ old('late_minutes') }}"
                        placeholder="Otomatis dari jadwal shift"
                        class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>

                <div class="sm:col-span-2">
                    <label for="create-office-id" class="block text-xs font-bold text-primary-dark mb-1">Lokasi Kantor (Opsional)</label>
                    <select id="create-office-id" name="office_id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        <option value="">Gunakan Lokasi Default Karyawan</option>
                        @foreach ($offices as $officeOption)
                        <option value="{{ $officeOption->id }}" @selected((string) old('office_id') === (string) $officeOption->id)>{{ $officeOption->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label for="create-notes" class="block text-xs font-bold text-primary-dark mb-1">Catatan (Opsional)</label>
                    <textarea
                        id="create-notes"
                        name="notes"
                        rows="2"
                        maxlength="500"
                        placeholder="Contoh: Koreksi absensi susulan atas persetujuan HRD"
                        class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs text-ink">{{ old('notes') }}</textarea>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-border">
                <button
                    type="button"
                    @click="createOpen = false"
                    class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-border/60 border border-border px-4 py-2 text-xs font-bold text-ink transition cursor-pointer">
                    Batal
                </button>
                <button
                    type="submit"
                    class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2 text-xs font-bold text-white transition cursor-pointer">
                    Simpan Data Rekap
                </button>
            </div>
        </form>
    </div>
</div>
