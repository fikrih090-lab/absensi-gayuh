import Alpine from 'alpinejs';
import { registerDialogFocusTrap } from './dialog-focus';
import { registerPwa } from './pwa';
import { registerTheme } from './theme';
import { formatWibLongDate, formatWibTime } from './wib-clock';

window.Alpine = Alpine;

registerPwa(Alpine);
registerTheme(Alpine);
registerDialogFocusTrap();

// Syncs display with initial Laravel server timestamp instead of trusting device clock.
Alpine.data('serverClock', (serverTimestampMs) => ({
    currentMs: Number(serverTimestampMs) || Date.now(),
    timer: null,

    init() {
        this.timer = window.setInterval(() => {
            this.currentMs += 1000;
        }, 1000);
    },

    destroy() {
        if (this.timer) {
            window.clearInterval(this.timer);
        }
    },

    get formattedTime() {
        return formatWibTime(this.currentMs);
    },

    get formattedDate() {
        return formatWibLongDate(this.currentMs);
    },
}));

if (typeof window.__registerAttendanceCapture === 'function') {
    window.__registerAttendanceCapture(Alpine);
}

Alpine.start();
