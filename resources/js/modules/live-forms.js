/**
 * Live AJAX form submission handler (`form[data-live-form]`) for zero-reload mutations.
 */
if (!window.__uasLiveFormsBound) {
    window.__uasLiveFormsBound = true;

    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        const domain = form.getAttribute('data-live-form');
        if (!domain) return;
        if (e.defaultPrevented) return;

        e.preventDefault();

        const submitBtn = e.submitter instanceof HTMLElement
            ? e.submitter
            : (form.id ? document.querySelector(`button[type="submit"][form="${CSS.escape(form.id)}"], input[type="submit"][form="${CSS.escape(form.id)}"]`) : null)
                || form.querySelector('button[type="submit"], input[type="submit"]');
        const prevDisabled = submitBtn ? submitBtn.disabled : false;
        const prevAriaBusy = submitBtn ? submitBtn.getAttribute('aria-busy') : null;
        const btnIcon = submitBtn ? submitBtn.querySelector('i') : null;
        const prevIconClass = btnIcon ? btnIcon.className : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-busy', 'true');
            if (btnIcon) {
                btnIcon.className = 'fa-solid fa-spinner fa-spin';
            }
        }

        try {
            const actionUrl = form.getAttribute('action') || window.location.href;
            const method = (form.getAttribute('method') || 'POST').toUpperCase();
            const formData = new FormData(form);
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            const res = await fetch(actionUrl, {
                method: method === 'GET' ? 'GET' : 'POST',
                body: method === 'GET' ? undefined : formData,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                credentials: 'same-origin',
            });

            let data = null;
            const ct = res.headers.get('content-type') || '';
            if (ct.includes('application/json')) {
                data = await res.json();
            }

            if (!res.ok || (data && data.ok === false)) {
                let errMsg = data?.message || data?.error || 'تعذر تنفيذ العملية.';
                if (data?.errors && typeof data.errors === 'object') {
                    const firstField = Object.values(data.errors)[0];
                    if (Array.isArray(firstField) && firstField[0]) {
                        errMsg = firstField[0];
                    }
                }
                window.showUasToast?.(errMsg, 'error', 4500);
                return;
            }

            const modalId = form.getAttribute('data-live-modal');
            if (modalId && typeof window.closeModal === 'function') {
                window.closeModal(modalId);
            }

            const shouldReset = form.getAttribute('data-live-reset') === 'true' || domain === 'account';
            if (shouldReset) {
                form.reset();
                form.querySelectorAll('input[name="current_password"], input[name="password"], input[name="password_confirmation"]').forEach((input) => {
                    input.value = '';
                    input.type = 'password';
                });
                form.querySelectorAll('[id^="acc_eye_"]').forEach((icon) => {
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                });
            }

            if (data?.message) {
                window.showUasToast?.(data.message, 'success', 3200);
            }

            window.invalidatePjaxCache?.();

            const refreshTarget = form.getAttribute('data-live-refresh-target');
            if (refreshTarget && window.UasRealtime?.refreshContainer) {
                await window.UasRealtime.refreshContainer(refreshTarget);
            }

            document.dispatchEvent(new CustomEvent(`uas:live-form:${domain}`, { detail: data || {} }));
            if (domain === 'alerts') {
                document.dispatchEvent(new CustomEvent('uas:rt:alerts', { detail: { reason: 'local_action', local: true } }));
            } else if (domain === 'change-requests') {
                document.dispatchEvent(new CustomEvent('uas:rt:change-requests', { detail: { reason: 'local_action', local: true } }));
            }

            // تحديث تلقائي شامل للواجهة والتبويبات الرئيسية بعد أي تعديل أو حذف أو حفظ
            const skipAutoReload = form.hasAttribute('data-live-skip-reload') || domain === 'alerts';
            if (!skipAutoReload && !refreshTarget) {
                const targetUrl = data?.redirect_url || window.location.href;
                if (typeof window.pjaxNavigate === 'function') {
                    window.pjaxNavigate(targetUrl, false);
                } else {
                    window.location.href = targetUrl;
                }
            } else if (domain === 'account' && typeof window.pjaxNavigate === 'function') {
                // إبقاء شارة التنبيهات والقائمة الجانبية محدثة بعد تغيير الحساب
            }
        } catch (err) {
            console.error('Live form error:', err);
            window.showUasToast?.('حدث خطأ في الاتصال أثناء تنفيذ الإجراء.', 'error', 4000);
        } finally {
            if (submitBtn) {
                submitBtn.disabled = prevDisabled;
                if (prevAriaBusy === null) submitBtn.removeAttribute('aria-busy');
                else submitBtn.setAttribute('aria-busy', prevAriaBusy);
                if (btnIcon) btnIcon.className = prevIconClass;
            }
        }
    });
}
