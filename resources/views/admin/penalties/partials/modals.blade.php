<div
    x-show="deductLeaveModal"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="deduct-leave-modal-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
    @click.self="deductLeaveModal = false"
>
    <div class="w-full max-w-md rounded-2xl bg-surface p-6 shadow-float border border-border">
        <h3 id="deduct-leave-modal-title" class="text-base font-bold text-primary-dark">Terapkan Potong Cuti</h3>
        <p class="text-xs text-ink-muted mt-0.5" x-text="deductEmployeeName + ' | Denda saat ini: ' + deductCurrentAmount"></p>

        <form method="POST" :action="deductLeaveAction" class="mt-4 space-y-4 text-xs">
            @csrf
            <input type="hidden" name="month" value="{{ $filters['month'] }}">
            <input type="hidden" name="division" value="{{ $filters['division'] }}">
            <input type="hidden" name="status" value="{{ $filters['status'] }}">

            <div>
                <label for="deduct-leave-days" class="block font-bold text-primary-dark mb-1">Jumlah Potong Cuti (Hari)</label>
                <input
                    id="deduct-leave-days"
                    type="number"
                    name="leave_deduction_days"
                    x-model="deductLeaveDays"
                    min="1"
                    max="30"
                    required
                    class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3.5 py-2 text-sm text-ink tabular-nums"
                >
                <p class="text-[11px] text-ink-muted mt-1">Memotong sisa kuota cuti tahunan karyawan tetap pada tahun berjalan.</p>
            </div>

            <label class="flex items-start gap-2.5 min-h-[44px] cursor-pointer rounded-xl bg-surface-muted border border-border px-3.5 py-2.5">
                <input
                    type="checkbox"
                    name="clear_monetary_amount"
                    value="1"
                    x-model="deductClearMonetary"
                    class="mt-0.5 rounded border-border-strong text-primary"
                >
                <span class="font-semibold text-primary-dark leading-snug">
                    Ganti denda nominal menjadi potong cuti (nolkan denda Rp)
                </span>
            </label>

            <div>
                <label for="deduct-leave-notes" class="block font-bold text-primary-dark mb-1">Catatan HRD (opsional)</label>
                <textarea
                    id="deduct-leave-notes"
                    name="notes"
                    rows="2"
                    x-model="deductNotes"
                    placeholder="Contoh: Kesepakatan penggantian sanksi denda menjadi potong cuti"
                    class="w-full rounded-xl bg-surface-muted border border-border px-3.5 py-2 text-sm text-ink"
                ></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="deductLeaveModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Terapkan Potong Cuti</button>
            </div>
        </form>
    </div>
</div>

<div
    x-show="waiveModal"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="waive-modal-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
    @click.self="waiveModal = false"
>
    <div class="w-full max-w-md rounded-2xl bg-surface p-6 shadow-float border border-border">
        <h3 id="waive-modal-title" class="text-base font-bold text-primary-dark">Bebaskan Denda (Waive)</h3>
        <p class="text-xs text-ink-muted mt-0.5" x-text="waiveEmployeeName + ' | Nominal ' + waiveAmount"></p>

        <div x-show="waiveLeaveDays > 0" x-cloak class="mt-3 rounded-xl bg-primary-soft border border-primary/20 px-3.5 py-2.5 text-xs font-semibold text-primary-dark">
            Pembebasan ini juga akan mengembalikan <span x-text="waiveLeaveDays"></span> hari kuota cuti yang sebelumnya dipotong.
        </div>

        <form method="POST" :action="waiveAction" class="mt-4 space-y-4 text-xs">
            @csrf
            <input type="hidden" name="month" value="{{ $filters['month'] }}">
            <input type="hidden" name="division" value="{{ $filters['division'] }}">
            <input type="hidden" name="status" value="{{ $filters['status'] }}">

            <div>
                <label for="waived-reason" class="block font-bold text-primary-dark mb-1">Alasan Pembebasan (waived_reason)</label>
                <textarea
                    id="waived-reason"
                    name="waived_reason"
                    rows="3"
                    x-model="waiveReason"
                    required
                    minlength="5"
                    placeholder="Contoh: Dispensasi HRD karena tugas luar kantor atau gangguan jaringan"
                    class="w-full rounded-xl bg-surface-muted border border-border px-3.5 py-2.5 text-sm text-ink"
                ></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" @click="waiveModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                <button type="submit" class="min-h-[44px] rounded-xl bg-success hover:opacity-90 px-5 py-2.5 font-bold text-white cursor-pointer">Konfirmasi Bebaskan</button>
            </div>
        </form>
    </div>
</div>

<div
    x-show="createRuleModal"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="create-rule-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
    @click.self="createRuleModal = false"
>
    <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
        <h3 id="create-rule-title" class="text-base font-bold text-primary-dark">Tambah Aturan Denda Baru</h3>
        <form method="POST" action="{{ route('admin.penalties.rules.store') }}" class="mt-4 space-y-3.5 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="new-rule-type" class="block font-bold text-primary-dark mb-1">Jenis Aturan</label>
                    <select id="new-rule-type" name="rule_type" x-model="newRuleType" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        @foreach ($ruleTypes as $rt)
                            <option value="{{ $rt->value }}">{{ $rt->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="new-rule-code" class="block font-bold text-primary-dark mb-1">Kode Unik (opsional)</label>
                    <input id="new-rule-code" type="text" name="code" placeholder="contoh: late_tier_4" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label for="new-rule-name" class="block font-bold text-primary-dark mb-1">Nama Aturan</label>
                <input id="new-rule-name" type="text" name="name" required placeholder="Contoh: Telat 31-60 Menit atau Potong 1 Hari Cuti" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
            </div>

            <div x-show="newRuleType !== 'no_clock_out'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="new-rule-min" class="block font-bold text-primary-dark mb-1">Minimal Telat (menit)</label>
                    <input id="new-rule-min" type="number" name="min_late_minutes" min="1" max="1440" value="1" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
                <div x-show="newRuleType === 'late_tiered'">
                    <label for="new-rule-max" class="block font-bold text-primary-dark mb-1">Maksimal Telat (kosong = tak terbatas)</label>
                    <input id="new-rule-max" type="number" name="max_late_minutes" min="1" max="1440" placeholder="Opsional" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label for="new-sanction-mode" class="block font-bold text-primary-dark mb-1">Bentuk Sanksi</label>
                <select id="new-sanction-mode" name="sanction_mode" x-model="newSanctionMode" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                    <option value="monetary">Denda Nominal (Rp)</option>
                    <option value="leave">Potong Cuti (Hari)</option>
                    <option value="both">Denda Nominal (Rp) + Potong Cuti (Hari)</option>
                </select>
            </div>

            <div x-show="newSanctionMode !== 'leave'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="new-rule-amount" class="block font-bold text-primary-dark mb-1" x-text="newRuleType === 'late_per_minute' ? 'Tarif per Menit (Rp)' : 'Nominal Denda (Rp)'"></label>
                    <input id="new-rule-amount" type="number" name="amount" :required="newSanctionMode !== 'leave'" min="0" step="500" value="25000" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
                <div x-show="newRuleType === 'late_per_minute'">
                    <label for="new-rule-max-amount" class="block font-bold text-primary-dark mb-1">Batas Maksimal Denda (Rp, opsional)</label>
                    <input id="new-rule-max-amount" type="number" name="max_amount" min="0" step="1000" placeholder="Contoh: 100000" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
            </div>

            <div x-show="newSanctionMode === 'leave' || newSanctionMode === 'both'" x-cloak class="rounded-xl bg-accent-soft/60 border border-accent px-3.5 py-3 space-y-2">
                <div>
                    <label for="new-rule-leave-days" class="block font-bold text-primary-dark mb-1">Potong Kuota Cuti (Hari)</label>
                    <input
                        id="new-rule-leave-days"
                        type="number"
                        name="leave_deduction_days"
                        x-model="newLeaveDeductionDays"
                        :required="newSanctionMode === 'leave' || newSanctionMode === 'both'"
                        min="1"
                        max="30"
                        class="w-full min-h-[44px] rounded-xl bg-surface border border-border px-3 py-2 text-sm"
                    >
                </div>
                <p class="text-[11px] text-primary-dark/80 leading-relaxed">
                    Otomatis memotong sisa kuota cuti tahunan karyawan tetap saat pelanggaran terjadi (tidak memotong kuota untuk Magang/PKL). Kuota dikembalikan jika denda dibebaskan.
                </p>
            </div>

            <div>
                <label for="new-rule-desc" class="block font-bold text-primary-dark mb-1">Deskripsi</label>
                <textarea id="new-rule-desc" name="description" rows="2" class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm"></textarea>
            </div>

            <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                <input type="checkbox" name="is_active" value="1" checked class="rounded border-border-strong text-primary">
                <span class="font-semibold text-primary-dark">Aktifkan aturan ini sekarang</span>
            </label>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="createRuleModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Aturan</button>
            </div>
        </form>
    </div>
</div>

<div
    x-show="editRuleModal"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="edit-rule-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/60 p-4"
    @click.self="editRuleModal = false"
>
    <div class="w-full max-w-lg rounded-2xl bg-surface p-6 shadow-float border border-border max-h-[90vh] overflow-y-auto">
        <h3 id="edit-rule-title" class="text-base font-bold text-primary-dark">Edit Aturan Denda</h3>
        <form method="POST" :action="editRuleAction" class="mt-4 space-y-3.5 text-xs">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="edit-rule-type" class="block font-bold text-primary-dark mb-1">Jenis Aturan</label>
                    <select id="edit-rule-type" name="rule_type" x-model="editRuleForm.rule_type" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                        @foreach ($ruleTypes as $rt)
                            <option value="{{ $rt->value }}">{{ $rt->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="edit-rule-code" class="block font-bold text-primary-dark mb-1">Kode Unik</label>
                    <input id="edit-rule-code" type="text" name="code" x-model="editRuleForm.code" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label for="edit-rule-name" class="block font-bold text-primary-dark mb-1">Nama Aturan</label>
                <input id="edit-rule-name" type="text" name="name" x-model="editRuleForm.name" required class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
            </div>

            <div x-show="editRuleForm.rule_type !== 'no_clock_out'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="edit-rule-min" class="block font-bold text-primary-dark mb-1">Minimal Telat (menit)</label>
                    <input id="edit-rule-min" type="number" name="min_late_minutes" x-model="editRuleForm.min_late_minutes" min="1" max="1440" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
                <div x-show="editRuleForm.rule_type === 'late_tiered'">
                    <label for="edit-rule-max" class="block font-bold text-primary-dark mb-1">Maksimal Telat (menit)</label>
                    <input id="edit-rule-max" type="number" name="max_late_minutes" x-model="editRuleForm.max_late_minutes" min="1" max="1440" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
            </div>

            <div>
                <label for="edit-sanction-mode" class="block font-bold text-primary-dark mb-1">Bentuk Sanksi</label>
                <select
                    id="edit-sanction-mode"
                    name="sanction_mode"
                    x-model="editRuleForm.sanction_mode"
                    @change="if ((editRuleForm.sanction_mode === 'leave' || editRuleForm.sanction_mode === 'both') && (!editRuleForm.leave_deduction_days || editRuleForm.leave_deduction_days < 1)) { editRuleForm.leave_deduction_days = 1; }"
                    required
                    class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm"
                >
                    <option value="monetary">Denda Nominal (Rp)</option>
                    <option value="leave">Potong Cuti (Hari)</option>
                    <option value="both">Denda Nominal (Rp) + Potong Cuti (Hari)</option>
                </select>
            </div>

            <div x-show="editRuleForm.sanction_mode !== 'leave'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="edit-rule-amount" class="block font-bold text-primary-dark mb-1" x-text="editRuleForm.rule_type === 'late_per_minute' ? 'Tarif per Menit (Rp)' : 'Nominal Denda (Rp)'"></label>
                    <input id="edit-rule-amount" type="number" name="amount" x-model="editRuleForm.amount" :required="editRuleForm.sanction_mode !== 'leave'" min="0" step="500" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
                <div x-show="editRuleForm.rule_type === 'late_per_minute'">
                    <label for="edit-rule-max-amount" class="block font-bold text-primary-dark mb-1">Batas Maksimal Denda (Rp)</label>
                    <input id="edit-rule-max-amount" type="number" name="max_amount" x-model="editRuleForm.max_amount" min="0" step="1000" class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm">
                </div>
            </div>

            <div x-show="editRuleForm.sanction_mode === 'leave' || editRuleForm.sanction_mode === 'both'" x-cloak class="rounded-xl bg-accent-soft/60 border border-accent px-3.5 py-3 space-y-2">
                <div>
                    <label for="edit-rule-leave-days" class="block font-bold text-primary-dark mb-1">Potong Kuota Cuti (Hari)</label>
                    <input
                        id="edit-rule-leave-days"
                        type="number"
                        name="leave_deduction_days"
                        x-model="editRuleForm.leave_deduction_days"
                        :required="editRuleForm.sanction_mode === 'leave' || editRuleForm.sanction_mode === 'both'"
                        min="1"
                        max="30"
                        class="w-full min-h-[44px] rounded-xl bg-surface border border-border px-3 py-2 text-sm"
                    >
                </div>
                <p class="text-[11px] text-primary-dark/80 leading-relaxed">
                    Otomatis memotong sisa kuota cuti tahunan karyawan tetap saat pelanggaran terjadi (tidak memotong kuota untuk Magang/PKL).
                </p>
            </div>

            <div>
                <label for="edit-rule-desc" class="block font-bold text-primary-dark mb-1">Deskripsi</label>
                <textarea id="edit-rule-desc" name="description" x-model="editRuleForm.description" rows="2" class="w-full rounded-xl bg-surface-muted border border-border px-3 py-2 text-sm"></textarea>
            </div>

            <label class="inline-flex items-center gap-2 min-h-[44px] cursor-pointer">
                <input type="checkbox" name="is_active" value="1" x-model="editRuleForm.is_active" class="rounded border-border-strong text-primary">
                <span class="font-semibold text-primary-dark">Aturan Aktif</span>
            </label>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="editRuleModal = false" class="min-h-[44px] rounded-xl bg-surface-muted px-4 py-2.5 font-bold text-ink-muted cursor-pointer">Batal</button>
                <button type="submit" class="min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-5 py-2.5 font-bold text-white cursor-pointer">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
