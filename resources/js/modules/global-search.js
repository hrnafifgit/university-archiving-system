// ============================================================================
// Stage 4: البحث الفوري الشامل (Ctrl+K + Header Search Button)
// ============================================================================
if (!window.__uasGlobalSearchBound) {
    window.__uasGlobalSearchBound = true;

    let activeAbort = null;

    const groupMeta = [
        { key: 'employees', label: 'الكوادر والهيئة', icon: 'fa-solid fa-user-tie text-primary' },
        { key: 'decisions', label: 'القرارات الإدارية', icon: 'fa-solid fa-file-signature text-amber-600' },
        { key: 'documents', label: 'الوثائق والأرشيف', icon: 'fa-solid fa-file-shield text-emerald-600' },
        { key: 'units', label: 'الوحدات التنظيمية', icon: 'fa-solid fa-sitemap text-indigo-600' },
        { key: 'users', label: 'حسابات المستخدمين', icon: 'fa-solid fa-users-gear text-primary' },
        { key: 'change_requests', label: 'طلبات الاعتماد', icon: 'fa-solid fa-code-pull-request text-amber-600' },
        { key: 'audit_logs', label: 'سجل التدقيق', icon: 'fa-solid fa-clipboard-list text-slate-600' },
    ];

    function detectMobileSearchContext() {
        const path = window.location.pathname || '/';
        const params = new URLSearchParams(window.location.search || '');
        const tab = params.get('tab') || '';
        const type = params.get('type') || '';

        if (path.startsWith('/reports')) {
            if (!type || type === 'individual') {
                return { context: 'reports_individual', placeholder: 'ابحث عن كادر لعرض بيان حالته...' };
            }
            if (type === 'roster_19') {
                return { context: 'employees', placeholder: 'ابحث في كشف الكادر...' };
            }
            return { context: 'all', placeholder: 'ابحث بالاسم، الرقم الوظيفي، القرار، أو الوثيقة...' };
        }
        if (path.startsWith('/employees')) {
            return { context: 'employees', placeholder: 'ابحث عن كادر بالاسم أو الرقم الوظيفي...' };
        }
        if (path.startsWith('/decisions')) {
            return { context: 'decisions', placeholder: 'ابحث برقم القرار أو اسم الكادر...' };
        }
        if (path.startsWith('/archive')) {
            return { context: 'archive', placeholder: 'ابحث في الوثائق والأرشيف...' };
        }
        if (path.startsWith('/master-data')) {
            return { context: 'master_data', placeholder: 'ابحث في الهيكل التنظيمي...' };
        }
        if (path.startsWith('/users')) {
            if (tab === 'matrix') {
                return { context: 'users_matrix', placeholder: 'ابحث عن حساب لإدارة صلاحياته...' };
            }
            return { context: 'users', placeholder: 'ابحث عن حساب بالاسم أو اسم الدخول...' };
        }
        if (path.startsWith('/change-requests')) {
            return { context: 'change_requests', placeholder: 'ابحث في طلبات الاعتماد...' };
        }
        if (path.startsWith('/audit-logs')) {
            return { context: 'audit_logs', placeholder: 'ابحث في سجل التدقيق...' };
        }
        return { context: 'all', placeholder: 'ابحث بالاسم، الرقم الوظيفي، القرار، أو الوثيقة...' };
    }

    window.getMobileSearchContext = detectMobileSearchContext;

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
                if (item.action === 'individual_preview') {
                    link.setAttribute('data-no-pjax', '');
                    link.addEventListener('click', function (ev) {
                        if (typeof window.loadIndividualEmployee === 'function' && document.getElementById('individual-preview-pane')) {
                            ev.preventDefault();
                            window.closeMobileGlobalSearch?.();
                            window.closeGlobalSearch?.();
                            window.loadIndividualEmployee(item.id, item.url, true);
                        }
                    });
                } else if (item.action === 'edit_user' && item.user) {
                    link.setAttribute('data-no-pjax', '');
                    link.addEventListener('click', function (ev) {
                        if (typeof window.openEditUserModal === 'function' && document.getElementById('modal-edit-user')) {
                            ev.preventDefault();
                            window.closeMobileGlobalSearch?.();
                            window.closeGlobalSearch?.();
                            const tempBtn = document.createElement('button');
                            tempBtn.setAttribute('data-user', JSON.stringify(item.user));
                            tempBtn.setAttribute('data-update-url', item.update_url || '');
                            window.openEditUserModal(tempBtn);
                        }
                    });
                }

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
            closeSearchDropdown(wrapper);
            return;
        }

        openSearchDropdown(wrapper);
        activeResultIndex = -1;

        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();

        resultsEl.innerHTML = '<div class="text-center py-6 text-slate-400 text-xs"><i class="fa-solid fa-spinner fa-spin text-primary text-base mb-1 block"></i><span>جاري البحث...</span></div>';

        try {
            const isMobileBar = wrapper.id === 'mobile-global-search-wrapper';
            const ctxInfo = isMobileBar ? detectMobileSearchContext() : { context: 'all' };
            const url = (wrapper.dataset.searchUrl || '/search/global')
                + '?q=' + encodeURIComponent(clean)
                + (ctxInfo.context !== 'all' ? '&context=' + encodeURIComponent(ctxInfo.context) : '');
            const res = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: activeAbort.signal,
            });
            if (!res.ok) throw new Error('Search HTTP ' + res.status);
            const data = await res.json();
            renderResults(resultsEl, data);
            wrapper.dataset.searchedQuery = clean;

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
                        pageInput.focus({ preventScroll: true });
                        window.closeMobileGlobalSearch?.();
                        if (pageInput.form) {
                            pageInput.form.requestSubmit();
                        } else {
                            pageInput.dispatchEvent(new KeyboardEvent('keydown', {
                                key: 'Enter',
                                bubbles: true,
                                cancelable: true,
                            }));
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
    };

    window.closeGlobalSearch = function () {
        closeSearchDropdown();
    };

    document.addEventListener('input', function (e) {
        const input = e.target?.closest?.('[data-global-search-input]');
        if (!input) return;
        const wrapper = input.closest('[data-global-search-wrapper]');
        syncClearAndKbd(wrapper);
        if (activeAbort) activeAbort.abort();
        if (wrapper) delete wrapper.dataset.searchedQuery;
        closeSearchDropdown(wrapper);
    });

    document.addEventListener('focusin', function (e) {
        const input = e.target?.closest?.('[data-global-search-input]');
        if (!input) return;
        const wrapper = input.closest('[data-global-search-wrapper]');
        syncClearAndKbd(wrapper);
        if (wrapper.dataset.searchedQuery === input.value.trim() && input.value.trim().length >= 2) {
            openSearchDropdown(wrapper);
        }
    });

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
        const { input, dropdown, results } = getWrapperEls(activeWrapper);
        if (e.key === 'Enter') {
            const clean = input?.value.trim() || '';
            if (clean.length < 2) {
                e.preventDefault();
                closeSearchDropdown(activeWrapper);
                return;
            }
            if (activeWrapper.dataset.searchedQuery !== clean || dropdown?.classList.contains('hidden')) {
                e.preventDefault();
                performSearch(clean, activeWrapper);
                return;
            }
        }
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
