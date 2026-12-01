<x-layouts.app title="Jadwal Shift Karyawan">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-4">
            <div class="rounded-2xl bg-surface p-5 shadow-card border border-border">
                <h2 class="text-base font-bold text-primary-dark">Tetapkan Jadwal Shift</h2>
                <p class="text-xs text-ink-muted mt-0.5">Tetapkan shift untuk satu hari atau sekaligus rentang tanggal.</p>

                <form method="POST" action="{{ route('admin.schedules.store') }}" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    <div>
                        <label for="sched-user" class="block font-bold text-primary-dark mb-1">Karyawan</label>
                        <select id="sched-user" name="user_id" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->employee_code }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="sched-shift" class="block font-bold text-primary-dark mb-1">Shift Kerja</label>
                        <select id="sched-shift" name="shift_id" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                            @foreach ($shifts as $shift)
                                <option value="{{ $shift->id }}">{{ $shift->name }} ({{ $shift->formattedTimeRange() }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="sched-start" class="block font-bold text-primary-dark mb-1">Dari Tanggal</label>
                            <input id="sched-start" type="date" name="start_date" required value="{{ now()->toDateString() }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="sched-end" class="block font-bold text-primary-dark mb-1">Sampai Tanggal</label>
                            <input id="sched-end" type="date" name="end_date" required value="{{ now()->addDays(6)->toDateString() }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                    </div>

                    <button type="submit" class="w-full min-h-[48px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-3 text-sm font-bold text-white transition cursor-pointer">
                        Simpan Jadwal Shift
                    </button>
                </form>
            </div>
        </div>

        <div class="lg:col-span-8 space-y-4">
            <form method="GET" action="{{ route('admin.schedules.index') }}" class="rounded-2xl bg-surface p-4 shadow-card border border-border grid grid-cols-1 sm:grid-cols-12 gap-3">
                <div class="sm:col-span-5">
                    <label for="filter-start" class="block text-xs font-bold text-ink-muted mb-1">Mulai Minggu</label>
                    <input id="filter-start" type="date" name="start_date" value="{{ $weekStart->toDateString() }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold">
                </div>
                <div class="sm:col-span-5">
                    <label for="filter-user" class="block text-xs font-bold text-ink-muted mb-1">Filter Karyawan</label>
                    <select id="filter-user" name="user_id" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold">
                        <option value="">Semua Karyawan</option>
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}" @selected((string) $userIdFilter === (string) $emp->id)>{{ $emp->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2 flex items-end">
                    <button type="submit" class="w-full min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                        Tampilkan
                    </button>
                </div>
            </form>

            <div class="rounded-2xl bg-surface shadow-card border border-border overflow-hidden">
                <div class="px-5 py-3.5 border-b border-border flex items-center justify-between text-xs">
                    <span class="font-bold text-primary-dark">
                        Periode {{ $weekStart->format('d M Y') }} s.d. {{ $weekEnd->format('d M Y') }}
                    </span>
                    <span class="font-medium text-ink-muted">{{ $schedules->total() }} slot jadwal</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-surface-muted text-[11px] uppercase tracking-wider text-ink-muted">
                            <tr>
                                <th class="px-5 py-3 font-bold">Tanggal</th>
                                <th class="px-5 py-3 font-bold">Karyawan</th>
                                <th class="px-5 py-3 font-bold">Shift</th>
                                <th class="px-5 py-3 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse ($schedules as $schedule)
                                <tr class="hover:bg-surface-subtle transition">
                                    <td class="px-5 py-3.5 text-xs font-bold text-primary-dark tabular-nums">
                                        {{ $schedule->work_date->translatedFormat('D, d M Y') }}
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <p class="text-xs font-bold text-primary-dark">{{ $schedule->user?->name }}</p>
                                        <p class="text-xs text-ink-muted">{{ $schedule->user?->division }}</p>
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span @class([
                                            'inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-bold',
                                            'bg-primary text-white' => $schedule->shift?->is_overnight,
                                            'bg-accent-soft text-primary-dark' => ! $schedule->shift?->is_overnight,
                                        ])>
                                            {{ $schedule->shift?->name }} ({{ $schedule->shift?->formattedTimeRange() }})
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <form method="POST" action="{{ route('admin.schedules.destroy', $schedule) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger hover:text-white px-3 py-1.5 text-xs font-bold text-danger transition cursor-pointer">
                                                Hapus
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-5 py-8 text-center text-sm text-ink-muted">
                                        Belum ada jadwal shift pada minggu ini. Tetapkan jadwal melalui formulir di sebelah kiri.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($schedules->hasPages())
                    <div class="p-4 border-t border-border">
                        {{ $schedules->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-layouts.app>
