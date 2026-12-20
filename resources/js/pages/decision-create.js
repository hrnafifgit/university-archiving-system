import { initDecisionOcr } from '../modules/decision-ocr';
import { initIsoDateInputs } from '../modules/iso-date-input';

/**
 * Decisions create & edit single-page form: employee multi-picker, validation, and OCR integration.
 */
let decisionEmpAbort = null;
const selectedDecisionEmployees = new Map();
const empBrowserState = {
    query: '',
    nextPage: 1,
    hasMore: false,
    loading: false,
    loadedCount: 0,
    total: 0,
    capReached: false,
    capMessage: null,
};

function renderSelectedDecisionEmployees() {
    const container = document.getElementById('decision-selected-employees');
    const countEl = document.getElementById('decision-emp-count');
    const errEl = document.getElementById('decision-emp-error');
    const emptyHint = document.getElementById('decision-emp-empty-hint');
    if (!container) return;

    container.innerHTML = '';
    let idx = 0;
    const isGroup = selectedDecisionEmployees.size > 1;
    selectedDecisionEmployees.forEach((emp, id) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center justify-between gap-1.5 px-2.5 py-1.5 rounded-lg bg-white border border-primary/30 text-primary text-xs font-bold shadow-2xs';

        const leftWrap = document.createElement('span');
        leftWrap.className = 'inline-flex items-center gap-1.5 min-w-0';

        if (isGroup && idx === 0) {
            const primaryBadge = document.createElement('span');
            primaryBadge.className = 'px-1.5 py-0.5 rounded bg-primary/10 text-primary text-[10px] font-extrabold shrink-0';
            primaryBadge.textContent = 'رئيسي';
            leftWrap.appendChild(primaryBadge);
        }

        const label = document.createElement('span');
        label.className = 'truncate';
        label.textContent = emp.full_name_ar + (emp.employee_number ? ' (' + emp.employee_number + ')' : '');
        leftWrap.appendChild(label);
        chip.appendChild(leftWrap);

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
        idx++;
    });

    if (countEl) countEl.textContent = selectedDecisionEmployees.size + ' محدد';
    if (emptyHint) emptyHint.classList.toggle('hidden', selectedDecisionEmployees.size > 0);
    if (errEl && selectedDecisionEmployees.size > 0) errEl.classList.add('hidden');
    syncDecisionEmpBrowserSelection();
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

function syncDecisionEmpBrowserSelection() {
    const listEl = document.getElementById('decision-emp-browser-list');
    if (!listEl) return;
    listEl.querySelectorAll('[data-emp-row-id]').forEach((row) => {
        const empId = row.dataset.empRowId || '';
        const selected = selectedDecisionEmployees.has(empId);
        row.setAttribute('aria-selected', selected ? 'true' : 'false');
        row.classList.toggle('bg-primary/5', selected);
        row.classList.toggle('hover:bg-primary/10', selected);
        row.classList.toggle('hover:bg-slate-50', !selected);

        const chk = row.querySelector('[data-emp-row-check]');
        if (chk) chk.checked = selected;

        const badge = row.querySelector('[data-emp-row-badge]');
        if (badge) {
            badge.classList.toggle('hidden', !selected);
        }
    });
}

function toggleDecisionEmployee(emp) {
    const empId = String(emp?.employee_id || emp?.id || '');
    if (!empId) return;
    if (selectedDecisionEmployees.has(empId)) {
        selectedDecisionEmployees.delete(empId);
    } else {
        selectedDecisionEmployees.set(empId, {
            employee_id: empId,
            full_name_ar: emp.full_name_ar || '',
            employee_number: emp.employee_number || '',
            unit_name: emp.unit_name || '',
            staff_type: emp.staff_type || '',
        });
    }
    renderSelectedDecisionEmployees();
}

function buildDecisionEmpRow(emp) {
    const empId = String(emp.employee_id || emp.id || '');
    const selected = selectedDecisionEmployees.has(empId);

    const row = document.createElement('div');
    row.setAttribute('role', 'option');
    row.setAttribute('tabindex', '0');
    row.setAttribute('aria-selected', selected ? 'true' : 'false');
    row.dataset.empRowId = empId;
    row.className = 'w-full px-3 py-2 text-xs transition flex items-center justify-between gap-2.5 cursor-pointer select-none focus:outline-none focus:bg-primary/10 ' +
        (selected ? 'bg-primary/5 hover:bg-primary/10' : 'hover:bg-slate-50');

    const mainWrap = document.createElement('div');
    mainWrap.className = 'flex items-center gap-2.5 min-w-0 flex-1';

    const chk = document.createElement('input');
    chk.type = 'checkbox';
    chk.dataset.empRowCheck = '1';
    chk.checked = selected;
    chk.tabIndex = -1;
    chk.className = 'w-4 h-4 rounded text-primary border-slate-300 focus:ring-primary pointer-events-none shrink-0';
    mainWrap.appendChild(chk);

    const infoWrap = document.createElement('div');
    infoWrap.className = 'min-w-0 flex-1';

    const topLine = document.createElement('div');
    topLine.className = 'flex flex-wrap items-center gap-x-2 gap-y-0.5';

    const nameSpan = document.createElement('span');
    nameSpan.className = 'font-bold text-slate-800 truncate';
    nameSpan.textContent = emp.full_name_ar || '';
    topLine.appendChild(nameSpan);

    if (emp.staff_type) {
        const typeSpan = document.createElement('span');
        typeSpan.className = 'px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold shrink-0';
        typeSpan.textContent = emp.staff_type;
        topLine.appendChild(typeSpan);
    }

    infoWrap.appendChild(topLine);

    if (emp.unit_name) {
        const unitLine = document.createElement('div');
        unitLine.className = 'text-2xs-plus text-slate-500 truncate mt-0.5 flex items-center gap-1';
        const unitIcon = document.createElement('i');
        unitIcon.className = 'fa-regular fa-building text-[10px] text-slate-400 shrink-0';
        unitLine.appendChild(unitIcon);
        const unitText = document.createElement('span');
        unitText.className = 'truncate';
        unitText.textContent = emp.unit_name;
        unitLine.appendChild(unitText);
        infoWrap.appendChild(unitLine);
    }

    mainWrap.appendChild(infoWrap);
    row.appendChild(mainWrap);

    const metaWrap = document.createElement('div');
    metaWrap.className = 'flex items-center gap-2 shrink-0';

    if (emp.employee_number) {
        const numSpan = document.createElement('span');
        numSpan.className = 'font-mono text-2xs-plus text-slate-600 bg-slate-50 border border-slate-200 px-1.5 py-0.5 rounded';
        numSpan.textContent = emp.employee_number;
        metaWrap.appendChild(numSpan);
    }

    const addedBadge = document.createElement('span');
    addedBadge.dataset.empRowBadge = '1';
    addedBadge.className = 'inline-flex items-center gap-0.5 text-[10px] font-extrabold text-primary bg-primary/10 border border-primary/20 px-1.5 py-0.5 rounded ' + (selected ? '' : 'hidden');
    addedBadge.textContent = 'مضاف';
    metaWrap.appendChild(addedBadge);

    row.appendChild(metaWrap);

    row.addEventListener('click', () => toggleDecisionEmployee(emp));
    row.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            toggleDecisionEmployee(emp);
        }
    });

    return row;
}

function updateDecisionEmpBrowserMeta() {
    const countEl = document.getElementById('decision-emp-browser-count');
    const spinnerEl = document.getElementById('decision-emp-scroll-spinner');
    const capEl = document.getElementById('decision-emp-cap-banner');
    const hintEl = document.getElementById('decision-emp-scroll-hint');
    const emptyEl = document.getElementById('decision-emp-browser-empty');
    const emptyTextEl = document.getElementById('decision-emp-browser-empty-text');
    const listEl = document.getElementById('decision-emp-browser-list');

    if (spinnerEl) spinnerEl.classList.toggle('hidden', !empBrowserState.loading);
    if (countEl) {
        if (empBrowserState.loading && empBrowserState.loadedCount === 0) {
            countEl.textContent = 'جاري التحميل...';
        } else if (empBrowserState.total > 0) {
            countEl.textContent = `عرض ${empBrowserState.loadedCount.toLocaleString('en-US')} من ${empBrowserState.total.toLocaleString('en-US')}`;
        } else {
            countEl.textContent = '0 نتيجة';
        }
    }

    const isEmpty = !empBrowserState.loading && (listEl?.children.length || 0) === 0;
    const errorEl = document.getElementById('decision-emp-browser-error');
    const hasError = errorEl && !errorEl.classList.contains('hidden');
    if (emptyEl) emptyEl.classList.toggle('hidden', !isEmpty || hasError);
    if (emptyTextEl && empBrowserState.query !== '') {
        emptyTextEl.textContent = 'لا توجد كوادر مطابقة ضمن نطاقك المصرح به.';
    }

    if (capEl) {
        const showCap = empBrowserState.capReached && !!empBrowserState.capMessage;
        capEl.classList.toggle('hidden', !showCap);
        if (showCap) capEl.textContent = empBrowserState.capMessage;
    }

    if (hintEl) {
        hintEl.classList.toggle('hidden', !empBrowserState.hasMore || empBrowserState.loading);
    }
}

async function loadDecisionEmpPage(page = 1, rawQuery = null) {
    const input = document.getElementById('decision-emp-search-input');
    const listEl = document.getElementById('decision-emp-browser-list');
    const scrollEl = document.getElementById('decision-emp-scroll-container');
    const errorEl = document.getElementById('decision-emp-browser-error');
    const emptyText = document.getElementById('decision-emp-browser-empty-text');
    const searchUrl = input?.dataset.searchUrl;
    if (!listEl || !searchUrl) return;

    const q = rawQuery !== null ? rawQuery.trim() : empBrowserState.query;
    if (emptyText) emptyText.textContent = 'لا توجد كوادر مطابقة ضمن نطاقك المصرح به.';
    const isReset = page === 1;

    if (!isReset && (empBrowserState.loading || !empBrowserState.hasMore)) {
        return;
    }

    if (decisionEmpAbort) {
        decisionEmpAbort.abort();
    }
    decisionEmpAbort = new AbortController();

    empBrowserState.query = q;
    empBrowserState.loading = true;
    if (errorEl) errorEl.classList.add('hidden');
    if (isReset) {
        empBrowserState.loadedCount = 0;
        empBrowserState.total = 0;
        empBrowserState.hasMore = false;
        empBrowserState.capReached = false;
        empBrowserState.capMessage = null;
        listEl.innerHTML = '';
        if (scrollEl) scrollEl.scrollTop = 0;
    }
    updateDecisionEmpBrowserMeta();

    try {
        const url = new URL(searchUrl, window.location.origin);
        url.searchParams.set('paginate', '1');
        url.searchParams.set('page', String(page));
        if (q !== '') url.searchParams.set('q', q);

        const res = await fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            signal: decisionEmpAbort.signal,
        });
        if (!res.ok) {
            throw new Error('Request failed: ' + res.status);
        }

        const data = await res.json();
        const items = Array.isArray(data?.items) ? data.items : (Array.isArray(data) ? data : []);
        const frag = document.createDocumentFragment();
        items.forEach((emp) => {
            frag.appendChild(buildDecisionEmpRow(emp));
        });
        listEl.appendChild(frag);

        empBrowserState.nextPage = Number(data?.nextPage || page + 1);
        empBrowserState.hasMore = !!data?.hasMore;
        empBrowserState.loadedCount = Number(data?.loadedCount ?? listEl.children.length);
        empBrowserState.total = Number(data?.total ?? items.length);
        empBrowserState.capReached = !!data?.browseCapReached;
        empBrowserState.capMessage = data?.browseCapMessage || null;
        empBrowserState.loading = false;
        updateDecisionEmpBrowserMeta();
    } catch (e) {
        if (e.name === 'AbortError') return;
        empBrowserState.loading = false;
        if (errorEl && isReset) errorEl.classList.remove('hidden');
        updateDecisionEmpBrowserMeta();
    }
}

window.searchDecisionEmployees = function (input) {
    const q = (input?.value || '').trim();
    const clearBtn = document.getElementById('decision-emp-search-clear');
    if (clearBtn) {
        clearBtn.classList.toggle('hidden', q === '');
        clearBtn.classList.toggle('inline-flex', q !== '');
    }
    loadDecisionEmpPage(1, q);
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
    const clearBtn = document.getElementById('decision-emp-search-clear');
    const scrollEl = document.getElementById('decision-emp-scroll-container');
    const retryBtn = document.getElementById('decision-emp-browser-retry');
    const emptyText = document.getElementById('decision-emp-browser-empty-text');

    if (searchInput) {
        searchInput.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            window.searchDecisionEmployees(searchInput);
        });
        loadDecisionEmpPage(1, searchInput.value.trim());
    }

    if (clearBtn && searchInput) {
        clearBtn.addEventListener('click', () => {
            searchInput.value = '';
            clearBtn.classList.add('hidden');
            clearBtn.classList.remove('inline-flex');
            decisionEmpAbort?.abort();
            empBrowserState.query = '';
            empBrowserState.nextPage = 1;
            empBrowserState.hasMore = false;
            empBrowserState.loading = false;
            empBrowserState.loadedCount = 0;
            empBrowserState.total = 0;
            empBrowserState.capReached = false;
            empBrowserState.capMessage = null;
            document.getElementById('decision-emp-browser-list')?.replaceChildren();
            if (emptyText) emptyText.textContent = 'اضغط Enter لإعادة عرض دليل الكوادر.';
            updateDecisionEmpBrowserMeta();
            searchInput.focus();
        });
    }

    if (scrollEl) {
        scrollEl.addEventListener('scroll', () => {
            if (empBrowserState.loading || !empBrowserState.hasMore) return;
            if (scrollEl.scrollTop + scrollEl.clientHeight >= scrollEl.scrollHeight - 60) {
                loadDecisionEmpPage(empBrowserState.nextPage);
            }
        });
    }

    if (retryBtn) {
        retryBtn.addEventListener('click', () => {
            loadDecisionEmpPage(1, searchInput?.value?.trim() || '');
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
