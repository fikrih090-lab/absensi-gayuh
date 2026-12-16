<x-layouts.app title="Manajemen Lembur">
    <div
        x-data="{
            selfModalOpen: false,
            directModalOpen: false,
            approveModalOpen: false,
            rejectModalOpen: false,
            deleteModalOpen: false,
            activeItem: null,
            approveMinutes: '',
            reviewNotes: '',
            openApprove(item) {
                this.activeItem = item;
                this.approveMinutes = String(item.requestedMinutes || '');
                this.reviewNotes = '';
                this.approveModalOpen = true;
            },
            openReject(item) {
                this.activeItem = item;
                this.reviewNotes = '';
                this.rejectModalOpen = true;
            },
            openDelete(item) {
                this.activeItem = item;
                this.deleteModalOpen = true;
            },
        }"
        @keydown.escape.window="selfModalOpen = false; directModalOpen = false; approveModalOpen = false; rejectModalOpen = false; deleteModalOpen = false"
        class="space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Menunggu Persetujuan</p>
                <p class="mt-1 text-2xl font-bold text-warning tabular-nums">{{ $summary['pending'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Disetujui ({{ $selectedMonth->translatedFormat('M Y') }})</p>
                <p class="mt-1 text-2xl font-bold text-success tabular-nums">{{ $summary['approved_count'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Jam Lembur Disetujui</p>
                <p class="mt-1 text-2xl font-bold text-primary-dark tabular-nums">{{ $summary['approved_hours'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Ditolak</p>
                <p class="mt-1 text-2xl font-bold text-danger tabular-nums">{{ $summary['rejected_count'] }}</p>
            </div>
        </div>

        <div class="rounded-2xl bg-surface p-4 sm:p-5 border border-border space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-bold text-primary-dark">Daftar Pengajuan &amp; Catatan Lembur</h2>
                    <p class="text-xs text-ink-muted mt-0.5">Periode {{ $selectedMonth->translatedFormat('F Y') }}. Seluruh karyawan, Admin Finance, HRD, maupun Admin dapat mengajukan lembur.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="selfModalOpen = true"
                        class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                        <span>+ Ajukan Lembur Saya</span>
                    </button>
                    <button
                        type="button"
                        @click="directModalOpen = true"
                        class="inline-flex items-center gap-1.5 min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer">
                        <span>+ Catat Lembur (SPL)</span>
                    </button>
                </div>
            </div>

            @if ($errors->any())
            <div role="alert" class="rounded-xl bg-danger-soft border border-danger/30 px-4 py-3 text-xs text-danger space-y-1">
                @foreach ($errors->all() as $error)
                <p class="font-semibold">{{ $error }}</p>
                @endforeach
            </div>
            @endif

            <form method="GET" action="{{ route('admin.overtimes.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 pt-2 border-t border-border">
                <div class="sm:col-span-3">
                    <label for="ot-filter-month" class="block text-xs font-bold text-ink-muted mb-1">Bulan</label>
                    <input id="ot-filter-month" type="month" name="month" value="{{ $monthInputValue }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                </div>
                <div class="sm:col-span-4">
                    <label for="ot-filter-div" class="block text-xs font-bold text-ink-muted mb-1">Divisi</label>
                    <select id="ot-filter-div" name="division" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        <option value="">Semua Divisi</option>
                        @foreach ($divisions as $div)
                        <option value="{{ $div }}" @selected($divisionFilter === $div)>{{ $div }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-3">
                    <label for="ot-filter-status" class="block text-xs font-bold text-ink-muted mb-1">Status</label>
                    <select id="ot-filter-status" name="status" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-semibold text-ink">
                        <option value="">Semua Status</option>
                        <option value="pending" @selected($statusFilter === 'pending')>Menunggu</option>
                        <option value="approved" @selected($statusFilter === 'approved')>Disetujui</option>
                        <option value="rejected" @selected($statusFilter === 'rejected')>Ditolak</option>
                    </select>
                </div>
                <div class="sm:col-span-2 flex items-end">
                    <button type="submit" class="w-full min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        <div class="rounded-2xl bg-surface border border-border overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-surface-muted text-xs font-semibold text-ink-muted">
                        <tr>
                            <th class="px-4 py-3.5 font-bold">Karyawan</th>
                            <th class="px-4 py-3.5 font-bold">Tanggal &amp; Jam Lembur</th>
                            <th class="px-4 py-3.5 font-bold">Absen Aktual</th>
                            <th class="px-4 py-3.5 font-bold">Uraian &amp; Bukti</th>
                            <th class="px-4 py-3.5 font-bold">Status</th>
                            <th class="px-4 py-3.5 font-bold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($overtimes as $item)
                        @php
                        $badgeClasses = match ($item->status->value) {
                            'approved' => 'bg-success-soft text-success',
                            'rejected' => 'bg-danger-soft text-danger',
                            default => 'bg-warning-soft text-warning',
                        };
                        $actualIn = $item->attendance?->clock_in_at?->format('H:i');
                        $actualOut = $item->attendance?->resolvedClockOutAt()?->format('H:i');
                        $actionPayload = [
                            'id' => $item->id,
                            'employeeName' => $item->user?->name ?? 'Karyawan',
                            'dateLabel' => $item->overtime_date->translatedFormat('d M Y'),
                            'timeRange' => $item->formattedTimeRange(),
                            'requestedMinutes' => $item->requested_minutes,
                            'approveUrl' => route('admin.overtimes.approve', $item),
                            'rejectUrl' => route('admin.overtimes.reject', $item),
                            'deleteUrl' => route('admin.overtimes.destroy', $item),
                        ];
                        @endphp
                        <tr class="hover:bg-surface-subtle transition">
                            <td class="px-4 py-3.5">
                                <p class="font-bold text-primary-dark">{{ $item->user?->name }}</p>
                                <p class="text-[11px] text-ink-muted">{{ $item->user?->employee_code }} &middot; {{ $item->user?->division }}</p>
                                <span class="mt-1 inline-flex rounded-md bg-primary-soft px-1.5 py-0.5 text-[10px] font-bold text-primary-dark">
                                    {{ $item->user?->role?->label() }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap tabular-nums">
                                <p class="font-bold text-primary-dark">{{ $item->overtime_date->translatedFormat('D, d M Y') }}</p>
                                <p class="text-ink-muted">{{ $item->formattedTimeRange() }}</p>
                                <p class="mt-0.5 font-bold text-accent-strong">{{ $item->formattedDuration() }}</p>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap tabular-nums">
                                @if ($actualIn || $actualOut)
                                <p class="font-semibold text-primary-dark">Masuk: {{ $actualIn ?? '-' }}</p>
                                <p class="text-ink-muted">Pulang: {{ $actualOut ?? 'Belum pulang' }}</p>
                                @if ($item->attendance?->shift)
                                <p class="text-[11px] text-ink-muted">Shift {{ $item->attendance->shift->name }}</p>
                                @endif
                                @else
                                <span class="text-ink-muted">Tanpa absen hari ini</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 max-w-xs">
                                <p class="text-ink leading-relaxed">{{ $item->reason }}</p>
                                @if ($item->attachmentUrl())
                                <a href="{{ $item->attachmentUrl() }}" target="_blank" rel="noopener" class="mt-1 inline-block font-bold text-accent-strong underline underline-offset-2">
                                    Lihat Lampiran
                                </a>
                                @endif
                                @if ($item->review_notes)
                                <p class="mt-1 text-[11px] text-ink-muted">Catatan: {{ $item->review_notes }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-bold {{ $badgeClasses }}">
                                    {{ $item->status->label() }}
                                </span>
                                @if ($item->approver)
                                <p class="mt-1 text-[11px] text-ink-muted">{{ $item->approver->name }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if ($item->status->value === 'pending')
                                    <button
                                        type="button"
                                        @click="openApprove(@js($actionPayload))"
                                        class="min-h-[40px] rounded-xl bg-success-soft hover:bg-success text-success hover:text-white px-3 py-1.5 text-xs font-bold transition cursor-pointer">
                                        Setujui
                                    </button>
                                    <button
                                        type="button"
                                        @click="openReject(@js($actionPayload))"
                                        class="min-h-[40px] rounded-xl bg-warning-soft hover:bg-warning text-warning hover:text-white px-3 py-1.5 text-xs font-bold transition cursor-pointer">
                                        Tolak
                                    </button>
                                    @endif
                                    <button
                                        type="button"
                                        @click="openDelete(@js($actionPayload))"
                                        class="min-h-[40px] rounded-xl bg-danger-soft hover:bg-danger text-danger hover:text-white px-3 py-1.5 text-xs font-bold transition cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-ink-muted">
                                Belum ada pengajuan atau catatan lembur pada filter ini.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($overtimes->hasPages())
            <div class="p-4 border-t border-border">
                {{ $overtimes->links() }}
            </div>
            @endif
        </div>

        <div
            x-show="selfModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="admin-self-overtime-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4 overflow-y-auto"
            @click.self="selfModalOpen = false">
            <div class="w-full max-w-lg rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-border my-auto space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 id="admin-self-overtime-title" class="text-base font-bold text-primary-dark">Ajukan Lembur Saya</h3>
                        <p class="text-xs text-ink-muted mt-0.5">Pengajuan lembur pribadi untuk {{ auth()->user()?->name }}.</p>
                    </div>
                    <button type="button" @click="selfModalOpen = false" aria-label="Tutup dialog" class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.overtimes.store-self') }}" enctype="multipart/form-data" class="space-y-4 text-xs">
                    @csrf
                    <div>
                        <label for="self-ot-date" class="block font-bold text-primary-dark mb-1">Tanggal Lembur</label>
                        <input id="self-ot-date" type="date" name="overtime_date" required value="{{ now()->toDateString() }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="self-ot-start" class="block font-bold text-primary-dark mb-1">Jam Mulai (WIB)</label>
                            <input id="self-ot-start" type="time" name="start_time" required value="17:00" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                        </div>
                        <div>
                            <label for="self-ot-end" class="block font-bold text-primary-dark mb-1">Jam Selesai (WIB)</label>
                            <input id="self-ot-end" type="time" name="end_time" required value="19:00" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                        </div>
                    </div>
                    <div>
                        <label for="self-ot-reason" class="block font-bold text-primary-dark mb-1">Uraian Pekerjaan Lembur</label>
                        <textarea id="self-ot-reason" name="reason" rows="3" required minlength="5" maxlength="1000" placeholder="Jelaskan pekerjaan lembur yang dikerjakan" class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink"></textarea>
                    </div>
                    <div>
                        <label for="self-ot-att" class="block font-bold text-primary-dark mb-1">Lampiran Bukti (Opsional)</label>
                        <input id="self-ot-att" type="file" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs text-ink">
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-border">
                        <button type="button" @click="selfModalOpen = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2 font-bold text-ink cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2 font-bold text-white cursor-pointer">Kirim Pengajuan</button>
                    </div>
                </form>
            </div>
        </div>

        <div
            x-show="directModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="admin-direct-overtime-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4 overflow-y-auto"
            @click.self="directModalOpen = false">
            <div class="w-full max-w-lg rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-border my-auto space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 id="admin-direct-overtime-title" class="text-base font-bold text-primary-dark">Catat Lembur Langsung (SPL)</h3>
                        <p class="text-xs text-ink-muted mt-0.5">Catat perintah lembur karyawan dengan status langsung Disetujui.</p>
                    </div>
                    <button type="button" @click="directModalOpen = false" aria-label="Tutup dialog" class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12" /></svg>
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.overtimes.store-direct') }}" enctype="multipart/form-data" class="space-y-4 text-xs">
                    @csrf
                    <div>
                        <label for="dir-ot-user" class="block font-bold text-primary-dark mb-1">Karyawan</label>
                        <select id="dir-ot-user" name="user_id" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                            <option value="">Pilih Karyawan</option>
                            @foreach ($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->employee_code }} - {{ $emp->name }} ({{ $emp->division }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="dir-ot-date" class="block font-bold text-primary-dark mb-1">Tanggal Lembur</label>
                        <input id="dir-ot-date" type="date" name="overtime_date" required value="{{ now()->toDateString() }}" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="dir-ot-start" class="block font-bold text-primary-dark mb-1">Jam Mulai (WIB)</label>
                            <input id="dir-ot-start" type="time" name="start_time" required value="17:00" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                        </div>
                        <div>
                            <label for="dir-ot-end" class="block font-bold text-primary-dark mb-1">Jam Selesai (WIB)</label>
                            <input id="dir-ot-end" type="time" name="end_time" required value="20:00" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                        </div>
                    </div>
                    <div>
                        <label for="dir-ot-reason" class="block font-bold text-primary-dark mb-1">Uraian Tugas Lembur</label>
                        <textarea id="dir-ot-reason" name="reason" rows="2" required minlength="5" maxlength="1000" placeholder="Contoh: Maintenance jaringan malam" class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink"></textarea>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-border">
                        <button type="button" @click="directModalOpen = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2 font-bold text-ink cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2 font-bold text-white cursor-pointer">Simpan &amp; Setujui</button>
                    </div>
                </form>
            </div>
        </div>

        <div
            x-show="approveModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="approve-overtime-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
            @click.self="approveModalOpen = false">
            <div class="w-full max-w-md rounded-2xl bg-surface p-5 shadow-float border border-border space-y-4">
                <h3 id="approve-overtime-title" class="text-base font-bold text-primary-dark">Setujui Pengajuan Lembur</h3>
                <p class="text-xs text-ink-muted" x-show="activeItem">
                    <strong class="text-primary-dark" x-text="activeItem?.employeeName"></strong> &middot;
                    <span x-text="activeItem?.dateLabel"></span> (<span x-text="activeItem?.timeRange"></span>)
                </p>
                <form method="POST" :action="activeItem?.approveUrl || '#'" class="space-y-3 text-xs">
                    @csrf
                    <input type="hidden" name="month" value="{{ $monthInputValue }}">
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                    <input type="hidden" name="division" value="{{ $divisionFilter }}">
                    <div>
                        <label for="approve-ot-minutes" class="block font-bold text-primary-dark mb-1">Durasi Disetujui (Menit)</label>
                        <input id="approve-ot-minutes" type="number" min="15" max="960" name="approved_minutes" x-model="approveMinutes" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                    </div>
                    <div>
                        <label for="approve-ot-notes" class="block font-bold text-primary-dark mb-1">Catatan (Opsional)</label>
                        <input id="approve-ot-notes" type="text" maxlength="500" name="review_notes" x-model="reviewNotes" placeholder="Contoh: Disetujui sesuai jam pulang aktual" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="approveModalOpen = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2 font-bold text-ink cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-success hover:opacity-90 px-4 py-2 font-bold text-white cursor-pointer">Setujui Lembur</button>
                    </div>
                </form>
            </div>
        </div>

        <div
            x-show="rejectModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="reject-overtime-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
            @click.self="rejectModalOpen = false">
            <div class="w-full max-w-md rounded-2xl bg-surface p-5 shadow-float border border-border space-y-4">
                <h3 id="reject-overtime-title" class="text-base font-bold text-danger">Tolak Pengajuan Lembur</h3>
                <p class="text-xs text-ink-muted" x-show="activeItem">
                    <strong class="text-primary-dark" x-text="activeItem?.employeeName"></strong> &middot;
                    <span x-text="activeItem?.dateLabel"></span>
                </p>
                <form method="POST" :action="activeItem?.rejectUrl || '#'" class="space-y-3 text-xs">
                    @csrf
                    <input type="hidden" name="month" value="{{ $monthInputValue }}">
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                    <input type="hidden" name="division" value="{{ $divisionFilter }}">
                    <div>
                        <label for="reject-ot-notes" class="block font-bold text-primary-dark mb-1">Alasan Penolakan (Opsional)</label>
                        <textarea id="reject-ot-notes" rows="2" maxlength="500" name="review_notes" x-model="reviewNotes" placeholder="Contoh: Jam pulang tidak sesuai dengan absen aktual" class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink"></textarea>
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="rejectModalOpen = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2 font-bold text-ink cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-danger hover:opacity-90 px-4 py-2 font-bold text-white cursor-pointer">Tolak Pengajuan</button>
                    </div>
                </form>
            </div>
        </div>

        <div
            x-show="deleteModalOpen"
            x-cloak
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-overtime-title"
            class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
            @click.self="deleteModalOpen = false">
            <div class="w-full max-w-md rounded-2xl bg-surface p-5 shadow-float border border-border space-y-4">
                <h3 id="delete-overtime-title" class="text-base font-bold text-danger">Hapus Data Lembur?</h3>
                <p class="text-xs text-ink-muted" x-show="activeItem">
                    Data lembur <strong class="text-primary-dark" x-text="activeItem?.employeeName"></strong> pada <strong class="text-primary-dark" x-text="activeItem?.dateLabel"></strong> akan dihapus permanen.
                </p>
                <form method="POST" :action="activeItem?.deleteUrl || '#'" class="flex items-center justify-end gap-2 pt-1">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="month" value="{{ $monthInputValue }}">
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                    <input type="hidden" name="division" value="{{ $divisionFilter }}">
                    <button type="button" @click="deleteModalOpen = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2 text-xs font-bold text-ink cursor-pointer">Batal</button>
                    <button type="submit" class="min-h-[44px] rounded-xl bg-danger hover:opacity-90 px-4 py-2 text-xs font-bold text-white cursor-pointer">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
