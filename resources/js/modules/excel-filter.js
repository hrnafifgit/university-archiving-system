/**
 * Excel-style column header AutoFilter dropdowns (`[data-excel-filter]`).
 * Arrows are toggled via the header "تصفية" button (`toggleExcelFilters`),
 * and clicking either the arrow or the column cell opens the filter menu.
 */
if (!window.__uasExcelFilterBound) {
    window.__uasExcelFilterBound = true;

    const mobileMedia = window.matchMedia('(max-width: 767.98px)');

    function isMobileViewport() {
        return mobileMedia.matches;
    }

    let openMenu = null;
    let openBtn = null;
    let openOrigParent = null;

    function closeActiveExcelMenu() {
        if (openMenu) {
            openMenu.classList.add('hidden');
            openMenu.style.top = '';
            openMenu.style.left = '';
            openMenu.style.right = '';
            if (openOrigParent && openMenu.parentElement === document.body) {
                openOrigParent.appendChild(openMenu);
            }
        }
        if (openBtn) {
            openBtn.setAttribute('aria-expanded', 'false');
        }
        openMenu = null;
        openBtn = null;
        openOrigParent = null;
    }

    function updateToggleButtonAppearance(btn, { expanded, pressed, highlight }) {
        if (!(btn instanceof HTMLElement)) return;
        btn.setAttribute('aria-pressed', String(Boolean(pressed)));
        btn.setAttribute('aria-expanded', String(Boolean(expanded)));
        btn.classList.toggle('bg-primary/10', Boolean(highlight));
        btn.classList.toggle('text-primary', Boolean(highlight));
        btn.classList.toggle('border-primary/40', Boolean(highlight));
    }

    function hasActiveExcelFilters(main) {
        return main.querySelector('[data-excel-filter][data-filter-active="1"]') !== null;
    }

    function clearAllExcelFilters(main) {
        const activeFilters = Array.from(main.querySelectorAll('[data-excel-filter][data-filter-active="1"]'));
        if (activeFilters.length === 0) {
            return false;
        }

        let targetForm = null;
        activeFilters.forEach((wrapper) => {
            const input = wrapper.querySelector('[data-excel-filter-input]');
            if (input) {
                input.value = '';
            }
            const formId = wrapper.getAttribute('data-filter-form');
            const form = formId ? document.getElementById(formId) : input?.form;
            if (form && !targetForm) {
                targetForm = form;
            }
        });

        if (!targetForm) {
            return false;
        }

        const actionUrl = new URL(targetForm.getAttribute('action') || window.location.href, window.location.origin);
        const params = new URLSearchParams(window.location.search);
        activeFilters.forEach((wrapper) => {
            const name = wrapper.getAttribute('data-filter-name');
            if (name) params.delete(name);
        });
        targetForm.querySelectorAll('[data-excel-filter-input]').forEach((inp) => {
            if (inp.name) params.delete(inp.name);
        });
        params.delete('page');

        const queryStr = params.toString();
        const cleanUrl = actionUrl.pathname + (queryStr ? `?${queryStr}` : '');
        if (typeof window.pjaxNavigate === 'function') {
            window.pjaxNavigate(cleanUrl);
        } else {
            window.location.href = cleanUrl;
        }
        return true;
    }

    function resolveMobileFilterAnchor(main) {
        const scrollWithMobile = main.querySelector('[data-mobile-list-id]');
        if (scrollWithMobile) {
            const listId = scrollWithMobile.getAttribute('data-mobile-list-id');
            const listEl = listId ? document.getElementById(listId) : null;
            if (listEl && listEl.parentElement) {
                return { anchor: listEl, position: 'before' };
            }
        }

        const mobileList = main.querySelector('#cr-mobile-list, [id$="-mobile-list"]');
        if (mobileList && mobileList.parentElement) {
            return { anchor: mobileList, position: 'before' };
        }

        const reportPreview = main.querySelector('#report-preview-container');
        if (reportPreview && reportPreview.parentElement) {
            return { anchor: reportPreview, position: 'before' };
        }

        if (main.firstElementChild) {
            return { anchor: main.firstElementChild, position: 'before' };
        }

        return null;
    }

    function readExcelFilterDefinitions(main) {
        const defs = [];
        const seenNames = new Set();

        main.querySelectorAll('[data-excel-filter]').forEach((wrapper) => {
            if (wrapper.closest('th.hidden')) {
                return;
            }
            const name = wrapper.getAttribute('data-filter-name') || '';
            if (!name || seenNames.has(name)) {
                return;
            }
            seenNames.add(name);

            const input = wrapper.querySelector('[data-excel-filter-input]');
            const formId = wrapper.getAttribute('data-filter-form') || '';
            const labelEl = wrapper.querySelector(':scope > span');
            const label = (labelEl?.textContent || name).trim();
            const selected = input ? input.value : '';
            const isActive = wrapper.getAttribute('data-filter-active') === '1';

            const menu = (openMenu && openMenu._ownerWrapper === wrapper)
                ? openMenu
                : wrapper.querySelector('[data-excel-filter-menu]');
            const options = [];
            if (menu) {
                menu.querySelectorAll('[role="option"][data-excel-filter-option]').forEach((optBtn) => {
                    const value = optBtn.getAttribute('data-value') ?? '';
                    const optLabel = (optBtn.querySelector('span')?.textContent ?? optBtn.textContent ?? '').trim();
                    options.push({ value, label: optLabel || value });
                });
            }

            if (options.length === 0) {
                return;
            }

            defs.push({ name, formId, label, selected, isActive, options, wrapper });
        });

        return defs;
    }

    function closeMobileFilterBar(main = document.getElementById('system-main-container') || document, triggerBtn = null) {
        const bar = main.querySelector('[data-mobile-excel-filter-bar]');
        if (bar) {
            bar.classList.add('hidden');
        }
        const hasActive = hasActiveExcelFilters(main);
        const buttons = triggerBtn
            ? [triggerBtn]
            : Array.from(document.querySelectorAll('[data-excel-filter-toggle]'));
        buttons.forEach((btn) => {
            updateToggleButtonAppearance(btn, {
                expanded: false,
                pressed: hasActive,
                highlight: hasActive,
            });
        });
    }

    function syncMobileFilterBarDraftState(bar, defsByName) {
        let activeCount = 0;
        bar.querySelectorAll('select[data-mobile-filter-select]').forEach((select) => {
            const val = select.value;
            const isSelected = val !== '' && val !== 'all';
            if (isSelected) {
                activeCount += 1;
            }
            select.classList.toggle('border-primary', isSelected);
            select.classList.toggle('bg-primary/5', isSelected);
            select.classList.toggle('text-primary', isSelected);
            select.classList.toggle('font-bold', isSelected);
            select.classList.toggle('border-slate-300', !isSelected);
            select.classList.toggle('bg-white', !isSelected);
            select.classList.toggle('text-slate-800', !isSelected);
            select.classList.toggle('font-medium', !isSelected);
        });

        const countBadge = bar.querySelector('[data-mobile-filter-count]');
        if (countBadge) {
            if (activeCount > 0) {
                countBadge.textContent = `${activeCount} نشط`;
                countBadge.classList.remove('hidden');
            } else {
                countBadge.textContent = '';
                countBadge.classList.add('hidden');
            }
        }

        const clearBtn = bar.querySelector('[data-mobile-filter-clear]');
        if (clearBtn) {
            const hasUrlActive = Array.from(defsByName.values()).some((d) => d.isActive);
            clearBtn.classList.toggle('hidden', !hasUrlActive && activeCount === 0);
        }
    }

    function buildMobileFilterBar(main) {
        const defs = readExcelFilterDefinitions(main);
        const anchorInfo = resolveMobileFilterAnchor(main);
        if (defs.length === 0 || !anchorInfo) {
            return null;
        }

        const existing = main.querySelector('[data-mobile-excel-filter-bar]');
        if (existing) {
            existing.remove();
        }

        const defsByName = new Map(defs.map((d) => [d.name, d]));
        const bar = document.createElement('div');
        bar.setAttribute('data-mobile-excel-filter-bar', '');
        bar.setAttribute('dir', 'rtl');
        bar.setAttribute('role', 'region');
        bar.setAttribute('aria-label', 'شريط تصفية النتائج');
        bar.className = 'hidden md:hidden print:hidden shrink-0 bg-slate-50/95 border-b border-slate-200 px-3 py-2.5 rounded-t-lg text-right select-none';

        const header = document.createElement('div');
        header.className = 'flex items-center justify-between gap-2 mb-2';

        const titleWrap = document.createElement('div');
        titleWrap.className = 'flex items-center gap-1.5 min-w-0';

        const titleIcon = document.createElement('i');
        titleIcon.className = 'fa-solid fa-filter text-primary text-xs shrink-0';
        titleIcon.setAttribute('aria-hidden', 'true');

        const titleText = document.createElement('span');
        titleText.className = 'text-xs font-extrabold text-slate-800 truncate';
        titleText.textContent = 'تصفية النتائج';

        const countBadge = document.createElement('span');
        countBadge.setAttribute('data-mobile-filter-count', '');
        countBadge.className = 'hidden px-1.5 py-0.5 rounded-full bg-primary/10 text-primary text-2xs font-bold leading-none shrink-0';

        titleWrap.append(titleIcon, titleText, countBadge);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.setAttribute('data-mobile-filter-close', '');
        closeBtn.setAttribute('aria-label', 'إغلاق شريط التصفية');
        closeBtn.className = 'inline-flex items-center justify-center w-7 h-7 rounded-md bg-white border border-slate-200 text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition shrink-0 cursor-pointer';
        const closeIcon = document.createElement('i');
        closeIcon.className = 'fa-solid fa-xmark text-xs';
        closeIcon.setAttribute('aria-hidden', 'true');
        closeBtn.appendChild(closeIcon);

        header.append(titleWrap, closeBtn);

        const grid = document.createElement('div');
        grid.className = 'grid grid-cols-1 min-[360px]:grid-cols-2 gap-2 max-h-[50dvh] overflow-y-auto overscroll-contain pb-0.5';

        defs.forEach((def, idx) => {
            const field = document.createElement('div');
            field.className = 'flex flex-col gap-1 min-w-0';

            const selectId = `uas-mobile-filter-${idx}-${def.name.replace(/[^a-zA-Z0-9_-]/g, '')}`;
            const labelEl = document.createElement('label');
            labelEl.setAttribute('for', selectId);
            labelEl.className = 'text-2xs font-bold text-slate-600 truncate';
            labelEl.textContent = def.label;

            const select = document.createElement('select');
            select.id = selectId;
            select.setAttribute('data-mobile-filter-select', def.name);
            select.setAttribute('data-filter-form', def.formId);
            select.className = 'w-full h-10 px-2.5 py-1.5 rounded-md border border-slate-300 bg-white text-slate-800 font-medium focus:outline-none focus:border-primary transition min-w-0';

            def.options.forEach((opt) => {
                const optionEl = document.createElement('option');
                optionEl.value = opt.value;
                optionEl.textContent = opt.label;
                if (opt.value === def.selected || (opt.value === '' && (def.selected === '' || def.selected === 'all'))) {
                    optionEl.selected = true;
                }
                select.appendChild(optionEl);
            });

            select.addEventListener('change', () => {
                syncMobileFilterBarDraftState(bar, defsByName);
            });

            field.append(labelEl, select);
            grid.appendChild(field);
        });

        const footer = document.createElement('div');
        footer.className = 'flex items-center gap-2 mt-2.5 pt-2 border-t border-slate-200/80';

        const applyBtn = document.createElement('button');
        applyBtn.type = 'button';
        applyBtn.setAttribute('data-mobile-filter-apply', '');
        applyBtn.className = 'flex-1 h-9 px-3 rounded-md bg-primary hover:bg-primary-dark text-white text-xs font-bold inline-flex items-center justify-center gap-1.5 shadow-2xs transition cursor-pointer';
        const applyIcon = document.createElement('i');
        applyIcon.className = 'fa-solid fa-check text-[11px]';
        applyIcon.setAttribute('aria-hidden', 'true');
        const applyText = document.createElement('span');
        applyText.textContent = 'تطبيق التصفية';
        applyBtn.append(applyIcon, applyText);

        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.setAttribute('data-mobile-filter-clear', '');
        clearBtn.className = 'hidden h-9 px-3 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 text-xs font-bold inline-flex items-center justify-center gap-1 transition shrink-0 cursor-pointer';
        const clearIcon = document.createElement('i');
        clearIcon.className = 'fa-solid fa-rotate-left text-[11px]';
        clearIcon.setAttribute('aria-hidden', 'true');
        const clearText = document.createElement('span');
        clearText.textContent = 'مسح الكل';
        clearBtn.append(clearIcon, clearText);

        footer.append(applyBtn, clearBtn);
        bar.append(header, grid, footer);

        closeBtn.addEventListener('click', () => {
            closeMobileFilterBar(main);
        });

        applyBtn.addEventListener('click', () => {
            let targetForm = null;
            bar.querySelectorAll('select[data-mobile-filter-select]').forEach((select) => {
                const name = select.getAttribute('data-mobile-filter-select') || '';
                const val = select.value;
                const def = defsByName.get(name);
                if (!def) return;
                const input = def.wrapper.querySelector('[data-excel-filter-input]');
                if (input) {
                    input.value = val;
                }
                const form = def.formId ? document.getElementById(def.formId) : input?.form;
                if (form && !targetForm) {
                    targetForm = form;
                }
            });

            closeMobileFilterBar(main);

            if (targetForm) {
                if (typeof targetForm.requestSubmit === 'function') {
                    targetForm.requestSubmit();
                } else {
                    targetForm.submit();
                }
            }
        });

        clearBtn.addEventListener('click', () => {
            closeMobileFilterBar(main);
            const cleared = clearAllExcelFilters(main);
            if (!cleared) {
                bar.querySelectorAll('select[data-mobile-filter-select]').forEach((select) => {
                    select.value = '';
                });
                syncMobileFilterBarDraftState(bar, defsByName);
            }
        });

        if (anchorInfo.position === 'before') {
            anchorInfo.anchor.parentElement.insertBefore(bar, anchorInfo.anchor);
        } else {
            anchorInfo.anchor.prepend(bar);
        }

        syncMobileFilterBarDraftState(bar, defsByName);
        return bar;
    }

    function applyExcelFilterVisibility(active, scope = document) {
        const root = scope instanceof Element ? scope : (document.getElementById('system-main-container') || document);
        root.classList?.toggle('excel-filters-active', active);
        root.querySelectorAll('[data-excel-filter]').forEach((wrapper) => {
            const isFiltered = wrapper.getAttribute('data-filter-active') === '1';
            const isAlwaysOpen = wrapper.getAttribute('data-always-open') === '1';
            const btn = wrapper.querySelector('[data-excel-filter-btn]');
            const th = wrapper.closest('th');
            if (btn) {
                const shouldShow = active || isFiltered || isAlwaysOpen;
                btn.classList.toggle('hidden', !shouldShow);
                btn.classList.toggle('inline-flex', shouldShow);
            }
            if (th) {
                th.classList.toggle('cursor-pointer', active || isAlwaysOpen);
                th.classList.toggle('hover:bg-slate-100/90', active || isAlwaysOpen);
            }
        });
    }

    window.toggleExcelFilters = function (triggerBtn) {
        const main = document.getElementById('system-main-container') || document;
        closeActiveExcelMenu();

        if (isMobileViewport()) {
            const existingBar = main.querySelector('[data-mobile-excel-filter-bar]');
            const isOpen = existingBar !== null && !existingBar.classList.contains('hidden');
            if (isOpen) {
                closeMobileFilterBar(main, triggerBtn);
                return;
            }

            const bar = buildMobileFilterBar(main);
            if (!bar) {
                return;
            }
            bar.classList.remove('hidden');
            updateToggleButtonAppearance(triggerBtn, {
                expanded: true,
                pressed: true,
                highlight: true,
            });
            bar.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            return;
        }

        const isCurrentlyActive = main.classList.contains('excel-filters-active') || triggerBtn?.getAttribute('aria-pressed') === 'true';
        const willActivate = !isCurrentlyActive;

        // عند إلغاء التفعيل مع وجود فلاتر نشطة، تُمسح جميع الفلاتر ويعود الجدول للوضع الافتراضي بدون فلترة
        if (!willActivate && clearAllExcelFilters(main)) {
            return;
        }

        applyExcelFilterVisibility(willActivate, main);

        updateToggleButtonAppearance(triggerBtn, {
            expanded: willActivate,
            pressed: willActivate,
            highlight: willActivate,
        });
    };

    function syncInitialExcelFilterState() {
        const main = document.getElementById('system-main-container') || document;
        const hasActiveFilter = hasActiveExcelFilters(main);
        const existingBar = main.querySelector('[data-mobile-excel-filter-bar]');
        if (existingBar) {
            existingBar.classList.add('hidden');
        }

        if (isMobileViewport()) {
            document.querySelectorAll('[data-excel-filter-toggle]').forEach((btn) => {
                updateToggleButtonAppearance(btn, {
                    expanded: false,
                    pressed: hasActiveFilter,
                    highlight: hasActiveFilter,
                });
            });
            return;
        }

        if (hasActiveFilter) {
            applyExcelFilterVisibility(true, main);
            document.querySelectorAll('[data-excel-filter-toggle]').forEach((btn) => {
                updateToggleButtonAppearance(btn, {
                    expanded: true,
                    pressed: true,
                    highlight: true,
                });
            });
        }
    }

    function positionMenu(anchorEl, menu) {
        const rect = anchorEl.getBoundingClientRect();
        const menuWidth = menu.offsetWidth || 224;
        const margin = 8;

        let left = rect.right - menuWidth;
        if (left < margin) left = margin;
        if (left + menuWidth > window.innerWidth - margin) {
            left = Math.max(margin, window.innerWidth - menuWidth - margin);
        }

        const spaceBelow = window.innerHeight - rect.bottom;
        const menuHeight = menu.offsetHeight || 220;
        let top = rect.bottom + 4;
        if (spaceBelow < menuHeight + margin && rect.top > menuHeight + margin) {
            top = Math.max(margin, rect.top - menuHeight - 4);
        }

        menu.style.left = `${Math.round(left)}px`;
        menu.style.top = `${Math.round(top)}px`;
        menu.style.right = 'auto';
    }

    function openFilterMenuForWrapper(wrapper) {
        if (!wrapper) return;
        const btn = wrapper.querySelector('[data-excel-filter-btn]');
        const menu = wrapper.querySelector('[data-excel-filter-menu]');
        if (!btn || !menu) return;

        if (openBtn === btn) {
            closeActiveExcelMenu();
            return;
        }

        closeActiveExcelMenu();
        menu._ownerWrapper = wrapper;
        openOrigParent = menu.parentElement;
        openMenu = menu;
        openBtn = btn;

        if (menu.parentElement !== document.body) {
            document.body.appendChild(menu);
        }
        menu.classList.remove('hidden');
        positionMenu(btn.offsetParent ? btn : wrapper, menu);
        btn.setAttribute('aria-expanded', 'true');

        const searchEl = menu.querySelector('[data-excel-filter-search]');
        if (searchEl) {
            searchEl.value = '';
            menu.querySelectorAll('[data-excel-filter-option][data-search-text]').forEach((el) => {
                el.classList.remove('hidden');
            });
            if (!isMobileViewport()) {
                searchEl.focus({ preventScroll: true });
            }
        }
    }

    document.addEventListener('click', (e) => {
        const target = e.target instanceof Element ? e.target : null;
        if (!target) return;

        const optBtn = target.closest('[data-excel-filter-option]');
        if (optBtn) {
            e.preventDefault();
            e.stopPropagation();
            const menu = optBtn.closest('[data-excel-filter-menu]');
            const ownerWrapper = menu?._ownerWrapper || optBtn.closest('[data-excel-filter]');
            const val = optBtn.getAttribute('data-value') ?? '';
            if (ownerWrapper) {
                const formId = ownerWrapper.getAttribute('data-filter-form');
                const hiddenInput = ownerWrapper.querySelector('[data-excel-filter-input]');
                if (hiddenInput) hiddenInput.value = val;

                const form = formId ? document.getElementById(formId) : hiddenInput?.form;
                closeActiveExcelMenu();

                if (form) {
                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                }
            } else {
                closeActiveExcelMenu();
            }
            return;
        }

        const removeColBtn = target.closest('[data-excel-remove-col]');
        if (removeColBtn) {
            e.preventDefault();
            e.stopPropagation();
            const colKey = removeColBtn.getAttribute('data-excel-remove-col') || '';
            closeActiveExcelMenu();
            if (colKey && typeof window.removeCustomColumn === 'function') {
                window.removeCustomColumn(colKey);
            }
            return;
        }

        const triggerBtn = target.closest('[data-excel-filter-btn]');
        if (triggerBtn) {
            e.preventDefault();
            e.stopPropagation();
            openFilterMenuForWrapper(triggerBtn.closest('[data-excel-filter]'));
            return;
        }

        const th = target.closest('th');
        const main = document.getElementById('system-main-container');
        if (th) {
            const wrapper = th.querySelector('[data-excel-filter]');
            const isAlwaysOpen = wrapper?.getAttribute('data-always-open') === '1';
            if (wrapper && (isAlwaysOpen || main?.classList.contains('excel-filters-active')) && !target.closest('a, input, select, button')) {
                e.preventDefault();
                e.stopPropagation();
                openFilterMenuForWrapper(wrapper);
                return;
            }
        }

        if (openMenu && !openMenu.contains(target)) {
            closeActiveExcelMenu();
        }
    });

    document.addEventListener('input', (e) => {
        const input = e.target instanceof Element ? e.target.closest('[data-excel-filter-search]') : null;
        if (!input) return;
        const menu = input.closest('[data-excel-filter-menu]');
        if (!menu) return;
        const q = input.value.trim().toLowerCase();
        menu.querySelectorAll('[data-excel-filter-option][data-search-text]').forEach((btn) => {
            const text = (btn.getAttribute('data-search-text') || '').toLowerCase();
            btn.classList.toggle('hidden', q !== '' && !text.includes(q));
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (openMenu) {
                closeActiveExcelMenu();
            } else if (isMobileViewport()) {
                const main = document.getElementById('system-main-container') || document;
                const bar = main.querySelector('[data-mobile-excel-filter-bar]');
                if (bar && !bar.classList.contains('hidden')) {
                    closeMobileFilterBar(main);
                }
            }
        }
    });

    window.addEventListener('resize', () => {
        if (openMenu && openBtn) positionMenu(openBtn, openMenu);
    });

    const handleViewportChange = (e) => {
        const main = document.getElementById('system-main-container') || document;
        closeActiveExcelMenu();
        if (e.matches) {
            const hasActive = hasActiveExcelFilters(main);
            document.querySelectorAll('[data-excel-filter-toggle]').forEach((btn) => {
                updateToggleButtonAppearance(btn, {
                    expanded: false,
                    pressed: hasActive,
                    highlight: hasActive,
                });
            });
        } else {
            const existingBar = main.querySelector('[data-mobile-excel-filter-bar]');
            if (existingBar) {
                existingBar.classList.add('hidden');
            }
            const hasActive = hasActiveExcelFilters(main);
            const desktopActive = hasActive || main.classList.contains('excel-filters-active');
            document.querySelectorAll('[data-excel-filter-toggle]').forEach((btn) => {
                updateToggleButtonAppearance(btn, {
                    expanded: desktopActive,
                    pressed: desktopActive,
                    highlight: desktopActive,
                });
            });
        }
    };

    if (typeof mobileMedia.addEventListener === 'function') {
        mobileMedia.addEventListener('change', handleViewportChange);
    } else if (typeof mobileMedia.addListener === 'function') {
        mobileMedia.addListener(handleViewportChange);
    }

    document.addEventListener('uas:page-load', () => {
        closeActiveExcelMenu();
        syncInitialExcelFilterState();
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncInitialExcelFilterState, { once: true });
    } else {
        syncInitialExcelFilterState();
    }
}
