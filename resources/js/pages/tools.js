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

    // عرض حجم واسم ملف الاسترداد المختار من الجهاز
    document.addEventListener('change', (e) => {
        const input = e.target;
        if (!(input instanceof HTMLInputElement) || input.id !== 'restore_backup_file') return;
        const info = document.getElementById('restore_file_info');
        if (!info) return;
        const file = input.files?.[0];
        if (!file) {
            info.textContent = '';
            return;
        }
        info.textContent = `${file.name} (${(file.size / 1048576).toFixed(2)} MB)`;
    });

    // استرداد النظام من ملف ZIP مرفوع من جهاز المستخدم
    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-backup-restore-form')) return;
        e.preventDefault();

        const submitBtn = form.querySelector('button[type="submit"]');
        const progressBox = document.getElementById('restore_progress_box');
        const errorBox = document.getElementById('restore_error_box');

        if (errorBox) {
            errorBox.classList.add('hidden');
            errorBox.textContent = '';
        }
        if (progressBox) progressBox.classList.remove('hidden');
        if (submitBtn) submitBtn.disabled = true;

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(form.getAttribute('action') || window.location.href, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                credentials: 'same-origin',
            });

            const data = (res.headers.get('content-type') || '').includes('application/json')
                ? await res.json()
                : null;

            if (!res.ok || !data || data.ok === false) {
                let errMsg = data?.message || 'تعذر استرداد النسخة الاحتياطية.';
                if (data?.errors && typeof data.errors === 'object') {
                    const first = Object.values(data.errors)[0];
                    if (Array.isArray(first) && first[0]) errMsg = first[0];
                }
                if (errorBox) {
                    errorBox.textContent = errMsg;
                    errorBox.classList.remove('hidden');
                }
                window.showUasToast?.(errMsg, 'error', 6000);
                return;
            }

            window.closeModal?.('modal-restore-backup');
            form.reset();
            window.showUasToast?.(data.message || 'تم استرداد النظام بنجاح.', 'success', 6500);
            window.invalidatePjaxCache?.();
            await refreshMaintenanceOrAccount('#maintenance-backups-workspace');
        } catch (err) {
            console.error('Backup restore error:', err);
            const msg = 'حدث خطأ أثناء رفع أو استرداد ملف النسخة الاحتياطية.';
            if (errorBox) {
                errorBox.textContent = msg;
                errorBox.classList.remove('hidden');
            }
            window.showUasToast?.(msg, 'error', 6000);
        } finally {
            if (progressBox) progressBox.classList.add('hidden');
            if (submitBtn) submitBtn.disabled = false;
        }
    });

    document.addEventListener('uas:live-form:maintenance', () => {
        refreshMaintenanceOrAccount('#maintenance-backups-workspace');
        refreshMaintenanceOrAccount('#maintenance-system-workspace');
    });

    document.addEventListener('uas:live-form:account', () => {
        refreshMaintenanceOrAccount('#account-security-workspace');
    });
}
