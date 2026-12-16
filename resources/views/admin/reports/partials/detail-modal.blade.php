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
                <p class="text-[11px] font-semibold text-primary" x-show="detailRow?.overtimeLabel" x-text="'Lembur: ' + detailRow.overtimeLabel"></p>
                <p class="text-[11px] text-ink-muted" x-show="!detailRow?.overtimeLabel" x-text="detailRow?.isNightShift ? 'Shift Malam' : 'Shift Kerja'"></p>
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
