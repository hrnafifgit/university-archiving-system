/**
 * Google-style step-by-step ISO date picker (Year → Month → Day).
 * Opens directly on clicking any `[data-iso-date-input]` or its calendar button.
 * Always emits strict `YYYY-MM-DD` and dispatches `input` + `change` events.
 */
const AR_MONTHS = [
    'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو',
    'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر',
];
const AR_WEEKDAYS = ['ح', 'ن', 'ث', 'ر', 'خ', 'ج', 'س'];

const pad2 = (n) => String(n).padStart(2, '0');
const toIso = (y, m, d) => `${y}-${pad2(m)}-${pad2(d)}`;

function parseIso(str) {
    if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) return null;
    const [y, m, d] = str.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d));
    if (dt.getUTCFullYear() !== y || dt.getUTCMonth() + 1 !== m || dt.getUTCDate() !== d) return null;
    return { y, m, d };
}

function getBounds(input) {
    const minObj = parseIso(input.dataset.minDate || '1950-01-01') || { y: 1950, m: 1, d: 1 };
    const maxObj = parseIso(input.dataset.maxDate || '') || { y: new Date().getFullYear() + 25, m: 12, d: 31 };
    return {
        min: minObj,
        max: maxObj,
        minStr: toIso(minObj.y, minObj.m, minObj.d),
        maxStr: toIso(maxObj.y, maxObj.m, maxObj.d),
    };
}

function daysInMonth(year, month) {
    return new Date(Date.UTC(year, month, 0)).getUTCDate();
}

let activePopover = null;
let activeInput = null;
let activeState = null;

function closeActivePicker() {
    if (activePopover) {
        activePopover.remove();
        activePopover = null;
    }
    activeInput = null;
    activeState = null;
}

function positionPopover(popover, anchor) {
    const rect = anchor.getBoundingClientRect();
    const popW = 288;
    const popH = popover.offsetHeight || 320;
    const vw = window.innerWidth;
    const vh = window.innerHeight;

    let left = rect.right - popW;
    if (left < 8) left = Math.max(8, rect.left);
    if (left + popW > vw - 8) left = Math.max(8, vw - popW - 8);

    let top = rect.bottom + 6;
    if (top + popH > vh - 8 && rect.top - popH - 6 > 8) {
        top = rect.top - popH - 6;
    }

    popover.style.left = `${left}px`;
    popover.style.top = `${top}px`;
}

function applySelection(input, isoStr) {
    input.value = isoStr;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

function renderPicker() {
    if (!activePopover || !activeInput || !activeState) return;
    const input = activeInput;
    const state = activeState;
    const bounds = getBounds(input);
    const today = new Date();
    const todayY = today.getFullYear();
    const todayM = today.getMonth() + 1;
    const todayD = today.getDate();
    const todayStr = toIso(todayY, todayM, todayD);
    const selected = parseIso(input.value);
    const isRequired = input.dataset.required === '1' || input.required;

    activePopover.innerHTML = '';

    // 1. Header breadcrumb tabs: السنة ← الشهر ← اليوم
    const header = document.createElement('div');
    header.className = 'bg-slate-50 border-b border-slate-200 px-2.5 py-2 flex items-center justify-between gap-1';

    const tabs = document.createElement('div');
    tabs.className = 'flex items-center gap-1 flex-1 min-w-0';

    const makeTab = (step, label, enabled = true) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        const isCurrent = state.step === step;
        btn.className = [
            'px-2 py-1 rounded-md text-xs font-bold transition whitespace-nowrap',
            isCurrent
                ? 'bg-primary text-white shadow-2xs'
                : enabled
                    ? 'text-slate-700 hover:bg-slate-200/70 cursor-pointer'
                    : 'text-slate-300 cursor-not-allowed',
        ].join(' ');
        btn.textContent = label;
        btn.disabled = !enabled;
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            state.step = step;
            renderPicker();
        });
        return btn;
    };

    tabs.append(
        makeTab('year', state.year ? String(state.year) : 'السنة', true),
        makeTab('month', state.month ? AR_MONTHS[state.month - 1] : 'الشهر', Boolean(state.year)),
        makeTab('day', 'اليوم', Boolean(state.year && state.month)),
    );

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'w-6 h-6 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 inline-flex items-center justify-center cursor-pointer shrink-0';
    closeBtn.innerHTML = '<i class="fa-solid fa-xmark text-xs"></i>';
    closeBtn.title = 'إغلاق';
    closeBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        closeActivePicker();
    });

    header.append(tabs, closeBtn);
    activePopover.appendChild(header);

    // 2. Body
    const body = document.createElement('div');
    body.className = 'p-2.5';

    if (state.step === 'year') {
        const grid = document.createElement('div');
        grid.className = 'grid grid-cols-4 gap-1.5 max-h-56 overflow-y-auto pl-1';
        let focusBtn = null;
        const targetScrollYear = state.year || Math.min(bounds.max.y, Math.max(bounds.min.y, todayY));

        for (let y = bounds.max.y; y >= bounds.min.y; y -= 1) {
            const btn = document.createElement('button');
            btn.type = 'button';
            const isSelected = state.year === y;
            const isTodayYear = y === todayY;
            btn.className = [
                'py-1.5 rounded-lg text-xs font-mono font-bold transition cursor-pointer border',
                isSelected
                    ? 'bg-primary text-white border-primary shadow-2xs'
                    : isTodayYear
                        ? 'bg-primary/10 text-primary border-primary/30 hover:bg-primary/20'
                        : 'bg-white text-slate-700 border-slate-200/70 hover:border-primary/40 hover:bg-slate-50',
            ].join(' ');
            btn.textContent = String(y);
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                state.year = y;
                // Keep month valid if selected year is at boundary
                if (state.month) {
                    if (y === bounds.min.y && state.month < bounds.min.m) state.month = bounds.min.m;
                    if (y === bounds.max.y && state.month > bounds.max.m) state.month = bounds.max.m;
                }
                state.step = 'month';
                renderPicker();
            });
            if (y === targetScrollYear) focusBtn = btn;
            grid.appendChild(btn);
        }
        body.appendChild(grid);
        activePopover.appendChild(body);
        if (focusBtn) {
            requestAnimationFrame(() => {
                focusBtn.scrollIntoView({ block: 'center' });
            });
        }
    } else if (state.step === 'month') {
        const hint = document.createElement('div');
        hint.className = 'text-2xs font-bold text-slate-500 mb-2 text-center';
        hint.textContent = `اختر الشهر — سنة ${state.year}`;
        body.appendChild(hint);

        const grid = document.createElement('div');
        grid.className = 'grid grid-cols-3 gap-1.5';

        for (let m = 1; m <= 12; m += 1) {
            const disabled =
                (state.year === bounds.min.y && m < bounds.min.m)
                || (state.year === bounds.max.y && m > bounds.max.m);
            const isSelected = selected?.y === state.year && selected?.m === m;
            const isCurrent = state.year === todayY && m === todayM;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.disabled = disabled;
            btn.className = [
                'py-2 px-1 rounded-lg text-xs font-bold transition border flex flex-col items-center leading-tight gap-0.5',
                disabled
                    ? 'bg-slate-50 text-slate-300 border-slate-100 cursor-not-allowed'
                    : isSelected
                        ? 'bg-primary text-white border-primary shadow-2xs cursor-pointer'
                        : isCurrent
                            ? 'bg-primary/10 text-primary border-primary/30 hover:bg-primary/20 cursor-pointer'
                            : 'bg-white text-slate-700 border-slate-200/70 hover:border-primary/40 hover:bg-slate-50 cursor-pointer',
            ].join(' ');
            btn.innerHTML = `<span>${AR_MONTHS[m - 1]}</span><span class="font-mono text-2xs opacity-75">${pad2(m)}</span>`;
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                state.month = m;
                state.step = 'day';
                renderPicker();
            });
            grid.appendChild(btn);
        }
        body.appendChild(grid);
        activePopover.appendChild(body);
    } else {
        const hint = document.createElement('div');
        hint.className = 'text-2xs font-bold text-slate-500 mb-2 text-center';
        hint.textContent = `اختر اليوم — ${AR_MONTHS[state.month - 1]} ${state.year}`;
        body.appendChild(hint);

        const weekRow = document.createElement('div');
        weekRow.className = 'grid grid-cols-7 gap-1 mb-1';
        AR_WEEKDAYS.forEach((wd) => {
            const cell = document.createElement('div');
            cell.className = 'text-center text-2xs font-bold text-slate-400 py-0.5';
            cell.textContent = wd;
            weekRow.appendChild(cell);
        });
        body.appendChild(weekRow);

        const grid = document.createElement('div');
        grid.className = 'grid grid-cols-7 gap-1';

        const firstWeekday = new Date(Date.UTC(state.year, state.month - 1, 1)).getUTCDay(); // 0=Sun
        for (let i = 0; i < firstWeekday; i += 1) {
            grid.appendChild(document.createElement('div'));
        }

        const totalDays = daysInMonth(state.year, state.month);
        for (let d = 1; d <= totalDays; d += 1) {
            const iso = toIso(state.year, state.month, d);
            const disabled = iso < bounds.minStr || iso > bounds.maxStr;
            const isSelected = input.value === iso;
            const isToday = iso === todayStr;

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.disabled = disabled;
            btn.className = [
                'h-8 rounded-lg text-xs font-mono font-bold transition border',
                disabled
                    ? 'bg-slate-50 text-slate-300 border-transparent cursor-not-allowed'
                    : isSelected
                        ? 'bg-primary text-white border-primary shadow-2xs cursor-pointer'
                        : isToday
                            ? 'bg-primary/10 text-primary border-primary/30 hover:bg-primary/20 cursor-pointer'
                            : 'bg-white text-slate-700 border-transparent hover:border-primary/40 hover:bg-primary/5 cursor-pointer',
            ].join(' ');
            btn.textContent = String(d);
            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                applySelection(input, iso);
                closeActivePicker();
            });
            grid.appendChild(btn);
        }
        body.appendChild(grid);
        activePopover.appendChild(body);
    }

    // 3. Footer actions
    const footer = document.createElement('div');
    footer.className = 'bg-slate-50 border-t border-slate-200 px-2.5 py-1.5 flex items-center justify-between gap-2';

    const todayAllowed = todayStr >= bounds.minStr && todayStr <= bounds.maxStr;
    const todayBtn = document.createElement('button');
    todayBtn.type = 'button';
    todayBtn.disabled = !todayAllowed;
    todayBtn.className = todayAllowed
        ? 'text-2xs font-bold text-primary hover:underline cursor-pointer'
        : 'text-2xs font-bold text-slate-300 cursor-not-allowed';
    todayBtn.textContent = 'اليوم';
    todayBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        applySelection(input, todayStr);
        closeActivePicker();
    });
    footer.appendChild(todayBtn);

    if (!isRequired) {
        const clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'text-2xs font-bold text-rose-600 hover:underline cursor-pointer';
        clearBtn.textContent = 'مسح';
        clearBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            applySelection(input, '');
            closeActivePicker();
        });
        footer.appendChild(clearBtn);
    }

    activePopover.appendChild(footer);
    positionPopover(activePopover, input.closest('[data-iso-date-wrap]') || input);
}

function openPicker(input) {
    if (activeInput === input && activePopover) {
        closeActivePicker();
        return;
    }
    closeActivePicker();

    const selected = parseIso(input.value);
    const bounds = getBounds(input);
    const defaultYear = selected?.y ?? Math.min(bounds.max.y, Math.max(bounds.min.y, new Date().getFullYear()));

    activeInput = input;
    activeState = {
        step: 'year', // Always start at Year → Month → Day as requested
        year: selected?.y ?? defaultYear,
        month: selected?.m ?? null,
    };

    const pop = document.createElement('div');
    pop.dir = 'rtl';
    pop.className = 'fixed z-[10050] w-72 bg-white border border-slate-200 rounded-xl shadow-2xl overflow-hidden select-none';
    pop.dataset.isoDatePopover = '1';
    pop.addEventListener('click', (e) => e.stopPropagation());

    document.body.appendChild(pop);
    activePopover = pop;
    renderPicker();
}

let globalListenersBound = false;
function bindGlobalPickerListeners() {
    if (globalListenersBound) return;
    globalListenersBound = true;

    document.addEventListener('click', (e) => {
        if (!activePopover) return;
        const target = e.target;
        if (target?.closest?.('[data-iso-date-popover]') || target?.closest?.('[data-iso-date-wrap]')) {
            return;
        }
        closeActivePicker();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && activePopover) {
            closeActivePicker();
        }
    });

    window.addEventListener('resize', () => {
        if (activePopover && activeInput) {
            positionPopover(activePopover, activeInput.closest('[data-iso-date-wrap]') || activeInput);
        }
    });

    window.addEventListener('scroll', () => {
        if (activePopover && activeInput) {
            positionPopover(activePopover, activeInput.closest('[data-iso-date-wrap]') || activeInput);
        }
    }, true);

    document.addEventListener('uas:page-load', closeActivePicker);
}

export function initIsoDateInputs(root = document) {
    bindGlobalPickerListeners();

    root.querySelectorAll('[data-iso-date-wrap]').forEach((wrap) => {
        if (wrap.dataset.isoDateBound === '1') return;
        const textInput = wrap.querySelector('[data-iso-date-input]');
        const btn = wrap.querySelector('[data-iso-date-btn]');
        if (!textInput || !btn) return;

        wrap.dataset.isoDateBound = '1';

        textInput.addEventListener('click', (e) => {
            e.stopPropagation();
            openPicker(textInput);
        });

        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            openPicker(textInput);
        });
    });
}
