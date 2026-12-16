/**
 * Shared handlers for Account Security, Backups, and Developer API Docs pages.
 */
if (!window.__uasToolsPagesBound) {
    window.__uasToolsPagesBound = true;

    let activeApiTag = 'all';

    window.copyNewApiToken = function (btn) {
        const tokenEl = document.getElementById('plain-token-box');
        const txt = tokenEl ? tokenEl.textContent.trim() : '';
        if (!navigator.clipboard || !txt) return;
        navigator.clipboard.writeText(txt);
        const label = btn.querySelector('span');
        if (label) label.textContent = 'تم النسخ ✓';
        setTimeout(() => {
            if (label) label.textContent = 'نسخ';
        }, 1800);
    };

    window.copyBackupSha = function (btn, sha) {
        if (!navigator.clipboard || !sha) return;
        navigator.clipboard.writeText(sha);
        btn.innerHTML = '<i class="fa-solid fa-check text-emerald-600"></i>';
        setTimeout(() => {
            btn.innerHTML = '<i class="fa-regular fa-copy"></i>';
        }, 1400);
    };

    window.selectApiTag = function (tag, btn) {
        activeApiTag = tag;
        document.querySelectorAll('#api-docs-tags .api-tag-btn').forEach((el) => {
            const isActive = el === btn;
            el.classList.toggle('bg-primary', isActive);
            el.classList.toggle('text-white', isActive);
            el.classList.toggle('bg-slate-100', !isActive);
            el.classList.toggle('text-slate-700', !isActive);
            el.classList.toggle('border', !isActive);
            el.classList.toggle('border-slate-200', !isActive);
        });

        const hasTag = tag !== 'all';
        const toggleBtn = document.getElementById('api-docs-filter-toggle');
        const badge = document.getElementById('api-docs-filter-badge');
        if (toggleBtn) {
            toggleBtn.classList.toggle('bg-primary/10', hasTag);
            toggleBtn.classList.toggle('border-primary/40', hasTag);
            toggleBtn.classList.toggle('text-primary', hasTag);
            toggleBtn.classList.toggle('bg-white', !hasTag);
            toggleBtn.classList.toggle('border-slate-300', !hasTag);
            toggleBtn.classList.toggle('text-slate-700', !hasTag);
        }
        if (badge) badge.classList.toggle('hidden', !hasTag);

        window.filterApiEndpoints();
    };

    window.resetApiFilters = function () {
        const search = document.getElementById('api-docs-search');
        if (search) search.value = '';
        const allBtn = document.querySelector('#api-docs-tags .api-tag-btn[data-tag="all"]');
        window.selectApiTag('all', allBtn);
    };

    window.filterApiEndpoints = function () {
        const q = (document.getElementById('api-docs-search')?.value || '').trim().toLowerCase();
        const cards = document.querySelectorAll('#api-docs-list .api-endpoint-card');
        let visibleCount = 0;

        cards.forEach((card) => {
            const cardTag = card.getAttribute('data-tag') || '';
            const haystack = card.getAttribute('data-search') || '';
            const matchesTag = activeApiTag === 'all' || cardTag === activeApiTag;
            const matchesText = q === '' || haystack.includes(q);
            const show = matchesTag && matchesText;
            card.classList.toggle('hidden', !show);
            if (show) visibleCount++;
        });

        const resetBtn = document.getElementById('api-docs-reset-btn');
        if (resetBtn) resetBtn.classList.toggle('hidden', q === '' && activeApiTag === 'all');

        const emptyBox = document.getElementById('api-docs-empty');
        if (emptyBox) emptyBox.classList.toggle('hidden', visibleCount > 0);
    };

    window.copyCurlSnippet = function (btn) {
        const cmd = btn.getAttribute('data-cmd') || '';
        if (!navigator.clipboard || !cmd) return;
        navigator.clipboard.writeText(cmd);
        const label = btn.querySelector('span');
        if (label) label.textContent = 'تم النسخ ✓';
        setTimeout(() => {
            if (label) label.textContent = 'نسخ cURL';
        }, 1500);
    };

    document.addEventListener('uas:page-load', () => {
        activeApiTag = 'all';
    });

    async function refreshMaintenanceOrAccount(selector) {
        const el = document.querySelector(selector);
        if (!el || !window.UasRealtime) return false;
        return window.UasRealtime.refreshContainer(selector, el.getAttribute('data-live-url') || window.location.href);
    }

    document.addEventListener('uas:live-form:maintenance', () => {
        refreshMaintenanceOrAccount('#maintenance-backups-workspace');
        refreshMaintenanceOrAccount('#maintenance-system-workspace');
    });

    document.addEventListener('uas:rt:maintenance', () => {
        if (!window.UasRealtime || window.UasRealtime.hasOpenModal()) return;
        window.UasRealtime.debounce('maintenance-live', 500, () => {
            refreshMaintenanceOrAccount('#maintenance-backups-workspace');
            refreshMaintenanceOrAccount('#maintenance-system-workspace');
        });
    });

    document.addEventListener('uas:live-form:account', () => {
        refreshMaintenanceOrAccount('#account-security-workspace');
    });
}
