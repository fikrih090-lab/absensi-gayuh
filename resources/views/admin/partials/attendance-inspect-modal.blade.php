<div
    x-show="inspectModal"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="inspect-modal-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 backdrop-blur-xs p-4"
    @click.self="inspectModal = false"
    @keydown.escape.window="inspectModal = false"
>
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
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer"
            >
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
                        x-text="inspected?.isMissingClockOut ? 'Tidak Absen Pulang' : 'Belum absen pulang'"
                    ></div>
                </template>
            </div>
        </div>

        <div x-show="inspectedMapUrl" class="overflow-hidden rounded-xl border border-border h-44 bg-surface-muted">
            <iframe :src="inspectedMapUrl" class="h-full w-full border-0" title="Lokasi GPS karyawan" loading="lazy"></iframe>
        </div>

        <div class="rounded-xl bg-primary-soft p-4 text-xs space-y-1.5 text-primary-dark">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span><strong>Lokasi:</strong> <span x-text="inspected?.office"></span> (Jarak <strong x-text="(inspected?.distance ?? 0) + 'm'"></strong>, Akurasi ±<span x-text="inspected?.accuracy ?? '-'"></span>m)</span>
                <a
                    x-show="inspected?.latIn && inspected?.lngIn"
                    :href="'https://www.google.com/maps?q=' + inspected?.latIn + ',' + inspected?.lngIn"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="font-bold text-accent-strong underline underline-offset-2"
                >
                    Buka Google Maps
                </a>
            </div>
            <p><strong>IP Address:</strong> <span class="tabular-nums" x-text="inspected?.ipAddress || '-'"></span></p>
            <p class="break-all text-xs text-ink-muted"><strong>Perangkat:</strong> <span x-text="inspected?.deviceInfo || '-'"></span></p>
        </div>
    </div>
</div>
