<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    window.__reportCurrentZoom = window.__reportCurrentZoom || 1.0;
    window.__reportZoomBoundEl = window.__reportZoomBoundEl || null;

    window.applyZoom = function (zoom) {
        const paper = document.getElementById('a4-paper');
        const zoomBadge = document.getElementById('zoom-percentage-badge');
        window.__reportCurrentZoom = Math.max(0.35, Math.min(zoom, 2.0));
        if (paper) {
            if ('zoom' in paper.style) {
                paper.style.zoom = window.__reportCurrentZoom;
                paper.style.transform = '';
            } else {
                paper.style.transform = `scale(${window.__reportCurrentZoom})`;
                paper.style.transformOrigin = 'top center';
            }
        }
        if (zoomBadge) {
            zoomBadge.textContent = `${Math.round(window.__reportCurrentZoom * 100)}%`;
        }
    };

    window.zoomStep = function (delta) {
        window.applyZoom(window.__reportCurrentZoom + delta);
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
                left: Math.max(0, (previewContainer.scrollWidth - previewContainer.clientWidth) / 2),
                behavior: 'smooth'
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
            setTimeout(function () {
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

        previewContainer.addEventListener('touchstart', function (e) {
            if (e.touches.length === 2) {
                initialTouchDist = Math.hypot(
                    e.touches[0].clientX - e.touches[1].clientX,
                    e.touches[0].clientY - e.touches[1].clientY
                );
                pinchStartZoom = window.__reportCurrentZoom;
            }
        }, { passive: true });

        previewContainer.addEventListener('touchmove', function (e) {
            if (e.touches.length === 2 && initialTouchDist) {
                e.preventDefault();
                e.stopPropagation();
                const currentDist = Math.hypot(
                    e.touches[0].clientX - e.touches[1].clientX,
                    e.touches[0].clientY - e.touches[1].clientY
                );
                window.applyZoom(pinchStartZoom * (currentDist / initialTouchDist));
            }
        }, { passive: false });

        previewContainer.addEventListener('touchend', function (e) {
            if (e.touches.length < 2) {
                initialTouchDist = null;
            }
        }, { passive: true });

        previewContainer.addEventListener('wheel', function (e) {
            if (e.ctrlKey) {
                e.preventDefault();
                e.stopPropagation();
                const delta = e.deltaY < 0 ? 0.05 : -0.05;
                window.applyZoom(window.__reportCurrentZoom + delta);
            }
        }, { passive: false });
    };

    window.toggleReportForm = window.toggleReportForm || function () {
        const modal = document.getElementById('reportform-window');
        if (modal) {
            modal.classList.toggle('hidden');
        }
    };

    window.navigateReportsWorkspace = function (targetUrl, pushHistory = true) {
        if (typeof window.pjaxNavigate === 'function') {
            return window.pjaxNavigate(targetUrl, pushHistory);
        }
        window.location.href = targetUrl;
    };

    function checkAutoPrintReport() {
        const params = new URLSearchParams(window.location.search);
        if (params.get('print') === '1' && params.get('autoprint') === '1') {
            params.delete('autoprint');
            const cleanUrl = new URL(window.location.href);
            cleanUrl.search = params.toString();
            window.history.replaceState({}, '', cleanUrl.toString());
            setTimeout(() => window.print(), 150);
        }
    }

    if (!window.__reportsWorkspaceBound) {
        window.__reportsWorkspaceBound = true;
        document.addEventListener('uas:page-load', function () {
            window.initReportPreviewZoom(false);
            checkAutoPrintReport();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            window.initReportPreviewZoom(false);
            checkAutoPrintReport();
        }, { once: true });
    } else {
        window.initReportPreviewZoom(false);
        checkAutoPrintReport();
    }
})();
</script>
