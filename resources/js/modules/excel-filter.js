/**
 * Excel-style column header AutoFilter dropdowns (`[data-excel-filter]`).
 * Arrows are toggled via the header "تصفية" button (`toggleExcelFilters`),
 * and clicking either the arrow or the column cell opens the filter menu.
 */
if (!window.__uasExcelFilterBound) {
    window.__uasExcelFilterBound = true;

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
        const activeFilters = Array.from(main.querySelectorAll('[data-excel-filter][data-filter-active="1"]'));
        const isCurrentlyActive = main.classList.contains('excel-filters-active') || triggerBtn?.getAttribute('aria-pressed') === 'true';
        const willActivate = !isCurrentlyActive;
        closeActiveExcelMenu();

        // عند إلغاء التفعيل مع وجود فلاتر نشطة، تُمسح جميع الفلاتر ويعود الجدول للوضع الافتراضي بدون فلترة
        if (!willActivate && activeFilters.length > 0) {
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

            if (targetForm) {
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
                return;
            }
        }

        applyExcelFilterVisibility(willActivate, main);

        if (triggerBtn instanceof HTMLElement) {
            triggerBtn.setAttribute('aria-pressed', String(willActivate));
            triggerBtn.setAttribute('aria-expanded', String(willActivate));
            triggerBtn.classList.toggle('bg-primary/10', willActivate);
            triggerBtn.classList.toggle('text-primary', willActivate);
            triggerBtn.classList.toggle('border-primary/40', willActivate);
        }
    };

    function syncInitialExcelFilterState() {
        const main = document.getElementById('system-main-container') || document;
        const hasActiveFilter = main.querySelector('[data-excel-filter][data-filter-active="1"]') !== null;
        if (hasActiveFilter) {
            applyExcelFilterVisibility(true, main);
            document.querySelectorAll('[data-excel-filter-toggle]').forEach((btn) => {
                btn.setAttribute('aria-pressed', 'true');
                btn.setAttribute('aria-expanded', 'true');
                btn.classList.add('bg-primary/10', 'text-primary', 'border-primary/40');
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
            searchEl.focus({ preventScroll: true });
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
        if (e.key === 'Escape' && openMenu) {
            closeActiveExcelMenu();
        }
    });

    window.addEventListener('resize', () => {
        if (openMenu && openBtn) positionMenu(openBtn, openMenu);
    });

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
