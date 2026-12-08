<div
    x-show="inspectModal"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="inspect-modal-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
    @click.self="inspectModal = false"
    @keydown.escape.window="inspectModal = false">
    <div class="w-full max-w-2xl rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto space-y-5">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="inspect-modal-title" class="text-base font-bold text-primary-dark" x-text="(inspected?.employeeName || '') + ' (' + (inspected?.employeeCode || '') + ')'"></h3>
                <p class="text-xs text-ink-muted mt-0.5" x-text="(inspected?.division || '') + ' | ' + (inspected?.date || '') + ' | Shift ' + (inspected?.shift || '-')"></p>
            </div>
            <button
                type="button"
                @click="inspectModal = false"
                aria-label="Tutup jendela inspeksi"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div x-show="inspected?.isFlagged" role="alert" class="rounded-xl bg-warning-soft border border-warning/35 px-4 py-3 text-xs font-bold text-warning">
            Peringatan Anomali: <span x-text="inspected?.flagReason || 'Indikasi titip absen (perangkat sama)'"></span>
        </div>

        <div x-show="inspected?.isMissingClockOut" role="alert" class="rounded-xl bg-danger-soft border border-danger/35 px-4 py-3 text-xs font-bold text-danger">
            Status Pulang: Tidak Absen Pulang (ditandai otomatis saat pergantian hari).
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                <p class="text-xs font-bold text-primary-dark">Foto Clock-In (<span x-text="inspected?.clockIn"></span>)</p>
                <template x-if="inspected?.photoInUrl">
                    <img :src="inspected.photoInUrl" alt="Foto selfie masuk karyawan" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                </template>
                <template x-if="!inspected?.photoInUrl">
                    <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Tidak ada foto masuk</div>
                </template>
            </div>

            <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                <p class="text-xs font-bold text-primary-dark">Foto Clock-Out (<span x-text="inspected?.clockOut"></span>)</p>
                <template x-if="inspected?.photoOutUrl">
                    <img :src="inspected.photoOutUrl" alt="Foto selfie pulang karyawan" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                </template>
                <template x-if="!inspected?.photoOutUrl">
                    <div
                        class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-semibold"
                        :class="inspected?.isMissingClockOut ? 'text-danger' : 'text-ink-muted'"
                        x-text="inspected?.isMissingClockOut ? 'Tidak Absen Pulang' : 'Belum absen pulang'"></div>
                </template>
            </div>
        </div>

        <div x-show="inspected?.requiresMidnight || inspected?.midnight1At || inspected?.midnight2At" x-cloak class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs font-bold text-primary-dark">Absen Tengah Malam (Shift Malam NOC / Helpdesk)</p>
                <span x-show="inspected?.midnightCompletion" class="rounded-full bg-primary-soft px-2.5 py-0.5 text-[11px] font-bold text-primary-dark" x-text="inspected?.midnightCompletion"></span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-bold text-primary-dark">
                            Tengah Malam 1 (<span x-text="inspected?.midnight1At || '--:--'"></span>)
                        </p>
                        <span x-show="inspected?.midnight1Target" class="text-[11px] font-semibold text-ink-muted" x-text="'Target ' + inspected?.midnight1Target"></span>
                    </div>
                    <template x-if="inspected?.midnight1PhotoUrl">
                        <img :src="inspected.midnight1PhotoUrl" alt="Foto selfie tengah malam 1" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                    </template>
                    <template x-if="!inspected?.midnight1PhotoUrl">
                        <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Belum diisi</div>
                    </template>
                    <p x-show="inspected?.midnight1At" class="text-[11px] font-semibold text-ink-muted">
                        <span x-text="inspected?.midnight1Late > 0 ? ('Lewat target +' + inspected.midnight1Late + ' mnt (Bebas Denda Rp 0)') : 'Tepat waktu (Bebas Denda Rp 0)'"></span>
                    </p>
                </div>

                <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-bold text-primary-dark">
                            Tengah Malam 2 (<span x-text="inspected?.midnight2At || '--:--'"></span>)
                        </p>
                        <span x-show="inspected?.midnight2Target" class="text-[11px] font-semibold text-ink-muted" x-text="'Target ' + inspected?.midnight2Target"></span>
                    </div>
                    <template x-if="inspected?.midnight2PhotoUrl">
                        <img :src="inspected.midnight2PhotoUrl" alt="Foto selfie tengah malam 2" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                    </template>
                    <template x-if="!inspected?.midnight2PhotoUrl">
                        <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Belum diisi</div>
                    </template>
                    <p x-show="inspected?.midnight2At" class="text-[11px] font-semibold text-ink-muted">
                        <span x-text="inspected?.midnight2Late > 0 ? ('Lewat target +' + inspected.midnight2Late + ' mnt (Bebas Denda Rp 0)') : 'Tepat waktu (Bebas Denda Rp 0)'"></span>
                    </p>
                </div>
            </div>
        </div>

        <div x-show="inspectedMapUrl" class="overflow-hidden rounded-xl border border-border h-44 bg-surface-muted">
            <iframe :src="inspectedMapUrl" class="h-full w-full border-0" title="Lokasi GPS karyawan" loading="lazy"></iframe>
        </div>

        <div class="rounded-xl bg-primary-soft p-4 text-xs space-y-1.5 text-primary-dark">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span><strong>Lokasi Masuk:</strong> <span x-text="inspected?.office"></span> (Jarak <strong x-text="(inspected?.distance ?? 0) + 'm'"></strong>, Akurasi ±<span x-text="inspected?.accuracy ?? '-'"></span>m)</span>
                <a
                    x-show="inspected?.latIn && inspected?.lngIn"
                    :href="'https://www.google.com/maps?q=' + inspected?.latIn + ',' + inspected?.lngIn"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="font-bold text-accent-strong underline underline-offset-2">
                    Buka Google Maps
                </a>
            </div>
            <p x-show="inspected?.clockOutOffice">
                <strong>Lokasi Pulang:</strong>
                <span x-text="inspected?.clockOutOffice"></span>
                <span x-show="inspected?.distanceOut !== null && inspected?.distanceOut !== undefined"> (Jarak <strong x-text="inspected?.distanceOut + 'm'"></strong>)</span>
            </p>
            <p><strong>IP Address:</strong> <span class="tabular-nums" x-text="inspected?.ipAddress || '-'"></span></p>
            <p class="break-all text-xs text-ink-muted"><strong>Perangkat:</strong> <span x-text="inspected?.deviceInfo || '-'"></span></p>
        </div>
    </div>
</div>