/**
 * Real-Time WebSocket Engine (Laravel Echo + Reverb) and shared DOM-patching utilities.
 * Keeps a single persistent connection across PJAX transitions without reloading pages.
 */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

if (!window.__uasRealtimeInitialized) {
    window.__uasRealtimeInitialized = true;

    window.Pusher = Pusher;

    const debounceTimers = new Map();
    const inflightControllers = new Map();
    let echoInstance = null;
    let connectionState = 'idle';

    function readConfig() {
        const el = document.getElementById('uas-realtime-config');
        if (!el) return null;
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (_) {
            return null;
        }
    }

    function updateStatusIndicator(state) {
        connectionState = state;
        const wrap = document.getElementById('uas-realtime-status');
        if (!wrap) return;
        const dot = wrap.querySelector('[data-rt-dot]');
        const label = wrap.querySelector('[data-rt-label]');
        if (!dot || !label) return;

        dot.classList.remove('bg-slate-300', 'bg-emerald-500', 'bg-amber-400', 'bg-rose-400');
        if (state === 'connected') {
            dot.classList.add('bg-emerald-500');
            label.textContent = 'متصل لحظياً';
            wrap.title = 'اتصال فوري نشط بالخادم';
        } else if (state === 'connecting' || state === 'reconnecting') {
            dot.classList.add('bg-amber-400');
            label.textContent = 'جارٍ الربط...';
            wrap.title = 'جارٍ إعادة الاتصال اللحظي';
        } else {
            dot.classList.add('bg-rose-400');
            label.textContent = 'وضع احتياطي';
            wrap.title = 'الاتصال اللحظي غير متصل حالياً';
        }
    }

    function dispatchRtEvent(eventName, detail) {
        document.dispatchEvent(new CustomEvent(eventName, { detail: detail || {} }));
    }

    function bindChannelListeners(channel, channelName) {
        channel.listen('.alerts.updated', (payload) => {
            dispatchRtEvent('uas:rt:alerts', { channel: channelName, ...payload });
        });
        channel.listen('.change_request.changed', (payload) => {
            dispatchRtEvent('uas:rt:change-requests', { channel: channelName, ...payload });
        });
        channel.listen('.employee.changed', (payload) => {
            dispatchRtEvent('uas:rt:employees', { channel: channelName, ...payload });
        });
        channel.listen('.decision.changed', (payload) => {
            dispatchRtEvent('uas:rt:decisions', { channel: channelName, ...payload });
        });
        channel.listen('.archive.changed', (payload) => {
            dispatchRtEvent('uas:rt:archive', { channel: channelName, ...payload });
        });
        channel.listen('.audit_log.recorded', (payload) => {
            dispatchRtEvent('uas:rt:audit-logs', { channel: channelName, ...payload });
        });
        channel.listen('.dashboard.invalidated', (payload) => {
            dispatchRtEvent('uas:rt:dashboard', { channel: channelName, ...payload });
        });
        channel.listen('.reference_data.updated', (payload) => {
            dispatchRtEvent('uas:rt:reference-data', { channel: channelName, ...payload });
        });
        channel.listen('.ai.task.updated', (payload) => {
            dispatchRtEvent('uas:rt:ai-task', { channel: channelName, ...payload });
        });
        channel.listen('.user.security', (payload) => {
            dispatchRtEvent('uas:rt:security', { channel: channelName, ...payload });
            handleSecuritySignal(payload);
        });
        channel.listen('.user_directory.changed', (payload) => {
            dispatchRtEvent('uas:rt:users', { channel: channelName, ...payload });
        });
        channel.listen('.maintenance.updated', (payload) => {
            dispatchRtEvent('uas:rt:maintenance', { channel: channelName, ...payload });
        });
    }

    function handleSecuritySignal(payload) {
        if (!payload || !payload.action) return;
        const msg = payload.message || 'تم تحديث حالة الجلسة الأمنية.';
        window.showUasToast?.(msg, payload.action === 'permissions_updated' ? 'info' : 'error', 6000);

        if (['session_replaced', 'account_disabled', 'account_locked'].includes(payload.action)) {
            const loginUrl = document.body.dataset.loginUrl || '/login';
            setTimeout(() => {
                window.location.assign(loginUrl);
            }, 1400);
        }
    }

    function initEcho() {
        const cfg = readConfig();
        if (!cfg || !cfg.enabled || !cfg.key) {
            updateStatusIndicator('offline');
            return;
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        try {
            updateStatusIndicator('connecting');
            echoInstance = new Echo({
                broadcaster: 'reverb',
                key: cfg.key,
                wsHost: cfg.wsHost,
                wsPort: Number(cfg.wsPort || 8080),
                wssPort: Number(cfg.wssPort || 443),
                forceTLS: Boolean(cfg.forceTLS),
                enabledTransports: ['ws', 'wss'],
                authEndpoint: cfg.authEndpoint || '/broadcasting/auth',
                auth: {
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                },
            });

            const pusherConn = echoInstance.connector?.pusher?.connection;
            if (pusherConn) {
                pusherConn.bind('connected', () => updateStatusIndicator('connected'));
                pusherConn.bind('connecting', () => updateStatusIndicator('connecting'));
                pusherConn.bind('unavailable', () => updateStatusIndicator('offline'));
                pusherConn.bind('failed', () => updateStatusIndicator('offline'));
                pusherConn.bind('disconnected', () => updateStatusIndicator('reconnecting'));
            }

            const channels = Array.isArray(cfg.channels) ? cfg.channels : [];
            channels.forEach((name) => {
                if (!name) return;
                const ch = echoInstance.private(name);
                bindChannelListeners(ch, name);
            });
        } catch (err) {
            console.warn('Unable to initialize WebSocket connection:', err);
            updateStatusIndicator('offline');
        }
    }

    function debounceRun(key, delayMs, fn) {
        if (debounceTimers.has(key)) {
            clearTimeout(debounceTimers.get(key));
        }
        debounceTimers.set(
            key,
            setTimeout(() => {
                debounceTimers.delete(key);
                fn();
            }, delayMs)
        );
    }

    function hasOpenModal() {
        return Boolean(document.querySelector('[data-modal-backdrop]:not(.hidden)'));
    }

    function isUserActivelyTyping() {
        const active = document.activeElement;
        if (!active) return false;
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName)) {
            return Boolean(active.closest('#system-main-container, #system-subnav-header'));
        }
        return false;
    }

    async function fetchJsonAbortable(key, url) {
        if (inflightControllers.has(key)) {
            inflightControllers.get(key).abort();
        }
        const ctrl = new AbortController();
        inflightControllers.set(key, ctrl);

        try {
            const res = await fetch(url, {
                signal: ctrl.signal,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            if (!res.ok) return null;
            return await res.json();
        } catch (err) {
            if (err?.name !== 'AbortError') {
                console.warn(`Live fetch failed [${key}]:`, err);
            }
            return null;
        } finally {
            if (inflightControllers.get(key) === ctrl) {
                inflightControllers.delete(key);
            }
        }
    }

    function appendAjaxFlag(rawUrl) {
        const u = new URL(rawUrl || window.location.href, window.location.origin);
        u.searchParams.set('ajax', '1');
        u.searchParams.delete('page');
        return u.toString();
    }

    async function refreshContainer(selector, overrideUrl = null) {
        const el = document.querySelector(selector);
        if (!el) return false;
        const url = appendAjaxFlag(overrideUrl || el.getAttribute('data-live-url') || window.location.href);
        const data = await fetchJsonAbortable(`container:${selector}`, url);
        if (!data || !data.ok || typeof data.html !== 'string') return false;

        el.innerHTML = data.html;
        return data;
    }

    async function refreshTable({ key, url, tbodyId, mobileListId, countSelector = '[data-result-count]', onDone = null }) {
        const tbody = tbodyId ? document.getElementById(tbodyId) : null;
        const mobileList = mobileListId ? document.getElementById(mobileListId) : null;
        if (!tbody && !mobileList) return false;

        const targetUrl = appendAjaxFlag(url || window.location.href);
        const data = await fetchJsonAbortable(`table:${key}`, targetUrl);
        if (!data) return false;

        if (tbody && typeof data.html === 'string') {
            tbody.innerHTML = data.html;
        }
        if (mobileList && typeof data.mobile_html === 'string') {
            mobileList.innerHTML = data.mobile_html;
        }

        const total = data.total_matched ?? data.actual_total ?? data.total;
        if (typeof total === 'number' && countSelector) {
            document.querySelectorAll(countSelector).forEach((badge) => {
                badge.textContent = `${total.toLocaleString('en-US')} نتيجة`;
            });
        }

        if (typeof onDone === 'function') onDone(data);
        return data;
    }

    window.UasRealtime = {
        isConnected: () => connectionState === 'connected',
        getConfig: readConfig,
        debounce: debounceRun,
        hasOpenModal,
        isUserActivelyTyping,
        fetchJson: fetchJsonAbortable,
        refreshContainer,
        refreshTable,
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initEcho, { once: true });
    } else {
        initEcho();
    }
}
