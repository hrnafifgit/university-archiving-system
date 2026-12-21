/**
 * Flash toasts auto-dismissal and close handler (initial load + PJAX).
 */
window.dismissToast = function (el) {
    if (!el || !el.isConnected || el.dataset.dismissing) return;
    el.dataset.dismissing = '1';
    el.style.opacity = '0';
    el.style.transform = 'translateY(-6px)';
    setTimeout(() => {
        el.remove();
        const container = document.getElementById('uas-toast-container');
        if (container && container.children.length === 0) {
            container.remove();
        }
    }, 70);
};

window.clearScopedToasts = function (currentViewKey = '', currentTabKey = '') {
    const container = document.getElementById('uas-toast-container');
    if (!container) return;
    const viewKey = String(currentViewKey || '');
    const tabKey = String(currentTabKey || '');
    container.querySelectorAll('[data-rt-toast="1"]').forEach((toast) => {
        const toastTab = toast.dataset.rtTab || '';
        const toastView = toast.dataset.rtView || '';
        const tabMismatch = tabKey !== '' && toastTab !== tabKey;
        const viewMismatch = viewKey !== '' && toastView !== '' && toastView !== viewKey;
        if (tabMismatch || viewMismatch || (tabKey === '' && viewKey === '')) {
            toast.remove();
        }
    });
    if (container.children.length === 0) {
        container.remove();
    }
};

window.showUasToast = function (message, type = 'success', duration = 3500, options = null) {
    const text = String(message || '').trim();
    if (!text) return;

    let container = document.getElementById('uas-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'uas-toast-container';
        container.className = 'fixed top-14 left-3 sm:left-4 z-[9995] flex flex-col gap-2 w-[calc(100vw-1.5rem)] max-w-sm pointer-events-none print:hidden';
        container.setAttribute('role', 'status');
        container.setAttribute('aria-live', 'polite');
        document.body.appendChild(container);
    }

    const palette = {
        success: {
            border: 'border-emerald-200 border-r-4 border-r-emerald-600',
            icon: 'fa-solid fa-circle-check text-emerald-600',
        },
        error: {
            border: 'border-rose-200 border-r-4 border-r-rose-600',
            icon: 'fa-solid fa-triangle-exclamation text-rose-600',
        },
        warning: {
            border: 'border-amber-200 border-r-4 border-r-amber-500',
            icon: 'fa-solid fa-circle-exclamation text-amber-600',
        },
        info: {
            border: 'border-sky-200 border-r-4 border-r-sky-600',
            icon: 'fa-solid fa-circle-info text-sky-600',
        },
    }[type] || {
        border: 'border-emerald-200 border-r-4 border-r-emerald-600',
        icon: 'fa-solid fa-circle-check text-emerald-600',
    };

    const toast = document.createElement('div');
    toast.setAttribute('data-toast', '');
    toast.dataset.toastBound = '1';
    if (options && (options.rtTab || options.rtView || options.scoped)) {
        toast.dataset.rtToast = '1';
        if (options.rtTab) toast.dataset.rtTab = String(options.rtTab);
        if (options.rtView) toast.dataset.rtView = String(options.rtView);
    }
    toast.className = `pointer-events-auto bg-white border ${palette.border} text-slate-800 rounded-lg shadow-lg px-3 py-2.5 text-xs flex items-start justify-between gap-2.5 transition-[opacity,transform] duration-75`;

    const body = document.createElement('div');
    body.className = 'flex items-start gap-2 min-w-0';

    const icon = document.createElement('i');
    icon.className = `${palette.icon} text-sm mt-0.5 shrink-0`;

    const span = document.createElement('span');
    span.className = 'font-bold leading-snug break-words';
    span.textContent = text;

    body.appendChild(icon);
    body.appendChild(span);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'text-slate-400 hover:text-slate-700 text-xs px-1 shrink-0 cursor-pointer';
    closeBtn.setAttribute('aria-label', 'إغلاق');
    closeBtn.textContent = '✕';
    closeBtn.addEventListener('click', () => window.dismissToast(toast));

    toast.appendChild(body);
    toast.appendChild(closeBtn);
    container.appendChild(toast);

    const autoDelay = Number.isFinite(duration) && duration > 0 ? duration : 4500;
    setTimeout(() => window.dismissToast(toast), autoDelay);
};

function initFlashToasts() {
    document
        .querySelectorAll('#uas-toast-container [data-toast]:not([data-toast-bound])')
        .forEach((toast) => {
            toast.dataset.toastBound = '1';
            const rawDelay = parseInt(toast.getAttribute('data-auto-dismiss') || '', 10);
            const delay = Number.isFinite(rawDelay) && rawDelay > 0 ? rawDelay : 4500;
            setTimeout(() => window.dismissToast(toast), delay);
        });
}

if (!window.__uasToastListenerBound) {
    window.__uasToastListenerBound = true;
    document.addEventListener('DOMContentLoaded', initFlashToasts);
    document.addEventListener('uas:page-load', initFlashToasts);
}
if (document.readyState !== 'loading') {
    initFlashToasts();
}
