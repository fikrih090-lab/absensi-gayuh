<x-layouts.app :title="$pageTitle ?? 'Riwayat Absensi'">
    <div
        x-data="{
            previewModal: false,
            selectedItem: null,
            openPreview(item) {
                this.selectedItem = item;
                this.previewModal = true;
            }
        }"
        @keydown.escape.window="previewModal = false"
        class="space-y-6"
    >
        <div class="rounded-2xl bg-surface p-5 shadow-card border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-primary-dark">Log Kehadiran Bulanan</h2>
                <p class="text-xs text-ink-muted mt-0.5">Periode {{ $selectedMonth->translatedFormat('F Y') }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ $attendanceRoute }}"
                    class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-3.5 py-2 text-xs font-bold text-primary-dark transition"
                >
                    <x-nav-icon name="camera" class="h-4 w-4" aria-hidden="true" />
                    <span>Absensi Selfie</span>
                </a>
                <form method="GET" action="{{ $historyRoute }}" class="flex items-center gap-2">
                    <label for="history-month" class="sr-only">Pilih bulan</label>
                    <input
                        id="history-month"
                        type="month"
                        name="month"
                        value="{{ $monthInputValue }}"
                        class="min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2 text-xs font-bold text-primary-dark"
                    >
                    <button
                        type="submit"
                        class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
                    >
                        Tampilkan
                    </button>
                </form>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="rounded-2xl bg-surface p-4 shadow-card border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Hadir</p>
                <p class="mt-1.5 text-2xl font-bold text-primary-dark tabular-nums">{{ $summary['total_days'] }} <span class="text-xs font-medium text-ink-muted">hari</span></p>
            </div>
            <div class="rounded-2xl bg-surface p-4 shadow-card border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Jam Kerja</p>
                <p class="mt-1.5 text-2xl font-bold text-primary-dark tabular-nums">{{ $summary['formatted_total_hours'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 shadow-card border border-border">
                <p class="text-xs font-semibold text-ink-muted">Hari Terlambat</p>
                <p class="mt-1.5 text-2xl font-bold text-warning tabular-nums">{{ $summary['late_days'] }} <span class="text-xs font-medium text-ink-muted">hari</span></p>
            </div>
            <div class="rounded-2xl bg-surface p-4 shadow-card border border-border">
                <p class="text-xs font-semibold text-ink-muted">Akumulasi Telat</p>
                <p class="mt-1.5 text-2xl font-bold text-accent-strong tabular-nums">{{ $summary['total_late_minutes'] }} <span class="text-xs font-medium text-ink-muted">mnt</span></p>
            </div>
        </div>

        <div class="rounded-2xl bg-surface shadow-card border border-border overflow-hidden">
            @if ($attendances->isEmpty())
                <div class="p-10 text-center space-y-2">
                    <p class="text-sm font-bold text-primary-dark">Belum ada catatan absensi pada {{ $selectedMonth->translatedFormat('F Y') }}.</p>
                    <p class="text-xs text-ink-muted">Pilih bulan lain pada filter di atas atau lakukan Clock-In di halaman Absensi.</p>
                </div>
            @else
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-surface-muted text-[11px] uppercase tracking-wider text-ink-muted">
                            <tr>
                                <th class="px-5 py-3.5 font-bold">Tanggal &amp; Shift</th>
                                <th class="px-5 py-3.5 font-bold">Clock-In</th>
                                <th class="px-5 py-3.5 font-bold">Clock-Out</th>
                                <th class="px-5 py-3.5 font-bold">Durasi</th>
                                <th class="px-5 py-3.5 font-bold">Status &amp; Telat</th>
                                <th class="px-5 py-3.5 font-bold text-right">Bukti Selfie</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($attendances as $att)
                                @php
                                    $previewPayload = [
                                        'date' => $att->work_date->translatedFormat('l, d F Y'),
                                        'shift' => $att->shift?->name ?? '-',
                                        'office' => $att->office?->name ?? '-',
                                        'clockIn' => $att->clock_in_at?->format('H:i:s') ?? '--:--',
                                        'clockOut' => $att->clock_out_at?->format('H:i:s') ?? '--:--',
                                        'distance' => $att->distance_in_meters,
                                        'latIn' => $att->lat_in,
                                        'lngIn' => $att->lng_in,
                                        'isMissingClockOut' => $att->is_missing_clock_out,
                                        'photoInUrl' => $att->photoInUrl(),
                                        'photoOutUrl' => $att->photoOutUrl(),
                                    ];
                                @endphp
                                <tr @class(['hover:bg-surface-subtle transition', 'bg-danger-soft/35' => $att->is_missing_clock_out])>
                                    <td class="px-5 py-4">
                                        <p class="font-bold text-primary-dark">{{ $att->work_date->translatedFormat('d M Y') }}</p>
                                        <p class="text-xs text-ink-muted">{{ $att->shift?->name ?? '-' }} &middot; {{ $att->office?->name ?? '-' }}</p>
                                    </td>
                                    <td class="px-5 py-4 tabular-nums">
                                        <p class="font-bold text-primary-dark">{{ $att->clock_in_at?->format('H:i') ?? '--:--' }}</p>
                                        @if ($att->distance_in_meters !== null)
                                            <p class="text-xs text-ink-muted">Jarak {{ $att->distance_in_meters }}m</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 tabular-nums font-bold {{ $att->is_missing_clock_out ? 'text-danger' : 'text-primary-dark' }}">
                                        {{ $att->clock_out_at?->format('H:i') ?? ($att->is_missing_clock_out ? 'Tidak Absen Pulang' : '--:--') }}
                                    </td>
                                    <td class="px-5 py-4 tabular-nums text-xs font-semibold {{ $att->is_missing_clock_out ? 'text-danger' : 'text-ink-muted' }}">
                                        {{ $att->formattedWorkDuration() ?? ($att->is_missing_clock_out ? 'Tidak Absen Pulang' : 'Aktif / Belum pulang') }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <x-status-badge :status="$att->status" />
                                            @if ($att->is_missing_clock_out)
                                                <span class="inline-flex items-center rounded-full bg-danger-soft border border-danger/35 px-2.5 py-0.5 text-[11px] font-bold text-danger">
                                                    Tidak Absen Pulang
                                                </span>
                                            @endif
                                            @if ($att->late_minutes > 0)
                                                <span class="text-xs font-bold text-warning">+{{ $att->late_minutes }} mnt</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        <button
                                            type="button"
                                            @click="openPreview(@js($previewPayload))"
                                            class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-accent-soft hover:bg-accent px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                                        >
                                            <x-nav-icon name="camera" class="h-4 w-4 text-accent-strong" aria-hidden="true" />
                                            <span>Detail Foto</span>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="md:hidden divide-y divide-border">
                    @foreach ($attendances as $att)
                        @php
                            $previewPayload = [
                                'date' => $att->work_date->translatedFormat('l, d F Y'),
                                'shift' => $att->shift?->name ?? '-',
                                'office' => $att->office?->name ?? '-',
                                'clockIn' => $att->clock_in_at?->format('H:i:s') ?? '--:--',
                                'clockOut' => $att->clock_out_at?->format('H:i:s') ?? '--:--',
                                'distance' => $att->distance_in_meters,
                                'latIn' => $att->lat_in,
                                'lngIn' => $att->lng_in,
                                'isMissingClockOut' => $att->is_missing_clock_out,
                                'photoInUrl' => $att->photoInUrl(),
                                'photoOutUrl' => $att->photoOutUrl(),
                            ];
                        @endphp
                        <div @class(['p-4 space-y-2.5', 'bg-danger-soft/35' => $att->is_missing_clock_out])>
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-bold text-primary-dark">{{ $att->work_date->translatedFormat('l, d M Y') }}</p>
                                    <p class="text-xs text-ink-muted">{{ $att->shift?->name ?? '-' }} &middot; {{ $att->office?->name ?? '-' }}</p>
                                </div>
                                <div class="flex flex-wrap justify-end gap-1">
                                    <x-status-badge :status="$att->status" />
                                    @if ($att->is_missing_clock_out)
                                        <span class="inline-flex items-center rounded-full bg-danger-soft border border-danger/35 px-2.5 py-0.5 text-[11px] font-bold text-danger">
                                            Tidak Absen Pulang
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-2 rounded-xl bg-surface-muted p-2.5 text-center text-xs tabular-nums">
                                <div>
                                    <span class="block text-[11px] text-ink-muted">Masuk</span>
                                    <span class="font-bold text-primary-dark">{{ $att->clock_in_at?->format('H:i') ?? '--:--' }}</span>
                                </div>
                                <div>
                                    <span class="block text-[11px] text-ink-muted">Pulang</span>
                                    <span class="font-bold {{ $att->is_missing_clock_out ? 'text-danger' : 'text-primary-dark' }}">{{ $att->clock_out_at?->format('H:i') ?? ($att->is_missing_clock_out ? 'Lupa' : '--:--') }}</span>
                                </div>
                                <div>
                                    <span class="block text-[11px] text-ink-muted">Durasi</span>
                                    <span class="font-bold text-primary-dark">{{ $att->formattedWorkDuration() ?? '-' }}</span>
                                </div>
                            </div>

                            <div class="flex items-center justify-between text-xs pt-0.5">
                                <span class="text-ink-muted">
                                    @if ($att->late_minutes > 0)
                                        <span class="font-bold text-warning">Terlambat {{ $att->late_minutes }} menit</span>
                                    @else
                                        Jarak {{ $att->distance_in_meters ?? 0 }}m
                                    @endif
                                </span>
                                <button
                                    type="button"
                                    @click="openPreview(@js($previewPayload))"
                                    class="min-h-[44px] inline-flex items-center px-2 font-bold text-primary-dark hover:text-accent-strong underline underline-offset-2 cursor-pointer"
                                >
                                    Lihat Foto &amp; GPS
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div
            x-show="previewModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="history-preview-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
            @click.self="previewModal = false"
        >
            <div class="w-full max-w-xl rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 id="history-preview-title" class="text-base font-bold text-primary-dark" x-text="selectedItem?.date"></h3>
                        <p class="text-xs text-ink-muted mt-0.5" x-text="(selectedItem?.shift || '-') + ' | ' + (selectedItem?.office || '-')"></p>
                    </div>
                    <button
                        type="button"
                        @click="previewModal = false"
                        aria-label="Tutup pratinjau foto"
                        class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div x-show="selectedItem?.isMissingClockOut" role="alert" class="mt-4 rounded-xl bg-danger-soft border border-danger/35 px-4 py-3 text-xs font-bold text-danger">
                    Peringatan: Tidak Absen Pulang (ditandai otomatis saat pergantian hari).
                </div>

                <div class="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                        <p class="text-xs font-bold text-primary-dark">Selfie Masuk (<span x-text="selectedItem?.clockIn"></span>)</p>
                        <template x-if="selectedItem?.photoInUrl">
                            <img :src="selectedItem.photoInUrl" alt="Foto selfie masuk" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                        </template>
                        <template x-if="!selectedItem?.photoInUrl">
                            <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Tidak ada foto</div>
                        </template>
                    </div>

                    <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                        <p class="text-xs font-bold text-primary-dark">Selfie Pulang (<span x-text="selectedItem?.clockOut"></span>)</p>
                        <template x-if="selectedItem?.photoOutUrl">
                            <img :src="selectedItem.photoOutUrl" alt="Foto selfie pulang" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                        </template>
                        <template x-if="!selectedItem?.photoOutUrl">
                            <div
                                class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-semibold"
                                :class="selectedItem?.isMissingClockOut ? 'text-danger' : 'text-ink-muted'"
                                x-text="selectedItem?.isMissingClockOut ? 'Tidak Absen Pulang' : 'Belum absen pulang'"
                            ></div>
                        </template>
                    </div>
                </div>

                <div x-show="selectedItem?.latIn && selectedItem?.lngIn" class="mt-4 rounded-xl bg-primary-soft px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <span class="text-primary-dark tabular-nums">
                        GPS Masuk: <strong x-text="selectedItem?.latIn + ', ' + selectedItem?.lngIn"></strong>
                        (<span x-text="(selectedItem?.distance ?? 0) + 'm'"></span>)
                    </span>
                    <a
                        :href="'https://www.google.com/maps?q=' + selectedItem?.latIn + ',' + selectedItem?.lngIn"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-bold text-accent-strong underline underline-offset-2"
                    >
                        Lihat di Google Maps
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
