/**
 * Dynamic single-field hierarchical unit tree dropdown controller.
 * Supports arbitrary depth, Arabic-normalized live search, auto-expand ancestors,
 * clear/reset, Escape/click-outside close, and programmatic value updates.
 */
function normalizeArabic(text) {
    return String(text || '')
        .toLowerCase()
        .replace(/[\u0640\u064B-\u065F\u0670]/g, '')
        .replace(/[أإآٱ]/g, 'ا')
        .replace(/ة/g, 'ه')
        .replace(/ى/g, 'ي')
        .replace(/\s+/g, ' ')
        .trim();
}

function getParts(root) {
    return {
        input: root.querySelector('[data-unit-tree-value]'),
        trigger: root.querySelector('[data-unit-tree-trigger]'),
        label: root.querySelector('[data-unit-tree-label]'),
        clearBtn: root.querySelector('[data-unit-tree-clear]'),
        chevron: root.querySelector('[data-unit-tree-chevron]'),
        panel: root.querySelector('[data-unit-tree-panel]'),
        search: root.querySelector('[data-unit-tree-search]'),
        empty: root.querySelector('[data-unit-tree-empty]'),
    };
}

function expandAncestors(root, item) {
    let cursor = item?.parentElement;
    while (cursor && cursor !== root) {
        if (cursor.hasAttribute('data-unit-tree-children')) {
            cursor.classList.remove('hidden');
            const parentItem = cursor.parentElement;
            const toggle = parentItem?.querySelector(':scope > [data-unit-tree-option] [data-unit-tree-toggle]');
            if (toggle) toggle.textContent = '−';
        }
        cursor = cursor.parentElement;
    }
}

function setAllBranches(root, expand) {
    root.querySelectorAll('[data-unit-tree-item]').forEach((item) => {
        const children = item.querySelector(':scope > [data-unit-tree-children]');
        const toggle = item.querySelector(':scope > [data-unit-tree-option] [data-unit-tree-toggle]');
        if (!children) return;
        const level = parseInt(item.getAttribute('data-level') || '1', 10);
        const shouldOpen = expand || level === 1;
        children.classList.toggle('hidden', !shouldOpen);
        if (toggle) toggle.textContent = shouldOpen ? '−' : '+';
    });
}

function filterTree(root, rawQuery) {
    const { empty, input } = getParts(root);
    const query = normalizeArabic(rawQuery);
    const items = Array.from(root.querySelectorAll('[data-unit-tree-item]'));

    if (!query) {
        items.forEach((item) => item.classList.remove('hidden'));
        setAllBranches(root, false);
        const selectedId = input?.value || '';
        if (selectedId) {
            const selectedOpt = root.querySelector(`[data-unit-tree-option][data-unit-id="${CSS.escape(selectedId)}"]`);
            if (selectedOpt) expandAncestors(root, selectedOpt.closest('[data-unit-tree-item]'));
        }
        empty?.classList.add('hidden');
        return;
    }

    let matchCount = 0;
    items.forEach((item) => item.classList.add('hidden'));
    items.forEach((item) => {
        const haystack = normalizeArabic(item.getAttribute('data-search-text') || '');
        if (haystack.includes(query)) {
            matchCount += 1;
            item.classList.remove('hidden');
            let ancestor = item.parentElement;
            while (ancestor && ancestor !== root) {
                if (ancestor.hasAttribute('data-unit-tree-item')) {
                    ancestor.classList.remove('hidden');
                }
                if (ancestor.hasAttribute('data-unit-tree-children')) {
                    ancestor.classList.remove('hidden');
                    const toggle = ancestor.parentElement?.querySelector(':scope > [data-unit-tree-option] [data-unit-tree-toggle]');
                    if (toggle) toggle.textContent = '−';
                }
                ancestor = ancestor.parentElement;
            }
        }
    });
    empty?.classList.toggle('hidden', matchCount > 0);
}

function closeDropdown(root) {
    const { panel, trigger, chevron } = getParts(root);
    if (!panel) return;
    panel.classList.add('hidden');
    trigger?.setAttribute('aria-expanded', 'false');
    chevron?.classList.remove('rotate-180');
}

function openDropdown(root) {
    document.querySelectorAll('[data-unit-tree-dropdown]').forEach((other) => {
        if (other !== root) closeDropdown(other);
    });
    const { panel, trigger, chevron, search, input } = getParts(root);
    if (!panel) return;
    panel.classList.remove('hidden');
    trigger?.setAttribute('aria-expanded', 'true');
    chevron?.classList.add('rotate-180');
    if (search) {
        search.value = '';
        filterTree(root, '');
        setTimeout(() => search.focus(), 10);
    }
    const selectedId = input?.value || '';
    if (selectedId) {
        const selectedOpt = root.querySelector(`[data-unit-tree-option][data-unit-id="${CSS.escape(selectedId)}"]`);
        if (selectedOpt) {
            expandAncestors(root, selectedOpt.closest('[data-unit-tree-item]'));
            selectedOpt.scrollIntoView({ block: 'nearest' });
        }
    }
}

function applySelection(root, optionEl, dispatchChange = true) {
    const { input, trigger, label, clearBtn } = getParts(root);
    if (!input || !label) return;

    const unitId = optionEl?.getAttribute('data-unit-id') || '';
    const unitPath = optionEl?.getAttribute('data-unit-path') || optionEl?.getAttribute('data-unit-name') || '';

    root.setAttribute('data-selected-id', unitId);
    input.value = unitId;

    root.querySelectorAll('[data-unit-tree-option]').forEach((opt) => {
        const isSel = unitId !== '' && opt.getAttribute('data-unit-id') === unitId;
        opt.setAttribute('aria-selected', isSel ? 'true' : 'false');
        opt.classList.toggle('bg-primary/10', isSel);
        opt.classList.toggle('border-primary/30', isSel);
        opt.classList.toggle('text-primary', isSel);
        opt.classList.toggle('font-bold', isSel);
        opt.classList.toggle('border-transparent', !isSel);
        opt.classList.toggle('hover:bg-slate-50', !isSel);
        opt.classList.toggle('text-slate-800', !isSel);
        opt.querySelector('[data-unit-tree-check]')?.classList.toggle('hidden', !isSel);
    });

    const placeholder = trigger?.getAttribute('data-placeholder') || label.getAttribute('data-placeholder') || '-- اختر الجهة / الوحدة التنظيمية من الشجرة --';
    if (unitId && unitPath) {
        label.textContent = unitPath;
        label.classList.remove('text-slate-400', 'font-normal');
        label.classList.add('text-slate-800');
        trigger?.setAttribute('title', unitPath);
        clearBtn?.classList.remove('hidden');
    } else {
        label.textContent = placeholder;
        label.classList.add('text-slate-400', 'font-normal');
        label.classList.remove('text-slate-800');
        trigger?.setAttribute('title', placeholder);
        clearBtn?.classList.add('hidden');
    }

    if (dispatchChange) {
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

window.setUnitTreeDropdownValue = function (idOrEl, unitId, dispatchChange = true) {
    const root = typeof idOrEl === 'string' ? document.getElementById(idOrEl) : idOrEl;
    if (!root) return false;
    const target = String(unitId || '').trim();
    if (!target) {
        applySelection(root, null, dispatchChange);
        return true;
    }
    const opt = root.querySelector(`[data-unit-tree-option][data-unit-id="${CSS.escape(target)}"]`);
    if (!opt) return false;
    applySelection(root, opt, dispatchChange);
    expandAncestors(root, opt.closest('[data-unit-tree-item]'));
    return true;
};

function rememberPlaceholders() {
    document.querySelectorAll('[data-unit-tree-dropdown]').forEach((root) => {
        const { input, label } = getParts(root);
        if (label && !label.getAttribute('data-placeholder') && (!input || !input.value)) {
            label.setAttribute('data-placeholder', label.textContent.trim());
        }
        if (input?.value) {
            const opt = root.querySelector(`[data-unit-tree-option][data-unit-id="${CSS.escape(input.value)}"]`);
            if (opt) expandAncestors(root, opt.closest('[data-unit-tree-item]'));
        }
    });
}

if (!window.__uasUnitTreeDropdownBound) {
    window.__uasUnitTreeDropdownBound = true;

    document.addEventListener('click', (e) => {
        const target = e.target instanceof Element ? e.target : null;
        if (!target) return;

        const root = target.closest('[data-unit-tree-dropdown]');
        if (!root) {
            document.querySelectorAll('[data-unit-tree-dropdown]').forEach(closeDropdown);
            return;
        }

        if (target.closest('[data-unit-tree-clear]')) {
            e.preventDefault();
            e.stopPropagation();
            applySelection(root, null, true);
            return;
        }

        if (target.closest('[data-unit-tree-trigger]') || target.closest('[data-unit-tree-chevron-btn]')) {
            e.preventDefault();
            const { panel } = getParts(root);
            if (panel?.classList.contains('hidden')) openDropdown(root);
            else closeDropdown(root);
            return;
        }

        const toggleBtn = target.closest('[data-unit-tree-toggle]');
        if (toggleBtn) {
            e.preventDefault();
            e.stopPropagation();
            const item = toggleBtn.closest('[data-unit-tree-item]');
            const children = item?.querySelector(':scope > [data-unit-tree-children]');
            if (!children) return;
            const willOpen = children.classList.contains('hidden');
            children.classList.toggle('hidden', !willOpen);
            toggleBtn.textContent = willOpen ? '−' : '+';
            return;
        }

        if (target.closest('[data-unit-tree-expand-all]')) {
            e.preventDefault();
            setAllBranches(root, true);
            return;
        }

        if (target.closest('[data-unit-tree-collapse-all]')) {
            e.preventDefault();
            setAllBranches(root, false);
            return;
        }

        const optionEl = target.closest('[data-unit-tree-option]');
        if (optionEl) {
            e.preventDefault();
            applySelection(root, optionEl, true);
            closeDropdown(root);
        }
    });

    document.addEventListener('input', (e) => {
        const search = e.target instanceof Element ? e.target.closest('[data-unit-tree-search]') : null;
        if (!search) return;
        const root = search.closest('[data-unit-tree-dropdown]');
        if (root) filterTree(root, search.value);
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('[data-unit-tree-dropdown]').forEach(closeDropdown);
        }
        const search = e.target instanceof Element ? e.target.closest('[data-unit-tree-search]') : null;
        if (search && e.key === 'Enter') {
            e.preventDefault();
            const root = search.closest('[data-unit-tree-dropdown]');
            const firstVisible = root?.querySelector('[data-unit-tree-item]:not(.hidden) > [data-unit-tree-option]');
            if (firstVisible && search.value.trim() !== '') {
                applySelection(root, firstVisible, true);
                closeDropdown(root);
            }
        }
    });

    document.addEventListener('uas:page-load', rememberPlaceholders);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', rememberPlaceholders);
    } else {
        rememberPlaceholders();
    }
}
