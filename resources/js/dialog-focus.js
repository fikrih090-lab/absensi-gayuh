const FOCUSABLE_SELECTOR = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(', ');

function isVisible(element) {
    if (!element || element.hasAttribute('x-cloak')) {
        return false;
    }

    const style = window.getComputedStyle(element);

    return style.display !== 'none' && style.visibility !== 'hidden' && element.getClientRects().length > 0;
}

function getFocusableElements(container) {
    return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter((el) => isVisible(el));
}

export function registerDialogFocusTrap() {
    const activeStack = [];
    const triggerMap = new WeakMap();

    const syncDialog = (dialog) => {
        const visible = isVisible(dialog);
        const index = activeStack.indexOf(dialog);

        if (visible && index === -1) {
            triggerMap.set(dialog, document.activeElement instanceof HTMLElement ? document.activeElement : null);
            activeStack.push(dialog);

            window.requestAnimationFrame(() => {
                if (!isVisible(dialog)) {
                    return;
                }

                const focusables = getFocusableElements(dialog);
                if (focusables.length > 0) {
                    focusables[0].focus();
                } else {
                    if (!dialog.hasAttribute('tabindex')) {
                        dialog.setAttribute('tabindex', '-1');
                    }
                    dialog.focus();
                }
            });
        } else if (!visible && index !== -1) {
            activeStack.splice(index, 1);
            const previousTrigger = triggerMap.get(dialog);
            triggerMap.delete(dialog);

            if (previousTrigger && previousTrigger.isConnected && isVisible(previousTrigger)) {
                previousTrigger.focus();
            }
        }
    };

    const observer = new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            if (mutation.target instanceof HTMLElement && mutation.target.getAttribute('role') === 'dialog') {
                syncDialog(mutation.target);
            }
        }
    });

    const observeAll = () => {
        document.querySelectorAll('[role="dialog"]').forEach((dialog) => {
            observer.observe(dialog, { attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
            syncDialog(dialog);
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', observeAll, { once: true });
    } else {
        observeAll();
    }

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab' || activeStack.length === 0) {
            return;
        }

        const activeDialog = activeStack[activeStack.length - 1];
        if (!isVisible(activeDialog)) {
            return;
        }

        const focusables = getFocusableElements(activeDialog);
        if (focusables.length === 0) {
            event.preventDefault();
            activeDialog.focus();
            return;
        }

        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        const current = document.activeElement;

        if (!activeDialog.contains(current)) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus();
            return;
        }

        if (event.shiftKey && current === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && current === last) {
            event.preventDefault();
            first.focus();
        }
    });
}
