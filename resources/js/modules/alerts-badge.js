/**
 * Asynchronous operational alerts unread badge updater for header, mobile topbar, and sidebar.
 */
if (!window.__uasHeaderAlertsAsyncBound) {
    window.__uasHeaderAlertsAsyncBound = true;

    let lastFetchedAt = 0;
    let inflightPromise = null;
    let lastSummary = null;

    function dispatchAlertsSummary(data) {
        document.dispatchEvent(new CustomEvent('uas:header-alerts-summary', { detail: data }));
    }

    function renderHeaderAlertsBadges(data) {
        if (!data || typeof data !== 'object') return;
        const unread = Number(data.unread_count || 0);
        const badgeText = unread > 99 ? '99+' : String(unread);

        ['header-alerts-badge'].forEach((id) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = badgeText;
            el.classList.toggle('hidden', unread <= 0);
        });

        const toggleBtn = document.getElementById('header-alerts-toggle');
        if (toggleBtn) {
            toggleBtn.title = `الإشعارات والتنبيهات التشغيلية (${unread})`;
        }
    }

    function fetchHeaderAlertsSummary(force) {
        const wrapper = document.getElementById('header-alerts-wrapper');
        const summaryUrl = wrapper?.getAttribute('data-summary-url');
        if (!wrapper || !summaryUrl) return;

        const now = Date.now();
        if (!force && lastFetchedAt && now - lastFetchedAt < 15000) {
            if (lastSummary) dispatchAlertsSummary(lastSummary);
            return;
        }
        if (inflightPromise) return;

        inflightPromise = fetch(summaryUrl, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        })
            .then((res) => {
                if (!res.ok) throw new Error(`Operational alerts request failed (${res.status})`);
                return res.json();
            })
            .then((data) => {
                if (!data || typeof data !== 'object') throw new Error('Operational alerts response is invalid');
                lastFetchedAt = Date.now();
                lastSummary = data;
                renderHeaderAlertsBadges(data);
                dispatchAlertsSummary(data);
            })
            .catch((error) => {
                console.error('Unable to load operational alerts.', error);
                document.dispatchEvent(new CustomEvent('uas:header-alerts-summary-error', { detail: error }));
            })
            .finally(() => {
                inflightPromise = null;
            });
    }

    function scheduleHeaderAlertsFetch(force) {
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(() => fetchHeaderAlertsSummary(force), { timeout: 1200 });
        } else {
            setTimeout(() => fetchHeaderAlertsSummary(force), 150);
        }
    }

    document.addEventListener('uas:page-load', (e) => {
        scheduleHeaderAlertsFetch(Boolean(e?.detail?.pjax));
    });

    document.addEventListener('uas:header-alerts-open', () => {
        fetchHeaderAlertsSummary(false);
    });

    document.addEventListener('uas:rt:alerts', (e) => {
        window.UasRealtime?.debounce('alerts-summary', 350, () => {
            fetchHeaderAlertsSummary(true);
            if (document.getElementById('alerts-live-workspace')) {
                window.UasRealtime?.refreshContainer('#alerts-live-workspace').then((data) => {
                    if (data && typeof data.filtered_count === 'number') {
                        const badge = document.getElementById('alerts-result-count');
                        if (badge) badge.textContent = `${data.filtered_count.toLocaleString('en-US')} نتيجة`;
                    }
                });
            }
            const detail = e?.detail || {};
            if (detail.reason === 'background_scan' && detail.severity === 'danger') {
                window.showUasToast?.('تم رصد تنبيه تشغيلي عاجل جديد.', 'warning', 4500);
            }
        });
    });

    document.addEventListener('uas:rt:change-requests', () => {
        window.UasRealtime?.debounce('alerts-summary', 500, () => {
            fetchHeaderAlertsSummary(true);
        });
    });

    if (document.readyState !== 'loading') {
        scheduleHeaderAlertsFetch(false);
    }
}
