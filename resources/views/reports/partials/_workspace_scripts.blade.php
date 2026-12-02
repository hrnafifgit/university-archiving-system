<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
<script nonce="{{ $cspNonce ?? '' }}">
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

    if (!window.__reportsWorkspaceBound) {
        window.__reportsWorkspaceBound = true;
        let activeWorkspaceAbort = null;

        function setTopProgress(percent, visible) {
            const bar = document.getElementById('system-top-progress');
            if (!bar) return;
            bar.style.opacity = visible ? '1' : '0';
            bar.style.width = percent + '%';
        }

        async function executeWorkspaceScripts(container) {
            const cspNonce = document.querySelector('meta[name="csp-nonce"]')?.getAttribute('content') || '';
            const scripts = Array.from(container.querySelectorAll('script'));
            for (const oldScript of scripts) {
                const scriptType = (oldScript.type || '').trim().toLowerCase();
                if (scriptType === 'application/json' || scriptType === 'application/ld+json') {
                    continue;
                }
                if (oldScript.src) {
                    const alreadyLoaded = Array.from(document.scripts).some(
                        s => s !== oldScript && s.src === oldScript.src
                    );
                    if (!alreadyLoaded) {
                        await new Promise(function (resolve) {
                            const s = document.createElement('script');
                            s.src = oldScript.src;
                            if (cspNonce) s.nonce = cspNonce;
                            s.onload = resolve;
                            s.onerror = resolve;
                            document.head.appendChild(s);
                        });
                    }
                    oldScript.remove();
                    continue;
                }

                const code = oldScript.textContent || '';
                if (code.trim() !== '') {
                    const s = document.createElement('script');
                    if (cspNonce) s.nonce = cspNonce;
                    s.textContent = code;
                    document.body.appendChild(s);
                    s.remove();
                }
                oldScript.remove();
            }
        }

        window.navigateReportsWorkspace = async function (targetUrl, pushHistory = true) {
            const workspace = document.getElementById('reports-workspace');
            if (!workspace) {
                window.location.href = targetUrl;
                return;
            }

            if (activeWorkspaceAbort) {
                activeWorkspaceAbort.abort();
            }
            activeWorkspaceAbort = new AbortController();

            workspace.classList.add('opacity-60');
            setTopProgress(65, true);

            try {
                const res = await fetch(targetUrl, {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html',
                    },
                    signal: activeWorkspaceAbort.signal,
                });

                if (!res.ok) {
                    window.location.href = targetUrl;
                    return;
                }

                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextWorkspace = doc.getElementById('reports-workspace');

                if (!nextWorkspace) {
                    window.location.href = targetUrl;
                    return;
                }

                if (doc.title) {
                    document.title = doc.title;
                }

                workspace.innerHTML = nextWorkspace.innerHTML;
                workspace.classList.remove('opacity-60');

                const nextSubnav = doc.getElementById('system-subnav-header');
                const currSubnav = document.getElementById('system-subnav-header');
                if (nextSubnav && currSubnav) {
                    currSubnav.innerHTML = nextSubnav.innerHTML;
                }

                await executeWorkspaceScripts(workspace);
                window.initReportPreviewZoom(false);

                if (pushHistory && window.history && typeof window.history.pushState === 'function') {
                    window.history.pushState({ reportsWorkspaceUrl: targetUrl }, '', targetUrl);
                }

                setTopProgress(100, true);
                setTimeout(() => setTopProgress(0, false), 180);
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                workspace.classList.remove('opacity-60');
                setTopProgress(0, false);
                window.location.href = targetUrl;
            }
        };

        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0) return;
            const link = e.target instanceof Element ? e.target.closest('#reports-workspace a[href]') : null;
            if (!link) return;
            if (link.hasAttribute('data-emp-link') || link.target === '_blank' || link.hasAttribute('download')) return;

            let url;
            try {
                url = new URL(link.href, window.location.origin);
            } catch {
                return;
            }

            if (url.origin !== window.location.origin) return;
            if (url.searchParams.has('format')) return;
            if (!link.hasAttribute('data-report-tab') && !url.pathname.startsWith('/reports')) return;

            e.preventDefault();
            window.navigateReportsWorkspace(url.toString(), true);
        });

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (!form.closest('#reports-workspace')) return;
            if (form.id === 'emp-sidebar-search-form') return;
            if ((form.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return;

            let actionUrl;
            try {
                actionUrl = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
            } catch {
                return;
            }
            if (actionUrl.origin !== window.location.origin || !actionUrl.pathname.startsWith('/reports')) return;

            e.preventDefault();
            const params = new URLSearchParams(new FormData(form));
            actionUrl.search = params.toString();
            window.navigateReportsWorkspace(actionUrl.toString(), true);
        });

        window.addEventListener('popstate', function () {
            const workspace = document.getElementById('reports-workspace');
            if (!workspace) return;

            const params = new URLSearchParams(window.location.search);
            const isIndividualUrl = window.location.pathname === '/reports' && (params.get('type') || 'individual') === 'individual';
            const sidebarPresent = Boolean(document.getElementById('emp-sidebar-list'));

            if (isIndividualUrl && sidebarPresent && typeof window.loadIndividualEmployee === 'function') {
                const empId = params.get('employee_id');
                if (empId) {
                    window.loadIndividualEmployee(empId, window.location.href, false);
                    return;
                }
            }

            window.navigateReportsWorkspace(window.location.href, false);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            window.initReportPreviewZoom(false);
        });
    } else {
        window.initReportPreviewZoom(false);
    }
</script>
