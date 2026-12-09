/**
 * Decisions create form: debounced employee multi-picker.
 */
let decisionEmpTimer = null;
let decisionEmpAbort = null;
const selectedDecisionEmployees = new Map();

function renderSelectedDecisionEmployees() {
    const container = document.getElementById('decision-selected-employees');
    const countEl = document.getElementById('decision-emp-count');
    const errEl = document.getElementById('decision-emp-error');
    if (!container) return;

    container.innerHTML = '';
    selectedDecisionEmployees.forEach((emp, id) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-primary/10 border border-primary/25 text-primary text-compact font-bold';

        const label = document.createElement('span');
        label.textContent = emp.full_name_ar + (emp.employee_number ? ' (' + emp.employee_number + ')' : '');
        chip.appendChild(label);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'text-primary/70 hover:text-rose-600 font-bold cursor-pointer leading-none';
        removeBtn.innerHTML = '&times;';
        removeBtn.title = 'إزالة';
        removeBtn.addEventListener('click', () => {
            selectedDecisionEmployees.delete(id);
            renderSelectedDecisionEmployees();
        });
        chip.appendChild(removeBtn);

        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'employee_ids[]';
        hidden.value = id;
        chip.appendChild(hidden);

        container.appendChild(chip);
    });

    if (countEl) countEl.textContent = selectedDecisionEmployees.size + ' محدد';
    if (errEl && selectedDecisionEmployees.size > 0) errEl.classList.add('hidden');
}

function renderDecisionEmpResults(resultsEl, items) {
    resultsEl.innerHTML = '';
    if (!Array.isArray(items) || items.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'px-3 py-2 text-xs text-slate-400 text-center font-medium';
        empty.textContent = 'لا توجد نتائج مطابقة';
        resultsEl.appendChild(empty);
        resultsEl.classList.remove('hidden');
        return;
    }

    items.forEach((emp) => {
        const already = selectedDecisionEmployees.has(emp.employee_id);
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className =
            'w-full text-right px-3 py-2 text-xs hover:bg-primary/5 transition flex items-center justify-between gap-2 cursor-pointer ' +
            (already ? 'bg-primary/5 text-primary' : '');

        const nameWrap = document.createElement('div');
        nameWrap.className = 'flex flex-wrap items-baseline gap-1.5 min-w-0';
        const nameSpan = document.createElement('span');
        nameSpan.className = 'font-bold text-slate-800';
        nameSpan.textContent = emp.full_name_ar || '';
        nameWrap.appendChild(nameSpan);

        if (emp.unit_name) {
            const unitSpan = document.createElement('span');
            unitSpan.className = 'text-2xs-plus font-normal text-slate-500';
            unitSpan.textContent = '(' + emp.unit_name + ')';
            nameWrap.appendChild(unitSpan);
        }
        btn.appendChild(nameWrap);

        const rightSpan = document.createElement('span');
        rightSpan.className = 'text-2xs-plus font-mono shrink-0 ' + (already ? 'text-primary font-bold' : 'text-slate-400');
        rightSpan.textContent = already ? '✓ مضاف' : emp.employee_number || '';
        btn.appendChild(rightSpan);

        btn.addEventListener('click', () => {
            if (emp && emp.employee_id && !selectedDecisionEmployees.has(emp.employee_id)) {
                selectedDecisionEmployees.set(emp.employee_id, emp);
                renderSelectedDecisionEmployees();
            }
            const input = document.getElementById('decision-emp-search-input');
            if (input) {
                input.value = '';
                input.focus();
            }
            resultsEl.classList.add('hidden');
        });
        resultsEl.appendChild(btn);
    });

    resultsEl.classList.remove('hidden');
}

async function fetchDecisionEmpResults(input, q) {
    const resultsEl = document.getElementById('decision-emp-search-results');
    const searchUrl = input?.dataset.searchUrl;
    if (!resultsEl || !searchUrl) return;

    if (decisionEmpAbort) decisionEmpAbort.abort();
    decisionEmpAbort = new AbortController();

    try {
        const url = new URL(searchUrl, window.location.origin);
        url.searchParams.set('q', q);
        const res = await fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            signal: decisionEmpAbort.signal,
        });
        if (!res.ok) return;
        renderDecisionEmpResults(resultsEl, await res.json());
    } catch (e) {
        if (e.name !== 'AbortError') resultsEl.classList.add('hidden');
    }
}

window.debouncedDecisionEmpSearch = function (input) {
    clearTimeout(decisionEmpTimer);
    const q = (input?.value || '').trim();
    const resultsEl = document.getElementById('decision-emp-search-results');
    if (!resultsEl) return;
    if (q === '') {
        resultsEl.classList.add('hidden');
        resultsEl.innerHTML = '';
        return;
    }
    decisionEmpTimer = setTimeout(() => fetchDecisionEmpResults(input, q), 200);
};

window.validateNewDecisionEmployees = function () {
    const errEl = document.getElementById('decision-emp-error');
    if (selectedDecisionEmployees.size === 0) {
        if (errEl) errEl.classList.remove('hidden');
        document.getElementById('decision-emp-search-input')?.focus();
        return false;
    }
    return true;
};

if (!window.__uasDecisionCreateBound) {
    window.__uasDecisionCreateBound = true;
    document.addEventListener('click', (e) => {
        const picker = document.getElementById('decision-emp-picker');
        const resultsEl = document.getElementById('decision-emp-search-results');
        if (picker && resultsEl && !picker.contains(e.target)) {
            resultsEl.classList.add('hidden');
        }
    });
    document.addEventListener('uas:page-load', () => {
        selectedDecisionEmployees.clear();
        renderSelectedDecisionEmployees();
    });
}
