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
