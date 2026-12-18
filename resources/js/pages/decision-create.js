import { initDecisionOcr } from '../modules/decision-ocr';
import { initIsoDateInputs } from '../modules/iso-date-input';

/**
 * Decisions create & edit single-page form: employee multi-picker, validation, and OCR integration.
 */
let decisionEmpTimer = null;
let decisionEmpAbort = null;
const selectedDecisionEmployees = new Map();

function renderSelectedDecisionEmployees() {
    const container = document.getElementById('decision-selected-employees');
    const countEl = document.getElementById('decision-emp-count');
    const errEl = document.getElementById('decision-emp-error');
    const emptyHint = document.getElementById('decision-emp-empty-hint');
    if (!container) return;

    container.innerHTML = '';
    selectedDecisionEmployees.forEach((emp, id) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center justify-between gap-1.5 px-2.5 py-1.5 rounded-lg bg-white border border-primary/30 text-primary text-xs font-bold shadow-2xs';

        const label = document.createElement('span');
        label.className = 'truncate';
        label.textContent = emp.full_name_ar + (emp.employee_number ? ' (' + emp.employee_number + ')' : '');
        chip.appendChild(label);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'text-primary/70 hover:text-rose-600 font-bold cursor-pointer leading-none px-1 shrink-0';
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
    if (emptyHint) emptyHint.classList.toggle('hidden', selectedDecisionEmployees.size > 0);
    if (errEl && selectedDecisionEmployees.size > 0) errEl.classList.add('hidden');
}

function hydrateInitialDecisionEmployees() {
    selectedDecisionEmployees.clear();
    const initEl = document.getElementById('decision-initial-employees');
    if (initEl) {
        try {
            const list = JSON.parse(initEl.textContent || '[]');
            if (Array.isArray(list)) {
                list.forEach((emp) => {
                    if (emp && emp.employee_id) {
                        selectedDecisionEmployees.set(String(emp.employee_id), emp);
                    }
                });
            }
        } catch (_) {}
    }
    renderSelectedDecisionEmployees();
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
        const empId = String(emp.employee_id || '');
        const already = selectedDecisionEmployees.has(empId);
        const btn = document.createElement('button');
        btn.type =
            'button';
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
            if (empId && !selectedDecisionEmployees.has(empId)) {
                selectedDecisionEmployees.set(empId, emp);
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

function syncDecisionEndDateRequirement() {
    const typeSel = document.getElementById('new_dec_type_select');
    const endInput = document.getElementById('dec_effective_end_date');
    const markEl = document.getElementById('dec-end-date-required-mark');
    if (!typeSel || !endInput) return;

    const opt = typeSel.selectedIndex >= 0 ? typeSel.options[typeSel.selectedIndex] : null;
    const required = opt?.getAttribute('data-requires-end-date') === '1';
    endInput.required = required;
    if (markEl) markEl.classList.toggle('hidden', !required);
}

function isValidIsoDate(val) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(val)) return false;
    const [y, m, d] = val.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d));
    return dt.getUTCFullYear() === y && (dt.getUTCMonth() + 1) === m && dt.getUTCDate() === d;
}

function setFieldInlineError(form, name, msg) {
    const el = form.querySelector(`[data-decision-field-error="${name}"]`);
    if (!el) return;
    if (msg) {
        el.textContent = msg;
        el.classList.remove('hidden');
    } else {
        el.textContent = '';
        el.classList.add('hidden');
    }
}

function syncDecisionNumberManualMode(focusOnEnable = false) {
    const toggle = document.getElementById('decision_number_manual_toggle');
    const numInput = document.getElementById('decision_number_input');
    if (!toggle || !numInput) return;

    const isManual = toggle.checked;
    numInput.disabled = !isManual;
    numInput.classList.toggle('bg-slate-100', !isManual);
    numInput.classList.toggle('text-slate-600', !isManual);
    numInput.classList.toggle('cursor-not-allowed', !isManual);

    if (isManual) {
        if (focusOnEnable) numInput.focus();
    } else {
        numInput.value = numInput.dataset.autoValue || '';
        numInput.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
    }
}

function syncDecisionDateBounds() {
    const issueEl = document.getElementById('dec_issue_date');
    const startEl = document.getElementById('dec_effective_start_date');
    const endEl = document.getElementById('dec_effective_end_date');
    if (!issueEl || !startEl) return;

    const minIssue = isValidIsoDate(issueEl.value) ? issueEl.value : '1950-01-01';
    startEl.dataset.minDate = minIssue;

    if (endEl) {
        endEl.dataset.minDate = isValidIsoDate(startEl.value) ? startEl.value : minIssue;
    }
}

function clearDecisionClientErrors() {
    const form = document.getElementById('form-new-decision');
    if (!form) return;
    form.querySelectorAll('.border-rose-500[data-client-invalid="1"]').forEach((el) => {
        el.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
        el.removeAttribute('title');
        delete el.dataset.clientInvalid;
    });
    ['issue_date', 'effective_start_date', 'effective_end_date'].forEach((name) => {
        setFieldInlineError(form, name, '');
    });
}

function markDecisionError(issues, el, msg, form = null, fieldName = null) {
    issues.push({ el: el || null, msg });
    if (el) {
        el.dataset.clientInvalid = '1';
        el.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
        el.setAttribute('title', msg);
    }
    if (form && fieldName) {
        setFieldInlineError(form, fieldName, msg);
    }
}

function validateDecisionForm() {
    const form = document.getElementById('form-new-decision');
    if (!form) return [];
    const isEdit = form.dataset.isEdit === '1';
    clearDecisionClientErrors();

    const issues = [];

    const errEl = document.getElementById('decision-emp-error');
    if (selectedDecisionEmployees.size === 0) {
        if (errEl) errEl.classList.remove('hidden');
        markDecisionError(issues, document.getElementById('decision-emp-search-input'), 'يرجى اختيار كادر واحد على الأقل.');
    } else if (errEl) {
        errEl.classList.add('hidden');
    }

    const typeSel = document.getElementById('new_dec_type_select');
    const issueEl = document.getElementById('dec_issue_date');
    const startEl = document.getElementById('dec_effective_start_date');
    const endEl = document.getElementById('dec_effective_end_date');

    if (typeSel && !typeSel.value) {
        markDecisionError(issues, typeSel, 'يرجى اختيار نوع القرار.');
    }
    if (issueEl && !issueEl.value) {
        markDecisionError(issues, issueEl, 'تاريخ إصدار القرار مطلوب.', form, 'issue_date');
    } else if (issueEl?.value && !isValidIsoDate(issueEl.value)) {
        markDecisionError(issues, issueEl, 'صيغة تاريخ الإصدار غير صحيحة.', form, 'issue_date');
    }
    if (startEl && !startEl.value) {
        markDecisionError(issues, startEl, 'تاريخ النفاذ مطلوب.', form, 'effective_start_date');
    } else if (startEl?.value && !isValidIsoDate(startEl.value)) {
        markDecisionError(issues, startEl, 'صيغة تاريخ النفاذ غير صحيحة.', form, 'effective_start_date');
    }
    if (endEl && endEl.required && !endEl.value) {
        markDecisionError(issues, endEl, 'هذا النوع من القرارات يتطلب تحديد تاريخ انتهاء.', form, 'effective_end_date');
    } else if (endEl?.value && !isValidIsoDate(endEl.value)) {
        markDecisionError(issues, endEl, 'صيغة تاريخ الانتهاء غير صحيحة.', form, 'effective_end_date');
    }
    if (issueEl?.value && startEl?.value && isValidIsoDate(issueEl.value) && isValidIsoDate(startEl.value) && startEl.value < issueEl.value) {
        markDecisionError(issues, startEl, 'تاريخ النفاذ لا يمكن أن يسبق تاريخ الإصدار.', form, 'effective_start_date');
    }
    if (endEl?.value && isValidIsoDate(endEl.value)) {
        if (startEl?.value && isValidIsoDate(startEl.value) && endEl.value < startEl.value) {
            markDecisionError(issues, endEl, 'تاريخ الانتهاء لا يمكن أن يسبق تاريخ النفاذ.', form, 'effective_end_date');
        } else if (issueEl?.value && isValidIsoDate(issueEl.value) && endEl.value < issueEl.value) {
            markDecisionError(issues, endEl, 'تاريخ الانتهاء لا يمكن أن يسبق تاريخ الإصدار.', form, 'effective_end_date');
        }
    }

    if (!isEdit) {
        const fileEl = document.getElementById('dec_file_input');
        if (fileEl && fileEl.required && (!fileEl.files || fileEl.files.length === 0)) {
            const trigger = form.querySelector('[data-decision-file-trigger]') || fileEl;
            markDecisionError(issues, trigger, 'وثيقة القرار الموقّعة مطلوبة لإصدار القرار.');
        }
    }

    return issues;
}

window.validateNewDecisionEmployees = function () {
    const errEl = document.getElementById('decision-emp-error');
    if (selectedDecisionEmployees.size === 0) {
        if (errEl) errEl.classList.remove('hidden');
        document.getElementById('decision-emp-search-input')?.focus();
        return false;
    }
    return true;
};

function addMatchedEmployees(emps) {
    emps.forEach((emp) => {
        const empId = emp?.employee_id ? String(emp.employee_id) : '';
        if (empId && !selectedDecisionEmployees.has(empId)) {
            selectedDecisionEmployees.set(empId, emp);
        }
    });
    renderSelectedDecisionEmployees();
}

function initDecisionCreatePage() {
    const form = document.getElementById('form-new-decision');
    if (!form || form.dataset.uasDecisionInit === '1') return;
    form.dataset.uasDecisionInit = '1';
    form.noValidate = true;

    hydrateInitialDecisionEmployees();
    initIsoDateInputs(form);
    syncDecisionEndDateRequirement();
    syncDecisionDateBounds();

    const manualNumberToggle = document.getElementById('decision_number_manual_toggle');
    if (manualNumberToggle) {
        syncDecisionNumberManualMode(false);
        manualNumberToggle.addEventListener('change', () => syncDecisionNumberManualMode(true));
    }

    const issueDateInput = document.getElementById('dec_issue_date');
    const startDateInput = document.getElementById('dec_effective_start_date');
    const endDateInput = document.getElementById('dec_effective_end_date');
    const onDateFieldChange = () => {
        syncDecisionDateBounds();
        if (form.querySelector('.border-rose-500[data-client-invalid="1"]')) {
            validateDecisionForm();
        }
    };
    [issueDateInput, startDateInput, endDateInput].forEach((el) => {
        if (!el) return;
        el.addEventListener('change', onDateFieldChange);
        el.addEventListener('input', onDateFieldChange);
    });

    const searchInput = document.getElementById('decision-emp-search-input');
    if (searchInput) {
        searchInput.addEventListener('input', () => window.debouncedDecisionEmpSearch(searchInput));
        searchInput.addEventListener('focus', () => {
            if (searchInput.value.trim() !== '') {
                window.debouncedDecisionEmpSearch(searchInput);
            }
        });
    }

    const typeSel = document.getElementById('new_dec_type_select');
    if (typeSel) {
        typeSel.addEventListener('change', syncDecisionEndDateRequirement);
    }

    form.addEventListener('submit', (e) => {
        const issues = validateDecisionForm();
        if (issues.length > 0) {
            e.preventDefault();
            const first = issues[0];
            first.el?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
            first.el?.focus?.();
            window.showUasToast?.(first.msg, 'error', 4000);
            return false;
        }
        return true;
    });

    if (form.dataset.hasValidationErrors === '1') {
        const firstInvalid = form.querySelector('.border-rose-500');
        firstInvalid?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
    }

    initDecisionOcr(addMatchedEmployees);
}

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
        if (!document.getElementById('form-new-decision')) return;
        initDecisionCreatePage();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDecisionCreatePage, { once: true });
} else {
    initDecisionCreatePage();
}
