<x-layouts.app title="Beranda">
    @php
    $serverTimestampMs = $today->timestamp * 1000;
    $hasClockedIn = $todayAttendance !== null && $todayAttendance->clock_in_at !== null;
    $hasClockedOut = $todayAttendance !== null && $todayAttendance->hasCheckedOut();
    @endphp

    <div class="space-y-6">
        <div class="rounded-3xl bg-primary p-5 sm:p-7 text-white border border-primary-dark/20 relative overflow-hidden">
            <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-lg bg-white/15 px-3 py-1 text-xs font-semibold text-white">
                            {{ $user->employee_code }} &middot; {{ $user->division }}
                        </span>
                        @if ($user->isIntern() || $user->isAdminFinance())
                        <span class="inline-flex items-center rounded-lg bg-white/20 px-3 py-1 text-xs font-bold text-white">
                            {{ $user->role->label() }}
                        </span>
                        @endif
                        @if ($user->is_flexible_location)
                        <span class="inline-flex items-center rounded-lg bg-accent px-3 py-1 text-xs font-bold text-primary-dark">
                            Tim Lapangan (Lokasi Fleksibel)
                        </span>
                        @endif
                        @if ($isDynamicShift)
                        <span class="inline-flex items-center rounded-lg bg-accent px-3 py-1 text-xs font-bold text-primary-dark">
                            Rotasi Dinamis (3 Shift)
                        </span>
                        @endif
                    </div>

                    <div>
                        <p class="text-sm text-white/90">Selamat bertugas,</p>
                        <h2 class="text-2xl sm:text-3xl font-bold tracking-tight mt-0.5">{{ $user->name }}</h2>
                    </div>

                    <div
                        x-data="serverClock({{ $serverTimestampMs }})"
                        class="inline-flex flex-wrap items-baseline gap-x-3 gap-y-1 pt-1">
                        <span class="text-3xl sm:text-4xl font-bold tracking-tight tabular-nums text-accent" x-text="formattedTime">
                            {{ $today->format('H:i:s') }}
                        </span>
                        <span class="text-xs sm:text-sm font-medium text-white/90" x-text="formattedDate">
                            {{ $today->translatedFormat('l, d F Y') }}
                        </span>
                    </div>
                </div>

                <div class="w-full lg:w-[360px] rounded-2xl bg-primary-dark/45 border border-white/15 p-4 space-y-3.5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold text-white/80">
                                @if ($todayAttendance?->shift)
                                Shift Aktif Tercatat
                                @elseif ($isDynamicShift)
                                Rekomendasi Shift Saat Ini
                                @else
                                Shift Hari Ini
                                @endif
                            </p>
                            @if ($activeShift)
                            <p class="text-sm font-bold text-white mt-0.5">
                                {{ $activeShift->name }} ({{ $activeShift->formattedTimeRange() }})
                            </p>
                            @else
                            <p class="text-sm font-semibold text-white mt-0.5">Belum ada jadwal shift</p>
                            @endif
                        </div>

                        @if ($openAttendance !== null && $openAttendance->work_date->toDateString() !== $today->toDateString())
                        <span class="rounded-lg bg-accent px-2.5 py-0.5 text-[11px] font-bold text-primary-dark shrink-0">
                            Sesi {{ $openAttendance->work_date->translatedFormat('d M') }} Aktif
                        </span>
                        @elseif ($activeShift?->isOvernightShift())
                        <span class="rounded-lg bg-accent px-2.5 py-0.5 text-[11px] font-bold text-primary-dark shrink-0">
                            Lintas Hari
                        </span>
                        @endif
                    </div>

                    @if ($isDynamicShift && count($shiftOptions) > 0)
                    <div class="space-y-1.5">
                        <p class="text-[11px] font-semibold text-white/80">Opsi Shift Divisi {{ $user->division }}</p>
                        <div class="grid grid-cols-3 gap-1.5">
                            @foreach ($shiftOptions as $option)
                            <div @class([ 'rounded-xl px-2 py-1.5 text-center border transition' , 'bg-accent border-accent text-primary-dark font-bold'=> $option['recommended'],
                                'bg-white/10 border-white/15 text-white/90' => ! $option['recommended'],
                                ])>
                                <span class="block text-[11px] leading-tight">{{ $option['name'] }}</span>
                                <span @class([ 'block text-[10px] tabular-nums mt-0.5' , 'text-primary-dark/85 font-semibold'=> $option['recommended'],
                                    'text-white/75' => ! $option['recommended'],
                                    ])>{{ str_replace(' (+1 hari)', '+1', $option['time_range']) }}</span>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    <div class="text-xs text-white/90 space-y-1">
                        <div class="flex items-center gap-2">
                            <x-nav-icon name="map-pin" class="h-4 w-4 text-accent shrink-0" aria-hidden="true" />
                            <span class="truncate">
                                {{ $user->defaultOffice?->name ?? 'Kantor belum ditetapkan' }}
                                @if ($user->defaultOffice && ! $user->is_flexible_location)
                                &middot; Radius {{ $user->defaultOffice->radius_meters }}m
                                @endif
                            </span>
                        </div>
                        @if ($user->secondaryOffice && $user->secondaryOffice->id !== $user->default_office_id)
                        <div class="flex items-center gap-2 pl-6 text-[11px] text-white/85">
                            <span class="truncate">
                                Lokasi 2: {{ $user->secondaryOffice->name }}
                                @if (! $user->is_flexible_location)
                                &middot; Radius {{ $user->secondaryOffice->radius_meters }}m
                                @endif
                            </span>
                        </div>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-2 pt-1 text-center">
                        <div class="rounded-xl bg-white/12 px-3 py-2">
                            <span class="block text-[11px] text-white/85">Clock-In</span>
                            <span class="block text-sm font-bold tabular-nums mt-0.5">
                                {{ $todayAttendance?->clock_in_at?->format('H:i') ?? '--:--' }}
                            </span>
                        </div>
                        <div class="rounded-xl bg-white/12 px-3 py-2">
                            <span class="block text-[11px] text-white/85">Clock-Out</span>
                            <span class="block text-sm font-bold tabular-nums mt-0.5">
                                {{ $todayAttendance?->resolvedClockOutAt()?->format('H:i') ?? '--:--' }}
                            </span>
                        </div>
                    </div>

                    <a
                        href="{{ route('employee.attendance.index') }}"
                        class="flex w-full min-h-[48px] items-center justify-center gap-2 rounded-xl bg-accent hover:bg-accent-hover px-4 py-3 text-sm font-bold text-primary-dark transition">
                        <x-nav-icon name="camera" class="h-4.5 w-4.5" aria-hidden="true" />
                        <span>
                            @if (! $hasClockedIn)
                            Buka Halaman Absen Masuk
                            @elseif (! $hasClockedOut)
                            Lakukan Absen Pulang
                            @else
                            Lihat Status Absensi Hari Ini
                            @endif
                        </span>
                    </a>
                </div>
            </div>
        </div>

        @if ($user->isAdminFinance())
        <div class="rounded-2xl bg-surface p-4 sm:p-5 border border-border flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="text-sm font-bold text-primary-dark">Akses Rekapitulasi Denda Payroll</p>
                <p class="text-xs text-ink-muted mt-0.5">Lihat ringkasan jumlah keterlambatan dan total denda karyawan serta ekspor laporan PDF/Excel khusus payroll.</p>
            </div>
            <a
                href="{{ route('admin.reports.index') }}"
                class="inline-flex items-center justify-center gap-2 min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition shrink-0">
                <x-nav-icon name="file-text" class="h-4 w-4" aria-hidden="true" />
                <span>Buka Rekap Payroll</span>
            </a>
        </div>
        @endif

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <a href="{{ route('employee.attendance.history') }}" class="rounded-2xl bg-surface p-4 border border-border hover:border-primary transition block">
                <p class="text-xs font-semibold text-ink-muted">Hadir Bulan Ini</p>
                <p class="mt-1.5 text-2xl font-bold text-primary-dark tabular-nums">{{ $monthlySummary['present'] }}</p>
            </a>
            <a href="{{ route('employee.attendance.history') }}" class="rounded-2xl bg-surface p-4 border border-border hover:border-warning transition block">
                <p class="text-xs font-semibold text-ink-muted">Terlambat</p>
                <p class="mt-1.5 text-2xl font-bold text-warning tabular-nums">{{ $monthlySummary['late'] }}</p>
            </a>
            <a href="{{ route('employee.attendance.history') }}" class="rounded-2xl bg-surface p-4 border border-border hover:border-primary transition block">
                <p class="text-xs font-semibold text-ink-muted">Total Menit Telat</p>
                <p class="mt-1.5 text-2xl font-bold text-primary-dark tabular-nums">{{ $monthlySummary['total_late_minutes'] }} <span class="text-xs font-medium text-ink-muted">mnt</span></p>
            </a>
            <a href="{{ route('employee.leaves.index') }}" class="rounded-2xl bg-surface p-4 border border-border hover:border-accent-strong transition block">
                <p class="text-xs font-semibold text-ink-muted">Izin Menunggu</p>
                <p class="mt-1.5 text-2xl font-bold text-accent-strong tabular-nums">{{ $monthlySummary['pending_leaves'] }}</p>
            </a>
        </div>

        <div class="rounded-2xl bg-surface p-5 sm:p-6 border border-border">
            <div class="flex items-center justify-between gap-2 mb-4">
                <div>
                    <h3 class="text-base font-bold text-primary-dark">Riwayat Absensi Terakhir</h3>
                    <p class="text-xs text-ink-muted mt-0.5">5 catatan kehadiran terakhir Anda</p>
                </div>
                <a href="{{ route('employee.attendance.history') }}" class="inline-flex items-center min-h-[44px] px-2 text-xs font-bold text-primary-dark hover:text-accent-strong underline underline-offset-2 transition">
                    Lihat Semua
                </a>
            </div>

            @if ($recentAttendances->isEmpty())
            <div class="rounded-xl bg-surface-muted p-6 text-center space-y-3 border border-border">
                <p class="text-sm font-bold text-primary-dark">Belum ada catatan absensi Anda.</p>
                <p class="text-xs text-ink-muted">Lakukan absen masuk melalui halaman Absensi untuk mulai mencatat kehadiran.</p>
                <a
                    href="{{ route('employee.attendance.index') }}"
                    class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition">
                    Buka Halaman Absensi
                </a>
            </div>
            @else
            <div class="divide-y divide-border">
                @foreach ($recentAttendances as $record)
                <div class="py-3.5 first:pt-0 last:pb-0 flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-bold text-primary-dark">
                            {{ $record->work_date->translatedFormat('l, d M Y') }}
                        </p>
                        <p class="text-xs text-ink-muted mt-0.5 tabular-nums">
                            Masuk {{ $record->clock_in_at?->format('H:i') ?? '--:--' }}
                            &middot; Pulang {{ $record->resolvedClockOutAt()?->format('H:i') ?? ($record->is_missing_clock_out ? 'Tidak Absen Pulang' : '--:--') }}
                            @if ($record->shift)
                            &middot; Shift {{ $record->shift->name }}
                            @endif
                            @if ($record->formattedWorkDuration())
                            &middot; {{ $record->formattedWorkDuration() }}
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0">
                        <x-status-badge :status="$record->status" />
                        @if ($record->is_missing_clock_out)
                        <span class="inline-flex items-center rounded-full bg-danger-soft border border-danger/35 px-2.5 py-0.5 text-[11px] font-bold text-danger">
                            Tidak Absen Pulang
                        </span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
            @endif
        </div>
    </div>
</x-layouts.app>