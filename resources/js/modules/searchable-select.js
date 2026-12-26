/**
 * Progressive-enhancement Searchable Combobox for every `<select>` in the system.
 * - Keeps the native `<select>` in DOM for FormData, HTML5 validation, and existing handlers.
 * - Provides a single editable input + dropdown chevron arrow + clear button.
 * - Supports Arabic-normalized live filtering, optgroups, keyboard navigation (↑/↓/Enter/Esc),
 *   smart fixed viewport positioning (never clipped inside modals or overflow-hidden cards),
 *   and MutationObserver auto-upgrade for PJAX, modals, repeater rows, and Quick-Add.
 */

const ENHANCED_ATTR = 'data-uas-combo-init';
const SKIP_ATTR = 'data-native-select';

let activeInstance = null;
let globalListenersBound = false;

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

function shouldEnhance(selectEl) {
    if (!(selectEl instanceof HTMLSelectElement)) return false;
    if (selectEl.getAttribute(ENHANCED_ATTR) === '1') return false;
    if (selectEl.hasAttribute(SKIP_ATTR)) return false;
    if (selectEl.multiple || (selectEl.size && selectEl.size > 1)) return false;
    if (selectEl.closest('template')) return false;
    if (selectEl.closest('[data-uas-combo-wrapper]')) return false;
    return true;
}

function copyVisualClasses(selectEl, inputEl) {
    const classList = Array.from(selectEl.classList);
    const keepPrefixes = ['text-', 'font-', 'rounded', 'bg-', 'border'];
    const filtered = classList.filter((cls) => {
        if (cls === 'uas-control' || cls === 'hidden' || cls === 'w-full') return false;
        if (cls.startsWith('px-') || cls.startsWith('pr-') || cls.startsWith('pl-') || cls.startsWith('py-')) return false;
        if (cls.startsWith('p-')) return false;
        return keepPrefixes.some((p) => cls.startsWith(p));
    });
    if (filtered.length > 0) {
        inputEl.classList.add(...filtered);
    }
    const isCompact = classList.some((c) => c === 'py-1' || c === 'py-1.5' || c === 'p-1.5' || c === 'h-7' || c === 'h-8' || c === 'text-xs' || c === 'text-compact');
    inputEl.classList.add(isCompact ? 'py-1.5' : 'py-2');
    if (!classList.some((c) => c.startsWith('text-'))) {
        inputEl.classList.add('text-xs');
    }
    if (!classList.some((c) => c.startsWith('rounded'))) {
        inputEl.classList.add('rounded-lg');
    }
    if (!classList.some((c) => c.startsWith('border'))) {
        inputEl.classList.add('border', 'border-slate-300');
    }
    if (!classList.some((c) => c.startsWith('bg-'))) {
        inputEl.classList.add('bg-slate-50');
    }
}

function extractOptions(selectEl) {
    const items = [];
    const pushOption = (opt, groupLabel = null) => {
        if (!(opt instanceof HTMLOptionElement)) return;
        if (opt.hidden || opt.disabled) return;
        items.push({
            type: 'option',
            value: opt.value,
            label: opt.textContent.trim(),
            norm: normalizeArabic(opt.textContent),
            group: groupLabel,
            selected: opt.selected,
        });
    };

    Array.from(selectEl.children).forEach((child) => {
        if (child.tagName === 'OPTGROUP') {
            if (child.hidden || child.disabled) return;
            const gLabel = child.getAttribute('label') || '';
            Array.from(child.children).forEach((opt) => pushOption(opt, gLabel));
        } else if (child.tagName === 'OPTION') {
            pushOption(child, null);
        }
    });

    return items;
}

function createInstance(selectEl) {
    if (!shouldEnhance(selectEl)) return null;
    selectEl.setAttribute(ENHANCED_ATTR, '1');

    const wrapper = document.createElement('div');
    wrapper.className = 'uas-combo-wrapper relative w-full';
    wrapper.setAttribute('data-uas-combo-wrapper', '1');
    if (selectEl.classList.contains('hidden')) {
        wrapper.classList.add('hidden');
    }

    const fieldBox = document.createElement('div');
    fieldBox.className = 'relative flex items-center w-full';

    const input = document.createElement('input');
    input.type = 'text';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.className = 'uas-combo-input w-full pr-3 pl-12 text-slate-800 placeholder:text-slate-400 focus:bg-white focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none transition';
    copyVisualClasses(selectEl, input);

    const actions = document.createElement('div');
    actions.className = 'absolute left-1.5 top-1/2 -translate-y-1/2 flex items-center gap-0.5';

    const clearBtn = document.createElement('button');
    clearBtn.type = 'button';
    clearBtn.tabIndex = -1;
    clearBtn.setAttribute('aria-label', 'مسح الاختيار');
    clearBtn.title = 'مسح الاختيار';
    clearBtn.className = 'hidden w-5 h-5 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition cursor-pointer';
    clearBtn.innerHTML = '<i class="fa-solid fa-xmark text-[10px]"></i>';

    const arrowBtn = document.createElement('button');
    arrowBtn.type = 'button';
    arrowBtn.tabIndex = -1;
    arrowBtn.setAttribute('aria-label', 'فتح القائمة المنسدلة');
    arrowBtn.className = 'w-6 h-6 rounded text-slate-400 hover:text-primary flex items-center justify-center transition cursor-pointer';
    const arrowIcon = document.createElement('i');
    arrowIcon.className = 'fa-solid fa-chevron-down text-[10px] transition-transform duration-150';
    arrowBtn.appendChild(arrowIcon);

    actions.appendChild(clearBtn);
    actions.appendChild(arrowBtn);

    const dropdown = document.createElement('div');
    dropdown.setAttribute('role', 'listbox');
    dropdown.className = 'uas-combo-dropdown hidden fixed z-[100000] bg-white border border-slate-200 rounded-xl shadow-xl overflow-y-auto max-h-64 text-xs py-1';

    // Keep native select visually hidden yet focusable/submittable
    selectEl.parentNode.insertBefore(wrapper, selectEl);
    wrapper.appendChild(selectEl);
    selectEl.classList.add('uas-combo-native');
    selectEl.setAttribute('tabindex', '-1');
    selectEl.setAttribute('aria-hidden', 'true');
    selectEl.style.cssText = 'position:absolute!important;opacity:0!important;pointer-events:none!important;width:1px!important;height:1px!important;margin:0!important;padding:0!important;overflow:hidden!important;';

    fieldBox.appendChild(input);
    fieldBox.appendChild(actions);
    wrapper.appendChild(fieldBox);

    let isOpen = false;
    let highlightedIdx = -1;
    let filteredItems = [];
    let isTyping = false;

    const getPlaceholder = () => {
        const emptyOpt = Array.from(selectEl.options).find((o) => o.value === '');
        return emptyOpt ? emptyOpt.textContent.trim() : 'ابحث أو اختر...';
    };

    const syncErrorClasses = () => {
        const hasErr = selectEl.classList.contains('border-rose-500') || selectEl.classList.contains('border-rose-400') || selectEl.getAttribute('aria-invalid') === 'true';
        input.classList.toggle('border-rose-500', hasErr);
        input.classList.toggle('ring-1', hasErr);
        input.classList.toggle('ring-rose-500', hasErr);
    };

    const syncDisabled = () => {
        const dis = Boolean(selectEl.disabled);
        input.disabled = dis;
        arrowBtn.disabled = dis;
        clearBtn.disabled = dis;
        input.classList.toggle('opacity-60', dis);
        input.classList.toggle('cursor-not-allowed', dis);
    };

    const syncDisplayFromSelect = () => {
        const selectedOpt = selectEl.selectedIndex >= 0 ? selectEl.options[selectEl.selectedIndex] : null;
        const placeholder = getPlaceholder();
        input.placeholder = placeholder;
        const hasEmptyOption = Array.from(selectEl.options).some((o) => o.value === '');
        if (selectedOpt && selectedOpt.value !== '') {
            input.value = selectedOpt.textContent.trim();
            clearBtn.classList.toggle('hidden', !hasEmptyOption || selectEl.disabled);
        } else {
            input.value = '';
            clearBtn.classList.add('hidden');
        }
        syncDisabled();
        syncErrorClasses();
    };

    const positionDropdown = () => {
        if (!isOpen) return;
        const rect = input.getBoundingClientRect();
        if (rect.width === 0 && rect.height === 0) {
            close();
            return;
        }
        const gap = 4;
        const maxH = 256;
        const spaceBelow = window.innerHeight - rect.bottom - gap - 8;
        const spaceAbove = rect.top - gap - 8;
        const openUp = spaceBelow < 160 && spaceAbove > spaceBelow;
        const availH = Math.max(100, Math.min(maxH, openUp ? spaceAbove : spaceBelow));

        dropdown.style.minWidth = `${Math.max(rect.width, 160)}px`;
        dropdown.style.maxWidth = `${Math.min(window.innerWidth - 16, Math.max(rect.width, 320))}px`;
        dropdown.style.width = `${rect.width}px`;
        dropdown.style.maxHeight = `${availH}px`;

        const dropW = Math.max(rect.width, 160);
        let rightPos = window.innerWidth - rect.right;
        if (rightPos < 8) rightPos = 8;
        if (rightPos + dropW > window.innerWidth - 8) {
            rightPos = Math.max(8, window.innerWidth - dropW - 8);
        }
        dropdown.style.right = `${rightPos}px`;
        dropdown.style.left = 'auto';

        if (openUp) {
            dropdown.style.top = 'auto';
            dropdown.style.bottom = `${window.innerHeight - rect.top + gap}px`;
        } else {
            dropdown.style.bottom = 'auto';
            dropdown.style.top = `${rect.bottom + gap}px`;
        }
    };

    const renderList = (queryText = '') => {
        const q = normalizeArabic(queryText);
        const allItems = extractOptions(selectEl);
        filteredItems = q
            ? allItems.filter((it) => it.value !== '' && (it.norm.includes(q) || normalizeArabic(it.group || '').includes(q)))
            : allItems;

        dropdown.innerHTML = '';
        highlightedIdx = -1;

        if (filteredItems.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'px-3 py-3 text-center text-slate-400 text-xs';
            empty.textContent = 'لا توجد نتائج مطابقة';
            dropdown.appendChild(empty);
            return;
        }

        let lastGroup = null;
        let selectableIdx = -1;
        filteredItems.forEach((item) => {
            if (item.group && item.group !== lastGroup) {
                lastGroup = item.group;
                const grp = document.createElement('div');
                grp.className = 'px-3 py-1 bg-slate-50 text-2xs font-bold text-slate-500 border-y border-slate-100 first:border-t-0 sticky top-0';
                grp.textContent = item.group;
                dropdown.appendChild(grp);
            }

            selectableIdx += 1;
            const myIdx = selectableIdx;
            const isSelected = String(selectEl.value) === String(item.value) && item.value !== '';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            btn.dataset.comboIdx = String(myIdx);
            btn.className = [
                'uas-combo-opt w-full text-right px-3 py-1.5 flex items-center justify-between gap-2 transition cursor-pointer',
                item.value === '' ? 'text-slate-400 font-normal' : 'text-slate-800',
                isSelected ? 'bg-primary/10 text-primary font-bold' : 'hover:bg-slate-50',
            ].join(' ');

            const textSpan = document.createElement('span');
            textSpan.className = 'truncate min-w-0 flex-1';
            textSpan.textContent = item.label;
            btn.appendChild(textSpan);

            if (isSelected) {
                const check = document.createElement('i');
                check.className = 'fa-solid fa-check text-primary text-[10px] shrink-0';
                btn.appendChild(check);
            }

            btn.addEventListener('mousedown', (ev) => {
                // Prevent input blur before click registers
                ev.preventDefault();
            });
            btn.addEventListener('click', (ev) => {
                ev.preventDefault();
                ev.stopPropagation();
                chooseItem(item);
            });

            dropdown.appendChild(btn);
        });
    };

    const setHighlight = (idx) => {
        const opts = Array.from(dropdown.querySelectorAll('.uas-combo-opt'));
        if (opts.length === 0) {
            highlightedIdx = -1;
            return;
        }
        highlightedIdx = Math.max(0, Math.min(opts.length - 1, idx));
        opts.forEach((el, i) => {
            el.classList.toggle('bg-primary/15', i === highlightedIdx);
        });
        opts[highlightedIdx].scrollIntoView({ block: 'nearest' });
    };

    const chooseItem = (item) => {
        isTyping = false;
        const changed = String(selectEl.value) !== String(item.value);
        selectEl.value = item.value;
        syncDisplayFromSelect();
        close();
        if (changed) {
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            selectEl.dispatchEvent(new Event('input', { bubbles: true }));
        }
    };

    const open = (showFiltered = false) => {
        if (selectEl.disabled) return;
        if (activeInstance && activeInstance !== instance) {
            activeInstance.close();
        }
        activeInstance = instance;
        if (!dropdown.isConnected) {
            document.body.appendChild(dropdown);
        }
        isOpen = true;
        input.setAttribute('aria-expanded', 'true');
        arrowIcon.classList.add('rotate-180');
        dropdown.classList.remove('hidden');
        renderList(showFiltered ? input.value : '');
        positionDropdown();
        const activeOpt = dropdown.querySelector('[aria-selected="true"]');
        if (activeOpt && !showFiltered) {
            activeOpt.scrollIntoView({ block: 'nearest' });
        }
    };

    const close = () => {
        if (!isOpen) return;
        isOpen = false;
        isTyping = false;
        input.setAttribute('aria-expanded', 'false');
        arrowIcon.classList.remove('rotate-180');
        dropdown.classList.add('hidden');
        if (dropdown.isConnected) {
            dropdown.remove();
        }
        if (activeInstance === instance) {
            activeInstance = null;
        }
        syncDisplayFromSelect();
    };

    input.addEventListener('focus', () => {
        if (selectEl.disabled) return;
        if (!isOpen) {
            input.select();
        }
    });

    input.addEventListener('click', () => {
        if (!isOpen) open(false);
    });

    input.addEventListener('input', () => {
        isTyping = true;
        if (!isOpen) open(true);
        else {
            renderList(input.value);
            positionDropdown();
        }
        if (input.value.trim() === '' && Array.from(selectEl.options).some((o) => o.value === '')) {
            const changed = selectEl.value !== '';
            selectEl.value = '';
            clearBtn.classList.add('hidden');
            if (changed) {
                selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
    });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (!isOpen) open(isTyping);
            setHighlight(highlightedIdx + 1);
            return;
        }
        if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (!isOpen) open(isTyping);
            setHighlight(highlightedIdx - 1);
            return;
        }
        if (e.key === 'Enter') {
            if (!isOpen) return;
            e.preventDefault();
            if (highlightedIdx >= 0 && filteredItems[highlightedIdx]) {
                chooseItem(filteredItems[highlightedIdx]);
            } else if (isTyping && input.value.trim() !== '') {
                const firstReal = filteredItems.find((it) => it.value !== '') || filteredItems[0];
                if (firstReal) chooseItem(firstReal);
                else close();
            } else {
                close();
            }
            return;
        }
        if (e.key === 'Escape') {
            if (isOpen) {
                e.preventDefault();
                e.stopPropagation();
                close();
            }
            return;
        }
        if (e.key === 'Tab') {
            close();
        }
    });

    input.addEventListener('blur', () => {
        setTimeout(() => {
            if (isOpen && document.activeElement !== input && !dropdown.contains(document.activeElement)) {
                close();
            }
        }, 120);
    });

    arrowBtn.addEventListener('mousedown', (e) => {
        e.preventDefault();
    });
    arrowBtn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (isOpen) close();
        else {
            input.focus();
            open(false);
        }
    });

    clearBtn.addEventListener('mousedown', (e) => {
        e.preventDefault();
    });
    clearBtn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        const changed = selectEl.value !== '';
        selectEl.value = '';
        input.value = '';
        clearBtn.classList.add('hidden');
        if (changed) {
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
        }
        input.focus();
    });

    selectEl.addEventListener('change', () => {
        if (!isTyping) syncDisplayFromSelect();
        if (isOpen) renderList(isTyping ? input.value : '');
    });

    selectEl.addEventListener('focus', () => {
        if (!selectEl.disabled) {
            input.focus();
        }
    });

    // Sync when parent form resets
    const ownerForm = selectEl.form;
    if (ownerForm) {
        ownerForm.addEventListener('reset', () => {
            setTimeout(syncDisplayFromSelect, 0);
        });
    }

    // Observe dynamic option/attribute changes (Quick-Add, track filtering, error borders, disabled)
    const selectObserver = new MutationObserver(() => {
        if (!document.body.contains(selectEl)) {
            selectObserver.disconnect();
            close();
            return;
        }
        if (!isTyping) syncDisplayFromSelect();
        if (isOpen) renderList(isTyping ? input.value : '');
    });
    selectObserver.observe(selectEl, {
        childList: true,
        subtree: true,
        attributes: true,
        attributeFilter: ['disabled', 'hidden', 'class', 'aria-invalid', 'selected'],
    });

    const instance = {
        selectEl,
        wrapper,
        input,
        close,
        sync: syncDisplayFromSelect,
        reposition: positionDropdown,
    };

    selectEl._uasCombo = instance;
    syncDisplayFromSelect();
    return instance;
}

export function initSearchableSelects(root = document) {
    if (!root || typeof root.querySelectorAll !== 'function') return;
    root.querySelectorAll('select').forEach((sel) => {
        if (shouldEnhance(sel)) {
            createInstance(sel);
        } else if (sel._uasCombo) {
            sel._uasCombo.sync();
        }
    });
}

window.refreshSearchableSelect = function (el) {
    if (typeof el === 'string') el = document.getElementById(el);
    if (!el) return;
    if (el instanceof HTMLSelectElement) {
        if (el._uasCombo) el._uasCombo.sync();
        else if (shouldEnhance(el)) createInstance(el);
    } else {
        initSearchableSelects(el);
    }
};

function bindGlobals() {
    if (globalListenersBound) return;
    globalListenersBound = true;

    document.addEventListener('click', (e) => {
        if (!activeInstance) return;
        const target = e.target instanceof Element ? e.target : null;
        if (!target) return;
        if (activeInstance.wrapper.contains(target)) return;
        if (target.closest('.uas-combo-dropdown')) return;
        activeInstance.close();
    });

    const SKIP_MUTATION_TAGS = new Set(['TR', 'TD', 'TH', 'I', 'SPAN', 'SMALL', 'STRONG', 'EM', 'IMG', 'BR', 'HR', 'PATH', 'SVG']);
    let pendingNodes = new Set();
    let mutationRaf = 0;

    function flushPendingSelectNodes() {
        mutationRaf = 0;
        const nodes = Array.from(pendingNodes);
        pendingNodes.clear();
        for (let i = 0; i < nodes.length; i += 1) {
            const node = nodes[i];
            if (!node.isConnected) continue;
            if (node.tagName === 'SELECT') {
                if (shouldEnhance(node)) createInstance(node);
            } else if (node.querySelector?.('select')) {
                initSearchableSelects(node);
            }
        }
    }

    const onViewportChange = () => {
        if (activeInstance) activeInstance.reposition();
    };
    window.addEventListener('resize', onViewportChange, { passive: true });
    window.addEventListener('scroll', (e) => {
        if (!activeInstance) return;
        const target = e.target;
        if (target instanceof Element && target.closest('.uas-combo-dropdown')) return;
        activeInstance.reposition();
    }, { passive: true, capture: true });

    // Auto-enhance selects inserted dynamically (repeaters, modals, PJAX) — batched via rAF
    const bodyObserver = new MutationObserver((mutations) => {
        let queued = false;
        for (let i = 0; i < mutations.length; i += 1) {
            const added = mutations[i].addedNodes;
            for (let j = 0; j < added.length; j += 1) {
                const node = added[j];
                if (!(node instanceof Element)) continue;
                if (SKIP_MUTATION_TAGS.has(node.tagName)) continue;
                if (node.id === 'uas-fast-scroll-rail' || node.id === 'uas-toast-container' || node.classList.contains('uas-swipe-backdrop')) continue;
                if (node.tagName === 'SELECT' || node.firstElementChild) {
                    pendingNodes.add(node);
                    queued = true;
                }
            }
        }
        if (queued && !mutationRaf) {
            mutationRaf = requestAnimationFrame(flushPendingSelectNodes);
        }
    });
    if (document.body) {
        bodyObserver.observe(document.body, { childList: true, subtree: true });
    }

    document.addEventListener('uas:page-load', () => {
        if (activeInstance) activeInstance.close();
        initSearchableSelects(document);
    });
}

export function bootstrapSearchableSelects() {
    bindGlobals();
    initSearchableSelects(document);
}
