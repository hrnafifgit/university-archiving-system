/**
 * Reports workspace: A4 preview zoom/pinch, individual sidebar drawer & AJAX navigation,
 * custom column builder state, and Chart.js matrices renderer.
 */
let activeIndividualEmpId = null;
let activeIndividualFetchController = null;
let activeSidebarSearchController = null;
let individualMobileMode = 'a4';
let sidebarPage = 1;
let sidebarHasMore = false;
let sidebarLoadingMore = false;
let matrixChartAttempts = 0;

window.__reportCurrentZoom = window.__reportCurrentZoom || 1.0;
window.__reportZoomBoundEl = window.__reportZoomBoundEl || null;

function readJsonEl(id) {
    const el = document.getElementById(id);
    if (!el) return null;
    try {
        return JSON.parse(el.textContent || '{}');
    } catch (_) {
        return null;
    }
}

/* ======================================================
   A4 Zoom & Pinch Controls
====================================================== */
window.applyZoom = function (zoom, focalClient = null) {
    const paper = document.getElementById('a4-paper');
    const previewContainer = document.getElementById('report-preview-container');
    const zoomBadge = document.getElementById('zoom-percentage-badge');
    const nextZoom = Math.max(0.35, Math.min(zoom, 2.0));

    let anchor = null;
    if (paper && previewContainer && focalClient) {
        const paperRect = paper.getBoundingClientRect();
        if (paperRect.width > 0 && paperRect.height > 0) {
            anchor = {
                ratioX: (focalClient.x - paperRect.left) / paperRect.width,
                ratioY: (focalClient.y - paperRect.top) / paperRect.height,
                clientX: focalClient.x,
                clientY: focalClient.y,
            };
        }
    }

    window.__reportCurrentZoom = nextZoom;
    if (paper) {
        if ('zoom' in paper.style) {
            paper.style.zoom = nextZoom;
            paper.style.transform = '';
            paper.style.transformOrigin = '';
        } else {
            paper.style.transform = `scale(${nextZoom})`;
            paper.style.transformOrigin = 'top right';
        }
    }
    if (zoomBadge) {
        zoomBadge.textContent = `${Math.round(nextZoom * 100)}%`;
    }

    if (anchor && paper && previewContainer) {
        const newPaperRect = paper.getBoundingClientRect();
        const targetClientX = newPaperRect.left + anchor.ratioX * newPaperRect.width;
        const targetClientY = newPaperRect.top + anchor.ratioY * newPaperRect.height;
        previewContainer.scrollLeft += targetClientX - anchor.clientX;
        previewContainer.scrollTop += targetClientY - anchor.clientY;
    }
};

window.zoomStep = function (delta) {
    const previewContainer = document.getElementById('report-preview-container');
    let focal = null;
    if (previewContainer) {
        const rect = previewContainer.getBoundingClientRect();
        focal = { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
    }
    window.applyZoom(window.__reportCurrentZoom + delta, focal);
};

window.setZoom = function (val) {
    window.applyZoom(val);
};

window.fitToPage = function () {
    const previewContainer = document.getElementById('report-preview-container');
    if (previewContainer && previewContainer.clientWidth < 820 && previewContainer.clientWidth > 0) {
        const containerWidth = previewContainer.clientWidth - 16;
        const optimalZoom = Math.max(0.35, Math.min(0.95, containerWidth / 800));
        window.applyZoom(optimalZoom);
    } else {
        window.applyZoom(1.0);
    }
    if (previewContainer) {
        previewContainer.scrollTo({
            top: 0,
            left: 0,
            behavior: 'smooth',
        });
    }
};

window.initReportPreviewZoom = function (preserveZoom = false) {
    const previewContainer = document.getElementById('report-preview-container');
    const paper = document.getElementById('a4-paper');
    if (!previewContainer || !paper) return;

    if (preserveZoom) {
        window.applyZoom(window.__reportCurrentZoom || 1.0);
    } else {
        setTimeout(() => {
            if (previewContainer.clientWidth < 820 && previewContainer.clientWidth > 0) {
                window.fitToPage();
            } else {
                window.applyZoom(1.0);
            }
        }, 50);
    }

    if (window.__reportZoomBoundEl === previewContainer) return;
    window.__reportZoomBoundEl = previewContainer;

    let initialTouchDist = null;
    let pinchStartZoom = window.__reportCurrentZoom;

    const getTouchMidpoint = (t1, t2) => ({
        x: (t1.clientX + t2.clientX) / 2,
        y: (t1.clientY + t2.clientY) / 2,
    });

    previewContainer.addEventListener(
        'touchstart',
        (e) => {
            if (e.touches.length >= 2) {
                e.preventDefault();
                e.stopPropagation();
                initialTouchDist = Math.hypot(
                    e.touches[0].clientX - e.touches[1].clientX,
                    e.touches[0].clientY - e.touches[1].clientY,
                );
                pinchStartZoom = window.__reportCurrentZoom;
            }
        },
        { passive: false },
    );

    previewContainer.addEventListener(
        'touchmove',
        (e) => {
            if (e.touches.length >= 2) {
                e.preventDefault();
                e.stopPropagation();
                const currentDist = Math.hypot(
                    e.touches[0].clientX - e.touches[1].clientX,
                    e.touches[0].clientY - e.touches[1].clientY,
                );
                if (!initialTouchDist) {
                    initialTouchDist = currentDist;
                    pinchStartZoom = window.__reportCurrentZoom;
                    return;
                }
                const midpoint = getTouchMidpoint(e.touches[0], e.touches[1]);
                window.applyZoom(pinchStartZoom * (currentDist / initialTouchDist), midpoint);
            }
        },
        { passive: false },
    );

    ['touchend', 'touchcancel'].forEach((evtName) => {
        previewContainer.addEventListener(
            evtName,
            (e) => {
                if (e.touches.length < 2) initialTouchDist = null;
            },
            { passive: true },
        );
    });

    ['gesturestart', 'gesturechange'].forEach((evtName) => {
        previewContainer.addEventListener(
            evtName,
            (e) => {
                e.preventDefault();
                e.stopPropagation();
            },
            { passive: false },
        );
    });

    previewContainer.addEventListener(
        'wheel',
        (e) => {
            if (e.ctrlKey) {
                e.preventDefault();
                e.stopPropagation();
                const delta = e.deltaY < 0 ? 0.05 : -0.05;
                window.applyZoom(window.__reportCurrentZoom + delta, { x: e.clientX, y: e.clientY });
            }
        },
        { passive: false },
    );
};

window.toggleReportForm =
    window.toggleReportForm ||
    function () {
        document.getElementById('reportform-window')?.classList.toggle('hidden');
    };

function snapshotCanvasForPrint(canvas) {
    if (!canvas || !canvas.width || !canvas.height) return;
    try {
        const dataUrl = canvas.toDataURL('image/png', 1.0);
        if (!dataUrl || dataUrl === 'data:,') return;
        let img = canvas.nextElementSibling;
        if (!img || !img.classList || !img.classList.contains('print-chart-img')) {
            img = document.createElement('img');
            img.alt = '';
            img.className = 'print-chart-img';
            img.decoding = 'sync';
            canvas.parentNode?.insertBefore(img, canvas.nextSibling);
        }
        img.src = dataUrl;
        img.style.display = 'none';
        if (typeof img.decode === 'function') {
            img.decode().catch(() => {});
        }
    } catch (_) {}
}

function prepareChartsForPrint() {
    const root = document.getElementById('reports-workspace') || document.getElementById('star1-container');
    if (!root) return;

    root.querySelectorAll('canvas').forEach((canvas) => {
        if (!canvas.width || !canvas.height) return;
        try {
            snapshotCanvasForPrint(canvas);
            const img = canvas.nextElementSibling;
            if (img && img.classList?.contains('print-chart-img')) {
                canvas.dataset.prevDisplay = canvas.style.display || '';
                canvas.classList.add('print-chart-replaced');
                canvas.style.display = 'none';
                img.classList.add('print-chart-visible');
                img.style.display = 'block';
                img.style.width = '100%';
                img.style.height = '100%';
                img.style.objectFit = 'contain';
            }
        } catch (_) {}
    });
}

function cleanupPrintCharts() {
    document.querySelectorAll('.print-chart-img').forEach((img) => {
        img.classList.remove('print-chart-visible');
        img.style.display = 'none';
    });
    document.querySelectorAll('canvas.print-chart-replaced').forEach((canvas) => {
        canvas.classList.remove('print-chart-replaced');
        canvas.style.display = canvas.dataset.prevDisplay || '';
        delete canvas.dataset.prevDisplay;
    });
}

function checkAutoPrintReport() {
    const params = new URLSearchParams(window.location.search);
    if (params.get('print') === '1' && params.get('autoprint') === '1') {
        params.delete('autoprint');
        const cleanUrl = new URL(window.location.href);
        cleanUrl.search = params.toString();
        window.history.replaceState({}, '', cleanUrl.toString());

        const triggerPrint = () => {
            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    prepareChartsForPrint();
                    window.print();
                });
            });
        };

        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(triggerPrint).catch(triggerPrint);
        } else {
            setTimeout(triggerPrint, 200);
        }
    }
}

/* ======================================================
   Individual Report Sidebar & Mode Switcher
====================================================== */
window.openEmpDrawer = function () {
    const sb = document.getElementById('emp-sidebar');
    const bd = document.getElementById('emp-drawer-backdrop');
    const icon = document.getElementById('emp-drawer-icon');
    if (sb) {
        sb.classList.remove('translate-x-full');
        sb.classList.add('translate-x-0');
    }
    if (bd) bd.classList.remove('hidden');
    if (icon) icon.className = 'fa-solid fa-chevron-right text-2xs text-gold';
};

window.closeEmpDrawer = function () {
    const sb = document.getElementById('emp-sidebar');
    const bd = document.getElementById('emp-drawer-backdrop');
    const icon = document.getElementById('emp-drawer-icon');
    if (sb) {
        sb.classList.add('translate-x-full');
        sb.classList.remove('translate-x-0');
    }
    if (bd) bd.classList.add('hidden');
    if (icon) icon.className = 'fa-solid fa-chevron-left text-2xs text-emerald-200';
};

window.toggleEmpDrawer = function () {
    const sb = document.getElementById('emp-sidebar');
    if (!sb) return;
    if (sb.classList.contains('translate-x-full')) window.openEmpDrawer();
    else window.closeEmpDrawer();
};

function highlightSidebarEmployee(empId) {
    activeIndividualEmpId = empId || null;
    document.querySelectorAll('#emp-sidebar-list a[data-emp-link]').forEach((link) => {
        const isSelected = Boolean(empId) && link.getAttribute('data-emp-id') === empId;
        link.classList.toggle('bg-primary-surface', isSelected);
        link.classList.toggle('border-r-3', isSelected);
        link.classList.toggle('border-primary', isSelected);
        link.classList.toggle('font-bold', isSelected);
    });
}

window.loadIndividualEmployee = async function (empId, targetUrl, pushHistory = true) {
    const pane = document.getElementById('individual-preview-pane');
    if (!pane) {
        window.location.href = targetUrl;
        return;
    }

    highlightSidebarEmployee(empId);
    window.closeEmpDrawer();

    if (activeIndividualFetchController) activeIndividualFetchController.abort();
    activeIndividualFetchController = new AbortController();

    const fetchUrl = new URL(targetUrl, window.location.origin);
    fetchUrl.searchParams.set('type', 'individual');
    fetchUrl.searchParams.set('partial', 'preview');
    if (empId) fetchUrl.searchParams.set('employee_id', empId);

    pane.classList.add('opacity-60');

    try {
        const response = await fetch(fetchUrl.toString(), {
            method: 'GET',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            signal: activeIndividualFetchController.signal,
        });

        if (!response.ok) {
            window.location.href = targetUrl;
            return;
        }

        pane.innerHTML = await response.text();
        pane.classList.remove('opacity-60');

        const nextPreviewEl = document.getElementById('report-preview-container');
        const shouldPreserveZoom = Boolean(window.__reportZoomBoundEl && window.__reportZoomBoundEl === nextPreviewEl);
        window.initReportPreviewZoom(shouldPreserveZoom);

        if (pushHistory && window.history && typeof window.history.pushState === 'function') {
            window.history.pushState({ employeeId: empId }, '', targetUrl);
        }
    } catch (err) {
        if (err && err.name === 'AbortError') return;
        pane.classList.remove('opacity-60');
        window.location.href = targetUrl;
    }
};

async function refreshSidebarList(searchTerm, append = false) {
    const listEl = document.getElementById('emp-sidebar-list');
    const countEl = document.getElementById('emp-sidebar-count');
    const cfg = readJsonEl('individual-report-config');
    if (!listEl || !cfg?.reportsIndexUrl) return;

    if (!append) {
        sidebarPage = 1;
        if (activeSidebarSearchController) activeSidebarSearchController.abort();
        activeSidebarSearchController = new AbortController();
    }

    const url = new URL(cfg.reportsIndexUrl, window.location.origin);
    url.searchParams.set('type', 'individual');
    url.searchParams.set('partial', 'sidebar');
    url.searchParams.set('sidebar_page', String(sidebarPage));
    if (searchTerm.trim() !== '') url.searchParams.set('search_emp', searchTerm.trim());
    if (activeIndividualEmpId) url.searchParams.set('employee_id', activeIndividualEmpId);

    try {
        const res = await fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            signal: activeSidebarSearchController ? activeSidebarSearchController.signal : undefined,
        });
        if (!res.ok) return;
        const data = await res.json();
        if (append) {
            listEl.insertAdjacentHTML('beforeend', data.html || '');
        } else {
            listEl.innerHTML = data.html || '';
            listEl.scrollTop = 0;
        }
        sidebarHasMore = Boolean(data.has_more);
        const sidebarCapEl = document.getElementById('emp-sidebar-cap-banner');
        if (sidebarCapEl) {
            const textEl = sidebarCapEl.querySelector('[data-browse-cap-text]');
            if (textEl && data.browse_cap_message) textEl.textContent = data.browse_cap_message;
            sidebarCapEl.dataset.capReached = data.browse_cap_reached ? '1' : '0';
            sidebarCapEl.classList.toggle('hidden', !data.browse_cap_reached);
        }
        window.uasSetBrowseCapSearchState?.('#emp-sidebar-search-input', Boolean(data.browse_cap_reached), data.browse_cap_message || '');
        if (countEl && typeof data.count !== 'undefined') {
            countEl.textContent = data.count;
        }
    } catch (err) {
        if (err && err.name === 'AbortError') return;
    }
}

window.switchIndividualMode = function () {
    individualMobileMode = 'a4';
    window.__individualMobileMode = 'a4';
    const a4Wrap = document.getElementById('report-preview-container');
    const zoomBar = document.getElementById('ind-zoom-controls');

    if (a4Wrap) {
        a4Wrap.classList.remove('hidden');
        a4Wrap.classList.add('flex');
    }
    if (zoomBar) {
        zoomBar.classList.remove('hidden');
        zoomBar.classList.add('flex');
    }
    if (typeof window.fitToPage === 'function') {
        setTimeout(() => window.fitToPage(), 40);
    }
};

function initIndividualSidebar() {
    const cfg = readJsonEl('individual-report-config');
    if (cfg) {
        activeIndividualEmpId = cfg.employeeId ?? null;
        sidebarHasMore = Boolean(cfg.sidebarHasMore);
        sidebarPage = 1;

        const pane = document.getElementById('individual-preview-pane');
        const renderedEmployeeId = pane?.querySelector('#report-preview-container')?.dataset.employeeId;
        if (cfg.deferPreview && cfg.employeeId && pane && renderedEmployeeId !== String(cfg.employeeId) && pane.dataset.previewLoadingEmployeeId !== String(cfg.employeeId)) {
            const employeeLink = document.querySelector(`#emp-sidebar-list a[data-emp-id="${CSS.escape(String(cfg.employeeId))}"]`);
            const targetUrl = employeeLink?.href || `${cfg.reportsIndexUrl}?type=individual&employee_id=${encodeURIComponent(cfg.employeeId)}`;
            pane.dataset.previewLoadingEmployeeId = String(cfg.employeeId);
            window.loadIndividualEmployee(cfg.employeeId, targetUrl, false);
        }
    }

    const listEl = document.getElementById('emp-sidebar-list');
    const searchInput = document.getElementById('emp-sidebar-search-input');

    if (listEl && listEl.dataset.uasInit !== '1') {
        listEl.dataset.uasInit = '1';
        listEl.addEventListener('click', (e) => {
            const link = e.target.closest('a[data-emp-link]');
            if (!link) return;
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0) return;

            e.preventDefault();
            const empId = link.getAttribute('data-emp-id');
            if (empId && empId === activeIndividualEmpId) {
                window.closeEmpDrawer();
                return;
            }
            window.loadIndividualEmployee(empId, link.href, true);
        });

        listEl.addEventListener('scroll', async () => {
            if (!sidebarHasMore || sidebarLoadingMore) return;
            if (listEl.scrollTop + listEl.clientHeight >= listEl.scrollHeight - 60) {
                sidebarLoadingMore = true;
                sidebarPage += 1;
                try {
                    await refreshSidebarList(searchInput ? searchInput.value : '', true);
                } finally {
                    sidebarLoadingMore = false;
                }
            }
        });

        // إذا كانت القائمة أقصر من ارتفاع الحاوية مع وجود صفحات إضافية، يتم جلب الدفعة التالية تلقائياً
        if (sidebarHasMore && listEl.clientHeight > 0 && listEl.scrollHeight <= listEl.clientHeight + 40) {
            sidebarLoadingMore = true;
            sidebarPage += 1;
            refreshSidebarList(searchInput ? searchInput.value : '', true).finally(() => {
                sidebarLoadingMore = false;
            });
        }
    }

    const searchForm = document.getElementById('emp-sidebar-search-form');
    if (searchForm && searchInput && searchForm.dataset.uasInit !== '1') {
        searchForm.dataset.uasInit = '1';
        searchForm.addEventListener('submit', (e) => {
            e.preventDefault();
            refreshSidebarList(searchInput.value);
        });
    }
}

/* ======================================================
   Custom Report Column Selector
====================================================== */
window.updateColumnsCount = function () {
    const checked = document.querySelectorAll('.cb-col-check:checked').length;
    const badge = document.getElementById('custom-selected-count-badge');
    if (badge) badge.textContent = checked;
};

window.toggleCustomColGroup = function (btn) {
    const group = btn?.closest('[data-col-group]');
    if (!group) return;
    const checks = Array.from(group.querySelectorAll('.cb-col-check'));
    if (checks.length === 0) return;
    const shouldCheck = !checks.every(c => c.checked);
    checks.forEach(c => { c.checked = shouldCheck; });
    window.updateColumnsCount();
};

window.selectDefaultCustomColumns = function () {
    const defaults = new Set([
        'serial',
        'employee_number',
        'full_name_ar',
        'gender',
        'appointment_basis',
        'faculty',
        'dept',
        'academic_rank',
        'academic_status',
    ]);
    document.querySelectorAll('.cb-col-check').forEach(c => {
        c.checked = defaults.has(c.value);
    });
    window.updateColumnsCount();
};

window.toggleColumnsPanel = function () {
    const panel = document.getElementById('columns-selection-panel');
    const btn = document.getElementById('btn-toggle-columns');
    if (!panel) return;

    const isHidden = panel.classList.contains('hidden');
    panel.classList.toggle('hidden', !isHidden);
    if (btn) {
        btn.classList.toggle('bg-primary/10', isHidden);
        btn.classList.toggle('border-primary/40', isHidden);
        btn.classList.toggle('text-primary', isHidden);
    }
    localStorage.setItem('uas_custom_columns_collapsed', isHidden ? 'false' : 'true');
};

window.restoreCustomColumnsState = function () {
    const panel = document.getElementById('columns-selection-panel');
    const btn = document.getElementById('btn-toggle-columns');
    if (!panel) return;
    if (panel.dataset.defaultOpen === '1') {
        panel.classList.remove('hidden');
        if (btn) btn.classList.add('bg-primary/10', 'border-primary/40', 'text-primary');
    }
};

/* ======================================================
   Matrices Chart.js Builder
====================================================== */
function safeCreateChart(canvasId, config) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return null;
    try {
        window.Chart.getChart(canvas)?.destroy();
    } catch (e) {
        console.warn('Destroy error on ' + canvasId, e);
    }
    try {
        const mergedConfig = {
            ...config,
            options: {
                ...(config.options || {}),
                animation: false,
            },
        };
        const chart = new window.Chart(canvas, mergedConfig);
        // Pre-render & decode a static PNG snapshot so Edge/Chrome print preview always displays the chart on Ctrl+P.
        requestAnimationFrame(() => snapshotCanvasForPrint(canvas));
        return chart;
    } catch (e) {
        console.error('Create error on ' + canvasId, e);
        return null;
    }
}

function makeBarOptions(xTicksOverrides = {}) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        plugins: {
            legend: { display: false },
            datalabels: {
                anchor: 'end',
                align: 'top',
                offset: 2,
                clamp: true,
                clip: false,
                font: { weight: 'bold', size: 9 },
                color: '#000000',
                formatter: (val) => (Number(val) > 0 ? String(val) : ''),
            },
        },
        layout: { padding: { top: 22 } },
        scales: {
            y: {
                position: 'right',
                beginAtZero: true,
                grace: '18%',
                ticks: { font: { size: 8, weight: '600' }, color: '#000000', precision: 0 },
                grid: { color: '#9ca3af', lineWidth: 0.6 },
                border: { color: '#7f7f7f' },
            },
            x: {
                ticks: Object.assign({ font: { size: 8, weight: '700' }, color: '#000000', maxRotation: 35, minRotation: 0 }, xTicksOverrides),
                grid: { display: false },
                border: { color: '#7f7f7f' },
            },
        },
    };
}

function renderStar1Charts(m) {
    window.Chart.defaults.font.family = 'Cairo, sans-serif';
    window.Chart.defaults.font.size = 9;

    safeCreateChart('chart-gender', {
        type: 'pie',
        data: {
            labels: m.gender?.labels || [],
            datasets: [
                {
                    data: m.gender?.data || [],
                    backgroundColor: ['#4f81bd', '#c0504d', '#94a3b8'],
                    borderWidth: 1.5,
                    borderColor: '#ffffff',
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            plugins: {
                legend: {
                    position: 'right',
                    labels: { boxWidth: 10, padding: 6, font: { size: 9, weight: 'bold' } },
                },
                datalabels: {
                    color: '#ffffff',
                    font: { weight: 'bold', size: 10 },
                    formatter: (val) => (val > 0 ? val : ''),
                },
            },
        },
    });

    const star1Bars = [
        { id: 'chart-rank', key: 'ranks', color: '#c0504d', maxBarThickness: 26, ticks: {} },
        { id: 'chart-appointment', key: 'position', color: '#c0504d', maxBarThickness: 26, ticks: {} },
        {
            id: 'chart-payroll',
            key: 'payroll',
            color: '#c0504d',
            maxBarThickness: 24,
            ticks: { maxRotation: 35, font: { size: 8, weight: '600' } },
        },
        {
            id: 'chart-qualification',
            key: 'qualifications',
            color: '#c0504d',
            maxBarThickness: 24,
            ticks: { maxRotation: 40, font: { size: 7.5, weight: '600' } },
        },
        {
            id: 'chart-academic',
            key: 'academicStatus',
            color: '#c0504d',
            maxBarThickness: 22,
            ticks: { maxRotation: 50, font: { size: 7.5, weight: '600' }, autoSkip: false },
        },
    ];

    star1Bars.forEach(({ id, key, color, maxBarThickness, ticks }) => {
        safeCreateChart(id, {
            type: 'bar',
            data: {
                labels: m[key]?.labels || [],
                datasets: [{ data: m[key]?.data || [], backgroundColor: color, borderRadius: 0, maxBarThickness }],
            },
            options: makeBarOptions(ticks),
        });
    });
}

function renderStar2Charts(m) {
    window.Chart.defaults.font.family = 'Cairo, sans-serif';
    window.Chart.defaults.font.size = 9;

    const makeRightAxisBarOptions = (maxRotation) => ({
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        layout: { padding: { top: 22, left: 4, right: 4 } },
        plugins: {
            legend: { display: false },
            datalabels: {
                anchor: 'end',
                align: 'top',
                offset: 2,
                clamp: true,
                clip: false,
                font: { weight: 'bold', size: 8.5 },
                color: '#000000',
                formatter: (val) => (Number(val) > 0 ? String(val) : ''),
            },
        },
        scales: {
            x: {
                ticks: {
                    maxRotation,
                    minRotation: maxRotation > 45 ? 70 : 0,
                    font: { size: 7.5, weight: '700' },
                    color: '#000000',
                    autoSkip: false,
                },
                grid: { display: false },
                border: { color: '#7f7f7f' },
            },
            y: {
                position: 'right',
                beginAtZero: true,
                grace: '18%',
                ticks: { font: { size: 8.5, weight: '600' }, color: '#000000', precision: 0 },
                grid: { color: '#9ca3af', lineWidth: 0.6 },
                border: { color: '#7f7f7f' },
            },
        },
    });

    const singleBars = [
        { id: 'star2-chart-department', key: 'department', maxBarThickness: 14, maxRotation: 85 },
        { id: 'star2-chart-job-title', key: 'jobTitle', maxBarThickness: 14, maxRotation: 85 },
        { id: 'star2-chart-app-qual', key: 'appointmentQualification', maxBarThickness: 24, maxRotation: 25 },
        { id: 'star2-chart-entity', key: 'entity', maxBarThickness: 18, maxRotation: 80 },
    ];

    singleBars.forEach(({ id, key, maxBarThickness, maxRotation }) => {
        safeCreateChart(id, {
            type: 'bar',
            data: {
                labels: m[key]?.labels || [],
                datasets: [
                    {
                        data: m[key]?.data || [],
                        backgroundColor: '#c0504d',
                        borderRadius: 0,
                        maxBarThickness,
                    },
                ],
            },
            options: makeRightAxisBarOptions(maxRotation),
        });
    });

    const st = m.payrollAndCurrentStatus || {};
    safeCreateChart('star2-chart-status', {
        type: 'bar',
        data: {
            labels: st.labels || [],
            datasets: [
                {
                    label: 'الحالة ك راتب',
                    data: st.payroll_data || [],
                    backgroundColor: '#c0504d',
                    borderRadius: 0,
                    maxBarThickness: 16,
                },
                {
                    label: 'الوضع الحالي',
                    data: st.current_data || [],
                    backgroundColor: '#00b050',
                    borderRadius: 0,
                    maxBarThickness: 16,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            layout: { padding: { top: 16, left: 4, right: 4 } },
            plugins: {
                legend: { display: false },
                datalabels: {
                    anchor: 'end',
                    align: 'top',
                    offset: 1,
                    font: { weight: 'bold', size: 8 },
                    color: '#000000',
                    formatter: (val) => (val > 0 ? val : ''),
                },
            },
            scales: {
                x: {
                    ticks: { maxRotation: 30, font: { size: 7.5, weight: '700' }, color: '#000000', autoSkip: false },
                    grid: { display: false },
                    border: { color: '#7f7f7f' },
                },
                y: {
                    position: 'right',
                    beginAtZero: true,
                    ticks: { font: { size: 8.5, weight: '600' }, color: '#000000', precision: 0 },
                    grid: { color: '#9ca3af', lineWidth: 0.6 },
                    border: { color: '#7f7f7f' },
                },
            },
        },
    });

    safeCreateChart('star2-chart-gender', {
        type: 'pie',
        data: {
            labels: m.gender?.labels || [],
            datasets: [
                {
                    data: m.gender?.data || [],
                    backgroundColor: ['#4f81bd', '#c0504d', '#94a3b8'],
                    borderWidth: 1,
                    borderColor: '#ffffff',
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            plugins: {
                legend: {
                    position: 'left',
                    labels: { boxWidth: 8, padding: 6, font: { size: 9, weight: 'bold' }, color: '#000000' },
                },
                datalabels: {
                    color: '#000000',
                    font: { weight: 'bold', size: 10 },
                    formatter: (val) => (val > 0 ? val : ''),
                },
            },
        },
    });
}

function initMatricesCharts() {
    const cfg = readJsonEl('matrices-chart-config');
    if (!cfg) return;

    if (typeof window.Chart === 'undefined') {
        if (matrixChartAttempts < 50) {
            matrixChartAttempts++;
            setTimeout(initMatricesCharts, 50);
        }
        return;
    }

    if (typeof window.ChartDataLabels !== 'undefined' && !window.__uasChartDataLabelsRegistered) {
        try {
            window.Chart.register(window.ChartDataLabels);
            window.__uasChartDataLabelsRegistered = true;
        } catch (_) {}
    }

    if (cfg.matrixCode === 'star1') {
        renderStar1Charts(cfg.matrices || {});
    } else if (cfg.matrixCode === 'star2') {
        renderStar2Charts(cfg.matrices || {});
    } else {
        window.matrixChartInstance = safeCreateChart('chart-matrix-clustered', {
            type: 'bar',
            data: {
                labels: cfg.chartLabels || [],
                datasets: cfg.chartDatasets || [],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                layout: { padding: { top: 22 } },
                plugins: {
                    legend: {
                        position: 'left',
                        labels: { boxWidth: 12, font: { size: 10, weight: 'bold' }, padding: 8 },
                    },
                    datalabels: {
                        anchor: 'end',
                        align: 'top',
                        offset: 2,
                        clamp: true,
                        clip: false,
                        font: { weight: 'bold', size: 9 },
                        color: '#000000',
                        formatter: (val) => (Number(val) > 0 ? String(val) : ''),
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grace: '18%',
                        ticks: { precision: 0, font: { size: 10, weight: 'bold' } },
                        grid: { color: '#e2e8f0' },
                    },
                    x: {
                        ticks: { font: { size: 9, weight: 'bold' }, maxRotation: 45, minRotation: 20 },
                        grid: { display: false },
                    },
                },
            },
        });
    }
}

function initReportsWorkspace() {
    window.initReportPreviewZoom(false);
    checkAutoPrintReport();
    initIndividualSidebar();
    window.restoreCustomColumnsState();
    matrixChartAttempts = 0;
    initMatricesCharts();
}

if (!window.__reportsWorkspaceBound) {
    window.__reportsWorkspaceBound = true;
    window.addEventListener('beforeprint', prepareChartsForPrint);
    window.addEventListener('afterprint', cleanupPrintCharts);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && typeof window.closeEmpDrawer === 'function') {
            window.closeEmpDrawer();
        }
    });
    document.addEventListener('uas:page-load', initReportsWorkspace);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initReportsWorkspace, { once: true });
} else {
    initReportsWorkspace();
}
