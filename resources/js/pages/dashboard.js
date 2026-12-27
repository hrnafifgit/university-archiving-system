let dashboardChartAttempts = 0;

function createAreaGradient(canvas, hexColor) {
    const ctx = canvas.getContext('2d');
    if (!ctx) return `${hexColor}22`;
    const grad = ctx.createLinearGradient(0, 0, 0, Math.max(140, canvas.clientHeight || 180));
    grad.addColorStop(0, `${hexColor}40`);
    grad.addColorStop(1, `${hexColor}05`);
    return grad;
}

function renderDashboardChart(ChartCtor, matrices, chartSpec) {
    const canvas = document.getElementById(chartSpec.canvasId);
    if (!canvas) return;
    ChartCtor.getChart(canvas)?.destroy();

    const matrix = (matrices && matrices[chartSpec.key]) || {};
    const type = chartSpec.type || 'bar';
    const rawColor = chartSpec.color || '#15803d';
    const extraOptions = chartSpec.options || {};
    const isCircular = type === 'doughnut' || type === 'polarArea' || type === 'pie';
    const isHorizontalBar = type === 'bar' && extraOptions.indexAxis === 'y';
    const isLine = type === 'line';
    const isFilledLine = isLine && Boolean(extraOptions.fill);
    let labels = matrix.labels || [];
    let values = matrix.data || [];
    const baseHex = Array.isArray(rawColor) ? rawColor[0] : rawColor;

    // للرسوم الأفقية: استبعاد القيم الصفرية وترتيبها تنازلياً لإظهار البيانات المهمة بوضوح دون تكدّس
    if (isHorizontalBar && extraOptions.filterZeros !== false && Array.isArray(labels) && Array.isArray(values)) {
        const pairs = labels
            .map((label, idx) => ({ label, value: Number(values[idx] ?? 0) }))
            .filter((item) => item.value > 0)
            .sort((a, b) => b.value - a.value);
        if (pairs.length > 0) {
            labels = pairs.map((p) => p.label);
            values = pairs.map((p) => p.value);
        }
    }

    let backgroundColor = rawColor;
    if (isFilledLine) {
        backgroundColor = createAreaGradient(canvas, baseHex);
    } else if (type === 'bar' && Array.isArray(rawColor) && labels.length > 0) {
        backgroundColor = labels.map((_, idx) => rawColor[idx % rawColor.length]);
    }

    const dataset = {
        data: values,
        backgroundColor,
        borderColor: isCircular ? '#ffffff' : baseHex,
        borderWidth: isCircular ? 2.5 : (isLine ? 2.5 : 0),
        borderRadius: type === 'bar' ? (isHorizontalBar ? 6 : 4) : undefined,
        borderSkipped: isHorizontalBar ? 'start' : undefined,
        maxBarThickness: type === 'bar' ? (isHorizontalBar ? 22 : 24) : undefined,
        fill: isFilledLine,
        tension: isLine ? (extraOptions.tension ?? 0.35) : undefined,
        pointRadius: isLine ? 3.5 : undefined,
        pointHoverRadius: isLine ? 5 : undefined,
        pointBackgroundColor: isLine ? '#ffffff' : undefined,
        pointBorderColor: isLine ? baseHex : undefined,
        pointBorderWidth: isLine ? 2 : undefined,
    };

    const basePlugins = {
        legend: { display: false },
        tooltip: {
            enabled: true,
            backgroundColor: '#0f172a',
            titleFont: { family: 'Cairo, sans-serif', size: 11, weight: 'bold' },
            bodyFont: { family: 'Cairo, sans-serif', size: 11 },
            padding: 8,
            cornerRadius: 6,
        },
        datalabels: {
            display: !isCircular,
            anchor: 'end',
            align: isHorizontalBar ? 'right' : 'top',
            textAlign: isHorizontalBar ? 'left' : 'center',
            offset: isHorizontalBar ? 10 : 2,
            color: '#1e293b',
            font: { weight: 'bold', size: isHorizontalBar ? 10 : 8 },
            clamp: false,
            clip: false,
            formatter: (value) => (isCircular ? (value > 0 ? Number(value).toLocaleString('en-US') : '') : Number(value || 0).toLocaleString('en-US')),
        },
    };

    const baseScales = (type === 'bar' || isLine)
        ? {
            x: {
                beginAtZero: isHorizontalBar,
                grace: isHorizontalBar ? '22%' : undefined,
                border: { display: isHorizontalBar, color: '#cbd5e1' },
                ticks: {
                    precision: isHorizontalBar ? 0 : undefined,
                    color: '#64748b',
                    padding: 4,
                    font: { size: isHorizontalBar ? 9 : 8, weight: '600' },
                    maxRotation: isHorizontalBar ? 0 : 35,
                },
                grid: {
                    display: isHorizontalBar,
                    color: 'rgba(148, 163, 184, 0.25)',
                    tickLength: 0,
                },
            },
            y: {
                beginAtZero: !isHorizontalBar,
                border: { display: !isHorizontalBar, color: '#cbd5e1' },
                ticks: {
                    display: true,
                    autoSkip: false,
                    color: '#334155',
                    padding: 6,
                    precision: isHorizontalBar ? undefined : 0,
                    font: { size: isHorizontalBar ? 9.5 : 8, weight: isHorizontalBar ? '700' : '600' },
                },
                grid: {
                    display: !isHorizontalBar,
                    color: 'rgba(148, 163, 184, 0.25)',
                    tickLength: 0,
                },
            },
        }
        : undefined;

    const chartOptions = Object.assign({
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        layout: isHorizontalBar ? { padding: { top: 4, bottom: 2, left: 4, right: 44 } } : { padding: 4 },
        plugins: basePlugins,
        scales: baseScales,
        cutout: type === 'doughnut' ? (extraOptions.cutout || '60%') : undefined,
    }, extraOptions);

    if (extraOptions.plugins) {
        chartOptions.plugins = Object.assign({}, basePlugins, extraOptions.plugins);
    }
    if (extraOptions.scales && baseScales) {
        chartOptions.scales = Object.assign({}, baseScales, extraOptions.scales);
    }

    new ChartCtor(canvas, {
        type,
        data: {
            labels,
            datasets: [dataset],
        },
        options: chartOptions,
    });
}

function initDashboardModuleCharts(ChartCtor, modConfig) {
    if (!modConfig || !Array.isArray(modConfig.charts)) return;
    const matrices = modConfig.matrices || {};
    modConfig.charts.forEach((spec) => renderDashboardChart(ChartCtor, matrices, spec));
}

function initDashboardCharts() {
    const configEl = document.getElementById('matrices-chart-config');
    if (!configEl) return;

    const ChartCtor = window.Chart;
    if (!ChartCtor) {
        if (dashboardChartAttempts < 20) {
            dashboardChartAttempts += 1;
            window.setTimeout(initDashboardCharts, 75);
        }
        return;
    }

    let parsed;
    try {
        parsed = JSON.parse(configEl.textContent || '{}');
    } catch (_) {
        return;
    }

    ChartCtor.defaults.font.family = 'Cairo, sans-serif';
    ChartCtor.defaults.font.size = 11;
    if (window.ChartDataLabels && !window.__uasChartDataLabelsRegistered) {
        ChartCtor.register(window.ChartDataLabels);
        window.__uasChartDataLabelsRegistered = true;
    }

    const modules = Array.isArray(parsed.modules) ? parsed.modules : [];
    if (modules.length > 0) {
        modules.forEach((modConfig) => initDashboardModuleCharts(ChartCtor, modConfig));
        return;
    }

    const matrices = parsed.matrices || {};
    const horizontalOpts = { indexAxis: 'y', filterZeros: false };
    const statusPalette = ['#0d9488', '#0284c7', '#f59e0b', '#6366f1', '#ef4444', '#64748b', '#10b981', '#8b5cf6', '#ec4899'];
    const rankPalette = ['#0f766e', '#0d9488', '#14b8a6', '#2dd4bf', '#5eead4'];
    const bluePalette = ['#1d4ed8', '#2563eb', '#3b82f6', '#60a5fa', '#93c5fd'];
    const violetPalette = ['#4f46e5', '#6366f1', '#818cf8', '#a5b4fc', '#c7d2fe'];
    const genderTotal = (matrices.gender?.data || []).reduce((acc, v) => acc + Number(v || 0), 0);
    const legacySpecs = [
        {
            canvasId: 'chart-gender',
            type: 'doughnut',
            key: 'gender',
            color: ['#0f766e', '#0ea5e9', '#94a3b8'],
            options: {
                cutout: '62%',
                plugins: {
                    datalabels: { display: false },
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            boxWidth: 10,
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 10,
                            font: { size: 10, weight: 'bold' },
                            color: '#1e293b',
                            generateLabels: (chart) => {
                                const ds = chart.data.datasets[0] || {};
                                return (chart.data.labels || []).map((lbl, i) => {
                                    const val = Number((ds.data || [])[i] || 0);
                                    const pct = genderTotal > 0 ? ((val / genderTotal) * 100).toFixed(1) : '0.0';
                                    return {
                                        text: `${lbl}: ${val} (${pct}%)`,
                                        fillStyle: (ds.backgroundColor || [])[i] || '#94a3b8',
                                        strokeStyle: '#ffffff',
                                        lineWidth: 1,
                                        index: i,
                                    };
                                });
                            },
                        },
                    },
                },
            },
        },
        { canvasId: 'chart-rank', type: 'bar', key: 'ranks', color: rankPalette, options: horizontalOpts },
        { canvasId: 'chart-appointment', type: 'bar', key: 'position', color: bluePalette, options: horizontalOpts },
        { canvasId: 'chart-payroll', type: 'bar', key: 'payroll', color: ['#0284c7', '#0ea5e9', '#38bdf8'], options: horizontalOpts },
        { canvasId: 'chart-qualification', type: 'bar', key: 'qualifications', color: violetPalette, options: horizontalOpts },
        { canvasId: 'chart-academic', type: 'bar', key: 'academicStatus', color: statusPalette, options: horizontalOpts },
    ];
    legacySpecs.forEach((spec) => renderDashboardChart(ChartCtor, matrices, spec));
}

async function refreshDashboardLive() {
    const root = document.getElementById('dashboard-live-root');
    const liveUrl = root?.getAttribute('data-live-url');
    if (!root || !liveUrl || !window.UasRealtime) return;

    const u = new URL(liveUrl, window.location.origin);
    const currentParams = new URLSearchParams(window.location.search);
    if (currentParams.has('college_id')) {
        u.searchParams.set('college_id', currentParams.get('college_id'));
    }

    const data = await window.UasRealtime.fetchJson('dashboard:live', u.toString());
    if (!data || !data.ok || typeof data.html !== 'string') return;

    root.innerHTML = data.html;
    dashboardChartAttempts = 0;
    initDashboardCharts();
}

function renderAuditProgressList(container, rows) {
    container.innerHTML = '';
    if (!Array.isArray(rows) || rows.length === 0) {
        const empty = document.createElement('span');
        empty.className = 'text-center text-[10px] text-slate-400';
        empty.textContent = 'لا توجد أحداث مسجلة';
        container.appendChild(empty);
        return;
    }

    const rowMax = Math.max(1, ...rows.map((r) => Number(r?.count || 0)));
    rows.forEach((row) => {
        const count = Number(row?.count || 0);
        const name = String(row?.name || 'غير محدد');
        const width = Math.round((count / rowMax) * 1000) / 10;

        const item = document.createElement('div');

        const header = document.createElement('div');
        header.className = 'mb-1 flex items-center justify-between gap-2 text-[9px]';

        const labelEl = document.createElement('span');
        labelEl.className = 'truncate text-slate-600';
        labelEl.title = name;
        labelEl.textContent = name;

        const countEl = document.createElement('strong');
        countEl.className = 'shrink-0 font-mono text-slate-800';
        countEl.textContent = count.toLocaleString('en-US');

        header.appendChild(labelEl);
        header.appendChild(countEl);

        const track = document.createElement('div');
        track.className = 'h-1.5 overflow-hidden rounded-full bg-slate-100';

        const fill = document.createElement('div');
        fill.className = 'h-full rounded-full bg-primary';
        fill.style.width = `${width}%`;

        track.appendChild(fill);
        item.appendChild(header);
        item.appendChild(track);
        container.appendChild(item);
    });
}

async function refreshDashboardAuditLive() {
    const root = document.getElementById('dashboard-live-root');
    const liveAuditUrl = root?.getAttribute('data-live-audit-url');
    if (!root || !liveAuditUrl || !window.UasRealtime) return;

    const hasAuditSurface = Boolean(
        root.querySelector('[data-module-key="audit_logs"], [data-dashboard-panel="audit_logs"], #star1-container-audit_logs')
    );
    if (!hasAuditSurface) return;

    const isNonExecutiveWithAuditCharts = Boolean(
        root.querySelector('[data-dashboard-balanced-root] [data-dashboard-panel="audit_logs"], [data-dashboard-density="detailed"] #star1-container-audit_logs')
    );
    if (isNonExecutiveWithAuditCharts) {
        await refreshDashboardLive();
        return;
    }

    const u = new URL(liveAuditUrl, window.location.origin);
    const currentParams = new URLSearchParams(window.location.search);
    if (currentParams.has('college_id')) {
        u.searchParams.set('college_id', currentParams.get('college_id'));
    }

    const data = await window.UasRealtime.fetchJson('dashboard:audit-live', u.toString());
    if (!data || !data.ok || !data.enabled) return;

    const cards = data.cards || {};
    root.querySelectorAll('[data-module-key="audit_logs"][data-stat-key]').forEach((cardEl) => {
        const key = cardEl.getAttribute('data-stat-key');
        if (!key || cards[key] === undefined) return;
        const valEl = cardEl.querySelector('[data-stat-value]');
        if (valEl) {
            valEl.textContent = String(cards[key]);
        }
    });

    const panelTotalEl = root.querySelector('[data-panel-total="audit_logs"]');
    if (panelTotalEl && data.total_formatted !== undefined) {
        panelTotalEl.textContent = String(data.total_formatted);
    }

    const progressList = root.querySelector('[data-dashboard-panel="audit_logs"] [data-audit-progress-list]');
    if (progressList && Array.isArray(data.top_actions)) {
        renderAuditProgressList(progressList, data.top_actions);
    }
}

if (!window.__dashboardChartsBound) {
    window.__dashboardChartsBound = true;
    document.addEventListener('uas:page-load', () => {
        dashboardChartAttempts = 0;
        initDashboardCharts();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDashboardCharts, { once: true });
} else {
    initDashboardCharts();
}
