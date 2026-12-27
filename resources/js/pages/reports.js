/**
 * Reports workspace: A4 preview zoom/pinch, individual sidebar drawer & AJAX navigation,
 * custom column builder state, and Chart.js matrices renderer.
 */
let activeIndividualEmpId = null;
let activeIndividualViewMode = 'statement';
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
   A4 Status Statement Smooth GPU Zoom Engine (60/120fps)
   - Only #a4-paper zooms via GPU translate3d() + scale()
   - Zero CSS `zoom` reflows during pinch / wheel gestures
   - Commits sizer width/height + scroll offset once on settle
====================================================== */
const REPORT_MIN_ZOOM = 0.08;
const REPORT_MAX_ZOOM = 2.5;
const A4_LANDSCAPE_MAX_WIDTH = 1122;
let zoomRafId = null;
let zoomWheelCommitTimer = null;
let zoomAnimTimer = null;
let lastZoomBadgeText = '';
let cachedPaperBaseW = 0;
let cachedPaperBaseH = 0;
let activeZoomGesture = null;

function isReportSheetCanvas(paper) {
    return Boolean(paper && paper.classList && paper.classList.contains('report-sheet-canvas'));
}

function isFluidLandscapeSheet(paper) {
    return Boolean(paper && paper.classList && paper.classList.contains('a4-landscape-fluid'));
}

function isEh1LandscapeSheet(paper) {
    return Boolean(paper && paper.classList && paper.classList.contains('a4-landscape-eh1'));
}

function isMatricesDesktopNative(paper) {
    return Boolean(
        paper
        && paper.classList
        && paper.classList.contains('matrices-desktop-native')
        && window.innerWidth >= 768
    );
}

function isMobileNativeTable(paper) {
    return Boolean(
        paper
        && paper.classList
        && paper.classList.contains('mobile-native-table')
        && window.innerWidth < 768
    );
}

function isNativeFlowMode(paper) {
    return isMatricesDesktopNative(paper) || isMobileNativeTable(paper);
}

function resetNativeFlowStyles(sizer, paper) {
    if (sizer) {
        sizer.classList.remove('is-gesturing');
        sizer.style.width = '';
        sizer.style.height = '';
    }
    if (paper) {
        paper.classList.remove('is-zoom-animating');
        paper.style.transform = '';
    }
    cachedPaperBaseW = 0;
    cachedPaperBaseH = 0;
    window.__reportCurrentZoom = 1.0;
    updateZoomBadge(1.0);
}

/**
 * Simple universal rule for all report tables:
 * if natural horizontal width exceeds A4 landscape width (1122px minus sheet padding),
 * rotate headers vertically to fit all columns on one A4 landscape page; otherwise keep horizontal.
 */
const A4_HORIZONTAL_MAX_COLS = 16;

function clearAutoVerticalHeaders(scope = document) {
    const root = scope instanceof Element ? scope : document;
    root.querySelectorAll('table.is-header-vertical, table.is-print-compact').forEach((table) => {
        table.classList.remove('is-header-vertical', 'is-print-compact');
    });
    root.querySelectorAll('#a4-paper.has-vertical-headers').forEach((paper) => {
        paper.classList.remove('has-vertical-headers');
    });
}

/**
 * Simple print-only rule for A4 landscape:
 * - Always apply compact horizontal cell sizing first (`.is-print-compact`).
 * - roster_19 keeps its calibrated 100% horizontal layout.
 * - Matrices (eh2..eh9) and custom_builder only rotate headers vertically
 *   when column count exceeds A4_HORIZONTAL_MAX_COLS (16).
 */
function applyAutoVerticalHeaders(scope = document) {
    if (window.innerWidth < 768) return;
    const root = scope instanceof Element ? scope : document;
    const tables = root.querySelectorAll(
        '#custom-builder-table, #matrix-table-container .matrix-table:not(.matrix-table-eh1)'
    );

    tables.forEach((table) => {
        if (!table || table.offsetParent === null) return;
        const paper = table.closest('#a4-paper.report-sheet-canvas');
        const colCount = table.id === 'custom-builder-table'
            ? table.querySelectorAll('thead tr:first-child th:not(.hidden)').length
            : table.querySelectorAll('thead tr:first-child th').length;
        const shouldBeVertical = colCount > A4_HORIZONTAL_MAX_COLS;

        table.classList.remove('is-header-vertical', 'is-print-compact');
        table.classList.add(shouldBeVertical ? 'is-header-vertical' : 'is-print-compact');
        if (paper) paper.classList.toggle('has-vertical-headers', shouldBeVertical);
    });
}

window.applyAutoVerticalHeaders = applyAutoVerticalHeaders;
window.clearAutoVerticalHeaders = clearAutoVerticalHeaders;

function clampZoom(val) {
    const n = Number(val);
    if (!Number.isFinite(n)) return 1.0;
    return Math.max(REPORT_MIN_ZOOM, Math.min(REPORT_MAX_ZOOM, n));
}

function getZoomElements() {
    const previewContainer = document.getElementById('report-preview-container');
    const sizer = document.getElementById('a4-zoom-sizer');
    const paper = document.getElementById('a4-paper');
    return { previewContainer, sizer, paper };
}

function measurePaperBase(paper, force = false) {
    if (!paper) return { w: 794, h: 1122 };
    if (force || cachedPaperBaseW <= 0 || cachedPaperBaseH <= 0) {
        const w = isReportSheetCanvas(paper) ? Math.max(paper.offsetWidth, paper.scrollWidth) : paper.offsetWidth;
        const h = isReportSheetCanvas(paper) ? Math.max(paper.offsetHeight, paper.scrollHeight) : paper.offsetHeight;
        if (w > 0) cachedPaperBaseW = w;
        if (h > 0) cachedPaperBaseH = h;
    }
    return {
        w: cachedPaperBaseW > 0 ? cachedPaperBaseW : 794,
        h: cachedPaperBaseH > 0 ? cachedPaperBaseH : 1122,
    };
}

window.refreshReportZoomSize = function () {
    const { previewContainer, sizer, paper } = getZoomElements();
    if (!previewContainer || !sizer || !paper || activeZoomGesture) return;
    if (isNativeFlowMode(paper)) {
        resetNativeFlowStyles(sizer, paper);
        return;
    }
    measurePaperBase(paper, true);
    syncSizerToZoom(sizer, paper, clampZoom(window.__reportCurrentZoom || 1.0));
};

function updateZoomBadge(zoom) {
    const text = `${Math.round(zoom * 100)}%`;
    if (text === lastZoomBadgeText) return;
    const zoomBadge = document.getElementById('zoom-percentage-badge');
    if (zoomBadge) {
        zoomBadge.textContent = text;
        lastZoomBadgeText = text;
    }
}

function cancelZoomTimers() {
    if (zoomRafId !== null) {
        cancelAnimationFrame(zoomRafId);
        zoomRafId = null;
    }
    if (zoomWheelCommitTimer !== null) {
        clearTimeout(zoomWheelCommitTimer);
        zoomWheelCommitTimer = null;
    }
    if (zoomAnimTimer !== null) {
        clearTimeout(zoomAnimTimer);
        zoomAnimTimer = null;
    }
}

function syncSizerToZoom(sizer, paper, zoom) {
    if (!sizer || !paper) return;
    const { w, h } = measurePaperBase(paper);
    sizer.style.width = `${Math.round(w * zoom)}px`;
    sizer.style.height = `${Math.round(h * zoom)}px`;
}

function scheduleGestureFrame(paper) {
    if (zoomRafId !== null) return;
    zoomRafId = requestAnimationFrame(() => {
        zoomRafId = null;
        if (!activeZoomGesture || !paper) return;
        const { tx, ty, zoom } = activeZoomGesture;
        paper.style.transform = `translate3d(${tx.toFixed(2)}px, ${ty.toFixed(2)}px, 0) scale(${zoom.toFixed(4)})`;
        updateZoomBadge(zoom);
    });
}

function commitActiveGesture(previewContainer, sizer, paper) {
    if (zoomRafId !== null) {
        cancelAnimationFrame(zoomRafId);
        zoomRafId = null;
    }
    if (zoomWheelCommitTimer !== null) {
        clearTimeout(zoomWheelCommitTimer);
        zoomWheelCommitTimer = null;
    }
    if (zoomAnimTimer !== null) {
        clearTimeout(zoomAnimTimer);
        zoomAnimTimer = null;
    }

    paper?.classList.remove('is-zoom-animating');
    sizer?.classList.remove('is-gesturing');
    const g = activeZoomGesture;
    if (!g || !previewContainer || !sizer || !paper) {
        activeZoomGesture = null;
        return;
    }

    const nextZoom = clampZoom(g.zoom);
    const { w: baseW } = measurePaperBase(paper);
    const desiredPaperLeft = g.startPaperRect.left + g.tx;
    const desiredPaperTop = g.startPaperRect.top + g.ty;

    window.__reportCurrentZoom = nextZoom;
    syncSizerToZoom(sizer, paper, nextZoom);
    paper.style.transform = `translate3d(0px, 0px, 0) scale(${nextZoom.toFixed(4)})`;
    updateZoomBadge(nextZoom);

    const committedRect = sizer.getBoundingClientRect();
    if (Math.round(baseW * nextZoom) <= previewContainer.clientWidth) {
        // When zoomed out narrower than viewport, always keep strictly centered
        previewContainer.scrollLeft = 0;
    } else {
        const dx = committedRect.left - desiredPaperLeft;
        if (Math.abs(dx) > 0.5) previewContainer.scrollLeft += dx;
    }
    const dy = committedRect.top - desiredPaperTop;
    if (Math.abs(dy) > 0.5) previewContainer.scrollTop += dy;

    activeZoomGesture = null;
}

window.applyZoom = function (zoom = 1.0, focalClient = null, animate = false) {
    const { previewContainer, sizer, paper } = getZoomElements();
    const nextZoom = clampZoom(zoom);

    if (!paper || !sizer || !previewContainer) {
        window.__reportCurrentZoom = nextZoom;
        updateZoomBadge(nextZoom);
        return;
    }

    if (isNativeFlowMode(paper)) {
        cancelZoomTimers();
        activeZoomGesture = null;
        resetNativeFlowStyles(sizer, paper);
        return;
    }

    if (activeZoomGesture) {
        commitActiveGesture(previewContainer, sizer, paper);
    }
    cancelZoomTimers();

    const prevZoom = clampZoom(window.__reportCurrentZoom || 1.0);
    const { w: baseW } = measurePaperBase(paper);

    if (!animate || Math.abs(nextZoom - prevZoom) < 0.002) {
        let anchor = null;
        if (focalClient && Math.round(baseW * nextZoom) > previewContainer.clientWidth) {
            const rect = sizer.getBoundingClientRect();
            anchor = {
                paperX: (focalClient.x - rect.left) / prevZoom,
                paperY: (focalClient.y - rect.top) / prevZoom,
                screenX: focalClient.x,
                screenY: focalClient.y,
            };
        }

        paper.classList.remove('is-zoom-animating');
        sizer.classList.remove('is-gesturing');
        window.__reportCurrentZoom = nextZoom;
        syncSizerToZoom(sizer, paper, nextZoom);
        paper.style.transform = `translate3d(0px, 0px, 0) scale(${nextZoom.toFixed(4)})`;
        updateZoomBadge(nextZoom);

        if (Math.round(baseW * nextZoom) <= previewContainer.clientWidth) {
            previewContainer.scrollLeft = 0;
        } else if (anchor) {
            const newRect = sizer.getBoundingClientRect();
            const dx = newRect.left - (anchor.screenX - anchor.paperX * nextZoom);
            const dy = newRect.top - (anchor.screenY - anchor.paperY * nextZoom);
            if (Math.abs(dx) > 0.5) previewContainer.scrollLeft += dx;
            if (Math.abs(dy) > 0.5) previewContainer.scrollTop += dy;
        }
        return;
    }

    const startRect = sizer.getBoundingClientRect();
    const cRect = previewContainer.getBoundingClientRect();
    const fitsHorizontally = Math.round(baseW * nextZoom) <= previewContainer.clientWidth;
    const focusX = focalClient ? focalClient.x : cRect.left + cRect.width / 2;
    const focusY = focalClient ? focalClient.y : cRect.top + cRect.height / 2;
    const paperX = (focusX - startRect.left) / prevZoom;
    const paperY = (focusY - startRect.top) / prevZoom;
    const targetLeftWhenCentered = cRect.left + (cRect.width - baseW * nextZoom) / 2;
    const tx = fitsHorizontally
        ? (targetLeftWhenCentered - startRect.left)
        : (focusX - startRect.left - paperX * nextZoom);
    const ty = focusY - startRect.top - paperY * nextZoom;

    activeZoomGesture = {
        startZoom: prevZoom,
        startPaperRect: startRect,
        paperX,
        paperY,
        tx,
        ty,
        zoom: nextZoom,
    };

    updateZoomBadge(nextZoom);
    sizer.classList.add('is-gesturing');
    paper.classList.add('is-zoom-animating');
    paper.style.transform = `translate3d(${tx.toFixed(2)}px, ${ty.toFixed(2)}px, 0) scale(${nextZoom.toFixed(4)})`;

    zoomAnimTimer = setTimeout(() => {
        commitActiveGesture(previewContainer, sizer, paper);
    }, 175);
};

window.zoomStep = function (delta) {
    const { previewContainer } = getZoomElements();
    if (!previewContainer) return;
    const rect = previewContainer.getBoundingClientRect();
    const focal = { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 };
    const baseZoom = activeZoomGesture ? activeZoomGesture.zoom : (window.__reportCurrentZoom || 1.0);
    const step = (delta < 0 && baseZoom <= 0.45) || (delta > 0 && baseZoom < 0.4) ? delta * 0.5 : delta;
    window.applyZoom(baseZoom + step, focal, true);
};

window.setZoom = function (val = 1.0) {
    window.applyZoom(val, null, true);
};

window.fitToPage = function () {
    const { previewContainer, sizer, paper } = getZoomElements();
    if (previewContainer && sizer && paper && isNativeFlowMode(paper)) {
        resetNativeFlowStyles(sizer, paper);
        return;
    }
    if (previewContainer && sizer && paper && previewContainer.clientWidth > 0) {
        const { w } = measurePaperBase(paper, true);
        const pad = window.innerWidth < 640 ? 16 : 24;
        const available = Math.max(120, previewContainer.clientWidth - pad);
        const target = available < w ? clampZoom(available / w) : 1.0;
        window.applyZoom(target, null, false);
        previewContainer.scrollTo({ top: 0, left: 0, behavior: 'auto' });
    } else {
        window.applyZoom(1.0, null, false);
    }
};

function scrollToRtlStart(previewContainer, paper) {
    if (!previewContainer || !isReportSheetCanvas(paper)) return;
    if (previewContainer.scrollWidth > previewContainer.clientWidth) {
        previewContainer.scrollLeft = Math.max(0, previewContainer.scrollWidth - previewContainer.clientWidth);
    }
}

window.initReportPreviewZoom = function (preserveZoom = false) {
    const { previewContainer, sizer, paper } = getZoomElements();
    if (!previewContainer || !sizer || !paper) return;

    cancelZoomTimers();
    activeZoomGesture = null;
    lastZoomBadgeText = '';

    if (isNativeFlowMode(paper)) {
        resetNativeFlowStyles(sizer, paper);
        return;
    }

    measurePaperBase(paper, true);

    if (preserveZoom) {
        window.applyZoom(window.__reportCurrentZoom || 1.0, null, false);
    } else {
        requestAnimationFrame(() => {
            if (isReportSheetCanvas(paper)) {
                const isMatricesDesktop = paper.classList.contains('matrices-desktop-sheet');
                const paperW = measurePaperBase(paper, true).w;
                const isMobile = window.innerWidth < 768;
                if (isMatricesDesktop && previewContainer.clientWidth > 0 && previewContainer.clientWidth < paperW + 24 && (isMobile || !isFluidLandscapeSheet(paper))) {
                    window.fitToPage();
                } else {
                    const autoFitThreshold = isEh1LandscapeSheet(paper) ? 1304 : 1146;
                    if (!isFluidLandscapeSheet(paper) && previewContainer.clientWidth > 0 && previewContainer.clientWidth < autoFitThreshold) {
                        window.fitToPage();
                    } else {
                        window.applyZoom(1.0, null, false);
                        scrollToRtlStart(previewContainer, paper);
                    }
                }
            } else if (previewContainer.clientWidth > 0 && previewContainer.clientWidth < 830) {
                window.fitToPage();
            } else {
                window.applyZoom(1.0, null, false);
            }
        });
    }

    // Re-sync sizer height once webfonts finish loading (prevents short scroll height)
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(() => {
            const current = getZoomElements();
            if (current.paper !== paper || activeZoomGesture) return;
            const wasAtLeftEdge = previewContainer.scrollLeft <= 1;
            measurePaperBase(paper, true);
            syncSizerToZoom(sizer, paper, clampZoom(window.__reportCurrentZoom || 1.0));
            if (!preserveZoom && wasAtLeftEdge && isReportSheetCanvas(paper)) {
                scrollToRtlStart(previewContainer, paper);
            }
        }).catch(() => {});
    }

    if (window.__reportZoomBoundEl === previewContainer) return;
    window.__reportZoomBoundEl = previewContainer;

    let pinchStartDist = 0;

    const getMidpoint = (t1, t2) => ({
        x: (t1.clientX + t2.clientX) / 2,
        y: (t1.clientY + t2.clientY) / 2,
    });

    const beginGestureAt = (focalX, focalY) => {
        const cur = getZoomElements();
        if (!cur.previewContainer || !cur.sizer || !cur.paper) return null;
        if (zoomAnimTimer !== null) {
            clearTimeout(zoomAnimTimer);
            zoomAnimTimer = null;
            commitActiveGesture(cur.previewContainer, cur.sizer, cur.paper);
        }
        cur.paper.classList.remove('is-zoom-animating');

        const startZoom = activeZoomGesture ? activeZoomGesture.zoom : clampZoom(window.__reportCurrentZoom || 1.0);
        if (activeZoomGesture) {
            // Re-anchor smoothly inside ongoing wheel burst without reflowing sizer
            const g = activeZoomGesture;
            const curPaperLeft = g.startPaperRect.left + g.tx;
            const curPaperTop = g.startPaperRect.top + g.ty;
            g.paperX = (focalX - curPaperLeft) / startZoom;
            g.paperY = (focalY - curPaperTop) / startZoom;
            g.startZoom = startZoom;
            return g;
        }

        measurePaperBase(cur.paper);
        const startPaperRect = cur.sizer.getBoundingClientRect();
        cur.sizer.classList.add('is-gesturing');
        activeZoomGesture = {
            startZoom,
            startPaperRect,
            paperX: (focalX - startPaperRect.left) / startZoom,
            paperY: (focalY - startPaperRect.top) / startZoom,
            tx: 0,
            ty: 0,
            zoom: startZoom,
        };
        return activeZoomGesture;
    };

    const onPinchMove = (e) => {
        if (!e.touches || e.touches.length < 2 || !activeZoomGesture || pinchStartDist <= 0) return;
        e.preventDefault();
        e.stopPropagation();

        const dist = Math.hypot(
            e.touches[0].clientX - e.touches[1].clientX,
            e.touches[0].clientY - e.touches[1].clientY,
        );
        const mid = getMidpoint(e.touches[0], e.touches[1]);
        const g = activeZoomGesture;
        const nextZoom = clampZoom(g.startZoom * (dist / pinchStartDist));

        g.zoom = nextZoom;
        g.tx = mid.x - g.startPaperRect.left - g.paperX * nextZoom;
        g.ty = mid.y - g.startPaperRect.top - g.paperY * nextZoom;

        const cur = getZoomElements();
        scheduleGestureFrame(cur.paper);
    };

    const onPinchEnd = (e) => {
        if (!e.touches || e.touches.length < 2) {
            pinchStartDist = 0;
            previewContainer.removeEventListener('touchmove', onPinchMove);
            const cur = getZoomElements();
            if (cur.previewContainer && cur.sizer && cur.paper) {
                commitActiveGesture(cur.previewContainer, cur.sizer, cur.paper);
            }
        }
    };

    // Only attach non-passive touchmove when TWO fingers are actually down (zero cost for 1-finger scroll!)
    previewContainer.addEventListener(
        'touchstart',
        (e) => {
            if (!e.touches || e.touches.length < 2) return;
            const cur = getZoomElements();
            if (!cur.previewContainer || !cur.sizer || !cur.paper || isNativeFlowMode(cur.paper)) return;
            if (activeZoomGesture) {
                commitActiveGesture(cur.previewContainer, cur.sizer, cur.paper);
            }
            const mid = getMidpoint(e.touches[0], e.touches[1]);
            pinchStartDist = Math.hypot(
                e.touches[0].clientX - e.touches[1].clientX,
                e.touches[0].clientY - e.touches[1].clientY,
            );
            beginGestureAt(mid.x, mid.y);
            previewContainer.addEventListener('touchmove', onPinchMove, { passive: false });
        },
        { passive: true },
    );

    previewContainer.addEventListener('touchend', onPinchEnd, { passive: true });
    previewContainer.addEventListener('touchcancel', onPinchEnd, { passive: true });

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
            if (!(e.ctrlKey || e.metaKey)) return;
            const cur = getZoomElements();
            if (!cur.paper || isNativeFlowMode(cur.paper)) return;
            e.preventDefault();
            e.stopPropagation();

            const g = beginGestureAt(e.clientX, e.clientY);
            if (!g) return;

            const factor = Math.exp(-Math.max(-120, Math.min(120, e.deltaY)) * 0.0028);
            const nextZoom = clampZoom(g.zoom * factor);

            g.zoom = nextZoom;
            g.tx = (e.clientX - g.paperX * nextZoom) - g.startPaperRect.left;
            g.ty = (e.clientY - g.paperY * nextZoom) - g.startPaperRect.top;

            scheduleGestureFrame(cur.paper);

            if (zoomWheelCommitTimer !== null) clearTimeout(zoomWheelCommitTimer);
            zoomWheelCommitTimer = setTimeout(() => {
                zoomWheelCommitTimer = null;
                const done = getZoomElements();
                if (done.previewContainer && done.sizer && done.paper) {
                    commitActiveGesture(done.previewContainer, done.sizer, done.paper);
                }
            }, 120);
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
                    if (window.uasIsPrintLocked?.()) return;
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
    if (activeIndividualViewMode === 'id_card') {
        fetchUrl.searchParams.set('view', 'id_card');
    } else {
        fetchUrl.searchParams.delete('view');
    }

    const historyUrl = new URL(targetUrl, window.location.origin);
    historyUrl.searchParams.set('type', 'individual');
    if (empId) historyUrl.searchParams.set('employee_id', empId);
    if (activeIndividualViewMode === 'id_card') {
        historyUrl.searchParams.set('view', 'id_card');
    } else {
        historyUrl.searchParams.delete('view');
    }
    historyUrl.searchParams.delete('partial');

    pane.classList.add('opacity-60');

    try {
        const response = await fetch(fetchUrl.toString(), {
            method: 'GET',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            signal: activeIndividualFetchController.signal,
        });

        if (!response.ok) {
            window.location.href = historyUrl.toString();
            return;
        }

        pane.innerHTML = await response.text();
        pane.classList.remove('opacity-60');

        const nextPreviewEl = document.getElementById('report-preview-container');
        const shouldPreserveZoom = Boolean(window.__reportZoomBoundEl && window.__reportZoomBoundEl === nextPreviewEl);
        window.initReportPreviewZoom(shouldPreserveZoom);

        if (pushHistory && window.history && typeof window.history.pushState === 'function') {
            window.history.pushState({ employeeId: empId, viewMode: activeIndividualViewMode }, '', historyUrl.toString());
        }
    } catch (err) {
        if (err && err.name === 'AbortError') return;
        pane.classList.remove('opacity-60');
        window.location.href = historyUrl.toString();
    }
};

window.switchIndividualViewMode = function (mode) {
    const nextMode = mode === 'id_card' ? 'id_card' : 'statement';
    if (activeIndividualViewMode === nextMode) return;
    activeIndividualViewMode = nextMode;

    const cfg = readJsonEl('individual-report-config');
    const baseUrl = cfg?.reportsIndexUrl || window.location.pathname;
    const empId = activeIndividualEmpId || cfg?.employeeId;
    if (!empId) return;

    const targetUrl = new URL(baseUrl, window.location.origin);
    targetUrl.searchParams.set('type', 'individual');
    targetUrl.searchParams.set('employee_id', empId);
    if (nextMode === 'id_card') {
        targetUrl.searchParams.set('view', 'id_card');
    }

    // Update sidebar links to keep selected view mode when clicking another employee
    document.querySelectorAll('#emp-sidebar-list a[data-emp-link]').forEach((link) => {
        try {
            const u = new URL(link.href, window.location.origin);
            if (nextMode === 'id_card') u.searchParams.set('view', 'id_card');
            else u.searchParams.delete('view');
            link.href = u.toString();
        } catch (_) {}
    });

    window.loadIndividualEmployee(empId, targetUrl.toString(), true);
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
    if (activeIndividualViewMode === 'id_card') url.searchParams.set('view', 'id_card');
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
        activeIndividualViewMode = cfg.previewMode === 'id_card' ? 'id_card' : 'statement';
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
   Custom Report Top Checkbox Column Selector & Filter Controls
   - Checkboxes at top immediately toggle column visibility in place
   - Only checked columns are rendered, printed, and exported
====================================================== */
function submitCustomBuilderForm() {
    const form = document.getElementById('custom-builder-form');
    if (!form) return;
    if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
    } else {
        form.submit();
    }
}

function getSelectedCustomColumns() {
    const checkboxes = Array.from(document.querySelectorAll('[data-custom-col-checkbox]'));
    return checkboxes
        .filter((cb) => cb instanceof HTMLInputElement && cb.checked)
        .map((cb) => cb.value)
        .filter(Boolean);
}

function syncHiddenColumnInputs(container, selectedList, markHiddenAttr = false) {
    if (!container) return;
    container.innerHTML = '';
    selectedList.forEach((colKey) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'columns[]';
        input.value = colKey;
        if (markHiddenAttr) {
            input.setAttribute('data-custom-hidden-column', '');
        }
        container.appendChild(input);
    });
}

function syncSelectedColumnsToUrls(selectedList) {
    const applyParams = (url) => {
        url.searchParams.delete('masked');
        url.searchParams.delete('columns[]');
        url.searchParams.delete('columns');
        selectedList.forEach((colKey) => {
            url.searchParams.append('columns[]', colKey);
        });
    };

    try {
        const url = new URL(window.location.href);
        applyParams(url);
        window.history.replaceState(window.history.state, '', url.toString());
    } catch (_) {}

    document.querySelectorAll('[data-print-url]').forEach((btn) => {
        const rawPrintUrl = btn.getAttribute('data-print-url');
        if (!rawPrintUrl) return;
        try {
            const pUrl = new URL(rawPrintUrl, window.location.origin);
            applyParams(pUrl);
            btn.setAttribute('data-print-url', pUrl.toString());
        } catch (_) {}
    });

    document.querySelectorAll('[data-custom-export-sync]').forEach((link) => {
        const rawHref = link.getAttribute('href');
        if (!rawHref) return;
        try {
            const eUrl = new URL(rawHref, window.location.origin);
            applyParams(eUrl);
            link.setAttribute('href', eUrl.toString());
        } catch (_) {}
    });
}

function applyCustomColumnsSelection(selectedList, updateUrl = true) {
    const checkboxes = Array.from(document.querySelectorAll('[data-custom-col-checkbox]'));
    if (checkboxes.length === 0) return;

    const availableKeys = checkboxes.map((cb) => cb.value).filter(Boolean);
    const allowedSet = new Set(availableKeys);
    const normalized = Array.from(new Set(selectedList.filter((k) => allowedSet.has(k))));
    if (normalized.length === 0) return;

    const selectedSet = new Set(normalized);

    checkboxes.forEach((cb) => {
        const isChecked = selectedSet.has(cb.value);
        cb.checked = isChecked;
        const chip = cb.closest('[data-custom-col-chip]');
        if (chip) {
            chip.classList.toggle('bg-primary-surface', isChecked);
            chip.classList.toggle('border-primary/40', isChecked);
            chip.classList.toggle('text-primary', isChecked);
            chip.classList.toggle('bg-slate-50', !isChecked);
            chip.classList.toggle('border-slate-200', !isChecked);
            chip.classList.toggle('text-slate-600', !isChecked);
            chip.classList.toggle('hover:bg-slate-100', !isChecked);
        }
    });

    const countEl = document.getElementById('custom-selected-cols-count');
    if (countEl) {
        countEl.textContent = `${normalized.length} / ${availableKeys.length}`;
    }

    document.querySelectorAll('[data-custom-col-group-panel]').forEach((panel) => {
        const groupKey = panel.getAttribute('data-custom-col-group-panel') || '';
        const groupChecks = Array.from(panel.querySelectorAll('[data-custom-col-checkbox]'));
        const checkedCount = groupChecks.filter((cb) => cb.checked).length;
        const badge = document.querySelector(`[data-custom-col-group-count="${CSS.escape(groupKey)}"]`);
        if (badge) {
            badge.textContent = `${checkedCount}/${groupChecks.length}`;
            const tab = document.querySelector(`[data-custom-col-group-tab="${CSS.escape(groupKey)}"]`);
            const isTabActive = tab?.getAttribute('aria-selected') === 'true';
            badge.classList.toggle('bg-white/20', isTabActive);
            badge.classList.toggle('text-white', isTabActive);
            badge.classList.toggle('bg-primary/10', !isTabActive && checkedCount > 0);
            badge.classList.toggle('text-primary', !isTabActive && checkedCount > 0);
            badge.classList.toggle('bg-slate-200/80', !isTabActive && checkedCount === 0);
            badge.classList.toggle('text-slate-500', !isTabActive && checkedCount === 0);
        }
    });

    syncHiddenColumnInputs(document.getElementById('custom-builder-columns-hidden'), normalized, true);
    syncHiddenColumnInputs(document.querySelector('#subnav-search-form [data-custom-search-columns]'), normalized, false);

    document.querySelectorAll('#custom-builder-table th[data-col-key]').forEach((th) => {
        th.classList.toggle('hidden', !selectedSet.has(th.getAttribute('data-col-key') || ''));
    });

    document.querySelectorAll('#custom-builder-tbody td[data-col-key]').forEach((td) => {
        td.classList.toggle('hidden', !selectedSet.has(td.getAttribute('data-col-key') || ''));
    });

    if (updateUrl) {
        syncSelectedColumnsToUrls(normalized);
    }

    window.refreshReportZoomSize?.();
}

window.clearCustomFilter = function (filterName) {
    if (!filterName) return;
    const form = document.getElementById('custom-builder-form');
    if (!form) return;

    form.querySelectorAll(`[data-custom-hidden-filter="${CSS.escape(filterName)}"]`).forEach((el) => {
        el.value = '';
    });
    document.querySelectorAll(`[data-excel-filter][data-filter-form="custom-builder-form"][data-filter-name="${CSS.escape(filterName)}"] [data-excel-filter-input]`).forEach((el) => {
        el.value = '';
    });

    submitCustomBuilderForm();
};

window.clearAllCustomFilters = function () {
    const form = document.getElementById('custom-builder-form');
    if (!form) return;

    form.querySelectorAll('[data-custom-hidden-filter]').forEach((el) => {
        el.value = '';
    });
    document.querySelectorAll('[data-excel-filter][data-filter-form="custom-builder-form"] [data-excel-filter-input]').forEach((el) => {
        el.value = '';
    });

    submitCustomBuilderForm();
};

window.restoreCustomColumnsState = function () {
    if (document.getElementById('custom-builder-table') && document.querySelector('[data-custom-col-checkbox]')) {
        applyCustomColumnsSelection(getSelectedCustomColumns(), false);
    }
};

function bindCustomHeaderMenus() {
    if (window.__uasCustomColMenusBound) return;
    window.__uasCustomColMenusBound = true;

    document.addEventListener('uas:infinite-appended', () => {
        if (document.getElementById('custom-builder-table') && document.querySelector('[data-custom-col-checkbox]')) {
            applyCustomColumnsSelection(getSelectedCustomColumns(), false);
            return;
        }
        window.refreshReportZoomSize?.();
    });

    let lastIsDesktopViewport = window.innerWidth >= 768;
    window.addEventListener('resize', () => {
        const isDesktopViewport = window.innerWidth >= 768;
        const { paper } = getZoomElements();
        if (isDesktopViewport !== lastIsDesktopViewport && (paper?.classList.contains('matrices-desktop-native') || paper?.classList.contains('mobile-native-table'))) {
            lastIsDesktopViewport = isDesktopViewport;
            window.initReportPreviewZoom(false);
            if (window.matrixChartInstance && typeof window.matrixChartInstance.resize === 'function') {
                requestAnimationFrame(() => window.matrixChartInstance.resize());
            }
            return;
        }
        lastIsDesktopViewport = isDesktopViewport;
        window.refreshReportZoomSize?.();
    }, { passive: true });

    document.addEventListener('change', (e) => {
        const target = e.target;
        if (!(target instanceof HTMLInputElement) || !target.matches('[data-custom-col-checkbox]')) return;
        const selected = getSelectedCustomColumns();
        if (selected.length === 0) {
            target.checked = true;
            return;
        }
        applyCustomColumnsSelection(selected, true);
    });

    document.addEventListener('click', (e) => {
        const target = e.target instanceof Element ? e.target : null;
        if (!target) return;

        const groupTab = target.closest('[data-custom-col-group-tab]');
        if (groupTab) {
            e.preventDefault();
            const groupKey = groupTab.getAttribute('data-custom-col-group-tab') || '';
            const wasActive = groupTab.getAttribute('aria-selected') === 'true';

            document.querySelectorAll('[data-custom-col-group-tab]').forEach((tab) => {
                const key = tab.getAttribute('data-custom-col-group-tab') || '';
                const isActive = !wasActive && key === groupKey;
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                tab.setAttribute('aria-expanded', isActive ? 'true' : 'false');
                tab.classList.toggle('bg-primary', isActive);
                tab.classList.toggle('border-primary', isActive);
                tab.classList.toggle('text-white', isActive);
                tab.classList.toggle('shadow-2xs', isActive);
                tab.classList.toggle('bg-slate-50', !isActive);
                tab.classList.toggle('border-slate-200', !isActive);
                tab.classList.toggle('text-slate-700', !isActive);
                tab.classList.toggle('hover:bg-slate-100', !isActive);

                const panel = document.querySelector(`[data-custom-col-group-panel="${CSS.escape(key)}"]`);
                if (panel) {
                    panel.classList.toggle('hidden', !isActive);
                }

                const badge = tab.querySelector('[data-custom-col-group-count]');
                if (badge) {
                    const countText = (badge.textContent || '').trim();
                    const hasSelected = !countText.startsWith('0/');
                    badge.classList.toggle('bg-white/20', isActive);
                    badge.classList.toggle('text-white', isActive);
                    badge.classList.toggle('bg-primary/10', !isActive && hasSelected);
                    badge.classList.toggle('text-primary', !isActive && hasSelected);
                    badge.classList.toggle('bg-slate-200/80', !isActive && !hasSelected);
                    badge.classList.toggle('text-slate-500', !isActive && !hasSelected);
                }
            });
            return;
        }

        if (target.closest('[data-custom-cols-select-all]')) {
            e.preventDefault();
            const allKeys = Array.from(document.querySelectorAll('[data-custom-col-checkbox]'))
                .map((cb) => cb.value)
                .filter(Boolean);
            applyCustomColumnsSelection(allKeys, true);
            return;
        }

        if (target.closest('[data-custom-cols-reset-default]')) {
            e.preventDefault();
            const bar = document.getElementById('custom-columns-selector-bar');
            const defaults = (bar?.getAttribute('data-default-columns') || '')
                .split(',')
                .map((k) => k.trim())
                .filter(Boolean);
            if (defaults.length > 0) {
                applyCustomColumnsSelection(defaults, true);
            }
        }
    });
}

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
            datalabels: { display: false },
        },
        layout: { padding: { top: 8 } },
        scales: {
            y: {
                position: 'right',
                beginAtZero: true,
                grace: '12%',
                ticks: { font: { size: 8, weight: '600' }, color: '#3d433c', precision: 0 },
                grid: { color: '#e3e3dc', lineWidth: 0.7 },
                border: { color: '#d0d0c6' },
            },
            x: {
                ticks: Object.assign({ font: { size: 8, weight: '700' }, color: '#3d433c', maxRotation: 35, minRotation: 0 }, xTicksOverrides),
                grid: { display: false },
                border: { color: '#d0d0c6' },
            },
        },
    };
}

function renderStar1Charts(m) {
    window.Chart.defaults.font.family = 'Cairo, sans-serif';
    window.Chart.defaults.font.size = 9;

    const genderValues = m.gender?.data || [];
    const genderTotal = genderValues.reduce((acc, v) => acc + Number(v || 0), 0);

    safeCreateChart('chart-gender', {
        type: 'doughnut',
        data: {
            labels: m.gender?.labels || [],
            datasets: [
                {
                    data: genderValues,
                    backgroundColor: ['#0f766e', '#0ea5e9', '#94a3b8'],
                    borderWidth: 2.5,
                    borderColor: '#ffffff',
                    hoverOffset: 4,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            cutout: '62%',
            plugins: {
                datalabels: { display: false },
                legend: {
                    position: 'bottom',
                    labels: {
                        boxWidth: 10,
                        usePointStyle: true,
                        pointStyle: 'circle',
                        padding: 10,
                        font: { size: 9.5, weight: 'bold' },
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
    });

    const star1Bars = [
        { id: 'chart-rank', key: 'ranks', palette: ['#0f766e', '#0d9488', '#14b8a6', '#2dd4bf', '#5eead4'], maxBarThickness: 22 },
        { id: 'chart-appointment', key: 'position', palette: ['#1d4ed8', '#2563eb', '#3b82f6', '#60a5fa', '#93c5fd'], maxBarThickness: 22 },
        { id: 'chart-payroll', key: 'payroll', palette: ['#0284c7', '#0ea5e9', '#38bdf8', '#7dd3fc'], maxBarThickness: 22 },
        { id: 'chart-qualification', key: 'qualifications', palette: ['#4f46e5', '#6366f1', '#818cf8', '#a5b4fc', '#c7d2fe'], maxBarThickness: 20 },
        { id: 'chart-academic', key: 'academicStatus', palette: ['#0d9488', '#0284c7', '#f59e0b', '#6366f1', '#ef4444', '#64748b', '#10b981', '#8b5cf6', '#ec4899'], maxBarThickness: 18 },
    ];

    star1Bars.forEach(({ id, key, palette, maxBarThickness }) => {
        const rawLabels = m[key]?.labels || [];
        const rawValues = m[key]?.data || [];
        const pairs = rawLabels
            .map((label, idx) => ({ label, value: Number(rawValues[idx] ?? 0) }))
            .filter((item) => item.value > 0)
            .sort((a, b) => b.value - a.value);
        const hLabels = pairs.length > 0 ? pairs.map((p) => p.label) : rawLabels;
        const hValues = pairs.length > 0 ? pairs.map((p) => p.value) : rawValues;
        const hColors = hLabels.map((_, idx) => palette[idx % palette.length]);

        safeCreateChart(id, {
            type: 'bar',
            data: {
                labels: hLabels,
                datasets: [{ data: hValues, backgroundColor: hColors, borderRadius: 6, borderSkipped: 'start', maxBarThickness }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                layout: { padding: { top: 6, bottom: 2, left: 4, right: 44 } },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        enabled: true,
                        backgroundColor: '#0f172a',
                        titleFont: { family: 'Cairo, sans-serif', size: 10, weight: 'bold' },
                        bodyFont: { family: 'Cairo, sans-serif', size: 10 },
                        padding: 7,
                        cornerRadius: 6,
                    },
                    datalabels: {
                        display: true,
                        anchor: 'end',
                        align: 'right',
                        textAlign: 'left',
                        offset: 10,
                        color: '#1e293b',
                        font: { weight: 'bold', size: 9.5 },
                        clamp: false,
                        clip: false,
                        formatter: (val) => (val > 0 ? Number(val).toLocaleString('en-US') : ''),
                    },
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        grace: '22%',
                        border: { display: true, color: '#cbd5e1' },
                        ticks: { precision: 0, padding: 4, font: { size: 8.5, weight: '600' }, color: '#64748b' },
                        grid: { color: 'rgba(148, 163, 184, 0.25)', tickLength: 0 },
                    },
                    y: {
                        border: { display: false },
                        ticks: { autoSkip: false, maxRotation: 0, padding: 6, font: { size: 9, weight: '700' }, color: '#334155' },
                        grid: { display: false },
                    },
                },
            },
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
        layout: { padding: { top: 8, left: 4, right: 4 } },
        plugins: {
            legend: { display: false },
            datalabels: { display: false },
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
            layout: { padding: { top: 8, left: 4, right: 4 } },
            plugins: {
                legend: { display: false },
                datalabels: { display: false },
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
                layout: { padding: { top: 8 } },
                plugins: {
                    legend: {
                        position: 'left',
                        labels: { boxWidth: 12, font: { size: 10, weight: 'bold' }, padding: 8 },
                    },
                    datalabels: { display: false },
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
    clearAutoVerticalHeaders();
    window.initReportPreviewZoom(false);
    checkAutoPrintReport();
    initIndividualSidebar();
    bindCustomHeaderMenus();
    window.restoreCustomColumnsState();
    matrixChartAttempts = 0;
    initMatricesCharts();
    requestAnimationFrame(() => {
        window.refreshReportZoomSize?.();
        setTimeout(() => window.refreshReportZoomSize?.(), 150);
    });
}

if (!window.__reportsWorkspaceBound) {
    window.__reportsWorkspaceBound = true;
    window.addEventListener('beforeprint', () => {
        applyAutoVerticalHeaders();
        prepareChartsForPrint();
    });
    window.addEventListener('afterprint', () => {
        clearAutoVerticalHeaders();
        cleanupPrintCharts();
        window.refreshReportZoomSize?.();
    });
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
