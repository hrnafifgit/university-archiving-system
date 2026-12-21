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
    const deferredRefreshes = new Map();
    const seenEvents = new Map();
    const PERSISTENT_KEYS = new Set(['alerts-summary']);
    const EVENT_DEDUP_WINDOW_MS = 350;
    const FETCH_TIMEOUT_MS = 12000;
    let echoInstance = null;
    let connectionState = 'idle';
    let currentUserId = null;
    let fallbackPollTimer = null;
    let summaryInFlight = false;
    let bannerAbortCtrl = null;
    let bannerRequestSeq = 0;
    const FALLBACK_POLL_INTERVAL_MS = 12000;

    function readConfig() {
        const el = document.getElementById('uas-realtime-config');
        if (!el) return null;
        try {
            const parsed = JSON.parse(el.textContent || '{}');
            if (parsed && parsed.userId) {
                currentUserId = String(parsed.userId);
            }
            return parsed;
        } catch (_) {
            return null;
        }
    }

    function isSelfEvent(detail) {
        if (!detail) return false;
        const actor = detail.actor_user_id ?? detail.actor_id ?? null;
        if (actor === null || actor === undefined || actor === '') return false;
        const uid = currentUserId || String(readConfig()?.userId || '');
        return uid !== '' && String(actor) === uid;
    }

    const TAB_TO_SIDEBAR_KEY = {
        dashboard: 'dashboard',
        employees: 'employees',
        decisions: 'decisions',
        archive: 'archive',
        master_data: 'master_data',
        change_requests: 'change_requests',
        reports: 'reports',
        users: 'tools',
        audit_logs: 'tools',
        maintenance: 'tools',
    };

    function dirtyStorageKey() {
        const uid = currentUserId || String(readConfig()?.userId || 'anon');
        return `uas_dirty_tabs_${uid}`;
    }

    function readDirtyTabs() {
        try {
            const raw = sessionStorage.getItem(dirtyStorageKey());
            const arr = raw ? JSON.parse(raw) : [];
            return new Set(Array.isArray(arr) ? arr : []);
        } catch (_) {
            return new Set();
        }
    }

    function saveDirtyTabs(set) {
        try {
            sessionStorage.setItem(dirtyStorageKey(), JSON.stringify(Array.from(set)));
        } catch (_) {}
    }

    function getTabIconClass(navKey) {
        const icon = document.querySelector(`[data-nav-tab="${navKey}"] .sidebar-icon`);
        if (icon) {
            const fa = Array.from(icon.classList).filter((c) => c === 'fa-solid' || c === 'fa-regular' || c === 'fa-brands' || (c.startsWith('fa-') && c !== 'fa-fw'));
            if (fa.length > 0) return fa.join(' ');
        }
        const fallback = {
            dashboard: 'fa-solid fa-chart-pie',
            employees: 'fa-solid fa-people-group',
            decisions: 'fa-solid fa-scale-balanced',
            archive: 'fa-solid fa-box-archive',
            master_data: 'fa-solid fa-sitemap',
            change_requests: 'fa-solid fa-file-circle-check',
            reports: 'fa-solid fa-chart-column',
            tools: 'fa-solid fa-gears',
        };
        return fallback[navKey] || 'fa-solid fa-bell';
    }

    const mobilePeekTimers = new Map();
    let lastApprovalsCount = null;
    let initialSummarySynced = false;

    function isMobileSidebarHidden() {
        if (window.matchMedia('(min-width: 1024px)').matches) return false;
        const slot = document.getElementById('system-sidebar-slot');
        return Boolean(slot && slot.classList.contains('mobile-sidebar-hidden'));
    }

    function getActiveUpdateNavKeys() {
        const keys = [];
        document.querySelectorAll('[data-nav-dot]').forEach((dot) => {
            if (!dot.classList.contains('hidden')) {
                const k = dot.getAttribute('data-nav-dot') || '';
                if (k && !keys.includes(k)) keys.push(k);
            }
        });
        const badge = document.querySelector('[data-nav-badge="change_requests"]');
        if (badge && !badge.classList.contains('hidden') && !keys.includes('change_requests')) {
            keys.push('change_requests');
        }
        return keys;
    }

    function updateMobileReopenDot() {
        const dot = document.getElementById('mobile-reopen-update-dot');
        if (!dot) return;
        dot.classList.toggle('hidden', getActiveUpdateNavKeys().length === 0);
    }

    function stopMobilePeek() {
        mobilePeekTimers.forEach((timerId) => clearTimeout(timerId));
        mobilePeekTimers.clear();
        const rail = document.getElementById('mobile-nav-peek-rail');
        if (rail) rail.innerHTML = '';
    }

    function queueMobileNavPeek(navKey, staggerMs = 0) {
        if (!navKey || !isMobileSidebarHidden()) return;
        const rail = document.getElementById('mobile-nav-peek-rail');
        const link = document.querySelector(`#system-sidebar-nav [data-nav-tab="${navKey}"]`);
        if (!rail || !link) return;

        // قياس الموضع الرأسي الحقيقي لنفس التبويب داخل القائمة الجانبية
        const iconEl = link.querySelector('.sidebar-icon') || link;
        const rect = iconEl.getBoundingClientRect();
        const fallbackRect = link.getBoundingClientRect();
        const rawCenterY = rect.height > 0 ? (rect.top + rect.height / 2) : (fallbackRect.top + (fallbackRect.height || 48) / 2);
        const clampedCenterY = Math.max(36, Math.min(rawCenterY, window.innerHeight - 36));

        const existing = rail.querySelector(`[data-peek-key="${navKey}"]`);
        if (existing) existing.remove();
        if (mobilePeekTimers.has(navKey)) {
            clearTimeout(mobilePeekTimers.get(navKey));
            mobilePeekTimers.delete(navKey);
        }

        const item = document.createElement('span');
        item.className = 'mobile-nav-peek-item';
        item.dataset.peekKey = navKey;
        item.style.top = `${Math.round(clampedCenterY)}px`;
        if (staggerMs > 0) {
            item.style.animationDelay = `${staggerMs}ms`;
        }

        const icon = document.createElement('i');
        icon.className = getTabIconClass(navKey);
        icon.setAttribute('aria-hidden', 'true');
        item.appendChild(icon);

        // عرض الرقم الفعلي للاعتمادات أو النقطة الحمراء لبقية التبويبات
        if (navKey === 'change_requests') {
            const badge = document.querySelector('[data-nav-badge="change_requests"]');
            const txt = (badge?.textContent || '').trim();
            if (txt && badge && !badge.classList.contains('hidden')) {
                const countEl = document.createElement('span');
                countEl.className = 'mobile-nav-peek-count';
                countEl.textContent = txt;
                countEl.setAttribute('aria-hidden', 'true');
                item.appendChild(countEl);
            } else {
                const dot = document.createElement('span');
                dot.className = 'mobile-nav-peek-dot';
                dot.setAttribute('aria-hidden', 'true');
                item.appendChild(dot);
            }
        } else {
            const dot = document.createElement('span');
            dot.className = 'mobile-nav-peek-dot';
            dot.setAttribute('aria-hidden', 'true');
            item.appendChild(dot);
        }

        rail.appendChild(item);

        const timerId = setTimeout(() => {
            item.remove();
            mobilePeekTimers.delete(navKey);
        }, 2750 + staggerMs);
        mobilePeekTimers.set(navKey, timerId);
    }

    function peekUpdatedMobileTabs() {
        if (!isMobileSidebarHidden()) return;
        getActiveUpdateNavKeys().forEach((navKey, idx) => queueMobileNavPeek(navKey, idx * 100));
    }

    function renderDirtyDots() {
        const dirty = readDirtyTabs();
        document.querySelectorAll('[data-nav-dot]').forEach((dot) => {
            const key = dot.getAttribute('data-nav-dot') || '';
            dot.classList.toggle('hidden', !dirty.has(key));
        });
        updateMobileReopenDot();
    }

    function clearDirtyTab(navKey) {
        if (!navKey) return;
        const dirty = readDirtyTabs();
        if (dirty.delete(navKey)) {
            saveDirtyTabs(dirty);
            renderDirtyDots();
        }
    }

    function renderApprovalsBadge(count) {
        const badge = document.querySelector('[data-nav-badge="change_requests"]');
        if (!badge) return;
        const n = Math.max(0, Number(count || 0));
        if (lastApprovalsCount === null) {
            const initial = parseInt(badge.textContent || '0', 10);
            lastApprovalsCount = Number.isFinite(initial) && !badge.classList.contains('hidden') ? initial : 0;
        }
        const increased = n > lastApprovalsCount;
        lastApprovalsCount = n;

        badge.textContent = n > 99 ? '99+' : String(n);
        badge.title = n > 0 ? `طلبات بانتظار اعتمادك (${n})` : 'لا توجد طلبات بانتظار اعتمادك';
        badge.classList.toggle('hidden', n <= 0);
        updateMobileReopenDot();

        if (increased) {
            queueMobileNavPeek('change_requests');
        }
    }

    function markDirtyTab(rawTab) {
        const navKey = TAB_TO_SIDEBAR_KEY[String(rawTab || '')] || '';
        if (!navKey || navKey === 'change_requests') return;
        const activeLink = document.querySelector(`[data-nav-tab="${navKey}"][data-nav-active="1"]`);
        if (activeLink) {
            return;
        }
        const dirty = readDirtyTabs();
        const isNew = !dirty.has(navKey);
        dirty.add(navKey);
        saveDirtyTabs(dirty);
        renderDirtyDots();
        if (isNew || isMobileSidebarHidden()) {
            queueMobileNavPeek(navKey);
        }
    }

    const shownNotificationIds = new Set();

    function getActiveTabKey() {
        const activeLink = document.querySelector('[data-nav-tab][data-nav-active="1"]');
        return activeLink ? (activeLink.getAttribute('data-nav-tab') || '') : '';
    }

    function getActiveViewKey() {
        try {
            const u = new URL(window.location.href);
            const tab = u.searchParams.get('tab') || '';
            const type = u.searchParams.get('type') || '';
            const mode = u.searchParams.get('mode') || '';
            return `${u.pathname}|${tab}|${type}|${mode}`;
        } catch (_) {
            return window.location.pathname || '';
        }
    }

    async function markServerTabRead(navKey) {
        const cfg = readConfig();
        if (!cfg?.activityMarkReadUrl || !navKey) return;
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        try {
            await fetch(cfg.activityMarkReadUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ tab: navKey }),
            });
        } catch (_) {}
    }

    function showUpdateToasts(items, navKey = '', viewKey = '') {
        if (!Array.isArray(items) || items.length === 0) return;

        const seenMsgs = new Set();
        const fresh = items.filter((item) => {
            const id = String(item?.notification_id || '');
            const msg = String(item?.summary || item?.title || '').trim();
            if (id && shownNotificationIds.has(id)) return false;
            if (msg && seenMsgs.has(msg)) {
                if (id) shownNotificationIds.add(id);
                return false;
            }
            if (id) shownNotificationIds.add(id);
            if (msg) seenMsgs.add(msg);
            return true;
        });
        if (fresh.length === 0) return;

        const toastOptions = { scoped: true, rtTab: navKey, rtView: viewKey };
        if (fresh.length === 1) {
            const msg = fresh[0].summary || fresh[0].title || 'تم تسجيل تحديث جديد.';
            window.showUasToast?.(msg, 'success', 4500, toastOptions);
            return;
        }

        // عرض آخر تحديثين مختلفين لتفادي تكدس الإشعارات، مع ذكر العدد إن كان أكبر
        const visible = fresh.slice(0, 2);
        visible.forEach((item) => {
            const msg = item.summary || item.title || 'تم تسجيل تحديث جديد.';
            window.showUasToast?.(msg, 'success', 5000, toastOptions);
        });
        if (fresh.length > 2) {
            window.showUasToast?.(`وتوجد (${fresh.length - 2}) تحديثات إضافية في هذا القسم.`, 'success', 5000, toastOptions);
        }
    }

    async function loadActiveTabUpdatesBanner() {
        const cfg = readConfig();
        const navKey = getActiveTabKey();
        const viewKey = getActiveViewKey();
        if (!cfg?.activityItemsUrl || !navKey) {
            return;
        }
        if (bannerAbortCtrl) {
            bannerAbortCtrl.abort();
        }
        const ctrl = new AbortController();
        bannerAbortCtrl = ctrl;
        const seq = ++bannerRequestSeq;
        try {
            const res = await fetch(`${cfg.activityItemsUrl}?tab=${encodeURIComponent(navKey)}&limit=5`, {
                signal: ctrl.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json();
            // تجاهل الاستجابة إذا انتقل المستخدم لواجهة أو تبويب آخر أثناء الجلب
            if (seq !== bannerRequestSeq || getActiveTabKey() !== navKey || getActiveViewKey() !== viewKey) {
                return;
            }
            if (Array.isArray(data.items) && data.items.length > 0) {
                showUpdateToasts(data.items, navKey, viewKey);
                clearDirtyTab(navKey);
                markServerTabRead(navKey);
            }
        } catch (err) {
            if (err?.name !== 'AbortError') {
                // ignore transient network errors
            }
        } finally {
            if (bannerAbortCtrl === ctrl) {
                bannerAbortCtrl = null;
            }
        }
    }

    async function syncServerDirtyTabs() {
        if (summaryInFlight) return;
        const cfg = readConfig();
        if (!cfg?.activitySummaryUrl) return;
        summaryInFlight = true;
        try {
            const res = await fetch(cfg.activitySummaryUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json();
            if (data && data.pending_approvals_count !== undefined) {
                renderApprovalsBadge(data.pending_approvals_count);
            }
            const counts = data?.counts || {};
            const activeKey = getActiveTabKey();
            const prevDirty = readDirtyTabs();
            const dirty = new Set();
            let activeHasUnread = false;
            const newlyDirty = [];
            Object.entries(counts).forEach(([rawTab, count]) => {
                if (Number(count) > 0) {
                    const navKey = TAB_TO_SIDEBAR_KEY[rawTab];
                    if (!navKey) return;
                    if (activeKey && navKey === activeKey) {
                        activeHasUnread = true;
                    } else if (navKey !== 'change_requests') {
                        if (!prevDirty.has(navKey)) {
                            newlyDirty.push(navKey);
                        }
                        dirty.add(navKey);
                    }
                }
            });
            saveDirtyTabs(dirty);
            renderDirtyDots();
            if (initialSummarySynced) {
                newlyDirty.forEach((navKey, idx) => queueMobileNavPeek(navKey, idx * 100));
            } else {
                initialSummarySynced = true;
            }
            if (activeHasUnread) {
                loadActiveTabUpdatesBanner();
            }
        } catch (_) {
        } finally {
            summaryInFlight = false;
        }
    }

    function stopFallbackPoll() {
        if (fallbackPollTimer) {
            clearInterval(fallbackPollTimer);
            fallbackPollTimer = null;
        }
    }

    function ensureFallbackPoll() {
        if (connectionState === 'connected' || document.hidden) {
            stopFallbackPoll();
            return;
        }
        if (fallbackPollTimer) return;
        fallbackPollTimer = setInterval(() => {
            if (connectionState === 'connected' || document.hidden) {
                stopFallbackPoll();
                return;
            }
            syncServerDirtyTabs();
        }, FALLBACK_POLL_INTERVAL_MS);
    }

    function syncSidebarDirtyDots(includeServerSummary = false) {
        renderDirtyDots();
        const activeKey = getActiveTabKey();
        if (activeKey && readDirtyTabs().has(activeKey)) {
            loadActiveTabUpdatesBanner();
        }
        if (includeServerSummary) {
            setTimeout(() => {
                syncServerDirtyTabs();
            }, 600);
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
            stopFallbackPoll();
        } else if (state === 'connecting' || state === 'reconnecting') {
            dot.classList.add('bg-amber-400');
            label.textContent = 'جارٍ الربط...';
            wrap.title = 'جارٍ إعادة الاتصال اللحظي';
            ensureFallbackPoll();
        } else {
            dot.classList.add('bg-rose-400');
            label.textContent = 'وضع احتياطي';
            wrap.title = 'الاتصال اللحظي غير متصل حالياً';
            ensureFallbackPoll();
        }
    }

    function isDuplicateEvent(eventName, detail) {
        const now = Date.now();
        const entityId =
            detail?.employee_id ??
            detail?.document_id ??
            detail?.decision_id ??
            detail?.request_id ??
            detail?.user_id ??
            detail?.task_id ??
            detail?.id ??
            '';
        const signature = `${eventName}|${detail?.action || detail?.reason || ''}|${entityId}|${detail?.ts || ''}`;
        const prev = seenEvents.get(signature);
        if (prev && now - prev < EVENT_DEDUP_WINDOW_MS) {
            return true;
        }
        seenEvents.set(signature, now);
        if (seenEvents.size > 120) {
            for (const [k, ts] of seenEvents.entries()) {
                if (now - ts > EVENT_DEDUP_WINDOW_MS * 4) {
                    seenEvents.delete(k);
                }
            }
        }
        return false;
    }

    function dispatchRtEvent(eventName, detail) {
        const payload = detail || {};
        if (isDuplicateEvent(eventName, payload)) return;
        window.invalidatePjaxCache?.();
        document.dispatchEvent(new CustomEvent(eventName, { detail: payload }));
    }

    function bindChannelListeners(channel, channelName) {
        // الإشعارات والتنبيهات فقط هي التي تُحدَّث لحظياً بالكامل
        channel.listen('.alerts.updated', (payload) => {
            dispatchRtEvent('uas:rt:alerts', { channel: channelName, ...payload });
        });
        // بث تقدم مهام المساعد الذكي للمستخدم صاحب المهمة فقط
        channel.listen('.ai.task.updated', (payload) => {
            dispatchRtEvent('uas:rt:ai-task', { channel: channelName, ...payload });
        });
        // إشارات الأمان الحرجة (استبدال الجلسة / تعطيل أو قفل الحساب)
        channel.listen('.user.security', (payload) => {
            dispatchRtEvent('uas:rt:security', { channel: channelName, ...payload });
            handleSecuritySignal(payload);
        });
        // أي تحديث في بقية التبويبات يضع نقطة حمراء، وإذا كان المستخدم داخل التبويب نفسه يعرض إشعار النظام الأخضر الخفيف
        channel.listen('.sidebar.tab_updated', (payload) => {
            if (isSelfEvent(payload)) return;
            const navKey = TAB_TO_SIDEBAR_KEY[String(payload?.tab || '')] || '';
            const activeKey = getActiveTabKey();
            if (navKey === 'change_requests') {
                syncServerDirtyTabs();
                if (activeKey === 'change_requests') {
                    const id = String(payload?.notification_id || '');
                    if (!id || !shownNotificationIds.has(id)) {
                        if (id) shownNotificationIds.add(id);
                        const msg = payload?.summary || payload?.title || 'تم تحديث طلبات الاعتماد.';
                        window.showUasToast?.(msg, 'success', 4500, {
                            scoped: true,
                            rtTab: navKey,
                            rtView: getActiveViewKey(),
                        });
                    }
                }
                return;
            }
            if (navKey && activeKey && navKey === activeKey) {
                const id = String(payload?.notification_id || '');
                if (id && shownNotificationIds.has(id)) return;
                if (id) shownNotificationIds.add(id);
                const msg = payload?.summary || payload?.title || 'تم تسجيل تحديث جديد في هذا القسم.';
                window.showUasToast?.(msg, 'success', 4500, {
                    scoped: true,
                    rtTab: navKey,
                    rtView: getActiveViewKey(),
                });
                clearDirtyTab(navKey);
                markServerTabRead(navKey);
                return;
            }
            markDirtyTab(payload?.tab);
        });
    }

    function handleSecuritySignal(payload) {
        if (!payload || !payload.action) return;
        const msg = payload.message || 'تم تحديث حالة الجلسة الأمنية.';
        const forceLogoutActions = [
            'session_replaced',
            'account_disabled',
            'account_locked',
            'permissions_updated',
            'security_updated',
        ];
        window.showUasToast?.(msg, forceLogoutActions.includes(payload.action) ? 'error' : 'info', 6000);

        if (forceLogoutActions.includes(payload.action)) {
            const loginUrl = document.body.dataset.loginUrl || '/login';
            setTimeout(() => {
                window.location.assign(loginUrl);
            }, 1400);
        }
    }

    function initEcho() {
        syncSidebarDirtyDots(true);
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

    function shouldDefer(options = {}) {
        const deferWhileHidden = options.deferWhileHidden !== false;
        const deferWhileModal = options.deferWhileModal !== false;
        const deferWhileTyping = Boolean(options.deferWhileTyping);
        if (deferWhileHidden && document.hidden) return true;
        if (deferWhileModal && hasOpenModal()) return true;
        if (deferWhileTyping && isUserActivelyTyping()) return true;
        return false;
    }

    function scheduleRefresh(key, delayMs, fn, options = {}) {
        debounceRun(key, delayMs, () => {
            if (shouldDefer(options)) {
                deferredRefreshes.set(key, { fn, options });
                return;
            }
            deferredRefreshes.delete(key);
            fn();
        });
    }

    function flushDeferredRefreshes() {
        if (deferredRefreshes.size === 0) return;
        for (const [key, entry] of Array.from(deferredRefreshes.entries())) {
            if (!shouldDefer(entry.options)) {
                deferredRefreshes.delete(key);
                try {
                    entry.fn();
                } catch (err) {
                    console.warn(`Deferred refresh failed [${key}]:`, err);
                }
            }
        }
    }

    function cleanupPageRequests() {
        bannerRequestSeq++;
        if (bannerAbortCtrl) {
            bannerAbortCtrl.abort();
            bannerAbortCtrl = null;
        }
        for (const [key, timer] of Array.from(debounceTimers.entries())) {
            if (PERSISTENT_KEYS.has(key)) continue;
            clearTimeout(timer);
            debounceTimers.delete(key);
        }
        for (const key of Array.from(deferredRefreshes.keys())) {
            if (PERSISTENT_KEYS.has(key)) continue;
            deferredRefreshes.delete(key);
        }
        for (const [key, ctrl] of Array.from(inflightControllers.entries())) {
            if (PERSISTENT_KEYS.has(key)) continue;
            ctrl.abort();
            inflightControllers.delete(key);
        }
    }

    async function fetchJsonAbortable(key, url, timeoutMs = FETCH_TIMEOUT_MS) {
        if (inflightControllers.has(key)) {
            inflightControllers.get(key).abort();
        }
        const ctrl = new AbortController();
        inflightControllers.set(key, ctrl);
        const timeoutId = setTimeout(() => ctrl.abort(), timeoutMs);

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
            clearTimeout(timeoutId);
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

    function resolveScrollContainer(tbody, tbodyId, mobileList) {
        if (tbody) {
            const closest = tbody.closest('[data-infinite-scroll]');
            if (closest) return closest;
        }
        if (tbodyId) {
            const byAttr = document.querySelector(`[data-infinite-scroll][data-tbody-id="${CSS.escape(tbodyId)}"]`);
            if (byAttr) return byAttr;
        }
        if (mobileList) {
            const closest = mobileList.closest('[data-infinite-scroll]');
            if (closest) return closest;
        }
        return null;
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

        const total = data.total_matched ?? data.actual_total ?? data.total ?? data.totalCount;
        if (typeof total === 'number' && countSelector) {
            document.querySelectorAll(countSelector).forEach((badge) => {
                badge.textContent = `${total.toLocaleString('en-US')} نتيجة`;
            });
        }

        const scrollContainer = resolveScrollContainer(tbody, tbodyId, mobileList);
        if (scrollContainer) {
            const hasMore = Boolean(data.hasMore ?? data.has_more ?? false);
            const browseCapReached = Boolean(data.browseCapReached ?? data.browse_cap_reached ?? false);
            scrollContainer.dataset.hasMore = hasMore ? '1' : '0';
            scrollContainer.dispatchEvent(
                new CustomEvent('uas:infinite-reset', {
                    detail: { hasMore, browseCapReached, preserveScroll: true },
                })
            );
        }

        if (typeof onDone === 'function') onDone(data);
        return data;
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            flushDeferredRefreshes();
            if (connectionState !== 'connected') {
                syncServerDirtyTabs();
                ensureFallbackPoll();
            }
        } else {
            stopFallbackPoll();
        }
    });

    document.addEventListener('uas:modal-close', () => {
        flushDeferredRefreshes();
    });

    document.addEventListener('uas:page-load', () => {
        cleanupPageRequests();
        window.clearScopedToasts?.(getActiveViewKey(), getActiveTabKey());
        updateStatusIndicator(connectionState);
        syncSidebarDirtyDots();
    });

    window.UasRealtime = {
        isConnected: () => connectionState === 'connected',
        getConfig: readConfig,
        isSelfEvent,
        debounce: debounceRun,
        scheduleRefresh,
        flushDeferred: flushDeferredRefreshes,
        hasOpenModal,
        isUserActivelyTyping,
        fetchJson: fetchJsonAbortable,
        refreshContainer,
        refreshTable,
        peekUpdatedMobileTabs,
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initEcho, { once: true });
    } else {
        initEcho();
    }
}
