<div
    x-show="detailOpen"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="report-detail-modal-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4 overflow-y-auto"
    @click.self="detailOpen = false">
    <div class="w-full max-w-2xl rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto space-y-5 my-auto">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <h3 id="report-detail-modal-title" class="text-base font-bold text-primary-dark truncate" x-text="(detailRow?.employeeName || '-') + ' (' + (detailRow?.employeeCode || '-') + ')'"></h3>
                <p class="text-xs text-ink-muted mt-0.5" x-text="(detailRow?.division || '-') + ' · ' + (detailRow?.dateLabel || '-') + ' · Shift ' + (detailRow?.shiftName || '-') + ' (' + (detailRow?.shiftRange || '-') + ')'"></p>
            </div>
            <button
                type="button"
                @click="detailOpen = false"
                aria-label="Tutup detail log kehadiran"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted transition cursor-pointer shrink-0">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-xs tabular-nums">
            <div class="rounded-xl bg-surface-muted border border-border p-3">
                <p class="text-[11px] font-semibold text-ink-muted">Jam Masuk</p>
                <p class="mt-1 text-sm font-bold text-primary-dark" x-text="detailRow?.clockIn || '--:--'"></p>
                <p class="text-[11px] text-ink-muted" x-text="detailRow?.lateMinutes > 0 ? ('Telat +' + detailRow.lateMinutes + ' mnt') : (detailRow?.statusLabel || '-')"></p>
            </div>
            <div class="rounded-xl bg-surface-muted border border-border p-3">
                <p class="text-[11px] font-semibold text-ink-muted">Jam Pulang</p>
                <p class="mt-1 text-sm font-bold" :class="detailRow?.isMissingClockOut ? 'text-danger' : 'text-primary-dark'" x-text="detailRow?.clockOut || '--:--'"></p>
                <p class="text-[11px] text-ink-muted" x-text="detailRow?.hasCheckedOut ? 'Tercatat (Bebas Telat)' : (detailRow?.isMissingClockOut ? 'Tidak Absen Pulang' : 'Sesi aktif')"></p>
            </div>
            <div class="rounded-xl bg-surface-muted border border-border p-3">
                <p class="text-[11px] font-semibold text-ink-muted">Durasi Kerja</p>
                <p class="mt-1 text-sm font-bold text-primary-dark" x-text="detailRow?.workDuration || '-'"></p>
                <p class="text-[11px] text-ink-muted" x-text="detailRow?.isNightShift ? 'Shift Malam' : 'Shift Kerja'"></p>
            </div>
            <div class="rounded-xl bg-surface-muted border border-border p-3">
                <p class="text-[11px] font-semibold text-ink-muted">Denda Aktif</p>
                <p class="mt-1 text-sm font-bold text-primary-dark" x-text="detailRow?.penaltyFormatted || 'Rp 0'"></p>
                <p class="text-[11px] text-accent-strong font-semibold" x-show="detailRow?.leaveDeductDays > 0" x-text="'Potong ' + detailRow.leaveDeductDays + ' hr cuti'"></p>
                <p class="text-[11px] text-ink-muted" x-show="!(detailRow?.leaveDeductDays > 0)">Checkpoint malam Rp 0</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                <p class="text-xs font-bold text-primary-dark">Foto Selfie Masuk (<span x-text="detailRow?.clockIn || '--:--'"></span>)</p>
                <template x-if="detailRow?.photoInUrl">
                    <img :src="detailRow.photoInUrl" alt="Foto selfie stamp masuk" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                </template>
                <template x-if="!detailRow?.photoInUrl">
                    <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Tidak ada foto masuk</div>
                </template>
            </div>

            <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                <p class="text-xs font-bold text-primary-dark">Foto Selfie Pulang (<span x-text="detailRow?.clockOut || '--:--'"></span>)</p>
                <template x-if="detailRow?.photoOutUrl">
                    <img :src="detailRow.photoOutUrl" alt="Foto selfie stamp pulang" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                </template>
                <template x-if="!detailRow?.photoOutUrl">
                    <div
                        class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-semibold"
                        :class="detailRow?.isMissingClockOut ? 'text-danger' : 'text-ink-muted'"
                        x-text="detailRow?.isMissingClockOut ? 'Tidak Absen Pulang' : 'Tidak ada foto pulang'"></div>
                </template>
            </div>
        </div>

        <div x-show="detailRow?.requiresMidnight || detailRow?.midnight1At || detailRow?.midnight2At" x-cloak class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs font-bold text-primary-dark">Checkpoint Shift Malam (NOC 03:00 &amp; 06:00 / Helpdesk 04:00 &amp; 07:00)</p>
                <span x-show="detailRow?.midnightCompletion" class="rounded-full bg-primary-soft px-2.5 py-0.5 text-[11px] font-bold text-primary-dark" x-text="detailRow?.midnightCompletion"></span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-primary-dark">Tengah Malam 1 (<span x-text="detailRow?.midnight1At || '--:--'"></span>)</span>
                        <span x-show="detailRow?.midnight1Target" class="text-[11px] font-semibold text-ink-muted" x-text="'Target ' + detailRow.midnight1Target + ' WIB'"></span>
                    </div>
                    <template x-if="detailRow?.midnight1PhotoUrl">
                        <img :src="detailRow.midnight1PhotoUrl" alt="Foto checkpoint tengah malam 1" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                    </template>
                    <template x-if="!detailRow?.midnight1PhotoUrl">
                        <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Belum diisi</div>
                    </template>
                    <p x-show="detailRow?.midnight1At" class="text-[11px] font-semibold text-success">
                        Tercatat (Shift Malam, Bebas Telat &amp; Denda Rp 0)
                    </p>
                </div>

                <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <span class="font-bold text-primary-dark">Tengah Malam 2 (<span x-text="detailRow?.midnight2At || '--:--'"></span>)</span>
                        <span x-show="detailRow?.midnight2Target" class="text-[11px] font-semibold text-ink-muted" x-text="'Target ' + detailRow.midnight2Target + ' WIB'"></span>
                    </div>
                    <template x-if="detailRow?.midnight2PhotoUrl">
                        <img :src="detailRow.midnight2PhotoUrl" alt="Foto checkpoint tengah malam 2" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                    </template>
                    <template x-if="!detailRow?.midnight2PhotoUrl">
                        <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Belum diisi</div>
                    </template>
                    <p x-show="detailRow?.midnight2At" class="text-[11px] font-semibold text-success">
                        Tercatat (Shift Malam, Bebas Telat &amp; Denda Rp 0)
                    </p>
                </div>
            </div>
        </div>

        <div class="rounded-xl bg-primary-soft p-4 text-xs space-y-1.5 text-primary-dark">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span>
                    <strong>Lokasi Masuk:</strong> <span x-text="detailRow?.officeIn || '-'"></span>
                    <span x-show="detailRow?.distanceIn !== null && detailRow?.distanceIn !== undefined"> (Jarak <strong x-text="detailRow.distanceIn + 'm'"></strong>)</span>
                </span>
                <a
                    x-show="detailRow?.latIn && detailRow?.lngIn"
                    :href="'https://www.google.com/maps?q=' + detailRow?.latIn + ',' + detailRow?.lngIn"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="font-bold text-accent-strong underline underline-offset-2">
                    Buka Google Maps
                </a>
            </div>
            <p x-show="detailRow?.officeOut">
                <strong>Lokasi Pulang:</strong> <span x-text="detailRow?.officeOut"></span>
                <span x-show="detailRow?.distanceOut !== null && detailRow?.distanceOut !== undefined"> (Jarak <strong x-text="detailRow.distanceOut + 'm'"></strong>)</span>
            </p>
            <p x-show="detailRow?.notes">
                <strong>Catatan Rekap:</strong> <span x-text="detailRow?.notes"></span>
            </p>
            <p x-show="detailRow?.isFlagged" class="font-bold text-warning">
                Anomali: <span x-text="detailRow?.flagReason || 'Indikasi titip absen'"></span>
            </p>
        </div>
    </div>
</div>

@if ($canManageReports ?? false)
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

<div
    x-show="editOpen"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="edit-report-record-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4 overflow-y-auto"
    @click.self="editOpen = false">
    <div class="w-full max-w-xl rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-border my-auto">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="edit-report-record-title" class="text-base font-bold text-primary-dark">Edit Data Rekap Absensi</h3>
                <p class="text-xs text-ink-muted mt-0.5">
                    <strong class="text-primary-dark" x-text="editForm.employeeName"></strong>
                    (<span x-text="editForm.employeeCode"></span>) &middot; Tanggal <strong class="text-primary-dark" x-text="editForm.workDateLabel"></strong>
                </p>
            </div>
            <button
                type="button"
                @click="editOpen = false"
                aria-label="Tutup modal edit rekap"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted transition cursor-pointer shrink-0">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <form method="POST" :action="editForm.updateUrl" class="mt-4 space-y-4">
            @csrf
            @method('PUT')
            <input type="hidden" name="filter_start_date" value="{{ $filters['start_date'] }}">
            <input type="hidden" name="filter_end_date" value="{{ $filters['end_date'] }}">
            <input type="hidden" name="filter_division" value="{{ $filters['division'] }}">
            <input type="hidden" name="filter_user_id" value="{{ $filters['user_id'] }}">
            <input type="hidden" name="filter_condition" value="{{ $filters['condition'] }}">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label for="edit-shift-id" class="block text-xs font-bold text-primary-dark mb-1">Shift Kerja</label>
                    <select id="edit-shift-id" name="shift_id" x-model="editForm.shiftId" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        @foreach ($shifts as $shiftOption)
                        <option value="{{ $shiftOption->id }}">{{ $shiftOption->name }} ({{ $shiftOption->formattedTimeRange() }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="edit-office-id" class="block text-xs font-bold text-primary-dark mb-1">Lokasi Kantor</label>
                    <select id="edit-office-id" name="office_id" x-model="editForm.officeId" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        <option value="">Lokasi Default Karyawan</option>
                        @foreach ($offices as $officeOption)
                        <option value="{{ $officeOption->id }}">{{ $officeOption->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="edit-clock-in" class="block text-xs font-bold text-primary-dark mb-1">Jam Masuk (WIB)</label>
                    <input
                        id="edit-clock-in"
                        type="time"
                        name="clock_in_time"
                        x-model="editForm.clockInTime"
                        class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>

                <div>
                    <label for="edit-clock-out" class="block text-xs font-bold text-primary-dark mb-1">Jam Pulang (Tabel Pulang, Bebas Telat)</label>
                    <input
                        id="edit-clock-out"
                        type="time"
                        name="clock_out_time"
                        x-model="editForm.clockOutTime"
                        class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>

                <div>
                    <label for="edit-status" class="block text-xs font-bold text-primary-dark mb-1">Status Kehadiran</label>
                    <select id="edit-status" name="status" x-model="editForm.status" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        @foreach ($statusOptions as $st)
                        <option value="{{ $st->value }}">{{ $st->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="edit-late-minutes" class="block text-xs font-bold text-primary-dark mb-1">Menit Telat Masuk</label>
                    <input
                        id="edit-late-minutes"
                        type="number"
                        min="0"
                        max="1440"
                        name="late_minutes"
                        x-model="editForm.lateMinutes"
                        class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>

                <div class="sm:col-span-2">
                    <label for="edit-notes" class="block text-xs font-bold text-primary-dark mb-1">Catatan Koreksi</label>
                    <textarea
                        id="edit-notes"
                        name="notes"
                        rows="2"
                        maxlength="500"
                        x-model="editForm.notes"
                        placeholder="Catatan penyesuaian data absensi"
                        class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs text-ink"></textarea>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-border">
                <button
                    type="button"
                    @click="editOpen = false"
                    class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-border/60 border border-border px-4 py-2 text-xs font-bold text-ink transition cursor-pointer">
                    Batal
                </button>
                <button
                    type="submit"
                    class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2 text-xs font-bold text-white transition cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<div
    x-show="deleteOpen"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="delete-report-record-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
    @click.self="deleteOpen = false">
    <div class="w-full max-w-md rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-border">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="delete-report-record-title" class="text-base font-bold text-danger">Hapus Data Rekap Absensi</h3>
                <p class="text-xs text-ink-muted mt-0.5">Tindakan ini akan menghapus catatan masuk, absen pulang terkait, log percobaan masuk, dan denda terkait secara permanen.</p>
            </div>
            <button
                type="button"
                @click="deleteOpen = false"
                aria-label="Tutup dialog hapus satuan"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted transition cursor-pointer shrink-0">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="mt-4 rounded-xl bg-danger-soft/70 border border-danger/25 p-3.5 text-xs space-y-1">
            <p class="font-bold text-primary-dark" x-text="deleteTarget.employeeName"></p>
            <p class="text-ink-muted">
                Tanggal: <strong class="text-ink" x-text="deleteTarget.workDateLabel"></strong> &middot;
                Shift: <strong class="text-ink" x-text="deleteTarget.shiftName"></strong>
            </p>
            <p class="text-ink-muted tabular-nums">
                Masuk: <strong class="text-ink" x-text="deleteTarget.clockInLabel"></strong> &middot;
                Pulang: <strong class="text-ink" x-text="deleteTarget.clockOutLabel"></strong>
            </p>
        </div>

        <form method="POST" :action="deleteTarget.deleteUrl" class="mt-5 flex items-center justify-end gap-2">
            @csrf
            @method('DELETE')
            <input type="hidden" name="filter_start_date" value="{{ $filters['start_date'] }}">
            <input type="hidden" name="filter_end_date" value="{{ $filters['end_date'] }}">
            <input type="hidden" name="filter_division" value="{{ $filters['division'] }}">
            <input type="hidden" name="filter_user_id" value="{{ $filters['user_id'] }}">
            <input type="hidden" name="filter_condition" value="{{ $filters['condition'] }}">

            <button
                type="button"
                @click="deleteOpen = false"
                class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-border/60 border border-border px-4 py-2 text-xs font-bold text-ink transition cursor-pointer">
                Batal
            </button>
            <button
                type="submit"
                class="min-h-[44px] rounded-xl bg-danger hover:opacity-90 px-4 py-2 text-xs font-bold text-white transition cursor-pointer">
                Hapus Permanen
            </button>
        </form>
    </div>
</div>

<div
    x-show="clearAllOpen"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="clear-all-reports-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/65 p-4 overflow-y-auto"
    @click.self="clearAllOpen = false">
    <div class="w-full max-w-lg rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-danger/35 my-auto">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="clear-all-reports-title" class="text-base font-bold text-danger">Clear All Data Rekap Absensi</h3>
                <p class="text-xs text-ink-muted mt-0.5">Verifikasi kebenaran berlapis diperlukan sebelum membersihkan data rekap atau data uji coba.</p>
            </div>
            <button
                type="button"
                @click="clearAllOpen = false"
                aria-label="Tutup dialog Clear All"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted transition cursor-pointer shrink-0">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.reports.clear-all') }}" class="mt-4 space-y-4">
            @csrf
            @method('DELETE')
            <input type="hidden" name="start_date" value="{{ $filters['start_date'] }}">
            <input type="hidden" name="end_date" value="{{ $filters['end_date'] }}">
            <input type="hidden" name="division" value="{{ $filters['division'] }}">
            <input type="hidden" name="user_id" value="{{ $filters['user_id'] }}">
            <input type="hidden" name="condition" value="{{ $filters['condition'] }}">
            <input type="hidden" name="filter_start_date" value="{{ $filters['start_date'] }}">
            <input type="hidden" name="filter_end_date" value="{{ $filters['end_date'] }}">
            <input type="hidden" name="filter_division" value="{{ $filters['division'] }}">
            <input type="hidden" name="filter_user_id" value="{{ $filters['user_id'] }}">
            <input type="hidden" name="filter_condition" value="{{ $filters['condition'] }}">

            <div class="rounded-xl bg-danger-soft border border-danger/30 p-3.5 text-xs text-danger space-y-1">
                <p class="font-bold">Peringatan Keamanan Data:</p>
                <p>Data absen masuk, tabel absen pulang terpisah, log masuk ulang, dan penalti terkait akan dihapus permanen dalam satu transaksi database. Aktivitas ini dicatat pada log audit sistem.</p>
            </div>

            <div class="space-y-2">
                <p class="text-xs font-bold text-primary-dark">Pilih Cakupan Penghapusan</p>
                <label class="flex items-start gap-2.5 rounded-xl bg-surface-muted border border-border p-3 cursor-pointer">
                    <input type="radio" name="scope" value="filtered" x-model="clearForm.scope" class="mt-0.5 h-4 w-4 accent-danger">
                    <span class="text-xs">
                        <strong class="block text-primary-dark">Hapus Sesuai Filter Aktif ({{ $detailRows->total() }} catatan)</strong>
                        <span class="text-ink-muted">Periode {{ $report['start_date']->translatedFormat('d M Y') }} s.d. {{ $report['end_date']->translatedFormat('d M Y') }}{{ $filters['division'] ? ' · Divisi '.$filters['division'] : '' }}</span>
                    </span>
                </label>
                <label class="flex items-start gap-2.5 rounded-xl bg-surface-muted border border-border p-3 cursor-pointer">
                    <input type="radio" name="scope" value="all" x-model="clearForm.scope" class="mt-0.5 h-4 w-4 accent-danger">
                    <span class="text-xs">
                        <strong class="block text-danger">Hapus Seluruh Data Rekap &amp; Uji Coba (Semua Tanggal)</strong>
                        <span class="text-ink-muted">Mengosongkan seluruh tabel absen masuk, absen pulang, dan penalti absensi. Data akun karyawan, shift, dan kantor tetap aman.</span>
                    </span>
                </label>
            </div>

            <label class="flex items-start gap-2.5 rounded-xl bg-surface-muted border border-border p-3 cursor-pointer">
                <input
                    type="checkbox"
                    name="confirm_irreversible"
                    value="1"
                    x-model="clearForm.confirmIrreversible"
                    class="mt-0.5 h-4 w-4 accent-danger">
                <span class="text-xs font-semibold text-ink">
                    Saya memastikan data yang dipilih benar untuk dihapus dan memahami bahwa penghapusan ini bersifat permanen serta tidak dapat dikembalikan.
                </span>
            </label>

            <div>
                <label for="clear-confirm-keyword" class="block text-xs font-bold text-primary-dark mb-1">
                    Ketik <code class="rounded bg-danger-soft px-1.5 py-0.5 text-danger font-mono">{{ $clearConfirmationKeyword }}</code> untuk mengaktifkan tombol hapus
                </label>
                <input
                    id="clear-confirm-keyword"
                    type="text"
                    name="confirm_keyword"
                    x-model="clearForm.confirmKeyword"
                    autocomplete="off"
                    placeholder="{{ $clearConfirmationKeyword }}"
                    class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-bold tracking-wide text-ink uppercase">
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-border">
                <button
                    type="button"
                    @click="clearAllOpen = false"
                    class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-border/60 border border-border px-4 py-2 text-xs font-bold text-ink transition cursor-pointer">
                    Batal
                </button>
                <button
                    type="submit"
                    :disabled="!canSubmitClearAll"
                    class="min-h-[44px] rounded-xl bg-danger hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed px-5 py-2 text-xs font-bold text-white transition cursor-pointer">
                    Eksekusi Clear All
                </button>
            </div>
        </form>
    </div>
</div>
@endif
