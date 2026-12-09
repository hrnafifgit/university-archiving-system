/* ======================================================
   Shared Horizontal Bar Chart Builder & Lookup Stats
====================================================== */
export function renderStatBars(containerEl, items, labelKey, valueKey) {
    if (!containerEl) return;
    containerEl.textContent = '';
    const list = Array.isArray(items) ? items : [];
    const maxVal = Math.max(1, ...list.map((b) => Number(b[valueKey] || 0)));

    list.forEach((b) => {
        const valNum = Number(b[valueKey] || 0);
        const w = Math.max(0, Math.min(100, Math.round((valNum / maxVal) * 100)));

        const row = document.createElement('div');
        row.className = 'text-2xs-plus';

        const labelRow = document.createElement('div');
        labelRow.className = 'flex items-center justify-between gap-2 text-slate-600 mb-0.5';

        const nameSpan = document.createElement('span');
        nameSpan.className = 'truncate';
        nameSpan.textContent = String(b[labelKey] ?? '');

        const valSpan = document.createElement('span');
        valSpan.className = 'font-mono font-bold text-slate-800 shrink-0';
        valSpan.textContent = String(valNum);

        labelRow.appendChild(nameSpan);
        labelRow.appendChild(valSpan);

        const track = document.createElement('div');
        track.className = 'w-full h-1.5 bg-slate-100 rounded-full overflow-hidden';

        const bar = document.createElement('div');
        bar.className = 'h-full bg-primary/80 rounded-full';
        bar.style.width = w + '%';

        track.appendChild(bar);
        row.appendChild(labelRow);
        row.appendChild(track);
        containerEl.appendChild(row);
    });
}

export function getLookupStatsConfig() {
    const el = document.getElementById('md-lookup-stats-config');
    if (!el) return null;
    try {
        return JSON.parse(el.textContent || '{}');
    } catch (_) {
        return null;
    }
}

export function applyLookupStatsCollapsedState(collapsed) {
    const panel = document.getElementById('md-lookup-stats-panel');
    const body = document.getElementById('md-lookup-stats-body');
    const titleEl = document.getElementById('mls-title');
    const iconEl = document.getElementById('mls-collapse-icon');
    if (!panel || !body) return;
    body.classList.toggle('hidden', collapsed);
    panel.classList.toggle('lg:w-72', !collapsed);
    panel.classList.toggle('lg:w-auto', collapsed);
    if (titleEl) titleEl.classList.toggle('lg:hidden', collapsed);
    if (iconEl) {
        iconEl.classList.toggle('fa-angles-left', !collapsed);
        iconEl.classList.toggle('fa-angles-right', collapsed);
    }
}

window.updateLookupStatsPanel = function (tabKey) {
    const panel = document.getElementById('md-lookup-stats-panel');
    if (!panel) return;
    if (tabKey === 'org_units') {
        panel.classList.add('hidden');
        return;
    }
    panel.classList.remove('hidden');

    const cfg = getLookupStatsConfig();
    const info = cfg?.statsMap?.[tabKey];
    if (!info) return;

    const titleEl = document.getElementById('mls-title');
    const totalEl = document.getElementById('mls-total');
    const shareEl = document.getElementById('mls-share-label');
    const ringEl = document.getElementById('mls-ring');
    const barsEl = document.getElementById('mls-bars');

    if (titleEl) titleEl.textContent = info.title || '—';
    if (totalEl) totalEl.textContent = String(info.total ?? 0);

    const pct = Math.min(100, Math.round(((info.total || 0) / Math.max(1, cfg.totalAll || 1)) * 100));
    if (shareEl) shareEl.textContent = pct + '% من إجمالي المراجع';
    if (ringEl) {
        const circ = 97.4;
        ringEl.style.strokeDashoffset = String(circ - (circ * pct) / 100);
    }

    renderStatBars(barsEl, info.bars, 'label', 'value');
};
