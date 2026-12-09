/**
 * PJAX navigation router, modal portal mounting, zoom protection, and form confirmation guard.
 */
if (!window.__uasPjaxInitialized) {
    window.__uasPjaxInitialized = true;

    const MODAL_PORTAL_SELECTOR = '[data-modal-backdrop], [id^="modal-"]';

    const pjaxLoadedScripts =
        window.__pjaxLoadedScripts ||
        new Set(Array.from(document.querySelectorAll('script[src]')).map((s) => s.src));
    window.__pjaxLoadedScripts = pjaxLoadedScripts;

    let pjaxAbort = null;
    const pjaxPrefetchCache = new Map();
    const pjaxInflight = new Map();
    const PJAX_PREFETCH_TTL_MS = 4000;
    // Temporary A/B switch to compare full document navigation with PJAX.
    const USE_FULL_PAGE_NAVIGATION_TRIAL = true;

    function isPjaxEligibleLink(link) {
        if (
            !link ||
            link.target === '_blank' ||
            link.hasAttribute('download') ||
            link.hasAttribute('data-no-pjax') ||
            link.hasAttribute('data-doc-viewer')
        ) {
            return false;
        }
        const url = link.href;
        if (!url || url.startsWith('#') || !url.startsWith(window.location.origin)) return false;
        if (
            url.includes('/export') ||
            url.includes('/download') ||
            url.includes('/preview') ||
            url.includes('/logout') ||
            url.includes('format=') ||
            url.includes('refresh=')
        ) {
            return false;
        }
        return true;
    }

    function fetchPjaxPayload(url, signal) {
        const cached = pjaxPrefetchCache.get(url);
        if (cached && Date.now() - cached.ts < PJAX_PREFETCH_TTL_MS) {
            pjaxPrefetchCache.delete(url);
            return Promise.resolve(cached);
        }
        const inflight = pjaxInflight.get(url);
        if (inflight) {
            pjaxInflight.delete(url);
            return inflight;
        }
        return fetch(url, { headers: { 'X-Pjax-Partial': '1' }, signal }).then(async (res) => {
            if (!res.ok || (res.redirected && res.url.includes('/login'))) {
                return { redirect: res.url || url };
            }
            const contentType = res.headers.get('content-type') || '';
            if (!contentType.includes('text/html')) {
                return { redirect: url };
            }
            return {
                html: await res.text(),
                finalUrl: res.url || url,
                ts: Date.now(),
                serverTiming: res.headers.get('server-timing') || '',
            };
        });
    }

    function prefetchPjaxUrl(url) {
        if (!url || url === window.location.href) return;
        const cached = pjaxPrefetchCache.get(url);
        if (cached && Date.now() - cached.ts < PJAX_PREFETCH_TTL_MS) return;
        if (pjaxInflight.has(url) || pjaxInflight.size >= 1) return;

        const promise = fetch(url, { headers: { 'X-Pjax-Partial': '1' } })
            .then(async (res) => {
                if (!res.ok || (res.redirected && res.url.includes('/login'))) return null;
                const contentType = res.headers.get('content-type') || '';
                if (!contentType.includes('text/html')) return null;
                const payload = {
                    html: await res.text(),
                    finalUrl: res.url || url,
                    ts: Date.now(),
                    serverTiming: res.headers.get('server-timing') || '',
                };
                if (pjaxPrefetchCache.size >= 8) {
                    const oldestKey = pjaxPrefetchCache.keys().next().value;
                    if (oldestKey) pjaxPrefetchCache.delete(oldestKey);
                }
                pjaxPrefetchCache.set(url, payload);
                return payload;
            })
            .catch(() => null)
            .finally(() => {
                pjaxInflight.delete(url);
            });

        pjaxInflight.set(url, promise);
    }

    async function executePjaxScripts(containers) {
        const cspNonce = document.querySelector('meta[name="csp-nonce"]')?.getAttribute('content') || '';
        const scripts = [];
        containers.forEach((container) => {
            if (!container) return;
            container.querySelectorAll('script').forEach((s) => scripts.push(s));
        });

        for (const oldScript of scripts) {
            const scriptType = (oldScript.type || '').trim().toLowerCase();
            if (scriptType === 'application/json' || scriptType === 'application/ld+json') {
                continue;
            }
            if (oldScript.src) {
                if (pjaxLoadedScripts.has(oldScript.src)) continue;
                await new Promise((resolve) => {
                    const s = document.createElement('script');
                    s.src = oldScript.src;
                    if (cspNonce) s.nonce = cspNonce;
                    s.onload = () => {
                        pjaxLoadedScripts.add(oldScript.src);
                        resolve();
                    };
                    s.onerror = () => resolve();
                    document.body.appendChild(s);
                });
            } else if (oldScript.textContent && oldScript.textContent.trim() !== '') {
                try {
                    const s = document.createElement('script');
                    if (cspNonce) s.nonce = cspNonce;
                    s.textContent = oldScript.textContent;
                    oldScript.parentNode.replaceChild(s, oldScript);
                } catch (scriptErr) {
                    console.warn('PJAX inline script warning:', scriptErr);
                }
            }
        }

        document.dispatchEvent(
            new CustomEvent('uas:page-load', { detail: { url: window.location.href, pjax: true } })
        );
    }

    async function pjaxNavigate(url, pushHistory = true) {
        if (USE_FULL_PAGE_NAVIGATION_TRIAL) {
            window.location.assign(url);
            return;
        }

        const bar = document.getElementById('system-top-progress');
        const activeMain = document.getElementById('system-main-container');
        const startedAt = performance.now();
        let skeletonTimer = null;
        let serverTiming = '';
        if (pjaxAbort) pjaxAbort.abort();
        pjaxAbort = new AbortController();

        if (activeMain) {
            activeMain.classList.add('transition-opacity', 'duration-150', 'opacity-60', 'pointer-events-none');
        }
        if (bar) {
            bar.style.opacity = '1';
            bar.style.transform = 'scaleX(0.65)';
        }
        skeletonTimer = window.setTimeout(() => {
            if (!activeMain || document.getElementById('uas-pjax-skeleton')) return;
            const skeleton = document.createElement('div');
            skeleton.id = 'uas-pjax-skeleton';
            skeleton.className = 'absolute inset-0 z-[30] bg-white/75 pointer-events-none p-3';
            skeleton.setAttribute('aria-hidden', 'true');
            skeleton.innerHTML = '<div class="h-8 w-44 max-w-[55%] rounded bg-slate-200 animate-pulse mb-3"></div><div class="space-y-2"><div class="h-10 rounded bg-slate-100 animate-pulse"></div><div class="h-10 rounded bg-slate-100 animate-pulse"></div><div class="h-10 rounded bg-slate-100 animate-pulse"></div></div>';
            activeMain.classList.add('relative');
            activeMain.appendChild(skeleton);
        }, 140);

        try {
            const payload = await fetchPjaxPayload(url, pjaxAbort.signal);
            if (!payload || payload.redirect) {
                window.location.href = (payload && payload.redirect) || url;
                return;
            }
            serverTiming = payload.serverTiming || '';

            const doc = new DOMParser().parseFromString(payload.html, 'text/html');
            const nextMain = doc.getElementById('system-main-container');
            const currMain = document.getElementById('system-main-container');
            if (!nextMain || !currMain) {
                window.location.href = url;
                return;
            }

            const portal = document.getElementById('system-modals-portal');
            if (portal) portal.innerHTML = '';

            currMain.replaceWith(nextMain);
            window.mountPageModalsToPortal?.();

            const nextSidebarNav = doc.getElementById('system-sidebar-nav');
            const currSidebarNav = document.getElementById('system-sidebar-nav');
            if (nextSidebarNav && currSidebarNav) currSidebarNav.replaceWith(nextSidebarNav);

            const nextSubnavHeader = doc.getElementById('system-subnav-header');
            const currSubnavHeader = document.getElementById('system-subnav-header');
            if (nextSubnavHeader && currSubnavHeader) {
                currSubnavHeader.replaceWith(nextSubnavHeader);
            } else if (!nextSubnavHeader && currSubnavHeader) {
                currSubnavHeader.remove();
            } else if (nextSubnavHeader && !currSubnavHeader) {
                document.getElementById('system-main-container')?.before(nextSubnavHeader);
            }

            const nextScriptsWrap = doc.getElementById('pjax-page-scripts');
            const currScriptsWrap = document.getElementById('pjax-page-scripts');
            if (nextScriptsWrap && currScriptsWrap) currScriptsWrap.replaceWith(nextScriptsWrap);

            const finalUrl = payload.finalUrl || url;
            if (doc.title) document.title = doc.title;
            if (pushHistory) {
                window.history.pushState({ pjax: true, url: finalUrl }, '', finalUrl);
            }

            window.closeMobileGlobalSearch?.();
            if (window.desktopSidebarMedia && !window.desktopSidebarMedia.matches) {
                window.toggleMobileSidebarVisibility?.(true);
            }

            await executePjaxScripts([
                document.getElementById('system-main-container'),
                document.getElementById('pjax-page-scripts'),
            ]);

            document.getElementById('system-main-container')?.scrollTo({ top: 0 });
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            window.location.href = url;
        } finally {
            if (skeletonTimer) window.clearTimeout(skeletonTimer);
            document.getElementById('uas-pjax-skeleton')?.remove();
            const currentMain = document.getElementById('system-main-container');
            currentMain?.classList.remove('opacity-60', 'pointer-events-none');
            const durationMs = Math.round(performance.now() - startedAt);
            window.__uasNavigationMetrics = window.__uasNavigationMetrics || [];
            window.__uasNavigationMetrics.push({
                url,
                durationMs,
                serverTiming,
                timestamp: Date.now(),
            });
            if (window.__uasNavigationMetrics.length > 25) {
                window.__uasNavigationMetrics.shift();
            }
            document.dispatchEvent(new CustomEvent('uas:navigation-performance', {
                detail: { url, durationMs, serverTiming },
            }));
            if (bar) {
                bar.style.transform = 'scaleX(1)';
                setTimeout(() => {
                    bar.style.opacity = '0';
                    bar.style.transform = 'scaleX(0)';
                }, 150);
            }
        }
    }

    window.pjaxNavigate = pjaxNavigate;

    function syncAiWidgetVisibility() {
        const widget = document.getElementById('uas-ai-widget-root');
        if (!widget) return;
        const aiAssistantPath = document.body?.dataset?.aiAssistantPath || '/ai-assistant';
        const currentPath = window.location.pathname.replace(/\/+$/, '');
        widget.classList.toggle('hidden', currentPath === aiAssistantPath);
    }

    window.teleportModalToPortal = function (modalEl) {
        const portal = document.getElementById('system-modals-portal');
        if (!portal || !modalEl || modalEl.parentElement === portal) return;
        if (!modalEl.classList.contains('fixed') || !modalEl.classList.contains('inset-0')) return;
        if (modalEl.id && !modalEl.hasAttribute('data-modal-backdrop')) {
            modalEl.setAttribute('data-modal-backdrop', modalEl.id);
        }
        portal.appendChild(modalEl);
    };

    window.mountPageModalsToPortal = function () {
        const main = document.getElementById('system-main-container');
        const portal = document.getElementById('system-modals-portal');
        if (!main || !portal) return;
        main.querySelectorAll(MODAL_PORTAL_SELECTOR).forEach(window.teleportModalToPortal);
    };

    // Only activate PJAX / shell bindings when inside the main app shell
    if (document.getElementById('system-main-container')) {
        window.addEventListener(
            'wheel',
            (e) => {
                if (!e.ctrlKey) return;
                const targetEl = e.target instanceof Element ? e.target : null;
                if (!targetEl?.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]')) {
                    e.preventDefault();
                }
            },
            { passive: false }
        );

        window.addEventListener(
            'keydown',
            (e) => {
                if (!(e.ctrlKey || e.metaKey)) return;
                const key = e.key;
                if (
                    key === '+' ||
                    key === '-' ||
                    key === '=' ||
                    key === '_' ||
                    key === '0' ||
                    e.code === 'NumpadAdd' ||
                    e.code === 'NumpadSubtract'
                ) {
                    e.preventDefault();
                    if (document.getElementById('report-preview-container')) {
                        if (typeof window.zoomStep === 'function') {
                            if (key === '+' || key === '=' || e.code === 'NumpadAdd') window.zoomStep(0.05);
                            else if (key === '-' || key === '_' || e.code === 'NumpadSubtract') window.zoomStep(-0.05);
                        }
                        if (key === '0' && typeof window.setZoom === 'function') {
                            window.setZoom(0.9);
                        }
                    }
                }
            },
            { passive: false }
        );

        window.addEventListener('pageshow', () => {
            const bar = document.getElementById('system-top-progress');
            if (bar) {
                bar.style.opacity = '0';
                bar.style.transform = 'scaleX(0)';
            }
        });

        document.addEventListener('uas:page-load', () => {
            syncAiWidgetVisibility();
            window.mountPageModalsToPortal();
        });

        window.addEventListener('popstate', () => {
            if (USE_FULL_PAGE_NAVIGATION_TRIAL) return;
            pjaxPrefetchCache.clear();
            pjaxNavigate(window.location.href, false);
        });

        function preloadNavigationModule(target) {
            if (USE_FULL_PAGE_NAVIGATION_TRIAL) return;
            const targetEl = target instanceof Element ? target : null;
            const link = targetEl?.closest(
                '#system-sidebar a[href], #mobile-top-header a[href], #mobile-search-bar a[href], #system-subnav-header a[href], #system-main-container a[href]'
            );
            if (!isPjaxEligibleLink(link)) return;
            window.preloadUasPageModule?.(link.href);
        }

        document.addEventListener('pointerover', (e) => {
            preloadNavigationModule(e.target);
        });
        document.addEventListener('focusin', (e) => {
            preloadNavigationModule(e.target);
        });

        document.addEventListener('pointerdown', (e) => {
            if (USE_FULL_PAGE_NAVIGATION_TRIAL) return;
            const targetEl = e.target instanceof Element ? e.target : null;
            const link = targetEl?.closest('#system-sidebar a[href], #system-main-container a[href]');
            if (isPjaxEligibleLink(link)) prefetchPjaxUrl(link.href);
        });

        document.addEventListener('click', (e) => {
            if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            const targetEl = e.target instanceof Element ? e.target : null;
            if (!targetEl) return;
            const link = targetEl.closest(
                '#system-sidebar a[href], #mobile-top-header a[href], #mobile-search-bar a[href], #system-subnav-header a[href], #system-main-container a[href]'
            );
            if (!isPjaxEligibleLink(link)) return;
            if (
                window.desktopSidebarMedia &&
                !window.desktopSidebarMedia.matches &&
                (link.closest('#system-sidebar') || link.closest('#system-subnav-header'))
            ) {
                window.toggleMobileSidebarVisibility?.(true);
            }
            const url = link.href;
            if (url === window.location.href) {
                e.preventDefault();
                window.closeMobileGlobalSearch?.();
                if (window.desktopSidebarMedia && !window.desktopSidebarMedia.matches) {
                    window.toggleMobileSidebarVisibility?.(true);
                }
                return;
            }
            e.preventDefault();
            pjaxNavigate(url, true);
        });

        let activeConfirmCleanup = null;
        window.uasConfirm = function (message, onConfirm) {
            const modal = document.getElementById('systemConfirmModal');
            const msgEl = document.getElementById('systemConfirmMessage');
            const acceptBtn = document.getElementById('systemConfirmAcceptBtn');
            if (!modal || !msgEl || !acceptBtn) {
                if (window.confirm(message)) {
                    onConfirm?.();
                }
                return;
            }

            if (activeConfirmCleanup) {
                activeConfirmCleanup();
            }

            msgEl.textContent = message;
            modal.classList.remove('hidden');

            const close = () => {
                modal.classList.add('hidden');
                if (activeConfirmCleanup) {
                    activeConfirmCleanup();
                    activeConfirmCleanup = null;
                }
            };

            const handleAccept = () => {
                close();
                onConfirm?.();
            };

            const handleBackdrop = (ev) => {
                if (ev.target === modal) close();
            };

            const handleKeydown = (ev) => {
                if (ev.key === 'Escape') {
                    ev.preventDefault();
                    close();
                }
            };

            const cancelBtns = Array.from(modal.querySelectorAll('[data-confirm-cancel]'));
            cancelBtns.forEach((btn) => btn.addEventListener('click', close));
            acceptBtn.addEventListener('click', handleAccept);
            modal.addEventListener('click', handleBackdrop);
            document.addEventListener('keydown', handleKeydown);

            activeConfirmCleanup = () => {
                cancelBtns.forEach((btn) => btn.removeEventListener('click', close));
                acceptBtn.removeEventListener('click', handleAccept);
                modal.removeEventListener('click', handleBackdrop);
                document.removeEventListener('keydown', handleKeydown);
            };

            acceptBtn.focus();
        };

        document.addEventListener(
            'submit',
            (e) => {
                const form = e.target;
                if (!(form instanceof HTMLFormElement)) return;
                if (form.dataset.uasConfirmed === '1') {
                    delete form.dataset.uasConfirmed;
                    return;
                }
                const confirmMsg =
                    form.getAttribute('data-confirm') || e.submitter?.getAttribute?.('data-confirm');
                if (!confirmMsg) return;

                e.preventDefault();
                e.stopImmediatePropagation();

                const submitter = e.submitter instanceof HTMLElement ? e.submitter : null;
                window.uasConfirm(confirmMsg, () => {
                    form.dataset.uasConfirmed = '1';
                    if (typeof form.requestSubmit === 'function' && submitter && form.contains(submitter)) {
                        form.requestSubmit(submitter);
                    } else if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                });
            },
            true
        );

        document.addEventListener('submit', (e) => {
            pjaxPrefetchCache.clear();
            if (e.defaultPrevented) return;
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (!form.closest('#system-main-container, #system-subnav-header')) return;
            if ((form.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return;
            if (form.hasAttribute('data-no-pjax') || form.target === '_blank') return;

            let actionUrl;
            try {
                actionUrl = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
            } catch {
                return;
            }
            if (actionUrl.origin !== window.location.origin) return;
            if (
                actionUrl.pathname.includes('/export') ||
                actionUrl.pathname.includes('/download') ||
                actionUrl.pathname.includes('/preview')
            ) {
                return;
            }

            const params = new URLSearchParams(new FormData(form));
            if (params.has('export') || params.has('format')) return;

            e.preventDefault();
            actionUrl.search = params.toString();
            pjaxNavigate(actionUrl.toString(), true);
        });

        const preventPinch = (e) => {
            if (e.touches.length <= 1) return;
            const targetEl = e.target instanceof Element ? e.target : null;
            if (!targetEl?.closest('#report-preview-container, .allow-zoom, [data-allow-zoom]')) {
                e.preventDefault();
            }
        };
        document.addEventListener('touchstart', preventPinch, { passive: false });
        document.addEventListener('touchmove', preventPinch, { passive: false });
    }
}

export function initPjaxShell() {
    if (!document.getElementById('system-main-container') || window.__uasInitialPageLoadFired) return;
    window.__uasInitialPageLoadFired = true;

    const fire = () =>
        document.dispatchEvent(
            new CustomEvent('uas:page-load', { detail: { url: window.location.href, pjax: false } })
        );

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fire, { once: true });
    } else {
        fire();
    }
}
