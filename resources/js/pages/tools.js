/**
 * Shared handlers for Account Security and Backups maintenance pages.
 */
if (!window.__uasToolsPagesBound) {
    window.__uasToolsPagesBound = true;

    window.copyBackupSha = function (btn, sha) {
        if (!navigator.clipboard || !sha) return;
        navigator.clipboard.writeText(sha);
        btn.innerHTML = '<i class="fa-solid fa-check text-emerald-600"></i>';
        setTimeout(() => {
            btn.innerHTML = '<i class="fa-regular fa-copy"></i>';
        }, 1400);
    };

    async function refreshMaintenanceOrAccount(selector) {
        const el = document.querySelector(selector);
        if (!el || !window.UasRealtime) return false;
        return window.UasRealtime.refreshContainer(selector, el.getAttribute('data-live-url') || window.location.href);
    }

    document.addEventListener('uas:live-form:maintenance', () => {
        refreshMaintenanceOrAccount('#maintenance-backups-workspace');
        refreshMaintenanceOrAccount('#maintenance-system-workspace');
    });

    document.addEventListener('uas:live-form:account', () => {
        refreshMaintenanceOrAccount('#account-security-workspace');
    });
}
