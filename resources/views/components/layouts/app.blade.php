@props(['title' => 'Dashboard'])

@php
$user = auth()->user();
$isManagement = $user?->isManagement() ?? false;
$isHrd = $user?->isHrd() ?? false;
$isAdminFinance = $user?->isAdminFinance() ?? false;
$isIntern = $user?->isIntern() ?? false;
$canRequestCuti = $user?->canRequestAnnualLeave() ?? false;
$serverTimestampMs = now()->timestamp * 1000;
$pendingCount = (int) ($pendingLeavesBadge ?? 0);
$pendingOvertimesCount = (int) ($pendingOvertimesBadge ?? 0);
$flaggedCount = (int) ($flaggedBadge ?? 0);
$activePenaltiesCount = (int) ($activePenaltiesBadge ?? 0);
$bellItems = is_array($notificationBellItems ?? null) ? $notificationBellItems : [];
$bellStorageKey = 'absensi_read_notifs_'.($user?->id ?? 'guest');

$initials = collect(explode(' ', trim((string) ($user?->name ?? 'U'))))
->filter()
->take(2)
->map(fn (string $part): string => strtoupper(mb_substr($part, 0, 1)))
->implode('');

if ($isManagement) {
$navItems = [
['label' => 'Dashboard', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'icon' => 'dashboard'],
];

if ($isHrd) {
$navItems[] = ['label' => 'Absensi Saya', 'route' => 'admin.attendance.self', 'active' => 'admin.attendance.*', 'icon' => 'camera'];
}

$navItems = array_merge($navItems, [
['label' => 'Karyawan', 'route' => 'admin.employees.index', 'active' => 'admin.employees.*', 'icon' => 'users'],
['label' => 'Lokasi Kantor', 'route' => 'admin.offices.index', 'active' => 'admin.offices.*', 'icon' => 'map-pin'],
['label' => 'Lembur', 'route' => 'admin.overtimes.index', 'active' => 'admin.overtimes.*', 'icon' => 'clock', 'badge' => $pendingOvertimesCount],
['label' => 'Jadwal Shift', 'route' => 'admin.schedules.index', 'active' => 'admin.schedules.*', 'icon' => 'calendar'],
['label' => 'Manajemen Cuti', 'route' => 'admin.leaves.index', 'active' => 'admin.leaves.*', 'icon' => 'check-circle', 'badge' => $pendingCount],
['label' => 'Denda & Pelanggaran', 'route' => 'admin.penalties.index', 'active' => 'admin.penalties.*', 'icon' => 'banknote', 'badge' => $activePenaltiesCount],
['label' => 'Rekap Laporan', 'route' => 'admin.reports.index', 'active' => 'admin.reports.*', 'icon' => 'file-text'],
['label' => 'Notifikasi Telegram', 'route' => 'admin.telegram.index', 'active' => 'admin.telegram.*', 'icon' => 'send'],
]);
} else {
$navItems = [
['label' => 'Beranda', 'route' => 'employee.dashboard', 'active' => 'employee.dashboard', 'icon' => 'dashboard'],
['label' => 'Absensi', 'route' => 'employee.attendance.index', 'active' => 'employee.attendance.index', 'icon' => 'camera'],
['label' => 'Riwayat', 'route' => 'employee.attendance.history', 'active' => 'employee.attendance.history', 'icon' => 'history'],
['label' => 'Lembur', 'route' => 'employee.overtimes.index', 'active' => 'employee.overtimes.*', 'icon' => 'clock'],
['label' => $canRequestCuti ? 'Cuti & Izin' : 'Izin & Sakit', 'route' => 'employee.leaves.index', 'active' => 'employee.leaves.*', 'icon' => 'calendar-plus'],
['label' => 'Riwayat Denda', 'route' => 'employee.penalties.index', 'active' => 'employee.penalties.*', 'icon' => 'banknote'],
];

if ($isAdminFinance) {
$navItems[] = ['label' => 'Rekap Payroll', 'route' => 'admin.reports.index', 'active' => 'admin.reports.*', 'icon' => 'file-text'];
}
}
@endphp

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    <x-pwa-head />
    @fonts
    @stack('head-scripts')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body
    class="min-h-dvh bg-canvas text-ink antialiased selection:bg-accent/40 selection:text-primary-dark"
    x-data="{ mobileDrawerOpen: false, profileMenuOpen: false, notifOpen: false }"
    @keydown.escape.window="mobileDrawerOpen = false; profileMenuOpen = false; notifOpen = false">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-xl focus:bg-primary focus:px-4 focus:py-2.5 focus:text-xs focus:font-bold focus:text-white">
        Lompat ke konten utama
    </a>

    <div class="min-h-dvh flex">
        <aside class="hidden lg:flex lg:flex-col lg:w-[248px] lg:fixed lg:inset-y-0 lg:left-0 bg-surface border-r border-border z-30">
            <div class="h-[76px] px-6 flex items-center gap-3">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 min-h-[44px]">
                    <img
                        src="{{ asset('images/logo-gayuh.webp') }}"
                        alt="Logo GayuhNet"
                        width="46"
                        height="40"
                        class="h-10 w-auto shrink-0 object-contain">
                    <div>
                        <span class="block text-[16px] font-bold tracking-tight text-primary-dark leading-none">
                            ABSENSI<span class="text-accent-strong">.</span>
                        </span>
                        <span class="block text-[11px] font-semibold text-ink-muted mt-0.5">
                            {{ $isManagement ? 'HRD & Admin' : ($isAdminFinance ? 'Portal Admin Finance' : ($isIntern ? 'Portal Magang/PKL' : 'Portal Karyawan')) }}
                        </span>
                    </div>
                </a>
            </div>

            <nav class="flex-1 px-4 py-4 space-y-1.5 overflow-y-auto" aria-label="Menu Utama">
                @foreach ($navItems as $item)
                @php $isActive = request()->routeIs($item['active']); @endphp
                <a
                    href="{{ route($item['route']) }}"
                    @if ($isActive) aria-current="page" @endif
                    @class([ 'relative flex items-center justify-between gap-3 rounded-xl px-3.5 py-2.5 min-h-[44px] text-sm font-medium transition' , 'bg-accent-soft text-primary-dark font-semibold'=> $isActive,
                    'text-ink-muted hover:bg-surface-muted hover:text-primary-dark' => ! $isActive,
                    ])
                    >
                    <span class="flex items-center gap-3">
                        <span @class([ 'flex h-8 w-8 items-center justify-center rounded-lg transition' , 'bg-surface text-accent-strong border border-accent/40'=> $isActive,
                            'text-ink-muted' => ! $isActive,
                            ])>
                            <x-nav-icon :name="$item['icon']" class="h-[18px] w-[18px]" aria-hidden="true" />
                        </span>
                        <span>{{ $item['label'] }}</span>
                    </span>

                    @if (! empty($item['badge']))
                    <span class="rounded-full bg-accent px-2 py-0.5 text-[11px] font-bold text-primary-dark">
                        {{ $item['badge'] }}
                    </span>
                    @endif

                    @if ($isActive)
                    <span class="absolute right-0 top-2 bottom-2 w-1 rounded-l-full bg-primary" aria-hidden="true"></span>
                    @endif
                </a>
                @endforeach
            </nav>

            <div class="p-4 border-t border-border">
                <div class="rounded-xl bg-surface-muted p-3 mb-2.5">
                    <p class="text-xs font-bold text-primary-dark truncate">{{ $user?->employee_code }}</p>
                    <p class="text-xs text-ink-muted truncate">{{ $user?->division }}</p>
                </div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="flex w-full items-center gap-3 rounded-xl px-3.5 py-2.5 min-h-[44px] text-sm font-semibold text-ink-muted hover:bg-danger-soft hover:text-danger transition cursor-pointer">
                        <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                            <polyline points="16 17 21 12 16 7" />
                            <line x1="21" x2="9" y1="12" y2="12" />
                        </svg>
                        <span>Keluar</span>
                    </button>
                </form>
            </div>
        </aside>

        <div class="flex-1 flex flex-col min-w-0 lg:pl-[248px]">
            <header class="sticky top-0 z-20 h-[64px] lg:h-[76px] bg-surface border-b border-border px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <a href="{{ route('home') }}" class="lg:hidden flex h-11 w-auto shrink-0 items-center justify-center" aria-label="Beranda Absensi">
                        <img
                            src="{{ asset('images/logo-gayuh.webp') }}"
                            alt="Logo GayuhNet"
                            width="46"
                            height="40"
                            class="h-10 w-auto object-contain">
                    </a>
                    <div class="min-w-0">
                        <h1 class="text-base sm:text-xl font-bold tracking-tight text-primary-dark truncate">
                            {{ $title }}
                        </h1>
                        <p class="lg:hidden text-xs text-ink-muted truncate">
                            {{ $user?->name }} &middot; {{ $user?->role?->label() }}
                        </p>
                    </div>
                </div>

                <div class="hidden md:flex flex-1 max-w-md justify-center">
                    @if ($isManagement)
                    <form action="{{ route('admin.dashboard') }}" method="GET" class="relative w-full">
                        <label for="topbar-search" class="sr-only">Cari karyawan atau divisi</label>
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <circle cx="11" cy="11" r="8" />
                            <path d="m21 21-4.3-4.3" />
                        </svg>
                        <input
                            id="topbar-search"
                            type="search"
                            name="q"
                            value="{{ request('q') }}"
                            placeholder="Cari nama karyawan atau divisi"
                            class="w-full rounded-xl bg-surface-muted border border-border pl-10 pr-4 py-2.5 text-sm text-ink placeholder:text-ink-subtle focus:bg-surface focus:border-primary transition">
                    </form>
                    @endif
                </div>

                <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
                    <div
                        x-data="serverClock({{ $serverTimestampMs }})"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-surface-muted border border-border px-2.5 sm:px-3 py-2 text-xs font-semibold text-primary-dark tabular-nums"
                        title="Waktu Server WIB (Asia/Jakarta)">
                        <span x-text="formattedTime">{{ now()->format('H:i:s') }}</span>
                        <span class="hidden sm:inline text-[11px] font-semibold text-ink-muted">WIB</span>
                    </div>

                    <x-theme-toggle />

                    @if ($isHrd)
                    <a
                        href="{{ route('admin.attendance.self') }}"
                        @class([ 'inline-flex items-center gap-1.5 min-h-[44px] rounded-xl px-3 py-2 text-xs font-bold transition' , 'bg-primary text-white'=> request()->routeIs('admin.attendance.*'),
                        'bg-accent hover:bg-accent-hover text-primary-dark' => ! request()->routeIs('admin.attendance.*'),
                        ])
                        aria-label="Absensi Foto Selfie HRD"
                        >
                        <x-nav-icon name="camera" class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span class="hidden sm:inline">Absensi Saya</span>
                    </a>
                    @endif

                    <div
                        class="relative"
                        x-data="{
                            storageKey: @js($bellStorageKey),
                            items: @js($bellItems),
                            readIds: [],
                            init() {
                                try {
                                    const raw = window.localStorage.getItem(this.storageKey);
                                    const parsed = raw ? JSON.parse(raw) : [];
                                    this.readIds = Array.isArray(parsed) ? parsed : [];
                                } catch {
                                    this.readIds = [];
                                }
                            },
                            isUnread(id) {
                                return !this.readIds.includes(id);
                            },
                            get unreadCount() {
                                return this.items.filter((item) => this.isUnread(item.id)).length;
                            },
                            markRead(id) {
                                if (!this.readIds.includes(id)) {
                                    this.readIds = [...this.readIds, id];
                                    this.persist();
                                }
                            },
                            markAllRead() {
                                this.readIds = Array.from(new Set([...this.readIds, ...this.items.map((item) => item.id)]));
                                this.persist();
                            },
                            persist() {
                                try {
                                    window.localStorage.setItem(this.storageKey, JSON.stringify(this.readIds.slice(-100)));
                                } catch {}
                            }
                        }"
                        @click.outside="notifOpen = false">
                        <button
                            type="button"
                            @click="notifOpen = !notifOpen; if (notifOpen) profileMenuOpen = false"
                            :aria-expanded="notifOpen.toString()"
                            aria-haspopup="true"
                            aria-controls="topbar-notification-panel"
                            aria-label="Buka panel notifikasi"
                            class="relative flex h-11 w-11 items-center justify-center rounded-xl bg-surface-muted border border-border text-primary-dark hover:bg-primary-soft transition cursor-pointer">
                            <svg class="h-[18px] w-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
                                <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
                            </svg>
                            <span
                                x-show="unreadCount > 0"
                                x-cloak
                                x-text="unreadCount > 99 ? '99+' : unreadCount"
                                class="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-accent-strong px-1 text-[10px] font-bold text-white tabular-nums">
                                {{ count($bellItems) }}
                            </span>
                        </button>

                        <div
                            id="topbar-notification-panel"
                            x-show="notifOpen"
                            x-cloak
                            role="region"
                            aria-label="Daftar notifikasi"
                            class="fixed sm:absolute right-4 left-4 sm:left-auto sm:right-0 top-[72px] sm:top-auto sm:mt-2 sm:w-96 rounded-2xl bg-surface border border-border shadow-float overflow-hidden z-50">
                            <div class="px-4 py-3 border-b border-border flex items-center justify-between gap-2 bg-surface-muted/70">
                                <div class="flex items-center gap-2 min-w-0">
                                    <h2 class="text-sm font-bold text-primary-dark truncate">Notifikasi</h2>
                                    <span
                                        x-show="unreadCount > 0"
                                        x-cloak
                                        class="rounded-full bg-accent-soft px-2 py-0.5 text-[11px] font-bold text-accent-strong tabular-nums"
                                        x-text="unreadCount + ' baru'"></span>
                                </div>
                                <button
                                    type="button"
                                    @click="markAllRead()"
                                    x-show="unreadCount !== 0"
                                    x-cloak
                                    class="min-h-[44px] rounded-lg px-2.5 py-1 text-[11px] font-bold text-primary-dark hover:bg-primary-soft transition cursor-pointer shrink-0">
                                    Tandai Dibaca
                                </button>
                            </div>

                            <div class="max-h-80 overflow-y-auto divide-y divide-border">
                                <template x-if="items.length === 0">
                                    <div class="px-4 py-8 text-center space-y-1">
                                        <p class="text-xs font-bold text-primary-dark">Tidak ada notifikasi baru</p>
                                        <p class="text-[11px] text-ink-muted">Semua aktivitas absensi dan pengajuan dalam kondisi terkendali.</p>
                                    </div>
                                </template>

                                <template x-for="item in items" :key="item.id">
                                    <a
                                        :href="item.url"
                                        @click="markRead(item.id); notifOpen = false"
                                        class="block px-4 py-3 hover:bg-surface-muted transition"
                                        :class="isUnread(item.id) ? 'bg-primary-soft/35' : ''">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="flex items-center gap-1.5 min-w-0">
                                                <span
                                                    x-show="isUnread(item.id)"
                                                    class="h-2 w-2 rounded-full bg-accent-strong shrink-0"
                                                    aria-hidden="true"></span>
                                                <span
                                                    class="rounded-md px-1.5 py-0.5 text-[10px] font-bold shrink-0"
                                                    :class="{
                                                        'bg-danger-soft text-danger': item.tone === 'danger',
                                                        'bg-warning-soft text-warning': item.tone === 'warning',
                                                        'bg-success-soft text-success': item.tone === 'success',
                                                        'bg-accent-soft text-accent-strong': item.tone === 'accent',
                                                        'bg-primary-soft text-primary-dark': item.tone === 'info'
                                                    }"
                                                    x-text="item.category"></span>
                                            </div>
                                            <span class="text-[10px] font-medium text-ink-muted shrink-0 tabular-nums" x-text="item.time_label"></span>
                                        </div>
                                        <p class="mt-1 text-xs font-bold text-primary-dark leading-snug" x-text="item.title"></p>
                                        <p class="mt-0.5 text-[11px] text-ink-muted leading-relaxed" x-text="item.description"></p>
                                    </a>
                                </template>
                            </div>

                            <div class="px-4 py-2.5 border-t border-border bg-surface-muted/50 flex items-center justify-between gap-2 text-[11px] font-bold">
                                @if ($isManagement)
                                <a href="{{ route('admin.leaves.index') }}" @click="notifOpen = false" class="text-primary-dark hover:text-accent-strong py-1">
                                    Manajemen Cuti ({{ $pendingCount }})
                                </a>
                                <a href="{{ route('admin.dashboard', ['status' => 'flagged_recent']) }}" @click="notifOpen = false" class="text-primary-dark hover:text-accent-strong py-1">
                                    Anomali ({{ $flaggedCount }})
                                </a>
                                @else
                                <a href="{{ route('employee.attendance.index') }}" @click="notifOpen = false" class="text-primary-dark hover:text-accent-strong py-1">
                                    Halaman Absensi
                                </a>
                                @if ($isAdminFinance)
                                <a href="{{ route('admin.reports.index') }}" @click="notifOpen = false" class="text-primary-dark hover:text-accent-strong py-1">
                                    Rekap Payroll
                                </a>
                                @else
                                <a href="{{ route('employee.attendance.history') }}" @click="notifOpen = false" class="text-primary-dark hover:text-accent-strong py-1">
                                    Riwayat Saya
                                </a>
                                @endif
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="relative" @click.outside="profileMenuOpen = false">
                        <button
                            type="button"
                            @click="profileMenuOpen = !profileMenuOpen"
                            :aria-expanded="profileMenuOpen.toString()"
                            aria-haspopup="menu"
                            class="flex items-center gap-2.5 rounded-xl min-h-[44px] pl-1.5 pr-2.5 py-1 hover:bg-surface-muted transition cursor-pointer">
                            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-primary text-xs font-bold text-white">
                                {{ $initials }}
                            </span>
                            <span class="hidden sm:block text-left leading-tight">
                                <span class="block text-sm font-semibold text-primary-dark max-w-[130px] truncate">{{ $user?->name }}</span>
                                <span class="block text-xs text-ink-muted">{{ $user?->role?->label() }}</span>
                            </span>
                        </button>

                        <div
                            x-show="profileMenuOpen"
                            x-cloak
                            role="menu"
                            class="absolute right-0 mt-2 w-60 rounded-2xl bg-surface border border-border shadow-float p-2 z-50">
                            <div class="px-3 py-2 border-b border-border mb-1">
                                <p class="text-sm font-bold text-primary-dark truncate">{{ $user?->name }}</p>
                                <p class="text-xs text-ink-muted truncate">{{ $user?->email }}</p>
                                <span class="mt-1.5 inline-flex items-center rounded-md bg-primary-soft px-2 py-0.5 text-[11px] font-semibold text-primary-dark">
                                    {{ $user?->employee_code }} &middot; {{ $user?->role?->label() }}
                                </span>
                            </div>

                            <button
                                type="button"
                                role="menuitem"
                                x-show="$store.pwa && $store.pwa.canInstall"
                                x-cloak
                                @click="profileMenuOpen = false; $dispatch('open-pwa-install')"
                                class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2.5 min-h-[44px] text-xs font-bold text-primary-dark hover:bg-primary-soft transition cursor-pointer">
                                <svg class="h-4 w-4 text-accent-strong" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 3v12" />
                                    <path d="m7 10 5 5 5-5" />
                                    <path d="M5 21h14" />
                                </svg>
                                <span>Pasang Aplikasi (PWA)</span>
                            </button>

                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button
                                    type="submit"
                                    role="menuitem"
                                    class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2.5 min-h-[44px] text-xs font-bold text-danger hover:bg-danger-soft transition cursor-pointer">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                        <polyline points="16 17 21 12 16 7" />
                                        <line x1="21" x2="9" y1="12" y2="12" />
                                    </svg>
                                    <span>Keluar dari Akun</span>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            <main id="main-content" class="flex-1 p-4 sm:p-6 lg:p-8 pb-28 lg:pb-8 max-w-[1440px] w-full mx-auto">
                @if (session('success'))
                <div role="status" class="mb-5 rounded-xl bg-success-soft border border-success/25 px-4 py-3 text-sm font-semibold text-success">
                    {{ session('success') }}
                </div>
                @endif

                @if (session('error'))
                <div role="alert" class="mb-5 rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-sm font-semibold text-danger">
                    {{ session('error') }}
                </div>
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>

    <nav
        class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-surface border-t border-border px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))]"
        aria-label="Navigasi Mobile">
        @if ($isManagement)
        <div class="grid grid-cols-5 gap-1">
            @php
            $mobileAdminTabs = [
            ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'icon' => 'dashboard'],
            ['label' => 'Cuti', 'route' => 'admin.leaves.index', 'active' => 'admin.leaves.*', 'icon' => 'check-circle', 'badge' => $pendingCount],
            ['label' => 'Denda', 'route' => 'admin.penalties.index', 'active' => 'admin.penalties.*', 'icon' => 'banknote', 'badge' => $activePenaltiesCount],
            ['label' => 'Laporan', 'route' => 'admin.reports.index', 'active' => 'admin.reports.*', 'icon' => 'file-text'],
            ];
            @endphp

            @foreach ($mobileAdminTabs as $tab)
            @php $active = request()->routeIs($tab['active']); @endphp
            <a
                href="{{ route($tab['route']) }}"
                @if ($active) aria-current="page" @endif
                @class([ 'relative flex flex-col items-center justify-center rounded-xl py-1.5 min-h-[52px] text-[11px] font-semibold transition active:scale-[0.98]' , 'text-primary-dark bg-accent-soft'=> $active,
                'text-ink-muted hover:text-primary-dark' => ! $active,
                ])
                >
                <x-nav-icon :name="$tab['icon']" @class(['h-5 w-5 mb-0.5', 'text-accent-strong'=> $active]) aria-hidden="true" />
                    <span>{{ $tab['label'] }}</span>
                    @if (! empty($tab['badge']))
                    <span class="absolute top-1 right-2 flex h-4 min-w-4 items-center justify-center rounded-full bg-accent-strong px-1 text-[10px] font-bold text-white">
                        {{ $tab['badge'] }}
                    </span>
                    @endif
            </a>
            @endforeach

            <button
                type="button"
                @click="mobileDrawerOpen = true"
                class="flex flex-col items-center justify-center rounded-xl py-1.5 min-h-[52px] text-[11px] font-semibold text-ink-muted hover:text-primary-dark transition active:scale-[0.98] cursor-pointer">
                <svg class="h-5 w-5 mb-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="1" />
                    <circle cx="19" cy="12" r="1" />
                    <circle cx="5" cy="12" r="1" />
                </svg>
                <span>Master</span>
            </button>
        </div>
        @else
        <div class="grid grid-cols-5 gap-1">
            @php
            $mobileStaffTabs = $isAdminFinance
                ? [
                    ['label' => 'Beranda', 'route' => 'employee.dashboard', 'active' => 'employee.dashboard', 'icon' => 'dashboard'],
                    ['label' => 'Absensi', 'route' => 'employee.attendance.index', 'active' => 'employee.attendance.index', 'icon' => 'camera'],
                    ['label' => 'Payroll', 'route' => 'admin.reports.index', 'active' => 'admin.reports.*', 'icon' => 'file-text'],
                    ['label' => 'Lembur', 'route' => 'employee.overtimes.index', 'active' => 'employee.overtimes.*', 'icon' => 'clock'],
                ]
                : [
                    ['label' => 'Beranda', 'route' => 'employee.dashboard', 'active' => 'employee.dashboard', 'icon' => 'dashboard'],
                    ['label' => 'Absensi', 'route' => 'employee.attendance.index', 'active' => 'employee.attendance.index', 'icon' => 'camera'],
                    ['label' => 'Lembur', 'route' => 'employee.overtimes.index', 'active' => 'employee.overtimes.*', 'icon' => 'clock'],
                    ['label' => 'Riwayat', 'route' => 'employee.attendance.history', 'active' => 'employee.attendance.history', 'icon' => 'history'],
                ];
            @endphp

            @foreach ($mobileStaffTabs as $tab)
            @php
            $active = request()->routeIs($tab['active']);
            $isAttendanceAction = $tab['route'] === 'employee.attendance.index';
            @endphp
            <a
                href="{{ route($tab['route']) }}"
                @if ($active) aria-current="page" @endif
                @class([ 'flex flex-col items-center justify-center rounded-xl px-1 py-1.5 min-h-[54px] text-[10px] leading-tight text-center font-semibold transition active:scale-[0.98]' , 'bg-primary text-white'=> $isAttendanceAction && $active,
                'bg-accent-soft text-primary-dark' => ! $isAttendanceAction && $active,
                'text-primary-dark hover:bg-primary-soft' => $isAttendanceAction && ! $active,
                'text-ink-muted hover:text-primary-dark' => ! $isAttendanceAction && ! $active,
                ])
                >
                <x-nav-icon :name="$tab['icon']" @class([ 'h-5 w-5 mb-0.5 shrink-0' , 'text-accent'=> $isAttendanceAction && $active,
                    'text-accent-strong' => ! $isAttendanceAction && $active,
                    ]) aria-hidden="true" />
                    <span class="line-clamp-2">{{ $tab['label'] }}</span>
            </a>
            @endforeach

            <button
                type="button"
                @click="mobileDrawerOpen = true"
                class="flex flex-col items-center justify-center rounded-xl px-1 py-1.5 min-h-[54px] text-[10px] leading-tight text-center font-semibold text-ink-muted hover:text-primary-dark transition active:scale-[0.98] cursor-pointer">
                <svg class="h-5 w-5 mb-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="1" />
                    <circle cx="19" cy="12" r="1" />
                    <circle cx="5" cy="12" r="1" />
                </svg>
                <span>Lainnya</span>
            </button>
        </div>
        @endif
    </nav>

    <div
        x-show="mobileDrawerOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-labelledby="mobile-master-title"
        class="lg:hidden fixed inset-0 z-50 flex items-end bg-primary-dark/50"
        @click.self="mobileDrawerOpen = false">
        <div class="w-full rounded-t-3xl bg-surface p-5 pb-8 shadow-float border-t border-border">
            <div class="mx-auto mb-4 h-1.5 w-12 rounded-full bg-border-strong" aria-hidden="true"></div>
            <div class="flex items-center justify-between mb-4">
                <h2 id="mobile-master-title" class="text-base font-bold text-primary-dark">{{ $isManagement ? 'Menu Operasional' : 'Menu Lainnya' }}</h2>
                <button
                    type="button"
                    @click="mobileDrawerOpen = false"
                    aria-label="Tutup menu"
                    class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="space-y-2">
                @if ($isManagement)
                @if ($isHrd)
                <a href="{{ route('admin.attendance.self') }}" class="flex items-center gap-3 rounded-xl bg-accent px-4 py-3 min-h-[48px] text-sm font-bold text-primary-dark">
                    <x-nav-icon name="camera" class="h-5 w-5 text-primary-dark" aria-hidden="true" />
                    <span>Absensi Saya (Foto Selfie)</span>
                </a>
                <a href="{{ route('admin.attendance.history') }}" class="flex items-center gap-3 rounded-xl bg-primary-soft px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="history" class="h-5 w-5 text-primary-dark" aria-hidden="true" />
                    <span>Riwayat Absensi Saya</span>
                </a>
                @endif
                <a href="{{ route('admin.overtimes.index') }}" class="flex items-center justify-between gap-3 rounded-xl bg-accent-soft px-4 py-3 min-h-[48px] text-sm font-bold text-primary-dark">
                    <span class="flex items-center gap-3">
                        <x-nav-icon name="clock" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                        <span>Manajemen Lembur</span>
                    </span>
                    @if ($pendingOvertimesCount > 0)
                    <span class="rounded-full bg-accent px-2 py-0.5 text-[11px] font-bold text-primary-dark">{{ $pendingOvertimesCount }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.employees.index') }}" class="flex items-center gap-3 rounded-xl bg-surface-muted px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="users" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>Master Karyawan</span>
                </a>
                <a href="{{ route('admin.offices.index') }}" class="flex items-center gap-3 rounded-xl bg-surface-muted px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="map-pin" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>Lokasi Kantor &amp; Geofence</span>
                </a>
                <a href="{{ route('admin.schedules.index') }}" class="flex items-center gap-3 rounded-xl bg-surface-muted px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="calendar" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>Jadwal Shift Karyawan</span>
                </a>
                <a href="{{ route('admin.telegram.index') }}" class="flex items-center gap-3 rounded-xl bg-surface-muted px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="send" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>Notifikasi Telegram Divisi</span>
                </a>
                @else
                @if ($isAdminFinance)
                <a href="{{ route('admin.reports.index') }}" class="flex items-center gap-3 rounded-xl bg-accent-soft px-4 py-3 min-h-[48px] text-sm font-bold text-primary-dark">
                    <x-nav-icon name="file-text" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>Rekap Payroll</span>
                </a>
                <a href="{{ route('employee.attendance.history') }}" class="flex items-center gap-3 rounded-xl bg-surface-muted px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="history" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>Riwayat Absensi Saya</span>
                </a>
                @endif
                <a href="{{ route('employee.overtimes.index') }}" class="flex items-center gap-3 rounded-xl bg-surface-muted px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="clock" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>Pengajuan Lembur</span>
                </a>
                <a href="{{ route('employee.leaves.index') }}" class="flex items-center gap-3 rounded-xl bg-surface-muted px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="calendar-plus" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>{{ $canRequestCuti ? 'Cuti & Izin Saya' : 'Izin & Sakit Saya' }}</span>
                </a>
                <a href="{{ route('employee.penalties.index') }}" class="flex items-center gap-3 rounded-xl bg-surface-muted px-4 py-3 min-h-[48px] text-sm font-semibold text-primary-dark">
                    <x-nav-icon name="banknote" class="h-5 w-5 text-accent-strong" aria-hidden="true" />
                    <span>Riwayat Denda Saya</span>
                </a>
                @endif
                <form method="POST" action="{{ route('logout') }}" class="pt-2">
                    @csrf
                    <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-xl bg-danger-soft px-4 py-3 min-h-[48px] text-sm font-bold text-danger cursor-pointer">
                        <span>Keluar dari Akun</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <x-pwa-install-banner />
</body>

</html>