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
import './modules/fast-scroll';
import './modules/swipe-actions';
import './modules/doc-viewer';
import './modules/global-search';
import './modules/excel-filter';
import './modules/excel-export-progress';
import './modules/print-guard';
import './modules/unit-tree-dropdown';
import { bootstrapSearchableSelects } from './modules/searchable-select';
import { initPjaxShell } from './modules/pjax';

let autoModalFormCounter = 0;

function pinModalFooters(root = document) {
    if (!root || typeof root.querySelectorAll !== 'function') return;
    const modals = [];
    if (root instanceof Element && root.matches('[data-modal-backdrop]')) {
        modals.push(root);
    }
    root.querySelectorAll('[data-modal-backdrop]').forEach((m) => modals.push(m));

    modals.forEach((modal) => {
        const scrollBody = modal.querySelector('[data-modal-scroll-body]');
        const footerSlot = modal.querySelector('[data-modal-footer-slot]');
        if (!scrollBody || !footerSlot) return;

        scrollBody.querySelectorAll('[data-modal-footer]').forEach((footer) => {
            const ownerForm = footer.closest('form');
            if (ownerForm) {
                if (!ownerForm.id) {
                    autoModalFormCounter += 1;
                    ownerForm.id = `uas-auto-modal-form-${autoModalFormCounter}`;
                }
                footer.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach((btn) => {
                    if (!btn.hasAttribute('form')) {
                        btn.setAttribute('form', ownerForm.id);
                    }
                });
            }
            footerSlot.appendChild(footer);
        });
    });
}

window.openModal = function (id, trigger = null) {
    const el = document.getElementById(id);
    if (!el) return;
    if (typeof window.teleportModalToPortal === 'function') {
        window.teleportModalToPortal(el);
    }
    pinModalFooters(el);
    el.classList.remove('hidden');
    el.dispatchEvent(new CustomEvent('uas:modal-open', {
        bubbles: true,
        detail: { id, trigger: trigger ?? null },
    }));
};

window.closeModal = function (id, trigger = null) {
    const escapedId = id ? (window.CSS?.escape ? CSS.escape(id) : id) : '';
    const matches = escapedId ? Array.from(document.querySelectorAll(`[id="${escapedId}"]`)) : [];
    const triggerModal = trigger instanceof Element ? trigger.closest('[data-modal-backdrop]') : null;
    if (triggerModal && !matches.includes(triggerModal)) {
        matches.push(triggerModal);
    }
    if (matches.length === 0) return;
    matches.forEach((el) => {
        el.classList.add('hidden');
        if (el.classList.contains('flex') && el.id === 'matrix_unit_wrapper') {
            el.classList.remove('flex');
        }
    });
    matches[0].dispatchEvent(new CustomEvent('uas:modal-close', {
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

function lazyEmployeeShowAction(actionName) {
    const fallback = (...args) => import('./pages/employee-show')
        .then(() => {
            const handler = window[actionName];
            if (typeof handler === 'function' && handler !== fallback) return handler(...args);
        })
        .catch((error) => console.error(`Could not load employee profile action: ${actionName}`, error));
    return fallback;
}

window.openEmployeeAlertsModal = window.openEmployeeAlertsModal || lazyEmployeeShowAction('openEmployeeAlertsModal');
window.filterEmployeeAlertsTab = window.filterEmployeeAlertsTab || lazyEmployeeShowAction('filterEmployeeAlertsTab');
window.refreshEmployeeAlerts = window.refreshEmployeeAlerts || lazyEmployeeShowAction('refreshEmployeeAlerts');
window.updateEmployeeAlertStatus = window.updateEmployeeAlertStatus || lazyEmployeeShowAction('updateEmployeeAlertStatus');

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

    document.addEventListener('DOMContentLoaded', () => {
        pinModalFooters(document);
        restoreModalAfterValidation();
    });
    document.addEventListener('uas:page-load', () => {
        pinModalFooters(document);
        restoreModalAfterValidation();
    });
    if (document.readyState !== 'loading') {
        pinModalFooters(document);
        restoreModalAfterValidation();
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('[data-modal-backdrop]:not(.hidden):not([data-static-backdrop="1"])').forEach(function (modal) {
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

        const empAlertsTrigger = target.closest('[data-open-employee-alerts], #emp-alerts-bell-btn');
        if (empAlertsTrigger) {
            e.preventDefault();
            window.openEmployeeAlertsModal();
            return;
        }

        const closeButton = target.closest('[data-modal-close]');
        const modalId = closeButton?.getAttribute('data-modal-close');
        if (modalId) {
            window.closeModal(modalId, closeButton);
            return;
        }

        const backdropId = e.target && e.target.getAttribute ? e.target.getAttribute('data-modal-backdrop') : null;
        if (backdropId && e.target.getAttribute('data-static-backdrop') !== '1') {
            window.closeModal(backdropId, e.target);
        }

        const alertsWrapper = document.getElementById('header-alerts-wrapper');
        const alertsPopover = document.getElementById('header-alerts-popover');
        if (alertsWrapper && alertsPopover && !alertsPopover.classList.contains('hidden') && !alertsWrapper.contains(e.target)) {
            alertsPopover.classList.add('hidden');
            document.getElementById('header-alerts-toggle')?.setAttribute('aria-expanded', 'false');
        }
    });

    function submitAutoFilterForm(input) {
        if (!input || !input.form) return;
        if (typeof input.form.requestSubmit === 'function') {
            input.form.requestSubmit();
        } else {
            input.form.submit();
        }
    }

    const LIVE_SEARCH_DEBOUNCE_MS = 350;
    const liveSearchTimers = new WeakMap();
    const liveSearchLastQuery = new WeakMap();

    function buildLiveSearchUrl(input) {
        if (!input || !input.form) return null;
        const form = input.form;
        const rawAction = form.getAttribute('action') || window.location.pathname;
        const url = new URL(rawAction, window.location.origin);
        const params = new URLSearchParams();
        const formData = new FormData(form);
        for (const [k, v] of formData.entries()) {
            if (k === 'page') continue;
            if (typeof v === 'string' && v !== '') {
                params.append(k, v);
            }
        }
        url.search = params.toString();
        return url.toString();
    }

    function executeLiveSearch(input, force = false) {
        if (!input || !input.form) return;
        const trimmed = (input.value || '').trim();
        const last = liveSearchLastQuery.has(input) ? liveSearchLastQuery.get(input) : null;
        if (!force && last === trimmed) return;

        // Standard UX rule: search immediately when cleared, on 1+ digit (IDs/codes), or 2+ characters.
        const meetsMinLength = trimmed.length === 0 || trimmed.length >= 2 || /\d/.test(trimmed);
        if (!force && !meetsMinLength) return;

        liveSearchLastQuery.set(input, trimmed);
        const targetUrl = buildLiveSearchUrl(input);
        if (targetUrl && typeof window.pjaxSearchRefresh === 'function') {
            window.pjaxSearchRefresh(targetUrl);
        } else {
            submitAutoFilterForm(input);
        }
    }

    function scheduleLiveSearch(input, delay = LIVE_SEARCH_DEBOUNCE_MS) {
        if (!input || !input.form) return;
        const prevTimer = liveSearchTimers.get(input);
        if (prevTimer) clearTimeout(prevTimer);
        const timer = setTimeout(() => {
            liveSearchTimers.delete(input);
            executeLiveSearch(input, false);
        }, delay);
        liveSearchTimers.set(input, timer);
    }

    document.addEventListener('focusin', function (e) {
        const input = e.target instanceof Element ? e.target.closest('input[data-search-on-enter]') : null;
        if (!input) return;
        if (!liveSearchLastQuery.has(input)) {
            liveSearchLastQuery.set(input, (input.value || '').trim());
        }
    });

    document.addEventListener('input', function (e) {
        if (e.isComposing) return;
        const input = e.target instanceof Element ? e.target.closest('input[data-search-on-enter]') : null;
        if (!input || !input.form) return;
        if (!liveSearchLastQuery.has(input)) {
            liveSearchLastQuery.set(input, '');
        }
        const trimmed = (input.value || '').trim();
        scheduleLiveSearch(input, trimmed === '' ? 180 : LIVE_SEARCH_DEBOUNCE_MS);
    });

    document.addEventListener('compositionend', function (e) {
        const input = e.target instanceof Element ? e.target.closest('input[data-search-on-enter]') : null;
        if (!input || !input.form) return;
        scheduleLiveSearch(input, LIVE_SEARCH_DEBOUNCE_MS);
    });

    document.addEventListener('search', function (e) {
        const input = e.target instanceof Element ? e.target.closest('input[data-search-on-enter]') : null;
        if (!input || !input.form) return;
        const prevTimer = liveSearchTimers.get(input);
        if (prevTimer) clearTimeout(prevTimer);
        executeLiveSearch(input, true);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        const input = e.target instanceof Element ? e.target.closest('input[data-search-on-enter]') : null;
        if (!input) return;

        if (input.form) {
            e.preventDefault();
            const prevTimer = liveSearchTimers.get(input);
            if (prevTimer) clearTimeout(prevTimer);
            executeLiveSearch(input, true);
        }
    });

    function renderAlertTone(severity) {
        if (severity === 'danger') return { dot: 'bg-rose-600', text: 'text-rose-800' };
        if (severity === 'warning') return { dot: 'bg-amber-500', text: 'text-amber-800' };
        return { dot: 'bg-sky-600', text: 'text-slate-800' };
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
   '/my-profile': () => import('./pages/employee-show'),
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
   const entry = pageModuleEntry(path)
       || (document.getElementById('main-staff-form')
           ? ['/employees/create', uasPageLoaders['/employees/create']]
           : null)
       || (document.getElementById('employee-show-sections')
           ? ['/employees/', uasPageLoaders['/employees/']]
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

function normalizeViewportOnEntry() {
    document.documentElement.style.zoom = '';
    if (document.body) {
        document.body.style.zoom = '';
    }

    const meta = document.querySelector('meta[name="viewport"]');
    const lockedContent = 'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no';
    if (meta && meta.getAttribute('content') !== lockedContent) {
        meta.setAttribute('content', lockedContent);
    }
}

normalizeViewportOnEntry();
window.addEventListener('pageshow', normalizeViewportOnEntry);

if (!window.__uasZoomGuardBound) {
    window.__uasZoomGuardBound = true;

    // منع التكبير والتصغير عبر لوحة المفاتيح وgesture على iOS/Safari (بينما يتم منع القرص بالإصبعين على مستوى CSS touch-action بتكلفة 0ms)
    document.addEventListener('wheel', (e) => {
        if (e.ctrlKey || e.metaKey) {
            e.preventDefault();
        }
    }, { passive: false });

    // منع التكبير والتصغير عبر لوحة المفاتيح (مع استثناء معاينة بيان الحالة #a4-paper فقط)
    document.addEventListener('keydown', (e) => {
        if (!(e.ctrlKey || e.metaKey)) return;
        const zoomKeys = ['+', '=', '-', '_', '0'];
        const zoomCodes = ['Equal', 'Minus', 'NumpadAdd', 'NumpadSubtract', 'Digit0', 'Numpad0'];
        if (!zoomKeys.includes(e.key) && !zoomCodes.includes(e.code)) return;

        e.preventDefault();
        if (!document.getElementById('a4-paper') || !document.getElementById('report-preview-container')) {
            return;
        }
        if (e.key === '+' || e.key === '=' || e.code === 'Equal' || e.code === 'NumpadAdd') {
            window.zoomStep?.(0.1);
        } else if (e.key === '-' || e.key === '_' || e.code === 'Minus' || e.code === 'NumpadSubtract') {
            window.zoomStep?.(-0.1);
        } else if (e.key === '0' || e.code === 'Digit0' || e.code === 'Numpad0') {
            window.setZoom?.(1.0);
        }
    }, { passive: false, capture: true });

    ['gesturestart', 'gesturechange', 'gestureend'].forEach((evtName) => {
        document.addEventListener(evtName, (e) => {
            e.preventDefault();
        }, { passive: false });
    });
}

function syncWizardFooterState() {
    document.body?.classList.toggle('uas-has-wizard-footer', Boolean(document.getElementById('emp-wizard-footer')));
}
syncWizardFooterState();
document.addEventListener('uas:page-load', syncWizardFooterState);

function initFooterClock() {
    const hijriEl = document.getElementById('uas-footer-hijri');
    const gregorianEl = document.getElementById('uas-footer-gregorian');
    const timeEl = document.getElementById('uas-footer-time');
    if (!hijriEl && !gregorianEl && !timeEl) return;

    let hijriFmt = null;
    try {
        hijriFmt = new Intl.DateTimeFormat('ar-SA-u-ca-islamic-umalqura-nu-latn', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    } catch {
        try {
            hijriFmt = new Intl.DateTimeFormat('ar-SA-u-ca-islamic-nu-latn', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            });
        } catch {
            hijriFmt = null;
        }
    }

    const gregorianFmt = new Intl.DateTimeFormat('ar-YE-u-ca-gregory-nu-latn', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

    const render = () => {
        const now = new Date();
        if (hijriEl && hijriFmt) {
            hijriEl.textContent = hijriFmt.format(now);
        }
        if (gregorianEl) {
            gregorianEl.textContent = gregorianFmt.format(now);
        }
        if (timeEl) {
            let hours = now.getHours();
            const period = hours >= 12 ? 'م' : 'ص';
            hours = hours % 12 || 12;
            const hh = String(hours).padStart(2, '0');
            const mm = String(now.getMinutes()).padStart(2, '0');
            const ss = String(now.getSeconds()).padStart(2, '0');
            timeEl.textContent = `${hh}:${mm}:${ss} ${period}`;
        }
    };

    render();
    if (!window.__uasFooterClockTimer) {
        window.__uasFooterClockTimer = window.setInterval(render, 1000);
    }
}

initFooterClock();
initPjaxShell();
bootstrapSearchableSelects();
