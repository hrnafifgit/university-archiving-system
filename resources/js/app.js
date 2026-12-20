/**
 * Shared offline client helpers across authentication, workspace, and report layouts.
 */
import './modules/flash-toasts';
import './modules/realtime';
import './modules/live-forms';
import './modules/alerts-badge';
import './modules/sidebar';
import './modules/quick-add';
import './modules/infinite-scroll';
import './modules/doc-viewer';
import './modules/global-search';
import './modules/ui-polish';
import { initPjaxShell } from './modules/pjax';

window.openModal = function (id, trigger = null) {
    const el = document.getElementById(id);
    if (!el) return;
    if (typeof window.teleportModalToPortal === 'function') {
        window.teleportModalToPortal(el);
    }
    el.classList.remove('hidden');
    el.dispatchEvent(new CustomEvent('uas:modal-open', {
        bubbles: true,
        detail: { id, trigger: trigger ?? null },
    }));
};

function isTrackedDirtyForm(form) {
    if (!(form instanceof HTMLFormElement)) return false;
    if (form.id === 'login-form' || form.hasAttribute('data-no-dirty-guard')) return false;
    const action = form.getAttribute('action') || '';
    if (action.includes('/logout') || action.includes('/login')) return false;
    const method = (form.getAttribute('method') || 'GET').toUpperCase();
    return method !== 'GET' || form.hasAttribute('data-dirty-guard');
}

window.hasUnsavedChanges = function (scope = document) {
    const forms = Array.from((scope || document).querySelectorAll('form[data-uas-dirty="1"]'));
    return forms.some((form) => form.isConnected && form.offsetParent !== null);
};

window.clearUnsavedChanges = function (scope = document) {
    (scope || document).querySelectorAll('form[data-uas-dirty="1"]').forEach((form) => {
        form.removeAttribute('data-uas-dirty');
    });
};

if (!window.__uasDirtyGuardBound) {
    window.__uasDirtyGuardBound = true;
    const markDirty = (event) => {
        const target = event.target;
        if (!(target instanceof HTMLInputElement || target instanceof HTMLSelectElement || target instanceof HTMLTextAreaElement)) return;
        if (target instanceof HTMLInputElement && target.type === 'search') return;
        const form = target.form;
        if (isTrackedDirtyForm(form)) {
            form.setAttribute('data-uas-dirty', '1');
        }
    };
    document.addEventListener('input', markDirty);
    document.addEventListener('change', markDirty);
    document.addEventListener('submit', (event) => {
        if (event.target instanceof HTMLFormElement) {
            event.target.removeAttribute('data-uas-dirty');
        }
    }, true);
    document.addEventListener('uas:page-load', () => window.clearUnsavedChanges(document));
    window.addEventListener('beforeunload', (event) => {
        if (window.hasUnsavedChanges(document)) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
}

window.closeModal = function (id, trigger = null) {
    const el = document.getElementById(id);
    if (!el) return;
    if (window.hasUnsavedChanges(el)) {
        if (!window.confirm('لديك تعديلات غير محفوظة في هذا النموذج. هل تريد الإغلاق وتجاهل التعديلات؟')) {
            return;
        }
        window.clearUnsavedChanges(el);
    }
    el.classList.add('hidden');
    el.dispatchEvent(new CustomEvent('uas:modal-close', {
        bubbles: true,
        detail: { id, trigger: trigger ?? null },
    }));
};

const validationModalStorageKey = 'uas:validation-modal';

function restoreModalAfterValidation() {
    const storedState = sessionStorage.getItem(validationModalStorageKey);
    if (!storedState) return;

    const hasValidationErrors = document.querySelector(
        '#uas-toast-container[data-validation-errors="true"]'
    );
    if (!hasValidationErrors) {
        sessionStorage.removeItem(validationModalStorageKey);
        return;
    }

    let state;
    try {
        state = JSON.parse(storedState);
    } catch (error) {
        sessionStorage.removeItem(validationModalStorageKey);
        console.error('Could not restore the form after validation.', error);
        return;
    }

    sessionStorage.removeItem(validationModalStorageKey);
    if (state.pathname !== window.location.pathname) return;

    const modal = document.getElementById(state.modalId);
    if (!modal || !modal.hasAttribute('data-modal-backdrop')) return;

    if (modal.classList.contains('hidden')) {
        window.openModal(modal.id);
    }
    modal.querySelector('[aria-invalid="true"]')?.focus();
}

// Page modules are loaded lazily after PJAX navigation. Keep edit-user actions
// available during that brief loading window instead of losing the first click.
const lazyOpenEditUserModal = (button) => {
    import('./pages/users')
        .then(() => {
            const pageHandler = window.openEditUserModal;
            if (typeof pageHandler === 'function' && pageHandler !== lazyOpenEditUserModal) {
                pageHandler(button);
            }
        })
        .catch((error) => console.error('Could not load the user edit form.', error));
};
window.openEditUserModal = window.openEditUserModal || lazyOpenEditUserModal;

function lazyUsersAction(actionName) {
    const fallback = (...args) => import('./pages/users')
        .then(() => {
            const handler = window[actionName];
            if (typeof handler === 'function' && handler !== fallback) return handler(...args);
        })
        .catch((error) => console.error(`Could not load the users interface action: ${actionName}`, error));
    return fallback;
}

window.switchUsersTab = window.switchUsersTab || lazyUsersAction('switchUsersTab');
window.loadMatrixSection = window.loadMatrixSection || lazyUsersAction('loadMatrixSection');

function lazyEmployeeCreateAction(actionName) {
    const fallback = (...args) => {
        if (actionName === 'switchCreateTab' && args[0]) {
            window.__pendingCreateTabKey = args[0];
        }
        return import('./pages/employee-create')
            .then(() => {
                const handler = window[actionName];
                if (typeof handler === 'function' && handler !== fallback) return handler(...args);
            })
            .catch((error) => console.error(`Could not load employee form action: ${actionName}`, error));
    };
    return fallback;
}

window.switchCreateTab = window.switchCreateTab || lazyEmployeeCreateAction('switchCreateTab');
window.nextCreateTab = window.nextCreateTab || lazyEmployeeCreateAction('nextCreateTab');
window.prevCreateTab = window.prevCreateTab || lazyEmployeeCreateAction('prevCreateTab');
window.handleStaffTypeChange = window.handleStaffTypeChange || lazyEmployeeCreateAction('handleStaffTypeChange');

window.togglePasswordVisibility = window.togglePasswordVisibility || function (inputId = 'password', iconId = 'toggle-icon') {
    const pwd = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    if (!pwd) return;

    const reveal = pwd.type === 'password';
    pwd.type = reveal ? 'text' : 'password';

    if (icon) {
        icon.classList.toggle('fa-eye', !reveal);
        icon.classList.toggle('fa-eye-slash', reveal);
    }
};

window.toggleHeaderAlerts = window.toggleHeaderAlerts || function () {
    const panel = document.getElementById('header-alerts-popover');
    const toggle = document.getElementById('header-alerts-toggle');
    if (!panel) return;

    const isDesktop = window.matchMedia('(min-width: 1024px)').matches;
    const opening = panel.classList.contains('hidden');

    if (opening) {
        if (!isDesktop) {
            if (!panel._origParent) panel._origParent = panel.parentElement;
            if (panel.parentElement !== document.body) {
                document.body.appendChild(panel);
            }
            panel.style.display = 'block';
        } else if (panel._origParent && panel.parentElement === document.body) {
            panel._origParent.appendChild(panel);
            panel.style.display = '';
        }
        panel.classList.remove('hidden');
    } else {
        panel.classList.add('hidden');
        panel.style.display = '';
        if (panel._origParent && panel.parentElement === document.body) {
            panel._origParent.appendChild(panel);
        }
    }

    toggle?.setAttribute('aria-expanded', String(opening));
    if (opening) {
        document.dispatchEvent(new CustomEvent('uas:header-alerts-open'));
    }
};

if (!window.__uasCoreBound) {
    window.__uasCoreBound = true;

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;

        const modal = form.closest('[data-modal-backdrop]');
        if (!modal?.id) return;

        sessionStorage.setItem(validationModalStorageKey, JSON.stringify({
            modalId: modal.id,
            pathname: window.location.pathname,
        }));
    });

    document.addEventListener('uas:modal-close', function (e) {
        const storedState = sessionStorage.getItem(validationModalStorageKey);
        if (!storedState) return;

        try {
            const state = JSON.parse(storedState);
            if (state.modalId === e.detail.id) {
                sessionStorage.removeItem(validationModalStorageKey);
            }
        } catch (error) {
            sessionStorage.removeItem(validationModalStorageKey);
            console.error('Could not clear the closed form state.', error);
        }
    });

    document.addEventListener('DOMContentLoaded', restoreModalAfterValidation);
    document.addEventListener('uas:page-load', restoreModalAfterValidation);
    if (document.readyState !== 'loading') restoreModalAfterValidation();

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('[data-modal-backdrop]:not(.hidden)').forEach(function (modal) {
                if (modal.id) {
                    window.closeModal(modal.id);
                } else {
                    modal.classList.add('hidden');
                }
            });
            const alertPanel = document.getElementById('header-alerts-popover');
            if (alertPanel) {
                alertPanel.classList.add('hidden');
                document.getElementById('header-alerts-toggle')?.setAttribute('aria-expanded', 'false');
            }
        }
    });

    document.addEventListener('click', function (e) {
        const target = e.target instanceof Element ? e.target : null;
        if (!target) return;

        const empTabBtn = target.closest('#create-step-tabs [data-step-tab]');
        if (empTabBtn) {
            e.preventDefault();
            const key = empTabBtn.getAttribute('data-step-tab');
            if (key) window.switchCreateTab(key);
            return;
        }
        if (target.closest('#btn-step-next')) {
            e.preventDefault();
            window.nextCreateTab();
            return;
        }
        if (target.closest('#btn-step-prev')) {
            e.preventDefault();
            window.prevCreateTab();
            return;
        }

        const closeButton = target.closest('[data-modal-close]');
        const modalId = closeButton?.getAttribute('data-modal-close');
        if (modalId) {
            window.closeModal(modalId, closeButton);
            return;
        }

        const backdropId = e.target && e.target.getAttribute ? e.target.getAttribute('data-modal-backdrop') : null;
        if (backdropId) {
            window.closeModal(backdropId, e.target);
        }

        const alertsWrapper = document.getElementById('header-alerts-wrapper');
        const alertsPopover = document.getElementById('header-alerts-popover');
        if (alertsWrapper && alertsPopover && !alertsPopover.classList.contains('hidden') && !alertsWrapper.contains(e.target)) {
            alertsPopover.classList.add('hidden');
            document.getElementById('header-alerts-toggle')?.setAttribute('aria-expanded', 'false');
        }
    });

    const autoFilterTimers = new WeakMap();

    function submitAutoFilterForm(input) {
        if (!input || !input.form) return;
        if (typeof input.form.requestSubmit === 'function') {
            input.form.requestSubmit();
        } else {
            input.form.submit();
        }
    }

    document.addEventListener('input', function (e) {
        const input = e.target instanceof Element ? e.target.closest('input[data-auto-filter]') : null;
        if (!input) return;

        clearTimeout(autoFilterTimers.get(input));
        const requestedDelay = Number(input.getAttribute('data-auto-filter-delay'));
        const delay = Number.isFinite(requestedDelay) && requestedDelay >= 200
            ? requestedDelay
            : 650;
        const timer = window.setTimeout(function () {
            if (input.value === input.defaultValue) return;
            const currentUrl = new URL(window.location.href);
            const currentSearch = currentUrl.searchParams.get(input.name) || '';
            if (input.value !== currentSearch) submitAutoFilterForm(input);
        }, delay);
        autoFilterTimers.set(input, timer);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        const input = e.target instanceof Element ? e.target.closest('input[data-auto-filter]') : null;
        if (!input) return;

        clearTimeout(autoFilterTimers.get(input));
        if (input.form) {
            e.preventDefault();
            submitAutoFilterForm(input);
        }
    });

    function renderAlertTone(severity) {
        if (severity === 'danger') return { dot: 'bg-rose-600', text: 'text-rose-800' };
        if (severity === 'warning') return { dot: 'bg-amber-500', text: 'text-amber-800' };
        return { dot: 'bg-primary-light', text: 'text-slate-800' };
    }

    function renderAlertsState(data) {
        const wrapper = document.getElementById('header-alerts-wrapper');
        const listEl = document.getElementById('header-alerts-list');
        const footerActions = document.getElementById('header-alerts-footer-actions');
        const badgeEl = document.getElementById('header-alerts-badge');
        const countBadgeEl = document.getElementById('header-alerts-count-badge');
        const toggleBtn = document.getElementById('header-alerts-toggle');
        if (!wrapper || !listEl) return;

        const csrf = wrapper.getAttribute('data-csrf') || '';
        const dismissUrl = wrapper.getAttribute('data-dismiss-url') || '/alerts/dismiss';
        const resetUrl = wrapper.getAttribute('data-reset-url') || '/alerts/reset';
        const unread = Number(data.unread_count || 0);
        const dismissed = Number(data.dismissed_count || 0);

        const badgeText = unread > 99 ? '99+' : String(unread);
        ['header-alerts-badge', 'mobile-alerts-badge', 'sidebar-nav-alerts-badge'].forEach(function (id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = badgeText;
            el.classList.toggle('hidden', unread <= 0);
        });
        if (countBadgeEl) countBadgeEl.textContent = String(unread);
        if (toggleBtn) toggleBtn.title = `التنبيهات والإشعارات التشغيلية (${unread})`;
        if (!listEl) return;

        listEl.className = 'max-h-72 overflow-y-auto divide-y divide-slate-100';
        listEl.innerHTML = '';
        const alerts = Array.isArray(data.alerts) ? data.alerts : [];
        if (alerts.length === 0) {
            const emptyBox = document.createElement('div');
            emptyBox.className = 'p-6 text-center text-slate-400';
            emptyBox.innerHTML = '<i class="fa-regular fa-circle-check text-xl text-emerald-500 mb-1 block"></i>'
                + '<p class="font-semibold text-slate-600">لا توجد تنبيهات حالياً</p>';
            listEl.appendChild(emptyBox);
        } else {
            alerts.forEach(function (alert) {
                const tone = renderAlertTone(alert.severity);
                const row = document.createElement('div');
                row.className = 'px-3.5 py-2.5 hover:bg-slate-50 transition flex items-start justify-between gap-2';

                const body = document.createElement('div');
                body.className = 'flex items-start gap-2 min-w-0 flex-1';

                const dot = document.createElement('span');
                dot.className = `w-1.5 h-1.5 rounded-full ${tone.dot} mt-1.5 shrink-0`;

                const textWrap = document.createElement('div');
                textWrap.className = 'min-w-0 flex-1';

                const link = document.createElement('a');
                link.href = alert.url || '#';
                link.className = 'font-semibold text-slate-800 hover:text-primary hover:underline block truncate leading-snug';
                link.title = alert.title || '';
                link.textContent = alert.title || '';

                const summary = document.createElement('p');
                summary.className = 'text-compact text-slate-500 mt-0.5 truncate leading-snug';
                summary.title = alert.summary || '';
                summary.textContent = alert.summary || '';

                textWrap.appendChild(link);
                textWrap.appendChild(summary);
                body.appendChild(dot);
                body.appendChild(textWrap);

                const form = document.createElement('form');
                form.method = 'POST';
                form.action = dismissUrl;
                form.className = 'shrink-0';
                form.setAttribute('data-alert-ajax', '');

                const tok = document.createElement('input');
                tok.type = 'hidden';
                tok.name = '_token';
                tok.value = csrf;

                const keyIn = document.createElement('input');
                keyIn.type = 'hidden';
                keyIn.name = 'alert_key';
                keyIn.value = alert.alert_key || '';

                const btn = document.createElement('button');
                btn.type = 'submit';
                btn.className = 'text-slate-400 hover:text-slate-700 px-1 py-0.5 text-compact cursor-pointer';
                btn.title = 'إخفاء التنبيه';
                btn.innerHTML = '<i class="fa-solid fa-xmark"></i>';

                form.appendChild(tok);
                form.appendChild(keyIn);
                form.appendChild(btn);

                row.appendChild(body);
                row.appendChild(form);
                listEl.appendChild(row);
            });
        }

        if (footerActions) {
            footerActions.innerHTML = '';
            if (unread > 0) {
                const allForm = document.createElement('form');
                allForm.method = 'POST';
                allForm.action = dismissUrl;
                allForm.className = 'inline';
                allForm.setAttribute('data-alert-ajax', '');
                allForm.innerHTML = `<input type="hidden" name="_token" value="${csrf}"><input type="hidden" name="alert_key" value="__all__">`
                    + '<button type="submit" class="text-slate-600 hover:text-primary font-bold cursor-pointer">تجاهل الكل</button>';
                footerActions.appendChild(allForm);
            }
            if (dismissed > 0) {
                const resForm = document.createElement('form');
                resForm.method = 'POST';
                resForm.action = resetUrl;
                resForm.className = 'inline';
                resForm.setAttribute('data-alert-ajax', '');
                const resBtn = document.createElement('button');
                resBtn.type = 'submit';
                resBtn.className = 'text-primary hover:underline font-bold cursor-pointer';
                resBtn.textContent = `إظهار المخفي (${dismissed})`;
                resForm.innerHTML = `<input type="hidden" name="_token" value="${csrf}">`;
                resForm.appendChild(resBtn);
                footerActions.appendChild(resForm);
            }
        }

    }

    document.addEventListener('uas:header-alerts-summary', function (e) {
        const panel = document.getElementById('header-alerts-popover');
        if (panel && !panel.classList.contains('hidden') && e.detail) {
            renderAlertsState(e.detail);
        }
    });

    document.addEventListener('uas:header-alerts-summary-error', function () {
        const panel = document.getElementById('header-alerts-popover');
        const list = document.getElementById('header-alerts-list');
        if (!panel || panel.classList.contains('hidden') || !list) return;

        list.textContent = 'تعذر تحميل التنبيهات. أغلق القائمة وافتحها لإعادة المحاولة.';
        list.className = 'max-h-72 overflow-y-auto p-4 text-center text-rose-700';
    });

    document.addEventListener('submit', async function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-alert-ajax')) {
            return;
        }
        e.preventDefault();

        const btn = form.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;

        try {
            const csrfMeta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfMeta,
                },
                body: new FormData(form),
            });
            if (!res.ok) throw new Error('Alert request failed');
            const payload = await res.json();
            renderAlertsState(payload);
        } catch (err) {
            form.submit();
        } finally {
            if (btn) btn.disabled = false;
        }
    });

    function resetSubmittedFormState(form) {
        if (!(form instanceof HTMLFormElement)) return;
        delete form.dataset.uasSubmitting;
        const lockSelector = 'button[type="submit"], button:not([type]), input[type="submit"]';
        form.querySelectorAll(lockSelector).forEach(function (btn) {
            if (btn.dataset.uasLockedSubmit === '1') {
                btn.disabled = false;
                btn.classList.remove('opacity-70', 'cursor-wait');
                delete btn.dataset.uasLockedSubmit;
            }
        });
        const formId = form.getAttribute('id');
        if (formId) {
            document.querySelectorAll(`[form="${CSS.escape(formId)}"]`).forEach(function (btn) {
                if (btn.dataset.uasLockedSubmit === '1') {
                    btn.disabled = false;
                    btn.classList.remove('opacity-70', 'cursor-wait');
                    delete btn.dataset.uasLockedSubmit;
                }
            });
        }
    }

    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-uas-submitting="1"]').forEach(resetSubmittedFormState);
    });

    document.addEventListener('uas:page-load', function () {
        document.querySelectorAll('form[data-uas-submitting="1"]').forEach(resetSubmittedFormState);
    });

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (e.defaultPrevented) return;
        if (form.hasAttribute('data-alert-ajax') || form.hasAttribute('data-allow-multi-submit')) return;

        const method = (form.getAttribute('method') || 'get').toLowerCase();
        const target = (form.getAttribute('target') || '').toLowerCase();
        if (method === 'get' || target === '_blank') return;

        if (form.dataset.uasSubmitting === '1') {
            e.preventDefault();
            return;
        }

        form.dataset.uasSubmitting = '1';

        const lockButton = function (btn) {
            if (!btn || btn.disabled) return;
            btn.dataset.uasLockedSubmit = '1';
            btn.disabled = true;
            btn.classList.add('opacity-70', 'cursor-wait');
        };

        window.setTimeout(function () {
            form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(lockButton);
            const formId = form.getAttribute('id');
            if (formId) {
                document.querySelectorAll(`[form="${CSS.escape(formId)}"]`).forEach(lockButton);
            }
        }, 0);
    });
}

const uasPageLoaders = {
   '/': () => import('./pages/dashboard'),
   '/dashboard': () => import('./pages/dashboard'),
   '/users': () => import('./pages/users'),
   '/employees/create': () => import('./pages/employee-create'),
   '/employees': () => import('./pages/employees-index'),
   '/employees/': () => import('./pages/employee-show'),
   '/decisions/create': () => import('./pages/decision-create'),
   '/decisions': () => import('./pages/decisions'),
   '/audit-logs': () => import('./pages/audit-logs'),
   '/maintenance': () => import('./pages/tools'),
   '/master-data': () => import('./pages/master-data'),
   '/archive': () => import('./pages/archive'),
   '/change-requests': () => import('./pages/change-requests'),
   '/reports': () => import('./pages/reports'),
};

let loadedPageModules = new Set();
const pageModuleLoads = new Map();

function pageModuleEntry(path) {
   const normalizedPath = path.replace(/\/+$/, '') || '/';
   if (/^\/employees\/[^/]+\/edit$/.test(normalizedPath)) {
       return ['/employees/create', uasPageLoaders['/employees/create']];
   }
   if (/^\/decisions\/[^/]+\/edit$/.test(normalizedPath)) {
       return ['/decisions/create', uasPageLoaders['/decisions/create']];
   }
   return Object.entries(uasPageLoaders)
       .sort(([left], [right]) => right.length - left.length)
       .find(([prefix]) => {
           if (prefix === '/') return normalizedPath === '/';
           return prefix.endsWith('/')
               ? normalizedPath.startsWith(prefix)
               : normalizedPath === prefix || normalizedPath.startsWith(prefix + '/');
       });
}

async function loadPageModule(path = window.location.pathname) {
   const entry = pageModuleEntry(path) || (document.getElementById('main-staff-form')
       ? ['/employees/create', uasPageLoaders['/employees/create']]
       : null);
   if (!entry) return;
   const [prefix, loader] = entry;
   if (loadedPageModules.has(prefix)) return;
   const pendingLoad = pageModuleLoads.get(prefix);
   if (pendingLoad) return pendingLoad;

   const load = loader()
       .then(() => {
           loadedPageModules.add(prefix);
       })
       .catch((error) => {
           console.warn('تعذر تحميل وحدة واجهة الصفحة:', prefix, error);
       })
       .finally(() => {
           pageModuleLoads.delete(prefix);
       });
   pageModuleLoads.set(prefix, load);
   return load;
}

window.preloadUasPageModule = function (url) {
   const target = new URL(url, window.location.href);
   if (target.origin === window.location.origin) {
       loadPageModule(target.pathname);
   }
};

document.addEventListener('uas:page-load', () => {
   loadPageModule();
});

// Start the current screen's lazy module as early as possible on direct loads.
loadPageModule();

window.__uasNavigationMetrics = window.__uasNavigationMetrics || [];
window.addEventListener('load', () => {
   window.requestAnimationFrame(() => {
       const nav = performance.getEntriesByType('navigation')[0];
       if (!nav) return;
       window.__uasNavigationMetrics.push({
           url: window.location.href,
           durationMs: Math.round(nav.duration),
           serverTiming: '',
           timestamp: Date.now(),
           initialLoad: true,
       });
   });
});

if (!window.__uasZoomGuardBound) {
    window.__uasZoomGuardBound = true;
    const isZoomAllowedTarget = (target) => {
        const el = target instanceof Element ? target : null;
        return Boolean(el?.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]'));
    };
    const preventPinch = (e) => {
        if (e.touches && e.touches.length <= 1) return;
        if (!isZoomAllowedTarget(e.target)) {
            e.preventDefault();
        }
    };
    document.addEventListener('touchstart', preventPinch, { passive: false });
    document.addEventListener('touchmove', preventPinch, { passive: false });
    document.addEventListener('gesturestart', (e) => {
        if (!isZoomAllowedTarget(e.target)) e.preventDefault();
    }, { passive: false });
    document.addEventListener('wheel', (e) => {
        if (e.ctrlKey && !isZoomAllowedTarget(e.target)) {
            e.preventDefault();
        }
    }, { passive: false });
}

initPjaxShell();
