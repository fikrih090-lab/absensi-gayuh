<x-layouts.app title="Manajemen Cuti & Kuota">
    <div
        x-data="{
            activeTab: @js($activeTab),
            editBalanceModal: false,
            editBalanceAction: '',
            editEmployeeName: '',
            editUsedDays: 0,
            editTotalQuota: 12,
            openEditBalance(balance, actionUrl) {
                this.editBalanceAction = actionUrl;
                this.editEmployeeName = balance.employee_name;
                this.editUsedDays = Number(balance.used_days);
                this.editTotalQuota = Number(balance.total_quota);
                this.editBalanceModal = true;
            }
        }"
        @keydown.escape.window="editBalanceModal = false"
        class="space-y-6"
    >
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Menunggu Persetujuan</p>
                <p class="mt-1.5 text-2xl font-bold text-warning tabular-nums">{{ $counts['pending'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Disetujui</p>
                <p class="mt-1.5 text-2xl font-bold text-success tabular-nums">{{ $counts['approved'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Ditolak</p>
                <p class="mt-1.5 text-2xl font-bold text-danger tabular-nums">{{ $counts['rejected'] }}</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-xl bg-surface p-1 border border-border text-xs font-bold gap-1">
                <button
                    type="button"
                    @click="activeTab = 'requests'"
                    :class="activeTab === 'requests' ? 'bg-primary text-white' : 'text-ink-muted hover:text-primary-dark'"
                    class="min-h-[44px] rounded-lg px-4 py-2 transition cursor-pointer"
                >
                    Persetujuan Pengajuan ({{ $counts['pending'] }} Menunggu)
                </button>
                <button
                    type="button"
                    @click="activeTab = 'balances'"
                    :class="activeTab === 'balances' ? 'bg-primary text-white' : 'text-ink-muted hover:text-primary-dark'"
                    class="min-h-[44px] rounded-lg px-4 py-2 transition cursor-pointer"
                >
                    Kelola Kuota Cuti ({{ $balanceYear }})
                </button>
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-xs font-bold text-danger">
                {{ $errors->first() }}
            </div>
        @endif

        <div x-show="activeTab === 'requests'" class="space-y-4">
            <form method="GET" action="{{ route('admin.leaves.index') }}" class="rounded-2xl bg-surface p-4 border border-border grid grid-cols-1 sm:grid-cols-12 gap-3">
                <input type="hidden" name="tab" value="requests">
                <input
                    type="search"
                    name="q"
                    aria-label="Cari pengajuan"
                    value="{{ $search }}"
                    placeholder="Cari nama karyawan, kode, atau divisi"
                    class="sm:col-span-5 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2 text-xs text-ink focus:bg-surface focus:border-primary"
                >
                <select
                    name="status"
                    aria-label="Filter status pengajuan"
                    class="sm:col-span-3 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-primary-dark"
                >
                    <option value="all" @selected($statusFilter === 'all')>Semua Status</option>
                    <option value="pending" @selected($statusFilter === 'pending')>Menunggu</option>
                    <option value="approved" @selected($statusFilter === 'approved')>Disetujui</option>
                    <option value="rejected" @selected($statusFilter === 'rejected')>Ditolak</option>
                </select>
                <select
                    name="type"
                    aria-label="Filter jenis pengajuan"
                    class="sm:col-span-2 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-primary-dark"
                >
                    <option value="all" @selected($typeFilter === 'all')>Semua Jenis</option>
                    @foreach ($leaveTypes as $leaveType)
                        <option value="{{ $leaveType->value }}" @selected($typeFilter === $leaveType->value)>{{ $leaveType->label() }}</option>
                    @endforeach
                </select>
                <button
                    type="submit"
                    class="sm:col-span-2 min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
                >
                    Filter
                </button>
            </form>

            <div class="rounded-2xl bg-surface border border-border overflow-hidden">
                @if ($leaveRequests->isEmpty())
                    <div class="p-10 text-center space-y-2.5">
                        <p class="text-sm font-bold text-primary-dark">Tidak ada pengajuan cuti atau izin yang cocok.</p>
                        <p class="text-xs text-ink-muted">Ubah filter status atau jenis untuk melihat seluruh riwayat pengajuan.</p>
                        @if ($search !== '' || $statusFilter !== 'all' || $typeFilter !== 'all')
                            <a
                                href="{{ route('admin.leaves.index', ['tab' => 'requests']) }}"
                                class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-4 py-2 text-xs font-bold text-primary-dark transition"
                            >
                                Reset Filter
                            </a>
                        @endif
                    </div>
                @else
                    <div class="divide-y divide-border">
                        @foreach ($leaveRequests as $leave)
                            <div class="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4 hover:bg-surface-subtle transition">
                                <div class="space-y-1.5 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-bold text-primary-dark">{{ $leave->user?->name }}</span>
                                        <span class="rounded-md bg-primary-soft px-2 py-0.5 text-xs font-bold text-primary-dark">
                                            {{ $leave->user?->employee_code }} &middot; {{ $leave->user?->division }}
                                        </span>
                                        <span class="rounded-lg bg-accent-soft px-2.5 py-0.5 text-xs font-bold text-accent-strong">
                                            {{ $leave->type->label() }}
                                        </span>
                                        <x-status-badge :status="$leave->status" />
                                    </div>

                                    <p class="text-xs font-bold text-primary-dark tabular-nums">
                                        Tanggal: {{ $leave->start_date->format('d M Y') }} s.d. {{ $leave->end_date->format('d M Y') }}
                                        ({{ $leave->totalDays() }} hari)
                                    </p>

                                    <p class="text-xs text-ink-muted leading-relaxed">{{ $leave->reason }}</p>

                                    <div class="flex flex-wrap items-center gap-3 text-xs text-ink-muted pt-0.5">
                                        <span>Diajukan: {{ $leave->created_at->format('d M Y H:i') }} WIB</span>
                                        @if ($leave->attachmentUrl())
                                            <a
                                                href="{{ $leave->attachmentUrl() }}"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="font-bold text-primary-dark hover:text-accent-strong underline underline-offset-2"
                                            >
                                                Buka Lampiran
                                            </a>
                                        @endif
                                        @if ($leave->approver)
                                            <span>Diproses oleh <strong class="text-primary-dark">{{ $leave->approver->name }}</strong> ({{ $leave->approved_at?->format('d M H:i') }})</span>
                                        @endif
                                    </div>
                                </div>

                                @if ($leave->status === \App\Enums\LeaveStatus::Pending)
                                    <div class="flex items-center gap-2 shrink-0" x-data="{ busy: false }">
                                        <form method="POST" action="{{ route('admin.leaves.approve', $leave) }}" @submit="busy = true">
                                            @csrf
                                            <button
                                                type="submit"
                                                :disabled="busy"
                                                class="min-h-[44px] rounded-xl bg-success hover:opacity-90 disabled:opacity-60 px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
                                            >
                                                <span x-text="busy ? 'Memproses...' : 'Setujui'">Setujui</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.leaves.reject', $leave) }}" @submit="busy = true">
                                            @csrf
                                            <button
                                                type="submit"
                                                :disabled="busy"
                                                class="min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger hover:text-white disabled:opacity-60 px-4 py-2 text-xs font-bold text-danger transition cursor-pointer"
                                            >
                                                <span x-text="busy ? 'Memproses...' : 'Tolak'">Tolak</span>
                                            </button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    @if ($leaveRequests->hasPages())
                        <div class="p-4 border-t border-border">
                            {{ $leaveRequests->links() }}
                        </div>
                    @endif
                @endif
            </div>
        </div>

        <div x-show="activeTab === 'balances'" x-cloak class="space-y-4">
            <div class="rounded-2xl bg-surface p-5 border border-border flex flex-col lg:flex-row lg:items-end justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-primary-dark">Kuota Cuti Tahunan Karyawan ({{ $balanceYear }})</h2>
                    <p class="text-xs text-ink-muted mt-0.5">Generate kuota cuti otomatis untuk semua karyawan tetap aktif (tidak termasuk Magang/PKL) atau ubah jatah per karyawan.</p>
                </div>

                <div class="flex flex-wrap items-end gap-2.5">
                    <form method="GET" action="{{ route('admin.leaves.index') }}" class="flex items-end gap-2">
                        <input type="hidden" name="tab" value="balances">
                        <div>
                            <label for="balance-year-filter" class="block text-[11px] font-bold text-ink-muted mb-1">Tahun</label>
                            <input
                                id="balance-year-filter"
                                type="number"
                                name="year"
                                min="2020"
                                max="2100"
                                value="{{ $balanceYear }}"
                                class="w-24 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-bold text-primary-dark tabular-nums"
                            >
                        </div>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                            Tampilkan
                        </button>
                    </form>

                    <form method="POST" action="{{ route('admin.leaves.balances.generate') }}" class="flex items-end gap-2">
                        @csrf
                        <input type="hidden" name="year" value="{{ $balanceYear }}">
                        <div>
                            <label for="default-quota" class="block text-[11px] font-bold text-ink-muted mb-1">Jatah Default</label>
                            <input
                                id="default-quota"
                                type="number"
                                name="default_quota"
                                min="1"
                                max="60"
                                value="12"
                                class="w-20 min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-bold text-primary-dark tabular-nums"
                            >
                        </div>
                        <button
                            type="submit"
                            class="min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                        >
                            Generate Kuota Tahun {{ $balanceYear }}
                        </button>
                    </form>
                </div>
            </div>

            <div class="rounded-2xl bg-surface border border-border overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                            <tr>
                                <th class="px-5 py-3.5 font-bold">Karyawan</th>
                                <th class="px-4 py-3.5 font-bold">Divisi</th>
                                <th class="px-4 py-3.5 font-bold text-center">Total Kuota</th>
                                <th class="px-4 py-3.5 font-bold text-center">Terpakai</th>
                                <th class="px-4 py-3.5 font-bold text-center">Sisa Cuti</th>
                                <th class="px-5 py-3.5 font-bold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border tabular-nums">
                            @forelse ($leaveBalances as $balance)
                                @php
                                    $balancePayload = [
                                        'employee_name' => $balance->user?->name ?? 'Karyawan',
                                        'used_days' => $balance->used_days,
                                        'total_quota' => $balance->total_quota,
                                    ];
                                @endphp
                                <tr class="hover:bg-surface-subtle transition">
                                    <td class="px-5 py-3.5">
                                        <p class="font-bold text-primary-dark">{{ $balance->user?->name ?? '-' }}</p>
                                        <p class="text-xs text-ink-muted">{{ $balance->user?->employee_code ?? '-' }}</p>
                                    </td>
                                    <td class="px-4 py-3.5 text-ink-muted">{{ $balance->user?->division ?? '-' }}</td>
                                    <td class="px-4 py-3.5 text-center font-bold text-primary-dark">{{ $balance->total_quota }} hari</td>
                                    <td class="px-4 py-3.5 text-center font-bold text-warning">{{ $balance->used_days }} hari</td>
                                    <td class="px-4 py-3.5 text-center">
                                        <span @class([
                                            'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                            'bg-success-soft text-success' => $balance->remaining_days > 3,
                                            'bg-warning-soft text-warning' => $balance->remaining_days > 0 && $balance->remaining_days <= 3,
                                            'bg-danger-soft text-danger' => $balance->remaining_days === 0,
                                        ])>
                                            {{ $balance->remaining_days }} hari
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <button
                                            type="button"
                                            @click="openEditBalance(@js($balancePayload), '{{ route('admin.leaves.balances.update', $balance) }}')"
                                            class="min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
                                        >
                                            Edit Kuota
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-10 text-center">
                                        <p class="text-sm font-bold text-primary-dark">Belum ada kuota cuti untuk tahun {{ $balanceYear }}.</p>
                                        <p class="text-xs text-ink-muted mt-1">Klik tombol Generate Kuota Tahun {{ $balanceYear }} di atas untuk membuat kuota seluruh karyawan aktif.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($leaveBalances->hasPages())
                    <div class="p-4 border-t border-border">
                        {{ $leaveBalances->appends(['tab' => 'balances', 'year' => $balanceYear])->links() }}
                    </div>
                @endif
            </div>
        </div>

        <div
            x-show="editBalanceModal"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-balance-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 p-4"
            @click.self="editBalanceModal = false"
        >
            <div class="w-full max-w-md rounded-2xl bg-surface p-6 shadow-float border border-border">
                <h3 id="edit-balance-title" class="text-base font-bold text-primary-dark">Edit Kuota Cuti ({{ $balanceYear }})</h3>
                <p class="text-xs text-ink-muted mt-0.5" x-text="editEmployeeName + ' (terpakai ' + editUsedDays + ' hari)'"></p>

                <form method="POST" :action="editBalanceAction" class="mt-4 space-y-4 text-xs">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="edit-total-quota" class="block font-bold text-primary-dark mb-1">Total Kuota Tahunan (hari)</label>
                        <input
                            id="edit-total-quota"
                            type="number"
                            name="total_quota"
                            :min="editUsedDays"
                            max="365"
                            x-model="editTotalQuota"
                            required
                            class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm font-bold tabular-nums"
                        >
                        <p class="mt-1 text-xs text-ink-muted">
                            Sisa cuti setelah disimpan: <strong class="text-primary-dark" x-text="Math.max(0, Number(editTotalQuota || 0) - editUsedDays) + ' hari'"></strong>
                        </p>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editBalanceModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Kuota</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
