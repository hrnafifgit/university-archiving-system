// ============================================================================
// Stage 4: البحث الفوري الشامل (Ctrl+K + Header Search Button)
// ============================================================================
if (!window.__uasGlobalSearchBound) {
    window.__uasGlobalSearchBound = true;

    let debounceTimer = null;
    let activeAbort = null;

    const groupMeta = [
        { key: 'employees', label: 'الكوادر والهيئة', icon: 'fa-solid fa-user-tie text-primary' },
        { key: 'decisions', label: 'القرارات الإدارية', icon: 'fa-solid fa-file-signature text-amber-600' },
        { key: 'documents', label: 'الوثائق والأرشيف', icon: 'fa-solid fa-file-shield text-emerald-600' },
        { key: 'units', label: 'الوحدات التنظيمية', icon: 'fa-solid fa-sitemap text-primary-light' },
    ];

    const RECENT_PAGES_KEY = 'uas_recent_pages';
    const MAX_RECENT_PAGES = 5;

    function getRecentPages() {
        try {
            const raw = localStorage.getItem(RECENT_PAGES_KEY);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed.slice(0, MAX_RECENT_PAGES) : [];
        } catch {
            return [];
        }
    }

    function recordCurrentPageVisit() {
        const path = window.location.pathname + window.location.search;
        if (!path || /^\/(login|register|two-factor|logout|search\/global)/.test(path)) return;
        const subnavTitle = document.querySelector('#system-subnav-header h2 span.truncate, #system-subnav-header .font-black span:last-child')?.textContent?.trim();
        const rawTitle = (document.title || '').replace(/\s*[—|-]\s*جامعة إب.*$/i, '').trim();
        const title = rawTitle || subnavTitle || path;

        try {
            const existing = getRecentPages().filter((item) => item && item.url !== path);
            existing.unshift({ url: path, title });
            localStorage.setItem(RECENT_PAGES_KEY, JSON.stringify(existing.slice(0, MAX_RECENT_PAGES)));
        } catch {
            // ignore storage errors
        }
    }

    function renderRecentPages(container) {
        const pages = getRecentPages().filter((p) => p && p.url !== (window.location.pathname + window.location.search));
        if (!pages.length) return false;

        container.innerHTML = '';
        const section = document.createElement('div');
        section.className = 'space-y-1';

        const heading = document.createElement('div');
        heading.className = 'px-2 py-1 text-compact font-extrabold text-slate-500 flex items-center gap-1.5 border-b border-slate-100';
        const ico = document.createElement('i');
        ico.className = 'fa-solid fa-clock-rotate-left text-primary text-2xs';
        const span = document.createElement('span');
        span.textContent = 'آخر الصفحات التي زرتها';
        heading.appendChild(ico);
        heading.appendChild(span);
        section.appendChild(heading);

        const list = document.createElement('div');
        list.className = 'divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden bg-white';

        pages.forEach(function (page) {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between gap-2 px-3 py-2 hover:bg-slate-50 transition';

            const link = document.createElement('a');
            link.href = page.url;
            link.className = 'global-search-item min-w-0 flex-1 flex items-center justify-between gap-2';

            const t = document.createElement('span');
            t.className = 'font-bold text-slate-800 truncate';
            t.textContent = page.title || page.url;

            const arrow = document.createElement('i');
            arrow.className = 'fa-solid fa-arrow-left text-2xs text-slate-300 shrink-0';

            link.appendChild(t);
            link.appendChild(arrow);
            row.appendChild(link);
            list.appendChild(row);
        });

        section.appendChild(list);
        container.appendChild(section);
        return true;
    }

    function renderEmptyPrompt(container, title, subtitle) {
        container.innerHTML = '';
        const box = document.createElement('div');
        box.className = 'text-center py-8 text-slate-400 space-y-1';
        const p1 = document.createElement('p');
        p1.className = 'font-bold text-slate-600';
        p1.textContent = title;
        const p2 = document.createElement('p');
        p2.className = 'text-compact text-slate-400';
        p2.textContent = subtitle;
        box.appendChild(p1);
        box.appendChild(p2);
        container.appendChild(box);
    }

    function renderResults(container, data) {
        container.innerHTML = '';
        if (!data || data.total === 0) {
            renderEmptyPrompt(container, 'لا توجد نتائج مطابقة لبحثك.', 'جرب اسماً آخر أو رقماً وظيفياً أو رقم قرار.');
            return;
        }

        groupMeta.forEach(function (meta) {
            const items = data.groups?.[meta.key] || [];
            if (!items.length) return;

            const section = document.createElement('div');
            section.className = 'space-y-1';

            const heading = document.createElement('div');
            heading.className = 'px-2 py-1 text-compact font-extrabold text-slate-500 flex items-center gap-1.5 border-b border-slate-100';
            const ico = document.createElement('i');
            ico.className = meta.icon;
            const span = document.createElement('span');
            span.textContent = meta.label + ` (${items.length})`;
            heading.appendChild(ico);
            heading.appendChild(span);
            section.appendChild(heading);

            const list = document.createElement('div');
            list.className = 'divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden bg-white';

            items.forEach(function (item) {
                const row = document.createElement('div');
                row.className = 'flex items-center justify-between gap-2 px-3 py-2 hover:bg-slate-50 transition';

                const link = document.createElement('a');
                link.href = item.url || '#';
                link.className = 'global-search-item min-w-0 flex-1 block';

                const t = document.createElement('div');
                t.className = 'font-bold text-slate-900 truncate';
                t.textContent = item.title || '';

                const sub = document.createElement('div');
                sub.className = 'text-compact text-slate-500 truncate mt-0.5';
                sub.textContent = item.subtitle || '';

                link.appendChild(t);
                link.appendChild(sub);
                row.appendChild(link);

                const actions = document.createElement('div');
                actions.className = 'flex items-center gap-1.5 shrink-0';

                if (item.badge) {
                    const badge = document.createElement('span');
                    badge.className = 'px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-600 text-2xs font-bold';
                    badge.textContent = item.badge;
                    actions.appendChild(badge);
                }

                if (item.viewer && typeof window.openDocumentViewer === 'function') {
                    const viewBtn = document.createElement('button');
                    viewBtn.type = 'button';
                    viewBtn.className = 'px-2 py-1 rounded bg-primary-surface hover:bg-primary text-primary hover:text-white text-2xs-plus font-bold cursor-pointer transition';
                    viewBtn.textContent = 'معاينة';
                    viewBtn.addEventListener('click', function () {
                        window.closeGlobalSearch();
                        window.openDocumentViewer(item.viewer);
                    });
                    actions.appendChild(viewBtn);
                }

                row.appendChild(actions);
                list.appendChild(row);
            });

            section.appendChild(list);
            container.appendChild(section);
        });
    }

    let activeResultIndex = -1;

    function getAllSearchWrappers() {
        return Array.from(document.querySelectorAll('[data-global-search-wrapper]'));
    }

    function getWrapperEls(wrapper) {
        if (!wrapper) return {};
        return {
            wrapper,
            input: wrapper.querySelector('[data-global-search-input]'),
            clearBtn: wrapper.querySelector('[data-global-search-clear]'),
            kbd: wrapper.querySelector('[data-global-search-kbd]'),
            dropdown: wrapper.querySelector('[data-global-search-dropdown]'),
            results: wrapper.querySelector('[data-global-search-results]'),
        };
    }

    function getVisibleSearchWrapper() {
        return getAllSearchWrappers().find((w) => w.offsetParent !== null) || getAllSearchWrappers()[0] || null;
    }

    function openSearchDropdown(wrapper) {
        const { dropdown } = getWrapperEls(wrapper);
        if (!dropdown) return;
        if (wrapper.id === 'header-global-search-wrapper' || wrapper.id === 'mobile-global-search-wrapper') {
            const rect = wrapper.getBoundingClientRect();
            if (window.innerWidth >= 640) {
                const width = Math.min(window.innerWidth - 24, 520);
                const rightSpace = window.innerWidth - rect.right;
                const maxRight = Math.max(8, window.innerWidth - width - 8);
                dropdown.style.width = width + 'px';
                dropdown.style.top = Math.round(rect.bottom + 6) + 'px';
                dropdown.style.right = Math.max(8, Math.min(Math.round(rightSpace), maxRight)) + 'px';
                dropdown.style.left = 'auto';
                dropdown.style.maxHeight = '';
            } else {
                dropdown.style.width = 'auto';
                dropdown.style.top = Math.round(rect.bottom + 6) + 'px';
                dropdown.style.right = '8px';
                dropdown.style.left = '8px';
                dropdown.style.maxHeight = Math.max(180, window.innerHeight - Math.round(rect.bottom + 14)) + 'px';
            }
        }
        dropdown.classList.remove('hidden');
        dropdown.classList.add('flex');
    }

    function closeSearchDropdown(wrapper) {
        const targets = wrapper ? [wrapper] : getAllSearchWrappers();
        targets.forEach((w) => {
            const { dropdown } = getWrapperEls(w);
            if (!dropdown) return;
            dropdown.classList.add('hidden');
            dropdown.classList.remove('flex');
        });
        activeResultIndex = -1;
    }

    function syncClearAndKbd(wrapper) {
        const { input, clearBtn, kbd } = getWrapperEls(wrapper);
        if (!input) return;
        const hasVal = input.value.trim().length > 0;
        if (clearBtn) {
            clearBtn.classList.toggle('hidden', !hasVal);
            clearBtn.classList.toggle('flex', hasVal);
        }
        if (kbd) {
            kbd.classList.toggle('hidden', hasVal);
        }
    }

    function highlightSearchItem(wrapper, nextIndex) {
        const { results } = getWrapperEls(wrapper);
        if (!results) return;
        const rows = Array.from(results.querySelectorAll('.global-search-item')).map((a) => a.closest('div'));
        rows.forEach((r) => r?.classList.remove('bg-primary-surface'));
        if (rows.length === 0) {
            activeResultIndex = -1;
            return;
        }
        if (nextIndex < 0) nextIndex = rows.length - 1;
        if (nextIndex >= rows.length) nextIndex = 0;
        activeResultIndex = nextIndex;
        const activeRow = rows[activeResultIndex];
        if (activeRow) {
            activeRow.classList.add('bg-primary-surface');
            activeRow.scrollIntoView({ block: 'nearest' });
        }
    }

    async function performSearch(term, sourceWrapper) {
        const wrapper = sourceWrapper || getVisibleSearchWrapper();
        const { results: resultsEl } = getWrapperEls(wrapper);
        if (!wrapper || !resultsEl) return;

        const clean = term.trim();
        if (clean.length < 2) {
            if (renderRecentPages(resultsEl)) {
                openSearchDropdown(wrapper);
                activeResultIndex = -1;
            } else {
                closeSearchDropdown(wrapper);
            }
            return;
        }

        openSearchDropdown(wrapper);
        activeResultIndex = -1;

        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();

        resultsEl.innerHTML = '<div class="text-center py-6 text-slate-400 text-xs"><i class="fa-solid fa-spinner fa-spin text-primary text-base mb-1 block"></i><span>جاري البحث...</span></div>';

        try {
            const url = (wrapper.dataset.searchUrl || '/search/global') + '?q=' + encodeURIComponent(clean);
            const res = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeAbort.signal,
            });
            if (!res.ok) throw new Error('Search HTTP ' + res.status);
            const data = await res.json();
            renderResults(resultsEl, data);

            if (wrapper.id === 'mobile-global-search-wrapper') {
                const pageInput = document.querySelector('#system-subnav-header input[type="search"]:not([disabled]), #system-subnav-header input[name="search"]:not([disabled])');
                if (pageInput) {
                    const localBtn = document.createElement('button');
                    localBtn.type = 'button';
                    localBtn.className = 'w-full text-right px-3 py-2 rounded-lg bg-primary/5 hover:bg-primary/10 border border-primary/20 text-xs font-bold text-primary flex items-center justify-between gap-2 cursor-pointer transition';
                    localBtn.innerHTML = '<span class="flex items-center gap-1.5 min-w-0 truncate"><i class="fa-solid fa-filter text-2xs shrink-0"></i><span class="truncate"></span></span><span class="text-2xs-plus shrink-0">تطبيق</span>';
                    localBtn.querySelector('span.truncate').textContent = `تصفية الصفحة الحالية: "${clean}"`;
                    localBtn.addEventListener('click', function () {
                        pageInput.value = clean;
                        window.closeMobileGlobalSearch?.();
                        if (pageInput.form) {
                            pageInput.form.requestSubmit();
                        } else {
                            pageInput.dispatchEvent(new Event('input', { bubbles: true }));
                        }
                    });
                    resultsEl.prepend(localBtn);
                }
            }
        } catch (err) {
            if (err.name === 'AbortError') return;
            renderEmptyPrompt(resultsEl, 'تعذر إتمام البحث الفوري حالياً.', 'حاول مجدداً أو استخدم البحث في الصفحة.');
        }
    }

    window.openGlobalSearch = function () {
        if (window.innerWidth < 1024 && typeof window.openMobileGlobalSearch === 'function') {
            window.openMobileGlobalSearch();
            return;
        }
        const wrapper = getVisibleSearchWrapper();
        const { input } = getWrapperEls(wrapper);
        if (!input) return;
        input.focus();
        input.select();
        syncClearAndKbd(wrapper);
        if (input.value.trim().length >= 2) {
            performSearch(input.value, wrapper);
        } else {
            const { results: resultsEl } = getWrapperEls(wrapper);
            if (resultsEl && renderRecentPages(resultsEl)) {
                openSearchDropdown(wrapper);
            }
        }
    };

    window.closeGlobalSearch = function () {
        closeSearchDropdown();
    };

    document.addEventListener('input', function (e) {
        const input = e.target?.closest?.('[data-global-search-input]');
        if (!input) return;
        const wrapper = input.closest('[data-global-search-wrapper]');
        syncClearAndKbd(wrapper);
        clearTimeout(debounceTimer);
        const val = input.value;
        debounceTimer = setTimeout(() => performSearch(val, wrapper), 200);
    });

    document.addEventListener('focusin', function (e) {
        const input = e.target?.closest?.('[data-global-search-input]');
        if (!input) return;
        const wrapper = input.closest('[data-global-search-wrapper]');
        syncClearAndKbd(wrapper);
        if (input.value.trim().length >= 2) {
            openSearchDropdown(wrapper);
        } else {
            const { results: resultsEl } = getWrapperEls(wrapper);
            if (resultsEl && renderRecentPages(resultsEl)) {
                openSearchDropdown(wrapper);
            }
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', recordCurrentPageVisit, { once: true });
    } else {
        recordCurrentPageVisit();
    }
    document.addEventListener('uas:page-load', recordCurrentPageVisit);

    document.addEventListener('click', function (e) {
        const clickedWrapper = e.target?.closest?.('[data-global-search-wrapper]');
        if (!clickedWrapper) {
            closeSearchDropdown();
        }
    });

    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && String(e.key).toLowerCase() === 'k') {
            e.preventDefault();
            window.openGlobalSearch();
            return;
        }

        const activeEl = document.activeElement;
        const activeWrapper = activeEl?.closest?.('[data-global-search-wrapper]');

        if (e.key === 'Escape') {
            closeSearchDropdown();
            if (typeof window.closeMobileGlobalSearch === 'function') {
                window.closeMobileGlobalSearch();
            }
            if (activeWrapper && activeEl === getWrapperEls(activeWrapper).input) {
                activeEl.blur();
            }
            return;
        }

        if (!activeWrapper) return;
        const { dropdown, results } = getWrapperEls(activeWrapper);
        if (!dropdown || dropdown.classList.contains('hidden')) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            highlightSearchItem(activeWrapper, activeResultIndex + 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            highlightSearchItem(activeWrapper, activeResultIndex - 1);
        } else if (e.key === 'Enter') {
            const links = Array.from(results?.querySelectorAll('.global-search-item') || []);
            const target = activeResultIndex >= 0 ? links[activeResultIndex] : links[0];
            if (target && target.getAttribute('href') && target.getAttribute('href') !== '#') {
                e.preventDefault();
                window.location.href = target.getAttribute('href');
            }
        }
    });
}
