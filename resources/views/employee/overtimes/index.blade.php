<x-layouts.app title="Pengajuan Lembur">
    <div
        x-data="{
            overtimeDate: @js(old('overtime_date', now()->toDateString())),
            startTime: @js(old('start_time', '17:00')),
            endTime: @js(old('end_time', '19:00')),
            reason: @js(old('reason', '')),
            fillFromCandidate(item) {
                this.overtimeDate = item.overtime_date;
                this.startTime = item.start_time;
                this.endTime = item.end_time;
                if (!this.reason) {
                    this.reason = 'Lembur penyelesaian pekerjaan setelah Shift ' + item.shift_name;
                }
                const el = document.getElementById('ot-reason');
                if (el) el.focus();
            },
        }"
        class="space-y-6">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Menunggu Persetujuan</p>
                <p class="mt-1 text-2xl font-bold text-warning tabular-nums">{{ $summary['pending'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Lembur Disetujui Bulan Ini</p>
                <p class="mt-1 text-2xl font-bold text-success tabular-nums">{{ $summary['approved_month'] }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-4 border border-border">
                <p class="text-xs font-semibold text-ink-muted">Total Jam Lembur Bulan Ini</p>
                <p class="mt-1 text-2xl font-bold text-primary-dark tabular-nums">{{ $summary['formatted_approved_hours'] }}</p>
            </div>
        </div>

        @if ($autoCandidates->isNotEmpty())
        <div class="rounded-2xl bg-accent-soft border border-accent/50 p-4 sm:p-5 space-y-3">
            <div>
                <h2 class="text-sm font-bold text-primary-dark">Kelebihan Jam Kerja Terdeteksi dari Absen Pulang</h2>
                <p class="text-xs text-ink-muted mt-0.5">Klik tombol di bawah untuk mengisi jam lembur otomatis sesuai jam pulang aktual Anda.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                @foreach ($autoCandidates as $cand)
                <div class="rounded-xl bg-surface border border-border p-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-primary-dark truncate">{{ $cand['date_label'] }}</p>
                        <p class="text-[11px] text-ink-muted tabular-nums">{{ $cand['start_time'] }} - {{ $cand['end_time'] }} ({{ $cand['formatted_duration'] }})</p>
                    </div>
                    <button
                        type="button"
                        @click="fillFromCandidate(@js($cand))"
                        class="min-h-[40px] rounded-xl bg-primary hover:bg-primary-hover px-3 py-1.5 text-[11px] font-bold text-white transition cursor-pointer shrink-0">
                        Pakai Jam Ini
                    </button>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5">
                <div class="rounded-2xl bg-surface p-5 border border-border space-y-4">
                    <div>
                        <h2 class="text-base font-bold text-primary-dark">Form Pengajuan Lembur</h2>
                        <p class="text-xs text-ink-muted mt-0.5">Mendukung lembur harian, hari libur, maupun lintas tengah malam (lewat 00:00 WIB).</p>
                    </div>

                    @if ($errors->any())
                    <div role="alert" class="rounded-xl bg-danger-soft border border-danger/30 px-4 py-3 text-xs text-danger space-y-1">
                        @foreach ($errors->all() as $error)
                        <p class="font-semibold">{{ $error }}</p>
                        @endforeach
                    </div>
                    @endif

                    <form method="POST" action="{{ route('employee.overtimes.store') }}" enctype="multipart/form-data" class="space-y-4 text-xs">
                        @csrf
                        <div>
                            <label for="ot-date" class="block font-bold text-primary-dark mb-1">Tanggal Lembur</label>
                            <input
                                id="ot-date"
                                type="date"
                                name="overtime_date"
                                x-model="overtimeDate"
                                required
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="ot-start" class="block font-bold text-primary-dark mb-1">Jam Mulai (WIB)</label>
                                <input
                                    id="ot-start"
                                    type="time"
                                    name="start_time"
                                    x-model="startTime"
                                    required
                                    class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                            </div>
                            <div>
                                <label for="ot-end" class="block font-bold text-primary-dark mb-1">Jam Selesai (WIB)</label>
                                <input
                                    id="ot-end"
                                    type="time"
                                    name="end_time"
                                    x-model="endTime"
                                    required
                                    class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm text-ink">
                            </div>
                        </div>

                        <div>
                            <label for="ot-reason" class="block font-bold text-primary-dark mb-1">Uraian Pekerjaan Lembur</label>
                            <textarea
                                id="ot-reason"
                                name="reason"
                                rows="3"
                                required
                                minlength="5"
                                maxlength="1000"
                                x-model="reason"
                                placeholder="Contoh: Penanganan gangguan link backbone dan monitoring pasca maintenance"
                                class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm text-ink"></textarea>
                        </div>

                        <div>
                            <label for="ot-attachment" class="block font-bold text-primary-dark mb-1">Lampiran Bukti (Opsional, JPG/PNG/PDF maks 4 MB)</label>
                            <input
                                id="ot-attachment"
                                type="file"
                                name="attachment"
                                accept=".jpg,.jpeg,.png,.webp,.pdf"
                                class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs text-ink file:mr-3 file:rounded-lg file:border-0 file:bg-primary-soft file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-primary-dark">
                        </div>

                        <button type="submit" class="w-full min-h-[48px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-3 text-sm font-bold text-white transition cursor-pointer">
                            Kirim Pengajuan Lembur
                        </button>
                    </form>
                </div>
            </div>

            <div class="lg:col-span-7">
                <div class="rounded-2xl bg-surface border border-border overflow-hidden">
                    <div class="px-5 py-4 border-b border-border flex items-center justify-between gap-2">
                        <h2 class="text-base font-bold text-primary-dark">Riwayat Lembur Saya</h2>
                        <span class="text-xs font-medium text-ink-muted tabular-nums">{{ $overtimes->total() }} pengajuan</span>
                    </div>

                    <div class="divide-y divide-border">
                        @forelse ($overtimes as $item)
                        @php
                        $badgeClasses = match ($item->status->value) {
                            'approved' => 'bg-success-soft text-success',
                            'rejected' => 'bg-danger-soft text-danger',
                            default => 'bg-warning-soft text-warning',
                        };
                        @endphp
                        <div class="p-4 sm:p-5 space-y-2">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-bold text-primary-dark">
                                        {{ $item->overtime_date->translatedFormat('l, d M Y') }}
                                    </p>
                                    <p class="text-xs text-ink-muted tabular-nums mt-0.5">
                                        {{ $item->formattedTimeRange() }} &middot; Durasi: <strong class="text-primary-dark">{{ $item->formattedDuration() }}</strong>
                                        @if ($item->status->value === 'approved' && $item->approved_minutes !== null && $item->approved_minutes !== $item->requested_minutes)
                                        <span class="text-[11px] text-ink-muted">(Diajukan {{ $item->formattedDuration($item->requested_minutes) }})</span>
                                        @endif
                                    </p>
                                </div>
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-bold {{ $badgeClasses }}">
                                    {{ $item->status->label() }}
                                </span>
                            </div>

                            <p class="text-xs text-ink leading-relaxed">{{ $item->reason }}</p>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px] text-ink-muted">
                                <div>
                                    @if ($item->approver)
                                    <span>Diproses oleh <strong class="text-primary-dark">{{ $item->approver->name }}</strong></span>
                                    @if ($item->review_notes)
                                    <span> &middot; "{{ $item->review_notes }}"</span>
                                    @endif
                                    @else
                                    <span>Menunggu peninjauan HRD / Admin</span>
                                    @endif
                                </div>
                                @if ($item->attachmentUrl())
                                <a href="{{ $item->attachmentUrl() }}" target="_blank" rel="noopener" class="font-bold text-accent-strong underline underline-offset-2">
                                    Lihat Lampiran
                                </a>
                                @endif
                            </div>
                        </div>
                        @empty
                        <div class="px-5 py-10 text-center space-y-1">
                            <p class="text-sm font-bold text-primary-dark">Belum ada pengajuan lembur</p>
                            <p class="text-xs text-ink-muted">Gunakan formulir di sebelah kiri untuk mengajukan lembur.</p>
                        </div>
                        @endforelse
                    </div>

                    @if ($overtimes->hasPages())
                    <div class="p-4 border-t border-border">
                        {{ $overtimes->links() }}
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
