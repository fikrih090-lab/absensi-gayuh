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
        class="space-y-6">
        <div class="rounded-2xl bg-surface p-5 border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-primary-dark">Log Kehadiran Bulanan</h2>
                <p class="text-xs text-ink-muted mt-0.5">Periode {{ $selectedMonth->translatedFormat('F Y') }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ $attendanceRoute }}"
                    class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-3.5 py-2 text-xs font-bold text-primary-dark transition">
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
                        class="min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2 text-xs font-bold text-primary-dark">
                    <button
                        type="submit"
                        class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer">
                        Tampilkan
                    </button>
                </form>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Hadir</p>
                <p class="mt-1.5 text-2xl font-bold text-primary-dark tabular-nums">{{ $summary['total_days'] }} <span class="text-xs font-medium text-ink-muted">hari</span></p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Jam Kerja</p>
                <p class="mt-1.5 text-2xl font-bold text-primary-dark tabular-nums">{{ $summary['formatted_total_hours'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Hari Terlambat</p>
                <p class="mt-1.5 text-2xl font-bold text-warning tabular-nums">{{ $summary['late_days'] }} <span class="text-xs font-medium text-ink-muted">hari</span></p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Akumulasi Telat</p>
                <p class="mt-1.5 text-2xl font-bold text-accent-strong tabular-nums">{{ $summary['total_late_minutes'] }} <span class="text-xs font-medium text-ink-muted">mnt</span></p>
            </div>
        </div>

        <div class="rounded-2xl bg-surface border border-border overflow-hidden">
            @if ($attendances->isEmpty())
            <div class="p-10 text-center space-y-2">
                <p class="text-sm font-bold text-primary-dark">Belum ada catatan absensi pada {{ $selectedMonth->translatedFormat('F Y') }}.</p>
                <p class="text-xs text-ink-muted">Pilih bulan lain pada filter di atas atau lakukan Clock-In di halaman Absensi.</p>
            </div>
            @else
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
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
                        $requiresMidnight = $att->requiresMidnightCheckpoints();
                        $midnightTargets = $att->midnightCheckpointTargets();
                        $resolvedClockOutAt = $att->resolvedClockOutAt();
                        $resolvedClockOutOffice = $att->resolvedClockOutOffice();
                        $isMissingClockOut = $att->isEffectivelyMissingClockOut();
                        $isCrossDayCheckout = $resolvedClockOutAt !== null && $resolvedClockOutAt->toDateString() !== $att->work_date->toDateString();
                        $previewPayload = [
                        'date' => $att->work_date->translatedFormat('l, d F Y'),
                        'shift' => $att->shift?->name ?? '-',
                        'office' => $att->office?->name ?? '-',
                        'clockIn' => $att->clock_in_at?->format('H:i:s') ?? '--:--',
                        'clockOut' => $resolvedClockOutAt?->format('H:i:s') ?? '--:--',
                        'distance' => $att->distance_in_meters,
                        'latIn' => $att->lat_in,
                        'lngIn' => $att->lng_in,
                        'isMissingClockOut' => $isMissingClockOut,
                        'photoInUrl' => $att->photoInUrl(),
                        'photoOutUrl' => $att->photoOutUrl(),
                        'requiresMidnight' => $requiresMidnight,
                        'midnightCompletion' => $att->midnightCompletionLabel(),
                        'midnight1Target' => $midnightTargets[1] ?? null,
                        'midnight1At' => $att->midnight_check_1_at?->format('H:i:s'),
                        'midnight1Late' => (int) ($att->midnight_check_1_late_minutes ?? 0),
                        'midnight1PhotoUrl' => $att->photoMidnightCheck1Url(),
                        'midnight2Target' => $midnightTargets[2] ?? null,
                        'midnight2At' => $att->midnight_check_2_at?->format('H:i:s'),
                        'midnight2Late' => (int) ($att->midnight_check_2_late_minutes ?? 0),
                        'midnight2PhotoUrl' => $att->photoMidnightCheck2Url(),
                        ];
                        @endphp
                        <tr @class(['hover:bg-surface-subtle transition', 'bg-danger-soft/35'=> $isMissingClockOut])>
                            <td class="px-5 py-4">
                                <p class="font-bold text-primary-dark">{{ $att->work_date->translatedFormat('d M Y') }}</p>
                                <p class="text-xs text-ink-muted">{{ $att->shift?->name ?? '-' }} &middot; {{ $att->office?->name ?? '-' }}</p>
                                @if ($resolvedClockOutOffice && $resolvedClockOutOffice->id !== $att->office_id)
                                <p class="text-[11px] font-semibold text-accent-strong">Pulang: {{ $resolvedClockOutOffice->name }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-4 tabular-nums">
                                <p class="font-bold text-primary-dark">{{ $att->clock_in_at?->format('H:i') ?? '--:--' }}</p>
                                @if ($att->distance_in_meters !== null)
                                <p class="text-xs text-ink-muted">Jarak {{ $att->distance_in_meters }}m</p>
                                @endif
                                @if ($requiresMidnight || $att->midnight_check_1_at || $att->midnight_check_2_at)
                                <p class="text-[11px] font-semibold text-primary-dark mt-0.5">
                                    TM1: {{ $att->midnight_check_1_at?->format('H:i') ?? '--:--' }} &middot; TM2: {{ $att->midnight_check_2_at?->format('H:i') ?? '--:--' }}
                                </p>
                                @endif
                            </td>
                            <td class="px-5 py-4 tabular-nums font-bold {{ $isMissingClockOut ? 'text-danger' : 'text-primary-dark' }}">
                                @if ($resolvedClockOutAt)
                                {{ $resolvedClockOutAt->format('H:i') }}@if ($isCrossDayCheckout) <span class="text-[11px] font-semibold text-ink-muted">(+1h)</span>@endif
                                @elseif ($isMissingClockOut)
                                Tidak Absen Pulang
                                @elseif ($att->clock_in_at)
                                <span class="text-xs font-semibold text-primary">Sedang Berlangsung</span>
                                @else
                                --:--
                                @endif
                            </td>
                            <td class="px-5 py-4 tabular-nums text-xs font-semibold {{ $isMissingClockOut ? 'text-danger' : 'text-ink-muted' }}">
                                {{ $att->formattedWorkDuration() ?? ($isMissingClockOut ? 'Tidak Absen Pulang' : 'Aktif / Belum pulang') }}
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-status-badge :status="$att->status" />
                                    @if ($isMissingClockOut)
                                    <span class="inline-flex items-center rounded-full bg-danger-soft border border-danger/35 px-2.5 py-0.5 text-[11px] font-bold text-danger">
                                        Tidak Absen Pulang
                                    </span>
                                    @endif
                                    @if ($requiresMidnight)
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $att->completedNightStepsCount() === 4 ? 'bg-success-soft text-success' : 'bg-primary-soft text-primary-dark' }}">
                                        {{ $att->midnightCompletionLabel() }}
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
                                    class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-accent-soft hover:bg-accent px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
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
                $requiresMidnight = $att->requiresMidnightCheckpoints();
                $midnightTargets = $att->midnightCheckpointTargets();
                $resolvedClockOutAt = $att->resolvedClockOutAt();
                $resolvedClockOutOffice = $att->resolvedClockOutOffice();
                $previewPayload = [
                'date' => $att->work_date->translatedFormat('l, d F Y'),
                'shift' => $att->shift?->name ?? '-',
                'office' => $att->office?->name ?? '-',
                'clockIn' => $att->clock_in_at?->format('H:i:s') ?? '--:--',
                'clockOut' => $resolvedClockOutAt?->format('H:i:s') ?? '--:--',
                'distance' => $att->distance_in_meters,
                'latIn' => $att->lat_in,
                'lngIn' => $att->lng_in,
                'isMissingClockOut' => $att->is_missing_clock_out,
                'photoInUrl' => $att->photoInUrl(),
                'photoOutUrl' => $att->photoOutUrl(),
                'requiresMidnight' => $requiresMidnight,
                'midnightCompletion' => $att->midnightCompletionLabel(),
                'midnight1Target' => $midnightTargets[1] ?? null,
                'midnight1At' => $att->midnight_check_1_at?->format('H:i:s'),
                'midnight1Late' => (int) ($att->midnight_check_1_late_minutes ?? 0),
                'midnight1PhotoUrl' => $att->photoMidnightCheck1Url(),
                'midnight2Target' => $midnightTargets[2] ?? null,
                'midnight2At' => $att->midnight_check_2_at?->format('H:i:s'),
                'midnight2Late' => (int) ($att->midnight_check_2_late_minutes ?? 0),
                'midnight2PhotoUrl' => $att->photoMidnightCheck2Url(),
                ];
                @endphp
                <div @class(['p-4 space-y-2.5', 'bg-danger-soft/35'=> $att->is_missing_clock_out])>
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-sm font-bold text-primary-dark">{{ $att->work_date->translatedFormat('l, d M Y') }}</p>
                            <p class="text-xs text-ink-muted">{{ $att->shift?->name ?? '-' }} &middot; {{ $att->office?->name ?? '-' }}</p>
                            @if ($resolvedClockOutOffice && $resolvedClockOutOffice->id !== $att->office_id)
                            <p class="text-[11px] font-semibold text-accent-strong">Pulang: {{ $resolvedClockOutOffice->name }}</p>
                            @endif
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
                            <span class="font-bold {{ $att->is_missing_clock_out ? 'text-danger' : 'text-primary-dark' }}">{{ $resolvedClockOutAt?->format('H:i') ?? ($att->is_missing_clock_out ? 'Lupa' : '--:--') }}</span>
                        </div>
                        <div>
                            <span class="block text-[11px] text-ink-muted">Durasi</span>
                            <span class="font-bold text-primary-dark">{{ $att->formattedWorkDuration() ?? '-' }}</span>
                        </div>
                    </div>

                    @if ($requiresMidnight || $att->midnight_check_1_at || $att->midnight_check_2_at)
                    <div class="grid grid-cols-2 gap-2 rounded-xl bg-primary-soft/60 border border-primary/20 p-2.5 text-center text-xs tabular-nums">
                        <div>
                            <span class="block text-[11px] text-ink-muted">Tengah Malam 1</span>
                            <span class="font-bold text-primary-dark">{{ $att->midnight_check_1_at?->format('H:i') ?? '--:--' }}</span>
                        </div>
                        <div>
                            <span class="block text-[11px] text-ink-muted">Tengah Malam 2</span>
                            <span class="font-bold text-primary-dark">{{ $att->midnight_check_2_at?->format('H:i') ?? '--:--' }}</span>
                        </div>
                    </div>
                    @endif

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
                            class="min-h-[44px] inline-flex items-center px-2 font-bold text-primary-dark hover:text-accent-strong underline underline-offset-2 cursor-pointer">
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
            @click.self="previewModal = false">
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
                        class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer">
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
                                x-text="selectedItem?.isMissingClockOut ? 'Tidak Absen Pulang' : 'Belum absen pulang'"></div>
                        </template>
                    </div>
                </div>

                <div x-show="selectedItem?.requiresMidnight || selectedItem?.midnight1At || selectedItem?.midnight2At" x-cloak class="mt-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs font-bold text-primary-dark">Absen Tengah Malam (Shift Malam)</p>
                        <span x-show="selectedItem?.midnightCompletion" class="rounded-full bg-primary-soft px-2.5 py-0.5 text-[11px] font-bold text-primary-dark" x-text="selectedItem?.midnightCompletion"></span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                            <p class="text-xs font-bold text-primary-dark">
                                Tengah Malam 1 (<span x-text="selectedItem?.midnight1At || '--:--'"></span>)
                            </p>
                            <template x-if="selectedItem?.midnight1PhotoUrl">
                                <img :src="selectedItem.midnight1PhotoUrl" alt="Foto selfie tengah malam 1" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                            </template>
                            <template x-if="!selectedItem?.midnight1PhotoUrl">
                                <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Belum diisi</div>
                            </template>
                            <p x-show="selectedItem?.midnight1At" class="text-[11px] font-semibold text-ink-muted">
                                <span x-text="selectedItem?.midnight1Late > 0 ? ('Lewat target +' + selectedItem.midnight1Late + ' mnt (Bebas Denda Rp 0)') : 'Tepat waktu (Bebas Denda Rp 0)'"></span>
                            </p>
                        </div>

                        <div class="rounded-xl bg-surface-muted p-3 space-y-2 border border-border">
                            <p class="text-xs font-bold text-primary-dark">
                                Tengah Malam 2 (<span x-text="selectedItem?.midnight2At || '--:--'"></span>)
                            </p>
                            <template x-if="selectedItem?.midnight2PhotoUrl">
                                <img :src="selectedItem.midnight2PhotoUrl" alt="Foto selfie tengah malam 2" class="w-full aspect-[4/3] object-cover rounded-lg bg-primary-dark/10">
                            </template>
                            <template x-if="!selectedItem?.midnight2PhotoUrl">
                                <div class="aspect-[4/3] rounded-lg bg-border/60 flex items-center justify-center text-xs font-medium text-ink-muted">Belum diisi</div>
                            </template>
                            <p x-show="selectedItem?.midnight2At" class="text-[11px] font-semibold text-ink-muted">
                                <span x-text="selectedItem?.midnight2Late > 0 ? ('Lewat target +' + selectedItem.midnight2Late + ' mnt (Bebas Denda Rp 0)') : 'Tepat waktu (Bebas Denda Rp 0)'"></span>
                            </p>
                        </div>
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
                        class="font-bold text-accent-strong underline underline-offset-2">
                        Lihat di Google Maps
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>