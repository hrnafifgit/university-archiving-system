let dashboardChartAttempts = 0;

/** ألوان الرسوم حسب الوضع (نهاري / ليلي) */
function dashboardChartTheme(canvas) {
    // الأوراق الرسمية (لوحة star1 والمعاينات) تبقى بيضاء حتى في الوضع الليلي
    const onPaper = Boolean(canvas && canvas.closest('[id^="star1-container"], #report-preview-container, #a4-paper'));
    const isDark = !onPaper && document.documentElement.classList.contains('uas-dark');
    return isDark
        ? { label: '#e0e5df', circularLabel: '#ffffff', grid: '#2a352d', tick: '#949e95', surface: '#18201b' }
        : { label: '#172019', circularLabel: '#000000', grid: '#ecece5', tick: '#6f746c', surface: '#ffffff' };
}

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
    const theme = dashboardChartTheme(canvas);
    if (ChartCtor.defaults && ChartCtor.defaults.font) {
        ChartCtor.defaults.font.family = "'Cairo', 'Segoe UI', Tahoma, sans-serif";
    }

    const matrix = (matrices && matrices[chartSpec.key]) || {};
    const type = chartSpec.type || 'bar';
    const rawColor = chartSpec.color || '#17804f';
    const extraOptions = chartSpec.options || {};
    const isCircular = type === 'doughnut' || type === 'polarArea' || type === 'pie';
    const isHorizontalBar = type === 'bar' && extraOptions.indexAxis === 'y';
    const isLine = type === 'line';
    const isFilledLine = isLine && Boolean(extraOptions.fill);
    const labels = matrix.labels || [];
    const baseHex = Array.isArray(rawColor) ? rawColor[0] : rawColor;

    let backgroundColor = rawColor;
    if (isFilledLine) {
        backgroundColor = createAreaGradient(canvas, baseHex);
    } else if (type === 'bar' && Array.isArray(rawColor) && labels.length > 0) {
        backgroundColor = labels.map((_, idx) => rawColor[idx % rawColor.length]);
    }

    const dataset = {
        data: matrix.data || [],
        backgroundColor,
        borderColor: isCircular ? theme.surface : baseHex,
        borderWidth: isCircular ? 2 : (isLine ? 2.5 : 0),
        borderRadius: type === 'bar' ? 8 : undefined,
        maxBarThickness: type === 'bar' ? (isHorizontalBar ? 36 : 24) : undefined,
        fill: isFilledLine,
        tension: isLine ? (extraOptions.tension ?? 0.35) : undefined,
        pointRadius: isLine ? 3.5 : undefined,
        pointHoverRadius: isLine ? 5 : undefined,
        pointBackgroundColor: isLine ? theme.surface : undefined,
        pointBorderColor: isLine ? baseHex : undefined,
        pointBorderWidth: isLine ? 2 : undefined,
    };

    const basePlugins = {
        legend: { display: false },
        datalabels: {
            display: !isHorizontalBar,
            anchor: isCircular ? 'center' : 'end',
            align: isCircular ? 'center' : (extraOptions.indexAxis === 'y' ? 'end' : 'top'),
            color: isCircular ? theme.circularLabel : theme.label,
            font: { weight: 'bold', size: isCircular ? 16 : (isHorizontalBar ? 10 : 8) },
            clamp: true,
            formatter: (value) => (value > 0 ? value : ''),
        },
    };

    const baseScales = (type === 'bar' || isLine)
        ? {
            x: {
                beginAtZero: isHorizontalBar,
                ticks: { color: theme.tick, font: { size: isHorizontalBar ? 10 : 8, weight: '600' }, maxRotation: isHorizontalBar ? 0 : 35 },
                grid: { display: isHorizontalBar, color: theme.grid },
            },
            y: {
                beginAtZero: !isHorizontalBar,
                ticks: { color: theme.tick, display: !isHorizontalBar, precision: 0, font: { size: isHorizontalBar ? 10 : 8 } },
                grid: { display: !isHorizontalBar, color: theme.grid },
            },
        }
        : undefined;

    const chartOptions = Object.assign({
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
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
    const legacySpecs = [
        { canvasId: 'chart-gender', type: 'doughnut', key: 'gender', color: ['#17804f', '#0284c7', '#9da197'] },
        { canvasId: 'chart-rank', type: 'bar', key: 'ranks', color: ['#0e5638', '#17804f', '#0f766e', '#0284c7', '#4f46e5', '#d97706'] },
        { canvasId: 'chart-appointment', type: 'bar', key: 'position', color: ['#0f766e', '#0284c7', '#17804f', '#4f46e5', '#d97706'] },
        { canvasId: 'chart-payroll', type: 'bar', key: 'payroll', color: ['#17804f', '#0284c7', '#d97706', '#6f746c'] },
        { canvasId: 'chart-qualification', type: 'bar', key: 'qualifications', color: ['#4f46e5', '#0284c7', '#0f766e', '#17804f', '#d97706'] },
        { canvasId: 'chart-academic', type: 'bar', key: 'academicStatus', color: ['#17804f', '#0284c7', '#d97706', '#7c3aed', '#e11d48'], options: { indexAxis: 'y' } },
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
    // إعادة رسم المخططات عند تبديل الوضع الليلي/النهاري
    document.addEventListener('uas:theme-change', () => {
        dashboardChartAttempts = 0;
        initDashboardCharts();
    });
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
