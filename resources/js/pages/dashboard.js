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
        borderColor: isCircular ? '#ffffff' : baseHex,
        borderWidth: isCircular ? 2 : (isLine ? 2.5 : 0),
        borderRadius: type === 'bar' ? 8 : undefined,
        maxBarThickness: type === 'bar' ? (isHorizontalBar ? 36 : 24) : undefined,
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
        datalabels: {
            display: !isHorizontalBar,
            anchor: isCircular ? 'center' : 'end',
            align: isCircular ? 'center' : (extraOptions.indexAxis === 'y' ? 'end' : 'top'),
            color: isCircular ? '#000000' : '#0f172a',
            font: { weight: 'bold', size: isCircular ? 16 : (isHorizontalBar ? 10 : 8) },
            clamp: true,
            formatter: (value) => (value > 0 ? value : ''),
        },
    };

    const baseScales = (type === 'bar' || isLine)
        ? {
            x: {
                beginAtZero: isHorizontalBar,
                ticks: { font: { size: isHorizontalBar ? 10 : 8, weight: '600' }, maxRotation: isHorizontalBar ? 0 : 35 },
                grid: { display: isHorizontalBar, color: '#eef2f6' },
            },
            y: {
                beginAtZero: !isHorizontalBar,
                ticks: { display: !isHorizontalBar, precision: 0, font: { size: isHorizontalBar ? 10 : 8 } },
                grid: { display: !isHorizontalBar, color: '#eef2f6' },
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
        { canvasId: 'chart-gender', type: 'doughnut', key: 'gender', color: ['#15803d', '#0284c7', '#94a3b8'] },
        { canvasId: 'chart-rank', type: 'bar', key: 'ranks', color: ['#14532d', '#15803d', '#0f766e', '#0284c7', '#4f46e5', '#d97706'] },
        { canvasId: 'chart-appointment', type: 'bar', key: 'position', color: ['#0f766e', '#0284c7', '#15803d', '#4f46e5', '#d97706'] },
        { canvasId: 'chart-payroll', type: 'bar', key: 'payroll', color: ['#15803d', '#0284c7', '#d97706', '#64748b'] },
        { canvasId: 'chart-qualification', type: 'bar', key: 'qualifications', color: ['#4f46e5', '#0284c7', '#0f766e', '#15803d', '#d97706'] },
        { canvasId: 'chart-academic', type: 'bar', key: 'academicStatus', color: ['#15803d', '#0284c7', '#d97706', '#7c3aed', '#e11d48'], options: { indexAxis: 'y' } },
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

if (!window.__dashboardChartsBound) {
    window.__dashboardChartsBound = true;
    document.addEventListener('uas:page-load', () => {
        dashboardChartAttempts = 0;
        initDashboardCharts();
    });
    document.addEventListener('uas:rt:dashboard', () => {
        if (!document.getElementById('dashboard-live-root')) return;
        window.UasRealtime?.scheduleRefresh('dashboard-live', 750, refreshDashboardLive, {
            deferWhileHidden: true,
            deferWhileModal: true,
        });
    });
    document.addEventListener('uas:rt:change-requests', () => {
        if (!document.getElementById('dashboard-live-root')) return;
        window.UasRealtime?.scheduleRefresh('dashboard-live', 900, refreshDashboardLive, {
            deferWhileHidden: true,
            deferWhileModal: true,
        });
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDashboardCharts, { once: true });
} else {
    initDashboardCharts();
}
