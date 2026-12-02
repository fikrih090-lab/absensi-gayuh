const DISMISS_STORAGE_KEY = 'absensi_pwa_install_dismissed_until';
const DISMISS_TTL_MS = 7 * 24 * 60 * 60 * 1000;

let deferredInstallPrompt = null;

function detectIosSafari(isStandalone) {
    const ua = window.navigator.userAgent || '';
    const isIosDevice =
        /iPad|iPhone|iPod/.test(ua) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isSafariEngine = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);

    return isIosDevice && isSafariEngine && !isStandalone;
}

export function registerPwa(Alpine) {
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {
                // Non-HTTPS origins reject SW registration; ignore silently so app flow stays intact.
            });
        });
    }

    const initialStandalone =
        window.matchMedia('(display-mode: standalone)').matches ||
        window.navigator.standalone === true;
    const initialIosSafari = detectIosSafari(initialStandalone);

    Alpine.store('pwa', {
        isStandalone: initialStandalone,
        canNativeInstall: Boolean(deferredInstallPrompt),
        isIosSafari: initialIosSafari,
        get canInstall() {
            return !this.isStandalone && (this.canNativeInstall || this.isIosSafari);
        },
    });

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredInstallPrompt = event;
        Alpine.store('pwa').canNativeInstall = true;
    });

    window.addEventListener('appinstalled', () => {
        deferredInstallPrompt = null;
        const store = Alpine.store('pwa');
        store.canNativeInstall = false;
        store.isStandalone = true;
    });

    Alpine.data('pwaInstall', () => ({
        dismissed: false,
        iosGuideOpen: false,
        isOffline: typeof navigator !== 'undefined' ? !navigator.onLine : false,

        init() {
            try {
                const until = Number(window.localStorage.getItem(DISMISS_STORAGE_KEY) || 0);
                this.dismissed = until > Date.now();
            } catch {
                this.dismissed = false;
            }

            window.addEventListener('appinstalled', () => {
                this.iosGuideOpen = false;
            });

            window.addEventListener('online', () => {
                this.isOffline = false;
            });

            window.addEventListener('offline', () => {
                this.isOffline = true;
            });
        },

        get isIosSafari() {
            return this.$store.pwa.isIosSafari;
        },

        get showBanner() {
            return !this.dismissed && this.$store.pwa.canInstall;
        },

        async triggerInstall() {
            const store = this.$store.pwa;

            if (store.canNativeInstall && deferredInstallPrompt) {
                deferredInstallPrompt.prompt();
                try {
                    const { outcome } = await deferredInstallPrompt.userChoice;
                    if (outcome === 'accepted') {
                        this.dismissed = true;
                    }
                } finally {
                    deferredInstallPrompt = null;
                    store.canNativeInstall = false;
                }
                return;
            }

            if (store.isIosSafari) {
                this.iosGuideOpen = true;
            }
        },

        dismiss() {
            this.dismissed = true;
            try {
                window.localStorage.setItem(DISMISS_STORAGE_KEY, String(Date.now() + DISMISS_TTL_MS));
            } catch {
                // Ignore storage quota or private browsing write failures.
            }
        },
    }));
}
