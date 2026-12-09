<div
    x-show="clearAllOpen"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="clear-all-reports-title"
    class="fixed inset-0 z-50 flex items-center justify-center bg-primary-dark/65 p-4 overflow-y-auto"
    @click.self="clearAllOpen = false">
    <div class="w-full max-w-lg rounded-2xl bg-surface p-5 sm:p-6 shadow-float border border-danger/35 my-auto">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 id="clear-all-reports-title" class="text-base font-bold text-danger">Clear All Data Rekap Absensi</h3>
                <p class="text-xs text-ink-muted mt-0.5">Verifikasi kebenaran berlapis diperlukan sebelum membersihkan data rekap atau data uji coba.</p>
            </div>
            <button
                type="button"
                @click="clearAllOpen = false"
                aria-label="Tutup dialog Clear All"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted transition cursor-pointer shrink-0">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.reports.clear-all') }}" class="mt-4 space-y-4">
            @csrf
            @method('DELETE')
            <input type="hidden" name="start_date" value="{{ $filters['start_date'] }}">
            <input type="hidden" name="end_date" value="{{ $filters['end_date'] }}">
            <input type="hidden" name="division" value="{{ $filters['division'] }}">
            <input type="hidden" name="user_id" value="{{ $filters['user_id'] }}">
            <input type="hidden" name="condition" value="{{ $filters['condition'] }}">
            <input type="hidden" name="filter_start_date" value="{{ $filters['start_date'] }}">
            <input type="hidden" name="filter_end_date" value="{{ $filters['end_date'] }}">
            <input type="hidden" name="filter_division" value="{{ $filters['division'] }}">
            <input type="hidden" name="filter_user_id" value="{{ $filters['user_id'] }}">
            <input type="hidden" name="filter_condition" value="{{ $filters['condition'] }}">

            <div class="rounded-xl bg-danger-soft border border-danger/30 p-3.5 text-xs text-danger space-y-1">
                <p class="font-bold">Peringatan Keamanan Data:</p>
                <p>Data absen masuk, tabel absen pulang terpisah, log masuk ulang, dan penalti terkait akan dihapus permanen dalam satu transaksi database. Aktivitas ini dicatat pada log audit sistem.</p>
            </div>

            <div class="space-y-2">
                <p class="text-xs font-bold text-primary-dark">Pilih Cakupan Penghapusan</p>
                <label class="flex items-start gap-2.5 rounded-xl bg-surface-muted border border-border p-3 cursor-pointer">
                    <input type="radio" name="scope" value="filtered" x-model="clearForm.scope" class="mt-0.5 h-4 w-4 accent-danger">
                    <span class="text-xs">
                        <strong class="block text-primary-dark">Hapus Sesuai Filter Aktif ({{ $detailRows->total() }} catatan)</strong>
                        <span class="text-ink-muted">Periode {{ $report['start_date']->translatedFormat('d M Y') }} s.d. {{ $report['end_date']->translatedFormat('d M Y') }}{{ $filters['division'] ? ' · Divisi '.$filters['division'] : '' }}</span>
                    </span>
                </label>
                <label class="flex items-start gap-2.5 rounded-xl bg-surface-muted border border-border p-3 cursor-pointer">
                    <input type="radio" name="scope" value="all" x-model="clearForm.scope" class="mt-0.5 h-4 w-4 accent-danger">
                    <span class="text-xs">
                        <strong class="block text-danger">Hapus Seluruh Data Rekap &amp; Uji Coba (Semua Tanggal)</strong>
                        <span class="text-ink-muted">Mengosongkan seluruh tabel absen masuk, absen pulang, dan penalti absensi. Data akun karyawan, shift, dan kantor tetap aman.</span>
                    </span>
                </label>
            </div>

            <label class="flex items-start gap-2.5 rounded-xl bg-surface-muted border border-border p-3 cursor-pointer">
                <input
                    type="checkbox"
                    name="confirm_irreversible"
                    value="1"
                    x-model="clearForm.confirmIrreversible"
                    class="mt-0.5 h-4 w-4 accent-danger">
                <span class="text-xs font-semibold text-ink">
                    Saya memastikan data yang dipilih benar untuk dihapus dan memahami bahwa penghapusan ini bersifat permanen serta tidak dapat dikembalikan.
                </span>
            </label>

            <div>
                <label for="clear-confirm-keyword" class="block text-xs font-bold text-primary-dark mb-1">
                    Ketik <code class="rounded bg-danger-soft px-1.5 py-0.5 text-danger font-mono">{{ $clearConfirmationKeyword }}</code> untuk mengaktifkan tombol hapus
                </label>
                <input
                    id="clear-confirm-keyword"
                    type="text"
                    name="confirm_keyword"
                    x-model="clearForm.confirmKeyword"
                    autocomplete="off"
                    placeholder="{{ $clearConfirmationKeyword }}"
                    class="w-full min-h-[44px] rounded-xl bg-surface-muted border border-border px-3 py-2 text-xs font-bold tracking-wide text-ink uppercase">
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-border">
                <button
                    type="button"
                    @click="clearAllOpen = false"
                    class="min-h-[44px] rounded-xl bg-surface-muted hover:bg-border/60 border border-border px-4 py-2 text-xs font-bold text-ink transition cursor-pointer">
                    Batal
                </button>
                <button
                    type="submit"
                    :disabled="!canSubmitClearAll"
                    class="min-h-[44px] rounded-xl bg-danger hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed px-5 py-2 text-xs font-bold text-white transition cursor-pointer">
                    Eksekusi Clear All
                </button>
            </div>
        </form>
    </div>
</div>
