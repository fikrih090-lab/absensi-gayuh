<div
    x-data="pwaInstall()"
    @open-pwa-install.window="triggerInstall()"
    @keydown.escape.window="iosGuideOpen = false"
>
    {{-- Offline status bar --}}
    <div
        x-show="isOffline"
        x-cloak
        role="alert"
        class="fixed top-3 inset-x-4 sm:left-1/2 sm:-translate-x-1/2 sm:inset-x-auto sm:w-full sm:max-w-md z-50 rounded-xl bg-danger px-4 py-2.5 text-xs font-bold text-white shadow-float flex items-center justify-center gap-2"
    >
        <span class="h-2 w-2 rounded-full bg-white" aria-hidden="true"></span>
        <span>Koneksi internet terputus. Absensi memerlukan jaringan aktif.</span>
    </div>

    {{-- Floating Install App Banner (Android Chrome/Edge & iOS Safari) --}}
    <div
        x-show="showBanner"
        x-cloak
        role="region"
        aria-label="Pasang aplikasi Absensi"
        class="fixed bottom-20 lg:bottom-6 right-4 left-4 sm:left-auto sm:w-[360px] z-40 rounded-2xl bg-primary text-white p-4 shadow-float border border-primary-dark/30"
    >
        <div class="flex items-start gap-3">
            <img
                src="{{ asset('icons/icon-192x192.png') }}"
                alt="Ikon Aplikasi Absensi GayuhNet"
                class="h-11 w-11 rounded-xl bg-white p-1 shrink-0 object-contain"
            >
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold leading-snug">Pasang Aplikasi Absensi</p>
                <p class="text-xs text-white/85 mt-0.5 leading-relaxed" x-text="isIosSafari ? 'Tambahkan ke Layar Utama iPhone agar tampil penuh seperti aplikasi.' : 'Install di layar utama HP untuk akses absensi lebih cepat.'"></p>
            </div>
            <button
                type="button"
                @click="dismiss()"
                aria-label="Tutup ajakan install aplikasi"
                class="flex h-9 w-9 items-center justify-center rounded-lg text-white/80 hover:bg-white/10 hover:text-white transition shrink-0 cursor-pointer"
            >
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M18 6 6 18M6 6l12 12" />
                </svg>
            </button>
        </div>

        <div class="mt-3 flex items-center justify-end gap-2">
            <button
                type="button"
                @click="dismiss()"
                class="min-h-[44px] rounded-xl px-3.5 py-2 text-xs font-semibold text-white/85 hover:bg-white/10 transition cursor-pointer"
            >
                Nanti Saja
            </button>
            <button
                type="button"
                @click="triggerInstall()"
                class="min-h-[44px] rounded-xl bg-accent hover:bg-accent-hover px-4 py-2 text-xs font-bold text-primary-dark transition cursor-pointer"
            >
                <span x-text="isIosSafari ? 'Cara Pasang di iOS' : 'Install Sekarang'"></span>
            </button>
        </div>
    </div>

    {{-- iOS Safari Add to Home Screen Guide Modal --}}
    <div
        x-show="iosGuideOpen"
        x-cloak
        role="dialog"
        aria-modal="true"
        aria-labelledby="ios-pwa-guide-title"
        class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-primary-dark/60 p-4"
        @click.self="iosGuideOpen = false"
    >
        <div class="w-full max-w-md rounded-2xl bg-surface p-6 shadow-float border border-border">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3">
                    <img
                        src="{{ asset('icons/icon-192x192.png') }}"
                        alt="Ikon Absensi GayuhNet"
                        class="h-11 w-11 rounded-xl border border-border bg-white p-1 object-contain shrink-0"
                    >
                    <div>
                        <h3 id="ios-pwa-guide-title" class="text-base font-bold text-primary-dark">Pasang di iPhone / iPad</h3>
                        <p class="text-xs text-ink-muted">Gunakan browser Safari untuk mode layar penuh</p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="iosGuideOpen = false"
                    aria-label="Tutup panduan pasang iOS"
                    class="flex h-11 w-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-muted cursor-pointer"
                >
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <ol class="mt-4 space-y-3 text-xs text-ink">
                <li class="flex items-start gap-3 rounded-xl bg-surface-muted p-3 border border-border">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-[11px] font-bold text-white shrink-0">1</span>
                    <div>
                        <p class="font-bold text-primary-dark">Ketuk tombol Bagikan (Share)</p>
                        <p class="text-ink-muted mt-0.5">Ikon kotak dengan panah ke atas di bilah bawah browser Safari.</p>
                    </div>
                </li>
                <li class="flex items-start gap-3 rounded-xl bg-surface-muted p-3 border border-border">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full bg-primary text-[11px] font-bold text-white shrink-0">2</span>
                    <div>
                        <p class="font-bold text-primary-dark">Pilih "Tambah ke Layar Utama"</p>
                        <p class="text-ink-muted mt-0.5">Gulir daftar opsi ke bawah, ketuk <strong>Add to Home Screen</strong>, lalu tekan <strong>Tambah</strong>.</p>
                    </div>
                </li>
            </ol>

            <div class="mt-5 flex justify-end">
                <button
                    type="button"
                    @click="iosGuideOpen = false"
                    class="w-full min-h-[44px] rounded-xl bg-primary hover:bg-primary-hover px-4 py-2.5 text-xs font-bold text-white transition cursor-pointer"
                >
                    Mengerti
                </button>
            </div>
        </div>
    </div>
</div>
