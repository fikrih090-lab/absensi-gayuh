<div
    x-data="pwaInstall()"
    @open-pwa-install.window="triggerInstall()"
    @keydown.escape.window="iosGuideOpen = false">
    <div
        x-show="isOffline"
        x-cloak
        role="alert"
        class="fixed top-3 inset-x-4 sm:left-1/2 sm:-translate-x-1/2 sm:inset-x-auto sm:w-full sm:max-w-md z-50 rounded-xl bg-danger px-4 py-2.5 text-xs font-bold text-white shadow-float flex items-center justify-center gap-2">
        <span class="h-2 w-2 rounded-full bg-white" aria-hidden="true"></span>
        <span>Koneksi internet terputus. Absensi memerlukan jaringan aktif.</span>
    </div>

    <div
        x-show="showBanner"
        x-cloak
        role="region"
        aria-label="Pasang aplikasi Absensi"
        class="fixed bottom-20 lg:bottom-6 right-4 left-4 sm:left-auto sm:w-[360px] z-40 rounded-2xl bg-primary text-white p-4 shadow-float border border-primary-dark/30">
        <div class="flex items-start gap-3">
            <img
                src="{{ asset('icons/icon-192x192.png') }}"
                alt="Ikon Aplikasi Absensi GayuhNet"
                class="h-11 w-11 rounded-xl bg-white p-1 shrink-0 object-contain">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold leading-snug" x-text="isIosSafari ? 'Install di iPhone / iOS' : 'Pasang Aplikasi Absensi'">Pasang Aplikasi Absensi</p>
                <p class="text-xs text-white/85 mt-0.5 leading-relaxed" x-text="isIosSafari ? 'Tambahkan ke Layar Utama iPhone (Add to Home Screen) agar tampil layar penuh seperti aplikasi.' : 'Install di layar utama HP untuk akses absensi lebih cepat.'"></p>
            </div>
            <button
                type="button"
                @click="dismiss()"
                aria-label="Tutup ajakan pasang aplikasi"
                class="flex h-11 w-11 items-center justify-center rounded-xl text-white/85 hover:bg-white/10 hover:text-white transition shrink-0 cursor-pointer">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="mt-3 flex items-center justify-end gap-2">
            <button
                type="button"
                @click="dismiss()"
                class="min-h-[44px] rounded-xl px-3.5 py-2 text-xs font-semibold text-white/85 hover:bg-white/10 transition cursor-pointer">
                Nanti Saja
            </button>
            <button
                type="button"
                @click="triggerInstall()"
                class="min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer">
                <span x-text="isIosSafari ? 'Install di iPhone / iOS' : 'Install Sekarang'">Install Sekarang</span>
            </button>
        </div>
    </div>

    <div
        x-show="iosGuideOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-labelledby="ios-pwa-guide-title"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-primary-dark/60 p-4"
        @click.self="iosGuideOpen = false">
        <div class="w-full max-w-md rounded-2xl bg-surface p-6 shadow-float border border-border">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <img
                        src="{{ asset('apple-touch-icon.png?v=3') }}"
                        alt="Ikon Absensi GayuhNet"
                        class="h-11 w-11 rounded-xl border border-border bg-white p-1 object-contain shrink-0">
                    <div>
                        <h3 id="ios-pwa-guide-title" class="text-base font-bold text-primary-dark">Install di iPhone / iOS</h3>
                        <p class="text-xs text-ink-muted" x-text="isIosChrome ? 'Safari & Chrome iOS mendukung Tambah ke Layar Utama' : 'Pasang lewat Safari atau Chrome iOS untuk mode layar penuh'"></p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="iosGuideOpen = false"
                    aria-label="Tutup panduan pasang iOS"
                    class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <ol class="mt-4 space-y-3 text-xs text-ink">
                <li class="flex items-start gap-3 rounded-xl bg-surface-muted p-3 border border-border">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-[11px] font-bold text-white shrink-0">1</span>
                    <div class="flex-1 min-w-0">
                        <p class="font-bold text-primary-dark flex items-center gap-1.5">
                            <span>Ketuk ikon Bagikan (Share)</span>
                            <svg class="h-4 w-4 text-primary shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M12 3v12M7 8l5-5 5 5" />
                                <path d="M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6" />
                            </svg>
                        </p>
                        <p class="text-ink-muted mt-0.5" x-text="isIosChrome ? 'Di Chrome iOS, ikon Share berada di pojok kanan atas bilah alamat.' : 'Di Safari, ikon kotak dengan panah ke atas berada di bilah bawah layar.'"></p>
                    </div>
                </li>
                <li class="flex items-start gap-3 rounded-xl bg-surface-muted p-3 border border-border">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-[11px] font-bold text-white shrink-0">2</span>
                    <div class="flex-1 min-w-0">
                        <p class="font-bold text-primary-dark">Pilih "Add to Home Screen" (Tambah ke Layar Utama)</p>
                        <p class="text-ink-muted mt-0.5">Gulir daftar opsi ke bawah lalu ketuk ikon <strong>+ Tambah ke Layar Utama</strong>.</p>
                    </div>
                </li>
                <li class="flex items-start gap-3 rounded-xl bg-surface-muted p-3 border border-border">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-[11px] font-bold text-white shrink-0">3</span>
                    <div class="flex-1 min-w-0">
                        <p class="font-bold text-primary-dark">Ketuk "Tambah" (Add)</p>
                        <p class="text-ink-muted mt-0.5">Aplikasi <strong>Absensi GayuhNet</strong> akan muncul di Layar Utama iPhone Anda dalam mode layar penuh.</p>
                    </div>
                </li>
            </ol>

            <div class="mt-5 flex items-center gap-2">
                <button
                    type="button"
                    @click="dismiss(); iosGuideOpen = false"
                    class="flex-1 min-h-[44px] rounded-xl bg-surface-muted hover:bg-border/60 border border-border px-4 py-2.5 text-xs font-bold text-ink transition cursor-pointer">
                    Jangan Tampilkan Lagi
                </button>
                <button
                    type="button"
                    @click="iosGuideOpen = false"
                    class="flex-1 min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition cursor-pointer">
                    Mengerti
                </button>
            </div>
        </div>
    </div>
</div>