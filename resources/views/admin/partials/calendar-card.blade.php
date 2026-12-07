@php
    $calendarStart = $today->startOfMonth();
    $daysInMonth = $today->daysInMonth;
    $leadingBlankDays = $calendarStart->dayOfWeekIso - 1;
@endphp

<div class="rounded-2xl bg-primary p-5 text-white border border-primary-dark/20" x-data="{ mode: 'daily' }">
    <div class="flex items-center justify-between">
        <h2 class="text-base font-bold">Kalender Absensi</h2>
        <span class="text-xs font-semibold text-white/90">WIB</span>
    </div>

    <div class="mt-4 grid grid-cols-2 rounded-xl bg-surface p-1 text-xs font-bold gap-1">
        <button
            type="button"
            @click="mode = 'daily'"
            :class="mode === 'daily' ? 'bg-accent text-primary-dark' : 'text-ink-muted hover:text-primary-dark'"
            class="min-h-[44px] rounded-lg py-2 transition cursor-pointer"
        >
            Harian
        </button>
        <button
            type="button"
            @click="mode = 'summary'"
            :class="mode === 'summary' ? 'bg-accent text-primary-dark' : 'text-ink-muted hover:text-primary-dark'"
            class="min-h-[44px] rounded-lg py-2 transition cursor-pointer"
        >
            Ringkasan
        </button>
    </div>

    <div x-show="mode === 'daily'" class="mt-5">
        <div class="flex items-center justify-between mb-4">
            <span class="text-sm font-bold">{{ $today->translatedFormat('F Y') }}</span>
            <span class="text-xs text-white/90">{{ $today->translatedFormat('l, d M') }}</span>
        </div>

        <div class="grid grid-cols-7 gap-1 text-center text-[11px] font-bold text-white/80 mb-2">
            <span>Sn</span><span>Sl</span><span>Rb</span><span>Km</span><span>Jm</span><span>Sb</span><span>Mg</span>
        </div>

        <div class="grid grid-cols-7 gap-1 text-center text-xs font-semibold tabular-nums">
            @for ($blank = 0; $blank < $leadingBlankDays; $blank++)
                <span class="min-h-[44px]" aria-hidden="true"></span>
            @endfor

            @for ($day = 1; $day <= $daysInMonth; $day++)
                @php
                    $dayDate = $today->day($day)->toDateString();
                    $isToday = $day === $today->day;
                    $isSelected = $dayDate === $filters['date'];
                @endphp
                <a
                    href="{{ route('admin.dashboard', ['date' => $dayDate]) }}"
                    aria-label="Lihat kehadiran tanggal {{ $day }} {{ $today->translatedFormat('F Y') }}"
                    @class([
                        'flex min-h-[44px] w-full items-center justify-center rounded-xl transition',
                        'bg-accent text-primary-dark font-bold' => $isSelected,
                        'ring-2 ring-accent text-white font-bold' => $isToday && ! $isSelected,
                        'text-white hover:bg-white/15' => ! $isToday && ! $isSelected,
                    ])
                >
                    {{ sprintf('%02d', $day) }}
                </a>
            @endfor
        </div>
    </div>

    <div x-show="mode === 'summary'" x-cloak class="mt-5 space-y-2.5 text-xs">
        <div class="flex items-center justify-between rounded-xl bg-white/12 px-3.5 py-3">
            <span class="text-white/90">Total Karyawan Aktif</span>
            <span class="font-bold text-white tabular-nums">{{ $stats['total_employees'] }}</span>
        </div>
        <div class="flex items-center justify-between rounded-xl bg-white/12 px-3.5 py-3">
            <span class="text-white/90">Izin Menunggu Persetujuan</span>
            <span class="rounded-md bg-accent px-2 py-0.5 font-bold text-primary-dark tabular-nums">{{ $stats['pending_leaves'] }}</span>
        </div>
        <div class="flex items-center justify-between rounded-xl bg-white/12 px-3.5 py-3">
            <span class="text-white/90">Anomali Perangkat (7 Hari)</span>
            <span class="rounded-md bg-accent px-2 py-0.5 font-bold text-primary-dark tabular-nums">{{ $stats['flagged'] }}</span>
        </div>
    </div>
</div>
