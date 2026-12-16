/**
 * Shared infinite-scroll pagination loader for desktop table containers and mobile card lists.
 * Configure via data-* attributes on the scroll container (`[data-infinite-scroll]`):
 * - data-url: base index URL
 * - data-has-more: "1" | "0"
 * - data-form-id: filter form ID (optional)
 * - data-tbody-id: desktop tbody ID
 * - data-mobile-list-id: mobile container ID
 * - data-spinner-id: loading spinner ID
 * - data-count-id: loaded count badge ID
 * - data-indicator-id: scroll-down indicator button ID (optional)
 */
const activeInstances = [];

function resolveSearchTarget(selector) {
    return (selector && document.querySelector(selector))
        || document.querySelector('input[type="search"]:not(#global-search-input):not(#mobile-global-search-input), input[name="search"], input[name="q"]')
        || document.querySelector('#global-search-input');
}

function setBrowseCapSearchState(selector, active, message = '') {
    const target = resolveSearchTarget(selector);
    if (!target) return null;

    if (active) {
        target.classList.add('uas-search-cap-active');
        target.dataset.capActive = '1';
        if (message) {
            if (!target.dataset.origTitle) target.dataset.origTitle = target.getAttribute('title') || '';
            target.setAttribute('title', message);
        }
    } else {
        target.classList.remove('uas-search-cap-active');
        target.dataset.capActive = '0';
        if (target.dataset.origTitle !== undefined) {
            if (target.dataset.origTitle) {
                target.setAttribute('title', target.dataset.origTitle);
            } else {
                target.removeAttribute('title');
            }
        }
    }

    return target;
}

function focusBrowseCapSearch(selector) {
    const target = resolveSearchTarget(selector);
    if (!target) return;
    target.focus();
    target.select?.();
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

window.uasSetBrowseCapSearchState = setBrowseCapSearchState;
window.uasFocusBrowseCapSearch = focusBrowseCapSearch;

function syncInitialBrowseCapStates() {
    document.querySelectorAll('.uas-search-cap-active').forEach((el) => {
        el.classList.remove('uas-search-cap-active');
        el.dataset.capActive = '0';
    });

    document.querySelectorAll('[data-browse-cap-banner]').forEach((banner) => {
        const isReached = banner.dataset.capReached === '1' || !banner.classList.contains('hidden');
        const selector = banner.dataset.searchTarget || banner.dataset.focusSearch || '';
        const text = banner.querySelector('[data-browse-cap-text]')?.textContent?.trim() || '';
        if (isReached) {
            setBrowseCapSearchState(selector, true, text);
        }
    });
}

function initInfiniteScrollContainers() {
    activeInstances.forEach((inst) => inst.destroy?.());
    activeInstances.length = 0;
    syncInitialBrowseCapStates();

    document.querySelectorAll('[data-infinite-scroll]').forEach((container) => {
        if (container.dataset.uasInfiniteInit === '1') return;
        container.dataset.uasInfiniteInit = '1';

        const url = container.dataset.url || window.location.pathname;
        const formId = container.dataset.formId || '';
        const tbody = container.dataset.tbodyId ? document.getElementById(container.dataset.tbodyId) : null;
        const mobileList = container.dataset.mobileListId
            ? document.getElementById(container.dataset.mobileListId)
            : null;
        const spinner = container.dataset.spinnerId ? document.getElementById(container.dataset.spinnerId) : null;
        const countEl = container.dataset.countId ? document.getElementById(container.dataset.countId) : null;
        const capBanner = container.dataset.capBannerId ? document.getElementById(container.dataset.capBannerId) : null;
        const indicator = container.dataset.indicatorId
            ? document.getElementById(container.dataset.indicatorId)
            : null;
        const mainContainer = document.getElementById('system-main-container');
        if (mainContainer && mainContainer.dataset.uasInfiniteMainBound !== '1') {
            mainContainer.dataset.uasInfiniteMainBound = '1';
            let mainScrollRaf = 0;
            mainContainer.addEventListener('scroll', () => {
                if (window.innerWidth >= 768 || mainScrollRaf) return;
                mainScrollRaf = requestAnimationFrame(() => {
                    mainScrollRaf = 0;
                    if (mainContainer.scrollTop + mainContainer.clientHeight >= mainContainer.scrollHeight - 140) {
                        activeInstances.forEach((inst) => inst.onMobileScroll());
                    }
                });
            }, { passive: true });
        }

        function showBrowseCapBanner(message) {
            if (!capBanner) return;
            const textEl = capBanner.querySelector('[data-browse-cap-text]');
            const resolvedMessage = message || textEl?.textContent?.trim() || '';
            if (textEl && resolvedMessage) textEl.textContent = resolvedMessage;
            capBanner.dataset.capReached = '1';
            capBanner.classList.remove('hidden');
            const selector = capBanner.dataset.searchTarget || capBanner.dataset.focusSearch || '';
            setBrowseCapSearchState(selector, true, resolvedMessage);
        }

        let nextPage = 2;
        let hasMorePages = container.dataset.hasMore === '1';
        let isLoading = false;
        let resetToken = 0;
        let inflightAbort = null;
        let consecutiveErrors = 0;
        let scrollRaf = 0;

        function abortInflight() {
            if (inflightAbort) {
                inflightAbort.abort();
                inflightAbort = null;
            }
        }

        function updateScrollIndicator() {
            if (!indicator) return;
            if (isLoading || window.innerWidth < 768) {
                indicator.classList.add('hidden');
                return;
            }
            const canScroll = container.scrollHeight > container.clientHeight + 10;
            const isNearBottom = container.scrollTop + container.clientHeight >= container.scrollHeight - 25;
            indicator.classList.toggle('hidden', !(canScroll && (!isNearBottom || hasMorePages)));
        }

        function checkViewportFill() {
            if (!hasMorePages || isLoading || consecutiveErrors >= 2 || document.hidden) return;
            if (!document.body.contains(container)) return;
            if (window.innerWidth >= 768) {
                if (container.scrollHeight <= container.clientHeight + 30) loadMore();
            } else if (mainContainer && mainContainer.scrollHeight <= mainContainer.clientHeight + 30) {
                loadMore();
            }
        }

        async function loadMore() {
            if (!hasMorePages || isLoading || consecutiveErrors >= 2) return;
            if (!document.body.contains(container)) return;

            isLoading = true;
            const myToken = resetToken;
            abortInflight();
            const ctrl = new AbortController();
            inflightAbort = ctrl;
            const timeoutId = setTimeout(() => ctrl.abort(), 12000);

            indicator?.classList.add('hidden');
            spinner?.classList.remove('hidden');

            try {
                const form = formId ? document.getElementById(formId) : null;
                const params = form
                    ? new URLSearchParams(new FormData(form))
                    : new URLSearchParams(window.location.search);
                params.set('page', String(nextPage));
                params.set('ajax', '1');

                const res = await fetch(`${url}?${params.toString()}`, {
                    signal: ctrl.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                if (!res.ok) throw new Error(`Infinite scroll fetch failed (${res.status})`);

                const data = await res.json();
                if (ctrl.signal.aborted || myToken !== resetToken || !document.body.contains(container)) {
                    return;
                }

                consecutiveErrors = 0;
                const hasHtml = Boolean(data.html && data.html.trim().length > 0);
                const hasMobileHtml = Boolean(data.mobile_html && data.mobile_html.trim().length > 0);

                if (hasHtml || hasMobileHtml) {
                    if (tbody && data.html) tbody.insertAdjacentHTML('beforeend', data.html);
                    if (mobileList && data.mobile_html) mobileList.insertAdjacentHTML('beforeend', data.mobile_html);
                    nextPage = data.nextPage || nextPage + 1;
                    hasMorePages = Boolean(data.hasMore);
                    if (countEl && data.loadedCount !== undefined) {
                        const totalCount = data.totalCount ?? data.total ?? data.loadedCount;
                        countEl.textContent = countEl.dataset.countMode === 'number'
                            ? `${(data.loadedCount.toLocaleString?.() || data.loadedCount)}`
                            : `${(totalCount.toLocaleString?.() || totalCount)} نتيجة`;
                    }
                    if (data.totalCount !== undefined || data.total !== undefined) {
                        const totalCount = data.totalCount ?? data.total;
                        document.querySelectorAll('[data-result-count]').forEach((el) => {
                            el.textContent = `${(totalCount.toLocaleString?.() || totalCount)} نتيجة`;
                        });
                    }
                    document.dispatchEvent(new CustomEvent('uas:infinite-appended', { detail: { container } }));
                    if (data.browseCapReached) {
                        hasMorePages = false;
                        showBrowseCapBanner(data.browseCapMessage);
                    }
                    setTimeout(() => {
                        if (myToken === resetToken) {
                            checkViewportFill();
                            updateScrollIndicator();
                        }
                    }, 120);
                } else {
                    hasMorePages = false;
                    if (data.browseCapReached) {
                        showBrowseCapBanner(data.browseCapMessage);
                    }
                    updateScrollIndicator();
                }
            } catch (err) {
                if (err?.name !== 'AbortError') {
                    consecutiveErrors += 1;
                    console.error('Infinite scroll error:', err);
                }
            } finally {
                clearTimeout(timeoutId);
                if (inflightAbort === ctrl) {
                    inflightAbort = null;
                }
                if (myToken === resetToken) {
                    isLoading = false;
                    spinner?.classList.add('hidden');
                    updateScrollIndicator();
                }
            }
        }

        container.addEventListener(
            'scroll',
            () => {
                if (scrollRaf) return;
                scrollRaf = requestAnimationFrame(() => {
                    scrollRaf = 0;
                    if (container.scrollTop + container.clientHeight >= container.scrollHeight - 100) {
                        loadMore();
                    }
                    updateScrollIndicator();
                });
            },
            { passive: true }
        );

        if (indicator) {
            indicator.addEventListener('click', () => container.scrollBy({ top: 220, behavior: 'smooth' }));
        }

        container.addEventListener('uas:infinite-reset', (event) => {
            resetToken += 1;
            abortInflight();
            nextPage = 2;
            hasMorePages = Boolean(event.detail?.hasMore);
            isLoading = false;
            consecutiveErrors = 0;
            spinner?.classList.add('hidden');
            if (!event.detail?.preserveScroll || container.scrollTop > 120) {
                container.scrollTop = 0;
            }
            if (capBanner && !event.detail?.browseCapReached) {
                capBanner.dataset.capReached = '0';
                capBanner.classList.add('hidden');
            }
            setTimeout(() => {
                checkViewportFill();
                updateScrollIndicator();
            }, 80);
        });

        let mobileObserver = null;
        if (mobileList && 'IntersectionObserver' in window) {
            const sentinel = document.createElement('div');
            sentinel.className = 'md:hidden h-1 w-full pointer-events-none shrink-0';
            sentinel.setAttribute('aria-hidden', 'true');
            mobileList.after(sentinel);

            mobileObserver = new IntersectionObserver(
                (entries) => {
                    if (!document.body.contains(container)) {
                        mobileObserver?.disconnect();
                        return;
                    }
                    if (window.innerWidth >= 768) return;
                    if (entries.some((entry) => entry.isIntersecting)) {
                        loadMore();
                    }
                },
                { rootMargin: '200px 0px' }
            );
            mobileObserver.observe(sentinel);
        }

        const instance = {
            container,
            onMobileScroll: () => {
                if (!document.body.contains(container) || window.innerWidth >= 768) return;
                loadMore();
            },
            onResize: updateScrollIndicator,
            destroy: () => {
                resetToken += 1;
                abortInflight();
                if (scrollRaf) {
                    cancelAnimationFrame(scrollRaf);
                    scrollRaf = 0;
                }
                mobileObserver?.disconnect();
                mobileObserver = null;
            },
        };
        activeInstances.push(instance);

        setTimeout(() => {
            checkViewportFill();
            updateScrollIndicator();
        }, 180);
    });
}

if (!window.__uasInfiniteScrollBound) {
    window.__uasInfiniteScrollBound = true;

    window.addEventListener(
        'scroll',
        () => {
            if (window.innerWidth >= 768) return;
            if (window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 160) {
                activeInstances.forEach((inst) => inst.onMobileScroll());
            }
        },
        { passive: true }
    );

    window.addEventListener('resize', () => {
        activeInstances.forEach((inst) => inst.onResize());
    });

    document.addEventListener('uas:page-load', () => {
        initInfiniteScrollContainers();
    });
}

if (!window.__uasBrowseCapFocusBound) {
    window.__uasBrowseCapFocusBound = true;
    document.addEventListener('click', (event) => {
        const trigger = event.target?.closest?.('[data-focus-search]');
        if (!trigger) return;
        focusBrowseCapSearch(trigger.dataset.focusSearch || 'input[name="search"]');
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const trigger = event.target?.closest?.('[data-browse-cap-banner][data-focus-search]');
        if (!trigger) return;
        event.preventDefault();
        focusBrowseCapSearch(trigger.dataset.focusSearch || 'input[name="search"]');
    });
}

if (document.readyState !== 'loading') {
    initInfiniteScrollContainers();
}
