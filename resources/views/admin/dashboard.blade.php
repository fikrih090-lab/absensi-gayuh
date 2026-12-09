<x-layouts.app title="Dashboard">
    @php
    $totalTracked = max(1, $stats['total_employees']);
    $presentPercent = (int) round((($stats['present'] + $stats['late']) / $totalTracked) * 100);
    $onTimePercent = (int) round(($stats['present'] / $totalTracked) * 100);
    $maxTrendValue = max(1, (int) $weeklyTrend->max(fn (array $day): int => max($day['present'], $day['late'])));
    @endphp

    <div
        x-data="{
            inspectModal: false,
            statModal: false,
            statLoading: false,
            statError: null,
            statCategory: 'present',
            statSearch: '',
            statDate: @js($filters['date']),
            statDetailsUrl: @js(route('admin.dashboard.stat-details')),
            statItems: [],
            statMeta: {
                present: {
                    title: 'Daftar Karyawan Hadir',
                    empty: 'Belum ada karyawan berstatus Hadir atau Dinas Luar pada tanggal ini.',
                    filterUrl: @js(route('admin.dashboard', ['date' => $filters['date'], 'status' => 'present_all'])),
                    filterLabel: 'Filter Tabel Hadir'
                },
                late: {
                    title: 'Daftar Karyawan Terlambat',
                    empty: 'Tidak ada karyawan terlambat pada tanggal ini.',
                    filterUrl: @js(route('admin.dashboard', ['date' => $filters['date'], 'status' => 'late'])),
                    filterLabel: 'Filter Tabel Terlambat'
                },
                on_leave: {
                    title: 'Daftar Karyawan Izin / Cuti',
                    empty: 'Tidak ada karyawan sedang izin, sakit, atau cuti pada tanggal ini.',
                    filterUrl: @js(route('admin.leaves.index')),
                    filterLabel: 'Buka Manajemen Cuti'
                },
                not_checked_in: {
                    title: 'Daftar Karyawan Belum Absen',
                    empty: 'Seluruh karyawan aktif sudah tercatat kehadiran atau izinnya pada tanggal ini.',
                    filterUrl: null,
                    filterLabel: 'Tampilkan di Tab Belum Absen'
                }
            },
            activeTab: 'attendance',
            inspected: null,
            openInspect(item) {
                this.inspected = item;
                this.inspectModal = true;
            },
            async openStatModal(category) {
                this.statCategory = category;
                this.statSearch = '';
                this.statError = null;
                this.statItems = [];
                this.statLoading = true;
                this.statModal = true;
                try {
                    const url = `${this.statDetailsUrl}?date=${encodeURIComponent(this.statDate)}&category=${encodeURIComponent(category)}`;
                    const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!res.ok) throw new Error('Gagal memuat daftar statistik.');
                    const data = await res.json();
                    this.statItems = Array.isArray(data.items) ? data.items : [];
                } catch (err) {
                    this.statError = err?.message || 'Gagal memuat daftar karyawan.';
                } finally {
                    this.statLoading = false;
                }
            },
            get currentStatItems() {
                const list = this.statItems || [];
                const q = this.statSearch.trim().toLowerCase();
                if (!q) return list;
                return list.filter((row) =>
                    String(row.name || '').toLowerCase().includes(q)
                    || String(row.code || '').toLowerCase().includes(q)
                    || String(row.division || '').toLowerCase().includes(q)
                );
            },
            get inspectedMapUrl() {
                if (!this.inspected?.latIn || !this.inspected?.lngIn) return null;
                const lat = Number(this.inspected.latIn);
                const lng = Number(this.inspected.lngIn);
                const d = 0.0025;
                return `https://www.openstreetmap.org/export/embed.html?bbox=${(lng - d).toFixed(6)}%2C${(lat - d).toFixed(6)}%2C${(lng + d).toFixed(6)}%2C${(lat + d).toFixed(6)}&layer=mapnik&marker=${lat.toFixed(6)}%2C${lng.toFixed(6)}`;
            }
        }"
        @keydown.escape.window="statModal = false"
        class="grid grid-cols-1 xl:grid-cols-12 gap-6">
        <div class="xl:col-span-8 space-y-6">
            <div class="space-y-3">
                <div class="rounded-2xl bg-surface border border-border grid grid-cols-3 divide-x divide-border overflow-hidden">
                    <button
                        type="button"
                        @click="openStatModal('present')"
                        class="p-4 flex items-center justify-between gap-2 text-left hover:bg-primary-soft/50 transition cursor-pointer min-h-[76px]">
                        <div>
                            <p class="text-xs font-semibold text-ink-muted">Hadir</p>
                            <p class="mt-1 text-2xl font-bold text-primary-dark tabular-nums">{{ $stats['present'] }}</p>
                            <p class="mt-0.5 text-[11px] font-semibold text-ink-muted">Lihat daftar</p>
                        </div>
                        <span class="hidden sm:flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-primary text-white" aria-hidden="true">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="M20 6 9 17l-5-5" />
                            </svg>
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="openStatModal('late')"
                        class="p-4 flex items-center justify-between gap-2 text-left hover:bg-warning-soft/50 transition cursor-pointer min-h-[76px]">
                        <div>
                            <p class="text-xs font-semibold text-ink-muted">Terlambat</p>
                            <p class="mt-1 text-2xl font-bold text-warning tabular-nums">{{ $stats['late'] }}</p>
                            <p class="mt-0.5 text-[11px] font-semibold text-warning">Lihat daftar</p>
                        </div>
                        <span class="hidden sm:flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-warning-soft text-warning" aria-hidden="true">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <circle cx="12" cy="12" r="9" />
                                <path d="M12 7v5l3 2" />
                            </svg>
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="openStatModal('on_leave')"
                        class="p-4 flex items-center justify-between gap-2 text-left hover:bg-accent-soft/50 transition cursor-pointer min-h-[76px]">
                        <div>
                            <p class="text-xs font-semibold text-ink-muted">Izin / Cuti</p>
                            <p class="mt-1 text-2xl font-bold text-primary-dark tabular-nums">{{ $stats['on_leave'] }}</p>
                            <p class="mt-0.5 text-[11px] font-semibold text-accent-strong">Lihat daftar</p>
                        </div>
                        <span class="hidden sm:flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-accent-soft text-accent-strong" aria-hidden="true">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect width="18" height="18" x="3" y="4" rx="2" />
                                <path d="M8 2v4M16 2v4M3 10h18" />
                            </svg>
                        </span>
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <button
                        type="button"
                        @click="openStatModal('not_checked_in')"
                        class="rounded-2xl bg-surface p-4 border border-border hover:border-primary flex items-center justify-between gap-3 text-left transition cursor-pointer min-h-[76px]">
                        <div>
                            <p class="text-xs font-semibold text-ink-muted">Belum Absen</p>
                            <p class="mt-1 text-2xl font-bold text-primary-dark tabular-nums">{{ $stats['not_checked_in'] }}</p>
                            <p class="mt-0.5 text-[11px] font-semibold text-ink-muted">Lihat daftar</p>
                        </div>
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary-dark" aria-hidden="true">
                            <svg class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                                <circle cx="9" cy="7" r="4" />
                            </svg>
                        </span>
                    </button>

                    <a
                        href="{{ route('admin.dashboard', ['status' => 'missing_clock_out_recent']) }}"
                        class="rounded-2xl bg-surface p-4 border border-danger/35 hover:border-danger flex items-center justify-between gap-3 transition min-h-[76px]">
                        <div>
                            <p class="text-xs font-semibold text-ink-muted">Tdk Absen Pulang (30h)</p>
                            <p class="mt-1 text-2xl font-bold text-danger tabular-nums">{{ $stats['missing_clock_out'] }}</p>
                            <p class="mt-0.5 text-[11px] font-semibold text-danger">Perlu tindak lanjut</p>
                        </div>
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-danger-soft text-danger" aria-hidden="true">
                            <svg class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <circle cx="12" cy="12" r="9" />
                                <path d="M12 8v4M12 16h.01" />
                            </svg>
                        </span>
                    </a>

                    <a
                        href="{{ route('admin.dashboard', ['status' => 'flagged_recent']) }}"
                        class="rounded-2xl bg-surface p-4 border border-warning/40 hover:border-warning flex items-center justify-between gap-3 transition min-h-[76px]">
                        <div>
                            <p class="text-xs font-semibold text-ink-muted">Anomali (7h)</p>
                            <p class="mt-1 text-2xl font-bold text-warning tabular-nums">{{ $stats['flagged'] }}</p>
                            <p class="mt-0.5 text-[11px] font-semibold text-warning">Periksa perangkat</p>
                        </div>
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-warning-soft text-warning" aria-hidden="true">
                            <svg class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z" />
                                <path d="M12 9v4M12 17h.01" />
                            </svg>
                        </span>
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-5">
                <div class="md:col-span-8 rounded-2xl bg-surface p-5 sm:p-6 border border-border">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-bold text-primary-dark">Kehadiran Harian, 7 Hari Terakhir</h2>
                            <p class="text-xs text-ink-muted mt-0.5">Jumlah karyawan tepat waktu dibanding terlambat per hari</p>
                        </div>
                        <div class="flex items-center gap-4 text-xs font-semibold text-ink-muted">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-2.5 w-2.5 rounded-full bg-chart-accent"></span>
                                Hadir
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="h-2.5 w-2.5 rounded-full bg-chart-primary"></span>
                                Terlambat
                            </span>
                        </div>
                    </div>

                    <div class="mt-6 h-40 flex items-end justify-between gap-2 sm:gap-4 px-1">
                        @foreach ($weeklyTrend as $day)
                        @php
                        $presentHeight = max(8, (int) round(($day['present'] / $maxTrendValue) * 100));
                        $lateHeight = max(8, (int) round(($day['late'] / $maxTrendValue) * 100));
                        @endphp
                        <div class="flex-1 flex flex-col items-center gap-2 h-full justify-end">
                            <div class="w-full flex items-end justify-center gap-1.5 h-28">
                                <div
                                    class="w-3 sm:w-3.5 rounded-t-full bg-chart-accent"
                                    style="height: {{ $day['present'] > 0 ? $presentHeight : 6 }}%;"
                                    title="{{ $day['date'] }}: {{ $day['present'] }} Hadir"></div>
                                <div
                                    class="w-3 sm:w-3.5 rounded-t-full bg-chart-primary"
                                    style="height: {{ $day['late'] > 0 ? $lateHeight : 6 }}%;"
                                    title="{{ $day['date'] }}: {{ $day['late'] }} Terlambat"></div>
                            </div>
                            <div class="text-center leading-tight">
                                <span class="block text-[11px] font-bold text-primary-dark">{{ $day['label'] }}</span>
                                <span class="block text-[11px] text-ink-muted">{{ $day['date'] }}</span>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>

                <div class="md:col-span-4 rounded-2xl bg-surface p-5 sm:p-6 border border-border flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base font-bold text-primary-dark">Rasio Kehadiran</h2>
                        <span class="text-xs font-bold text-ink-muted">{{ $stats['total_employees'] }} Staf</span>
                    </div>

                    <div class="my-4 flex items-center justify-center">
                        <div class="relative h-28 w-28 flex items-center justify-center">
                            <svg class="h-full w-full -rotate-90" viewBox="0 0 120 120" aria-hidden="true">
                                <circle cx="60" cy="60" r="48" class="stroke-primary-soft" stroke-width="10" fill="none" />
                                <circle
                                    cx="60"
                                    cy="60"
                                    r="48"
                                    class="stroke-chart-primary"
                                    stroke-width="10"
                                    stroke-linecap="round"
                                    fill="none"
                                    stroke-dasharray="{{ round(301.6 * ($presentPercent / 100), 1) }} 301.6" />
                                <circle cx="60" cy="60" r="34" class="stroke-accent-soft" stroke-width="8" fill="none" />
                                <circle
                                    cx="60"
                                    cy="60"
                                    r="34"
                                    class="stroke-chart-accent"
                                    stroke-width="8"
                                    stroke-linecap="round"
                                    fill="none"
                                    stroke-dasharray="{{ round(213.6 * ($onTimePercent / 100), 1) }} 213.6" />
                            </svg>
                            <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                                <span class="text-lg font-bold text-primary-dark tabular-nums">{{ $presentPercent }}%</span>
                                <span class="text-[11px] font-semibold text-ink-muted">Masuk</span>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 pt-2 border-t border-border">
                        <div>
                            <span class="inline-flex items-center gap-1.5 text-xs text-ink-muted">
                                <span class="h-2.5 w-2.5 rounded-full bg-chart-accent"></span>
                                Tepat Waktu
                            </span>
                            <p class="mt-0.5 text-sm font-bold text-primary-dark tabular-nums">{{ $onTimePercent }}%</p>
                        </div>
                        <div>
                            <span class="inline-flex items-center gap-1.5 text-xs text-ink-muted">
                                <span class="h-2.5 w-2.5 rounded-full bg-chart-primary"></span>
                                Total Masuk
                            </span>
                            <p class="mt-0.5 text-sm font-bold text-primary-dark tabular-nums">{{ $presentPercent }}%</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl bg-surface p-5 sm:p-6 border border-border space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-primary-dark">Monitoring Kehadiran Real-Time</h2>
                        <p class="text-xs text-ink-muted mt-0.5">
                            @if ($filters['status'] === 'flagged_recent')
                            Menampilkan anomali perangkat dalam 7 hari terakhir
                            @elseif ($filters['status'] === 'missing_clock_out_recent')
                            Menampilkan catatan tidak absen pulang dalam 30 hari terakhir
                            @else
                            Tanggal {{ $selectedDate->translatedFormat('l, d F Y') }}
                            @endif
                        </p>
                    </div>

                    <div class="inline-flex rounded-xl bg-surface-muted p-1 text-xs font-bold gap-1">
                        <button
                            type="button"
                            @click="activeTab = 'attendance'"
                            :class="activeTab === 'attendance' ? 'bg-surface text-primary-dark shadow-xs' : 'text-ink-muted'"
                            class="min-h-[44px] rounded-lg px-3.5 py-2 transition cursor-pointer">
                            Sudah Absen ({{ $monitoredAttendances->total() }})
                        </button>
                        <button
                            type="button"
                            @click="activeTab = 'missing'"
                            :class="activeTab === 'missing' ? 'bg-surface text-primary-dark shadow-xs' : 'text-ink-muted'"
                            class="min-h-[44px] rounded-lg px-3.5 py-2 transition cursor-pointer">
                            Belum Absen ({{ $notCheckedInUsers->count() }})
                        </button>
                    </div>
                </div>

                <form method="GET" action="{{ route('admin.dashboard') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5">
                    <input
                        type="date"
                        name="date"
                        aria-label="Tanggal monitoring"
                        value="{{ $filters['date'] }}"
                        class="lg:col-span-3 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-primary-dark">
                    <input
                        type="search"
                        name="q"
                        aria-label="Cari karyawan"
                        value="{{ $filters['q'] }}"
                        placeholder="Cari nama atau kode"
                        class="lg:col-span-3 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs text-ink">
                    <select
                        name="division"
                        aria-label="Filter divisi"
                        class="lg:col-span-2 min-h-[44px] rounded-xl bg-surface-muted border border-border px-2.5 py-2 text-xs font-semibold text-primary-dark">
                        <option value="">Semua Divisi</option>
                        @foreach ($divisions as $div)
                        <option value="{{ $div }}" @selected($filters['division']===$div)>{{ $div }}</option>
                        @endforeach
                    </select>
                    <select
                        name="status"
                        aria-label="Filter status kehadiran"
                        class="lg:col-span-2 min-h-[44px] rounded-xl bg-surface-muted border border-border px-2.5 py-2 text-xs font-semibold text-primary-dark">
                        <option value="all" @selected($filters['status']==='all' )>Semua Status</option>
                        <option value="present_all" @selected($filters['status']==='present_all' )>Hadir (Termasuk Dinas Luar)</option>
                        <option value="present" @selected($filters['status']==='present' )>Hadir Kantor</option>
                        <option value="late" @selected($filters['status']==='late' )>Terlambat</option>
                        <option value="field_duty" @selected($filters['status']==='field_duty' )>Dinas Luar</option>
                        <option value="absent" @selected($filters['status']==='absent' )>Tidak Hadir</option>
                        <option value="missing_clock_out" @selected($filters['status']==='missing_clock_out' )>Tidak Absen Pulang</option>
                        <option value="missing_clock_out_recent" @selected($filters['status']==='missing_clock_out_recent' )>Tidak Absen Pulang (30 Hari)</option>
                        <option value="flagged" @selected($filters['status']==='flagged' )>Anomali Hari Ini</option>
                        <option value="flagged_recent" @selected($filters['status']==='flagged_recent' )>Anomali (7 Hari)</option>
                    </select>
                    <button
                        type="submit"
                        class="sm:col-span-2 lg:col-span-2 min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-3 py-2 text-xs font-bold text-white transition cursor-pointer">
                        Terapkan
                    </button>
                </form>

                <div x-show="activeTab === 'attendance'">
                    @if ($monitoredAttendances->isEmpty())
                    <div class="rounded-xl bg-surface-muted p-6 text-center space-y-2 border border-border">
                        <p class="text-sm font-bold text-primary-dark">Belum ada catatan kehadiran pada tanggal dan filter ini.</p>
                        <p class="text-xs text-ink-muted">Pilih tanggal kemarin di kalender sebelah kanan atau ubah filter status ke Anomali (7 Hari) untuk memeriksa riwayat terbaru.</p>
                    </div>
                    @else
                    <div class="overflow-x-auto -mx-5 sm:-mx-6 px-5 sm:px-6">
                        <table class="w-full text-left text-xs">
                            <thead class="text-xs font-semibold text-ink-muted border-b border-border">
                                <tr>
                                    <th class="py-3 pr-3 font-bold">Karyawan</th>
                                    <th class="py-3 px-3 font-bold">Masuk / Pulang</th>
                                    <th class="py-3 px-3 font-bold">Lokasi &amp; Jarak</th>
                                    <th class="py-3 px-3 font-bold">Status</th>
                                    <th class="py-3 pl-3 font-bold text-right">Inspeksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($monitoredAttendances as $att)
                                @php
                                $requiresMidnight = $att->requiresMidnightCheckpoints();
                                $midnightTargets = $att->midnightCheckpointTargets();
                                $resolvedClockOutAt = $att->resolvedClockOutAt();
                                $resolvedClockOutOffice = $att->resolvedClockOutOffice();
                                $resolvedDistanceOut = $att->resolvedDistanceOutMeters();
                                $isMissingClockOut = $att->isEffectivelyMissingClockOut();
                                $isCrossDayCheckout = $resolvedClockOutAt !== null && $resolvedClockOutAt->toDateString() !== $att->work_date->toDateString();
                                $inspectPayload = [
                                'employeeName' => $att->user?->name ?? '-',
                                'employeeCode' => $att->user?->employee_code ?? '-',
                                'division' => $att->user?->division ?? '-',
                                'date' => $att->work_date->translatedFormat('l, d F Y'),
                                'shift' => $att->shift?->name ?? '-',
                                'office' => $att->office?->name ?? '-',
                                'clockOutOffice' => $resolvedClockOutOffice?->name,
                                'clockIn' => $att->clock_in_at?->format('H:i:s') ?? '--:--',
                                'clockOut' => $resolvedClockOutAt?->format('H:i:s') ?? '--:--',
                                'distance' => $att->distance_in_meters,
                                'distanceOut' => $resolvedDistanceOut,
                                'accuracy' => $att->accuracy_in,
                                'latIn' => $att->lat_in,
                                'lngIn' => $att->lng_in,
                                'ipAddress' => $att->ip_address,
                                'deviceInfo' => $att->device_info,
                                'isFlagged' => $att->is_flagged,
                                'flagReason' => $att->flag_reason,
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
                                <tr @class([ 'hover:bg-surface-subtle transition' , 'bg-warning-soft/40'=> $att->is_flagged,
                                    'bg-danger-soft/35' => $isMissingClockOut && ! $att->is_flagged,
                                    ])>
                                    <td class="py-3.5 pr-3">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-bold text-primary-dark">{{ $att->user?->name }}</span>
                                            @if ($att->is_flagged)
                                            <span class="rounded-full bg-warning-soft border border-warning/35 px-2 py-0.5 text-[11px] font-bold text-warning">
                                                Anomali
                                            </span>
                                            @endif
                                        </div>
                                        <p class="text-xs text-ink-muted mt-0.5">
                                            {{ $att->user?->employee_code }} &middot; {{ $att->user?->division }}
                                        </p>
                                    </td>
                                    <td class="py-3.5 px-3 tabular-nums whitespace-nowrap">
                                        <p class="font-bold text-primary-dark">
                                            {{ $att->clock_in_at?->format('H:i') ?? '--:--' }} -
                                            @if ($resolvedClockOutAt)
                                            {{ $resolvedClockOutAt->format('H:i') }}@if ($isCrossDayCheckout) <span class="text-[11px] font-semibold text-ink-muted">(+1h)</span>@endif
                                            @elseif ($isMissingClockOut)
                                            <span class="text-danger">Lupa Pulang</span>
                                            @elseif ($att->clock_in_at)
                                            <span class="text-xs font-semibold text-primary">Aktif</span>
                                            @else
                                            --:--
                                            @endif
                                        </p>
                                        <p class="text-xs text-ink-muted">
                                            {{ $att->work_date->format('d M') }} &middot; {{ $att->shift?->name ?? '-' }}
                                        </p>
                                        @if ($requiresMidnight || $att->midnight_check_1_at || $att->midnight_check_2_at)
                                        <p class="mt-0.5 text-[11px] font-semibold text-primary-dark">
                                            TM1: {{ $att->midnight_check_1_at?->format('H:i') ?? '--:--' }} &middot; TM2: {{ $att->midnight_check_2_at?->format('H:i') ?? '--:--' }}
                                        </p>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-3">
                                        <p class="font-semibold text-primary-dark">{{ $att->office?->name ?? '-' }}</p>
                                        <p class="text-xs text-ink-muted">
                                            {{ $att->distance_in_meters !== null ? $att->distance_in_meters.'m' : 'Sinkron Izin/Cuti' }}
                                        </p>
                                        @if ($resolvedClockOutOffice && $resolvedClockOutOffice->id !== $att->office_id)
                                        <p class="text-[11px] font-semibold text-accent-strong mt-0.5">
                                            Pulang: {{ $resolvedClockOutOffice->name }}
                                            @if ($resolvedDistanceOut !== null)
                                            ({{ $resolvedDistanceOut }}m)
                                            @endif
                                        </p>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-3">
                                        <div class="flex flex-wrap items-center gap-1">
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
                                        </div>
                                        @if ($att->late_minutes > 0)
                                        <span class="block text-[11px] font-bold text-warning mt-0.5">+{{ $att->late_minutes }} mnt</span>
                                        @endif
                                    </td>
                                    <td class="py-3.5 pl-3 text-right whitespace-nowrap">
                                        <button
                                            type="button"
                                            @click="openInspect(@js($inspectPayload))"
                                            class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-accent-soft hover:bg-accent px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                                            <x-nav-icon name="camera" class="h-4 w-4 text-accent-strong" aria-hidden="true" />
                                            <span>Foto &amp; GPS</span>
                                        </button>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($monitoredAttendances->hasPages())
                    <div class="pt-4 border-t border-border">
                        {{ $monitoredAttendances->links() }}
                    </div>
                    @endif
                    @endif
                </div>

                <div x-show="activeTab === 'missing'" x-cloak>
                    @if ($notCheckedInUsers->isEmpty())
                    <div class="rounded-xl bg-success-soft p-6 text-center text-xs font-bold text-success">
                        Seluruh karyawan aktif sudah tercatat kehadiran atau izinnya pada tanggal ini.
                    </div>
                    @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach ($notCheckedInUsers as $missingUser)
                        <div class="rounded-xl border border-border bg-surface-subtle p-3.5 flex items-center justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold text-primary-dark">{{ $missingUser->name }}</p>
                                <p class="text-xs text-ink-muted">{{ $missingUser->employee_code }} &middot; {{ $missingUser->division }}</p>
                            </div>
                            <span class="rounded-full bg-primary-soft px-2.5 py-1 text-[11px] font-bold text-primary-dark">Belum Absen</span>
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="xl:col-span-4 space-y-6">
            @include('admin.partials.calendar-card')

            <div class="rounded-2xl bg-accent p-6 border border-accent-hover">
                <span class="inline-flex items-center rounded-lg bg-surface px-3 py-1 text-xs font-bold text-primary-dark">
                    Persetujuan HRD
                </span>
                <h3 class="mt-3 text-lg font-bold leading-snug text-primary-dark">
                    {{ $stats['pending_leaves'] }} pengajuan izin dan cuti menunggu keputusan
                </h3>
                <p class="mt-2 text-xs leading-relaxed text-primary-dark">
                    Setiap persetujuan akan langsung mensinkronkan catatan kehadiran karyawan pada tanggal terkait.
                </p>

                @if ($pendingLeaves->isNotEmpty())
                <div class="mt-4 space-y-2">
                    @foreach ($pendingLeaves->take(2) as $leave)
                    <div class="rounded-xl bg-surface px-3.5 py-2.5 text-xs border border-border">
                        <div class="flex items-center justify-between font-bold text-primary-dark">
                            <span>{{ $leave->user?->name }}</span>
                            <span class="text-[11px] text-accent-strong">{{ $leave->type->label() }}</span>
                        </div>
                        <p class="text-xs text-ink-muted mt-0.5">
                            {{ $leave->start_date->format('d M') }} - {{ $leave->end_date->format('d M Y') }} ({{ $leave->totalDays() }} hari)
                        </p>
                    </div>
                    @endforeach
                </div>
                @endif

                <a
                    href="{{ route('admin.leaves.index') }}"
                    class="mt-5 inline-flex items-center justify-center min-h-[44px] rounded-xl bg-dark-cta hover:bg-primary-dark px-5 py-2.5 text-xs font-bold text-white transition">
                    Tinjau Pengajuan
                </a>
            </div>
        </div>

        @include('admin.partials.attendance-inspect-modal')

        <div
            x-show="statModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="stat-detail-modal-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
            @click.self="statModal = false">
            <div class="w-full max-w-2xl rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-border max-h-[88vh] flex flex-col gap-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 id="stat-detail-modal-title" class="text-base font-bold text-primary-dark" x-text="statMeta[statCategory]?.title || 'Detail Statistik'"></h3>
                            <span x-show="!statLoading" class="rounded-full bg-primary-soft px-2.5 py-0.5 text-xs font-bold text-primary-dark tabular-nums" x-text="statItems.length + ' orang'"></span>
                        </div>
                        <p class="text-xs text-ink-muted mt-0.5">
                            Tanggal {{ $selectedDate->translatedFormat('l, d F Y') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="statModal = false"
                        aria-label="Tutup daftar detail statistik"
                        class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer shrink-0">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M18 6 6 18M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div>
                    <label for="stat-modal-search" class="sr-only">Cari karyawan pada daftar statistik</label>
                    <input
                        id="stat-modal-search"
                        type="search"
                        x-model="statSearch"
                        placeholder="Cari nama, kode karyawan, atau divisi..."
                        class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2 text-xs text-ink focus:bg-surface focus:border-primary">
                </div>

                <div class="flex-1 overflow-y-auto divide-y divide-border rounded-xl border border-border bg-surface-subtle/50">
                    <div x-show="statLoading" class="p-6 text-center text-xs font-semibold text-ink-muted flex items-center justify-center gap-2">
                        <span class="h-4 w-4 rounded-full border-2 border-primary border-t-transparent animate-spin" aria-hidden="true"></span>
                        <span>Memuat data karyawan...</span>
                    </div>

                    <div x-show="!statLoading && statError" x-cloak class="p-6 text-center text-xs font-semibold text-danger" x-text="statError"></div>

                    <template x-if="!statLoading && !statError && currentStatItems.length === 0">
                        <div class="p-6 text-center text-xs font-semibold text-ink-muted" x-text="statSearch.trim() ? 'Tidak ditemukan karyawan yang cocok dengan kata pencarian.' : (statMeta[statCategory]?.empty || 'Tidak ada data.')"></div>
                    </template>

                    <template x-for="(item, idx) in currentStatItems" :key="item.code + '-' + idx">
                        <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-surface">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-primary-dark truncate" x-text="item.name"></p>
                                <p class="text-[11px] text-ink-muted" x-text="item.code + ' · ' + item.division"></p>
                                <p class="text-[11px] text-ink-muted mt-0.5 truncate" x-text="item.meta"></p>
                            </div>
                            <div class="flex sm:flex-col items-center sm:items-end justify-between gap-1 shrink-0">
                                <span
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                    :class="{
                                        'bg-success-soft text-success': item.badgeTone === 'success',
                                        'bg-warning-soft text-warning': item.badgeTone === 'warning',
                                        'bg-accent-soft text-accent-strong': item.badgeTone === 'accent',
                                        'bg-primary-soft text-primary-dark': item.badgeTone === 'info' || item.badgeTone === 'muted'
                                    }"
                                    x-text="item.badge"></span>
                                <span class="text-[11px] font-semibold text-primary-dark tabular-nums" x-text="item.timeLabel"></span>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <template x-if="statMeta[statCategory]?.filterUrl">
                        <a
                            :href="statMeta[statCategory].filterUrl"
                            class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition"
                            x-text="statMeta[statCategory].filterLabel"></a>
                    </template>
                    <template x-if="!statMeta[statCategory]?.filterUrl">
                        <button
                            type="button"
                            @click="activeTab = 'missing'; statModal = false"
                            class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
                            x-text="statMeta[statCategory]?.filterLabel || 'Lihat di Tab'"></button>
                    </template>
                    <button
                        type="button"
                        @click="statModal = false"
                        class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-border px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>