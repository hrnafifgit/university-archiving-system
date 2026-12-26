/**
 * Unified print double-click / re-entrancy guard across all screens and tabs.
 * Prevents duplicate window.print() calls, duplicate print-URL navigations,
 * and duplicate print-tab opens from rapid clicks.
 */
const PRINT_COOLDOWN_MS = 2500;
const NAV_UNLOCK_FALLBACK_MS = 4000;
const LINK_COOLDOWN_MS = 1800;

let isPrinting = false;
let isNavigatingToPrint = false;
let unlockTimerId = null;
let navTimerId = null;
const lockedLinks = new WeakMap();

function getPrintButtons() {
    return document.querySelectorAll('[data-print-trigger], [data-print-url]');
}

function setButtonsLocked(locked) {
    getPrintButtons().forEach((btn) => {
        if (locked) {
            btn.dataset.printLocked = '1';
            btn.setAttribute('aria-busy', 'true');
            btn.classList.add('opacity-60', 'pointer-events-none');
            if ('disabled' in btn) {
                btn.disabled = true;
            } else {
                btn.setAttribute('aria-disabled', 'true');
            }
        } else {
            delete btn.dataset.printLocked;
            btn.removeAttribute('aria-busy');
            btn.classList.remove('opacity-60', 'pointer-events-none');
            if ('disabled' in btn) {
                btn.disabled = false;
            } else {
                btn.removeAttribute('aria-disabled');
            }
        }
    });
}

function clearTimers() {
    if (unlockTimerId !== null) {
        clearTimeout(unlockTimerId);
        unlockTimerId = null;
    }
    if (navTimerId !== null) {
        clearTimeout(navTimerId);
        navTimerId = null;
    }
}

function unlockPrintState() {
    clearTimers();
    isPrinting = false;
    isNavigatingToPrint = false;
    setButtonsLocked(false);
}

function schedulePrintUnlock(delayMs = PRINT_COOLDOWN_MS) {
    if (unlockTimerId !== null) {
        clearTimeout(unlockTimerId);
    }
    unlockTimerId = setTimeout(() => {
        unlockTimerId = null;
        if (isPrinting) {
            unlockPrintState();
        }
    }, delayMs);
}

function installNativePrintGuard() {
    if (window.__uasNativePrint || typeof window.print !== 'function') return;
    const nativePrint = window.print.bind(window);
    window.__uasNativePrint = nativePrint;

    window.print = function guardedPrint() {
        if (isPrinting || isNavigatingToPrint) return;
        isPrinting = true;
        setButtonsLocked(true);

        try {
            nativePrint();
        } finally {
            schedulePrintUnlock(PRINT_COOLDOWN_MS);
        }
    };
}

function triggerPrintAction(triggerEl = null) {
    if (isPrinting || isNavigatingToPrint) return false;
    if (triggerEl instanceof Element && triggerEl.getAttribute('data-print-locked') === '1') {
        return false;
    }

    const printUrl = triggerEl?.dataset?.printUrl?.trim() || '';
    if (printUrl !== '') {
        isNavigatingToPrint = true;
        setButtonsLocked(true);
        navTimerId = setTimeout(() => {
            navTimerId = null;
            if (isNavigatingToPrint) {
                unlockPrintState();
            }
        }, NAV_UNLOCK_FALLBACK_MS);
        window.location.href = printUrl;
        return true;
    }

    window.print();
    return true;
}

function bindPrintGuardEvents() {
    if (window.__uasPrintGuardBound) return;
    window.__uasPrintGuardBound = true;

    installNativePrintGuard();

    window.addEventListener('beforeprint', () => {
        isPrinting = true;
        setButtonsLocked(true);
    });

    window.addEventListener('afterprint', () => {
        unlockPrintState();
    });

    window.addEventListener('pageshow', () => {
        unlockPrintState();
    });

    document.addEventListener('uas:page-load', () => {
        unlockPrintState();
    });

    // Guard rapid clicks on print/id-card links (e.g. target="_blank" table icons)
    document.addEventListener(
        'click',
        (event) => {
            const target = event.target instanceof Element ? event.target : null;
            if (!target) return;

            const printBtn = target.closest('[data-print-trigger], [data-print-url]');
            if (printBtn && (isPrinting || isNavigatingToPrint || printBtn.getAttribute('data-print-locked') === '1')) {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }

            const link = target.closest('a[href*="/print"], a[href*="/id-card"], a[data-print-link]');
            if (!link) return;

            const now = Date.now();
            const lastClickAt = lockedLinks.get(link) || 0;
            if (now - lastClickAt < LINK_COOLDOWN_MS) {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }

            lockedLinks.set(link, now);
            link.setAttribute('aria-disabled', 'true');
            link.classList.add('opacity-60', 'pointer-events-none');
            setTimeout(() => {
                link.removeAttribute('aria-disabled');
                link.classList.remove('opacity-60', 'pointer-events-none');
            }, LINK_COOLDOWN_MS);
        },
        true,
    );
}

window.uasTriggerPrint = triggerPrintAction;
window.uasIsPrintLocked = () => Boolean(isPrinting || isNavigatingToPrint);
window.uasUnlockPrint = unlockPrintState;

bindPrintGuardEvents();
