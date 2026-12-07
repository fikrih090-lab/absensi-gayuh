<x-layouts.app title="Master Shift Kerja">
    <div
        x-data="{
            createModal: false,
            editModal: false,
            editAction: '',
            editForm: { name: '', start_time: '08:00', end_time: '17:00', late_tolerance_minutes: 15, is_overnight: false },
            openEdit(shift, actionUrl) {
                this.editAction = actionUrl;
                this.editForm = {
                    name: shift.name,
                    start_time: String(shift.start_time).slice(0, 5),
                    end_time: String(shift.end_time).slice(0, 5),
                    late_tolerance_minutes: shift.late_tolerance_minutes,
                    is_overnight: Boolean(shift.is_overnight),
                };
                this.editModal = true;
            }
        }"
        @keydown.escape.window="createModal = false; editModal = false"
        class="space-y-6"
    >
        <div class="rounded-2xl bg-surface p-5 border border-border flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-primary-dark">Pengaturan Shift &amp; Toleransi Keterlambatan</h2>
                <p class="text-xs text-ink-muted mt-0.5">Aktifkan opsi Lintas Hari untuk shift malam (contoh: 22:00 sampai 06:00).</p>
            </div>
            <button
                type="button"
                @click="createModal = true"
                class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition cursor-pointer"
            >
                + Tambah Shift
            </button>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl bg-danger-soft border border-danger/25 px-4 py-3 text-xs font-semibold text-danger">
                {{ $errors->first() }}
            </div>
        @endif

        @if ($dynamicShifts->isNotEmpty())
            <section class="rounded-2xl bg-surface p-5 sm:p-6 border border-border space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-base font-bold text-primary-dark">Pengaturan Jam 3 Shift Dinamis</h2>
                            <span class="rounded-lg bg-accent-soft px-2.5 py-0.5 text-[11px] font-bold text-accent-strong">
                                Divisi NOC, Admin &amp; Helpdesk
                            </span>
                        </div>
                        <p class="text-xs text-ink-muted mt-1 leading-relaxed">
                            Admin dan HRD dapat mengubah jam masuk, jam selesai, dan toleransi keterlambatan untuk 3 shift rotasi di bawah ini. Perubahan langsung berlaku pada absensi, perhitungan denda keterlambatan, dan pengajuan cuti divisi terkait.
                        </p>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.shifts.update-dynamic') }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                        @foreach ($dynamicShifts as $dynamicShift)
                            @php
                                $isDynamicOvernight = $dynamicShift->isOvernightShift();
                                $startVal = old("shifts.{$dynamicShift->id}.start_time", substr((string) $dynamicShift->start_time, 0, 5));
                                $endVal = old("shifts.{$dynamicShift->id}.end_time", substr((string) $dynamicShift->end_time, 0, 5));
                                $tolVal = old("shifts.{$dynamicShift->id}.late_tolerance_minutes", $dynamicShift->late_tolerance_minutes);
                                $overnightChecked = (bool) old("shifts.{$dynamicShift->id}.is_overnight", $isDynamicOvernight);
                            @endphp
                            <div class="rounded-xl bg-surface-muted border border-border p-4 space-y-3 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="text-sm font-bold text-primary-dark">Shift {{ $dynamicShift->name }}</h3>
                                    @if ($isDynamicOvernight)
                                        <span class="rounded-full bg-primary px-2.5 py-0.5 text-[11px] font-bold text-white">Lintas Hari</span>
                                    @else
                                        <span class="rounded-full bg-accent-soft px-2.5 py-0.5 text-[11px] font-bold text-accent-strong">Normal</span>
                                    @endif
                                </div>

                                <div class="grid grid-cols-2 gap-2.5">
                                    <div>
                                        <label for="dyn-start-{{ $dynamicShift->id }}" class="block font-bold text-primary-dark mb-1">Jam Mulai</label>
                                        <input
                                            id="dyn-start-{{ $dynamicShift->id }}"
                                            type="time"
                                            name="shifts[{{ $dynamicShift->id }}][start_time]"
                                            value="{{ $startVal }}"
                                            required
                                            class="w-full min-h-[44px] rounded-xl bg-surface border border-border px-3 py-2 text-sm text-ink tabular-nums"
                                        >
                                    </div>
                                    <div>
                                        <label for="dyn-end-{{ $dynamicShift->id }}" class="block font-bold text-primary-dark mb-1">Jam Selesai</label>
                                        <input
                                            id="dyn-end-{{ $dynamicShift->id }}"
                                            type="time"
                                            name="shifts[{{ $dynamicShift->id }}][end_time]"
                                            value="{{ $endVal }}"
                                            required
                                            class="w-full min-h-[44px] rounded-xl bg-surface border border-border px-3 py-2 text-sm text-ink tabular-nums"
                                        >
                                    </div>
                                </div>

                                <div>
                                    <label for="dyn-tol-{{ $dynamicShift->id }}" class="block font-bold text-primary-dark mb-1">Toleransi Telat (menit)</label>
                                    <input
                                        id="dyn-tol-{{ $dynamicShift->id }}"
                                        type="number"
                                        name="shifts[{{ $dynamicShift->id }}][late_tolerance_minutes]"
                                        value="{{ $tolVal }}"
                                        required
                                        min="0"
                                        max="240"
                                        class="w-full min-h-[44px] rounded-xl bg-surface border border-border px-3 py-2 text-sm text-ink tabular-nums"
                                    >
                                </div>

                                <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                                    <input type="hidden" name="shifts[{{ $dynamicShift->id }}][is_overnight]" value="0">
                                    <input
                                        type="checkbox"
                                        name="shifts[{{ $dynamicShift->id }}][is_overnight]"
                                        value="1"
                                        @checked($overnightChecked)
                                        class="rounded border-border-strong text-primary"
                                    >
                                    <span class="font-semibold text-primary-dark">Lintas Hari (+1 hari)</span>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                        <p class="text-xs text-ink-muted">
                            Aturan denda terlambat, tidak absen pulang, dan kuota cuti tahunan tetap berlaku otomatis sesuai jam shift di atas.
                        </p>
                        <button
                            type="submit"
                            class="min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-5 py-2.5 text-xs font-bold text-primary-dark transition cursor-pointer shrink-0"
                        >
                            Simpan Jam 3 Shift
                        </button>
                    </div>
                </form>
            </section>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @forelse ($shifts as $shift)
                @php
                    $deleteShiftPrompt = "Hapus shift {$shift->name}?";
                    $isDynamicShiftItem = in_array($shift->id, $dynamicShiftIds ?? [], true);
                @endphp
                <div class="rounded-2xl bg-surface p-5 border border-border flex flex-col justify-between gap-4">
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-base font-bold text-primary-dark">{{ $shift->name }}</h3>
                            @if ($shift->isOvernightShift())
                                <span class="rounded-full bg-primary px-2.5 py-0.5 text-[11px] font-bold text-white">Lintas Hari</span>
                            @else
                                <span class="rounded-full bg-accent-soft px-2.5 py-0.5 text-[11px] font-bold text-accent-strong">Normal</span>
                            @endif
                        </div>

                        <p class="text-lg font-bold text-primary-dark tabular-nums">{{ $shift->formattedTimeRange() }}</p>
                        <p class="text-xs text-ink-muted">
                            Toleransi telat: <strong class="text-primary-dark">{{ $shift->late_tolerance_minutes }} menit</strong>
                        </p>
                        <p class="text-xs text-ink-muted">
                            @if ($isDynamicShiftItem)
                                <span class="inline-flex rounded-md bg-primary-soft px-2 py-0.5 text-[11px] font-bold text-primary-dark">
                                    Rotasi NOC, Admin &amp; Helpdesk
                                </span>
                            @else
                                {{ $shift->shift_schedules_count }} penugasan jadwal
                            @endif
                        </p>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-border text-xs">
                        <button
                            type="button"
                            @click="openEdit(@js($shift), '{{ route('admin.shifts.update', $shift) }}')"
                            class="min-h-[44px] rounded-xl bg-primary-soft hover:bg-primary hover:text-white px-3.5 py-2 font-bold text-primary-dark transition cursor-pointer"
                        >
                            Edit
                        </button>
                        <form
                            method="POST"
                            action="{{ route('admin.shifts.destroy', $shift) }}"
                            x-on:submit="if (!window.confirm(@js($deleteShiftPrompt))) $event.preventDefault()"
                        >
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="min-h-[44px] rounded-xl bg-danger-soft hover:bg-danger hover:text-white px-3.5 py-2 font-bold text-danger transition cursor-pointer">
                                Hapus
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="sm:col-span-2 lg:col-span-4 rounded-2xl bg-surface p-10 text-center border border-border space-y-3">
                    <p class="text-sm font-semibold text-primary-dark">Belum ada master shift terdaftar.</p>
                    <p class="text-xs text-ink-muted">Tambahkan jadwal shift kerja untuk mengatur jam masuk dan batas toleransi keterlambatan.</p>
                    <button
                        type="button"
                        @click="createModal = true"
                        class="inline-flex items-center justify-center min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
                    >
                        + Tambah Shift Pertama
                    </button>
                </div>
            @endforelse
        </div>

        <div x-show="createModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="create-shift-title" class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 p-4" @click.self="createModal = false">
            <div class="w-full max-w-md rounded-2xl bg-surface p-6 shadow-float border border-border">
                <h3 id="create-shift-title" class="text-base font-bold text-primary-dark">Tambah Master Shift</h3>
                <form method="POST" action="{{ route('admin.shifts.store') }}" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    <div>
                        <label for="new-shift-name" class="block font-bold text-primary-dark mb-1">Nama Shift</label>
                        <input id="new-shift-name" type="text" name="name" required placeholder="Shift Pagi atau Reguler" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="new-shift-start" class="block font-bold text-primary-dark mb-1">Jam Mulai</label>
                            <input id="new-shift-start" type="time" name="start_time" required value="08:00" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="new-shift-end" class="block font-bold text-primary-dark mb-1">Jam Selesai</label>
                            <input id="new-shift-end" type="time" name="end_time" required value="17:00" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                    </div>
                    <div>
                        <label for="new-shift-tol" class="block font-bold text-primary-dark mb-1">Toleransi Keterlambatan (menit)</label>
                        <input id="new-shift-tol" type="number" name="late_tolerance_minutes" required min="0" max="240" value="15" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                    </div>
                    <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                        <input type="checkbox" name="is_overnight" value="1" class="rounded border-border-strong text-primary">
                        <span class="font-semibold text-primary-dark">Shift Lintas Hari (Overnight, contoh 22:00 - 06:00)</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="createModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Shift</button>
                    </div>
                </form>
            </div>
        </div>

        <div x-show="editModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="edit-shift-title" class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/55 p-4" @click.self="editModal = false">
            <div class="w-full max-w-md rounded-2xl bg-surface p-6 shadow-float border border-border">
                <h3 id="edit-shift-title" class="text-base font-bold text-primary-dark">Edit Master Shift</h3>
                <form method="POST" :action="editAction" class="mt-4 space-y-3.5 text-xs">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="edit-shift-name" class="block font-bold text-primary-dark mb-1">Nama Shift</label>
                        <input id="edit-shift-name" type="text" name="name" x-model="editForm.name" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="edit-shift-start" class="block font-bold text-primary-dark mb-1">Jam Mulai</label>
                            <input id="edit-shift-start" type="time" name="start_time" x-model="editForm.start_time" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label for="edit-shift-end" class="block font-bold text-primary-dark mb-1">Jam Selesai</label>
                            <input id="edit-shift-end" type="time" name="end_time" x-model="editForm.end_time" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                        </div>
                    </div>
                    <div>
                        <label for="edit-shift-tol" class="block font-bold text-primary-dark mb-1">Toleransi Keterlambatan (menit)</label>
                        <input id="edit-shift-tol" type="number" name="late_tolerance_minutes" x-model="editForm.late_tolerance_minutes" required min="0" max="240" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2.5 text-sm">
                    </div>
                    <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                        <input type="checkbox" name="is_overnight" value="1" x-model="editForm.is_overnight" class="rounded border-border-strong text-primary">
                        <span class="font-semibold text-primary-dark">Shift Lintas Hari (Overnight)</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                        <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-layouts.app>
