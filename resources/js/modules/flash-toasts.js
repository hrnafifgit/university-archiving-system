/**
 * Flash toasts auto-dismissal and close handler (initial load + PJAX).
 */
window.dismissToast = function (el) {
    if (!el || el.dataset.dismissing) return;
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

function initFlashToasts() {
    document
        .querySelectorAll('#uas-toast-container [data-auto-dismiss]:not([data-toast-bound])')
        .forEach((toast) => {
            toast.dataset.toastBound = '1';
            const delay = parseInt(toast.getAttribute('data-auto-dismiss'), 10) || 1125;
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
