const THEME_STORAGE_KEY = 'absensi_theme';
const LIGHT_THEME_COLOR = '#4A5578';
const DARK_THEME_COLOR = '#161D2E';

function readStoredTheme() {
    try {
        const value = window.localStorage.getItem(THEME_STORAGE_KEY);
        return value === 'dark' || value === 'light' ? value : null;
    } catch {
        return null;
    }
}

function applyThemeToDocument(isDark) {
    document.documentElement.classList.toggle('dark', isDark);

    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute('content', isDark ? DARK_THEME_COLOR : LIGHT_THEME_COLOR);
    }
}

export function registerTheme(Alpine) {
    const initialIsDark = document.documentElement.classList.contains('dark');

    Alpine.store('theme', {
        isDark: initialIsDark,

        set(mode) {
            const nextDark = mode === 'dark';
            this.isDark = nextDark;
            applyThemeToDocument(nextDark);

            try {
                window.localStorage.setItem(THEME_STORAGE_KEY, nextDark ? 'dark' : 'light');
            } catch {
                // Ignore storage quota or private browsing restrictions.
            }
        },

        toggle() {
            this.set(this.isDark ? 'light' : 'dark');
        },
    });

    if (window.matchMedia) {
        const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        const onSystemChange = (event) => {
            if (readStoredTheme() !== null) {
                return;
            }

            const store = Alpine.store('theme');
            if (store) {
                store.isDark = event.matches;
            }
            applyThemeToDocument(event.matches);
        };

        if (typeof mediaQuery.addEventListener === 'function') {
            mediaQuery.addEventListener('change', onSystemChange);
        }
    }
}
