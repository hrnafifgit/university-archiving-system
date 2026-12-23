/**
 * Employee 360 show page: record modals, document filtering, and change-request form builder.
 */
function getEmployeeShowConfig() {
    const el = document.getElementById('employee-show-config');
    if (!el) return {};
    try {
        return JSON.parse(el.textContent || '{}');
    } catch (_) {
        return {};
    }
}

window.filterDocsTable = function (query) {
    const q = (query || '').toLowerCase().trim();
    document.querySelectorAll('#cards-all-documents .doc-row').forEach((el) => {
        const text = el.getAttribute('data-search') || '';
        el.style.display = text.includes(q) ? '' : 'none';
    });
};

window.openContractModal = function (btn = null) {
    const cfg = getEmployeeShowConfig();
    const form = document.getElementById('form-contract');
    const methodInput = document.getElementById('contract-form-method');
    const titleEl = document.getElementById('contract-modal-title');
    if (!form) return;

    if (btn && btn.getAttribute('data-update-url')) {
        const c = JSON.parse(btn.getAttribute('data-contract') || '{}');
        form.action = btn.getAttribute('data-update-url');
        methodInput.value = 'PUT';
        titleEl.textContent = 'تعديل بيانات العقد';
        document.getElementById('contract_number_field').value = c.contract_number || '';
        document.getElementById('contract_weekly_hours_field').value = c.weekly_hours ?? '';
        document.getElementById('contract_start_date_field').value = c.contract_start_date ? c.contract_start_date.substring(0, 10) : '';
        document.getElementById('contract_end_date_field').value = c.contract_end_date ? c.contract_end_date.substring(0, 10) : '';
    } else {
        form.action = cfg.contractsStoreUrl || '';
        methodInput.value = 'POST';
        titleEl.textContent = 'إضافة عقد متعاقد جديد';
        document.getElementById('contract_number_field').value = '';
        document.getElementById('contract_weekly_hours_field').value = '';
        document.getElementById('contract_start_date_field').value = cfg.today || '';
        document.getElementById('contract_end_date_field').value = '';
    }
    window.openModal('modal-contract');
};

window.editQual = function (btnOrQual) {
    const isEl = btnOrQual instanceof HTMLElement;
    const qual = isEl ? JSON.parse(btnOrQual.getAttribute('data-qual') || '{}') : btnOrQual;
    const actionUrl = isEl ? btnOrQual.getAttribute('data-update-url') : '';
    if (actionUrl) document.getElementById('form-edit-qual').action = actionUrl;
    document.getElementById('edit_qual_level_id').value = qual.qualification_level_id || '';
    const specEl = document.getElementById('edit_qual_specialization_id');
    if (specEl) specEl.value = qual.specialization_id || '';
    const univEl = document.getElementById('edit_qual_university_id');
    if (univEl) univEl.value = qual.university_id || '';
    document.getElementById('edit_qual_graduation_date').value = qual.graduation_date ? qual.graduation_date.substring(0, 10) : '';
    const gradeEl = document.getElementById('edit_qual_grade_id');
    if (gradeEl) {
        gradeEl.value = qual.qualification_grade_id || '';
    }
    if (typeof window.syncEditQualDerivedUI === 'function') {
        window.syncEditQualDerivedUI();
    }
    window.openModal('modal-edit-qual');
};

window.openEditDocMetaModal = function (btn) {
    const form = document.getElementById('form-edit-doc-meta');
    if (!form) return;
    const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
    form.action = btn.getAttribute('data-update-url') || '';
    document.getElementById('edit_doc_meta_type_id').value = doc.document_type_id || '';
    document.getElementById('edit_doc_meta_title').value = doc.document_title || '';
    document.getElementById('edit_doc_meta_date').value = doc.document_date ? String(doc.document_date).substring(0, 10) : '';
    const qualEl = document.getElementById('edit_doc_meta_qual_id');
    if (qualEl) qualEl.value = doc.qualification_id || '';
    const decEl = document.getElementById('edit_doc_meta_dec_id');
    if (decEl) decEl.value = doc.decision_id || '';
    const cntEl = document.getElementById('edit_doc_meta_contract_id');
    if (cntEl) cntEl.value = doc.contract_id || '';
    document.getElementById('edit_doc_meta_confidential').checked = Boolean(doc.is_confidential);
    window.openModal('modal-edit-doc-meta');
};

window.openEmployeeDecisionModal = function (btn) {
    const cfg = getEmployeeShowConfig();
    const form = document.getElementById('form-employee-decision');
    if (!form) return;
    const methodEl = document.getElementById('emp_dec_method');
    const titleEl = document.getElementById('emp_dec_modal_title');
    const stmtEl = document.getElementById('emp_dec_statement');

    if (btn) {
        const dec = JSON.parse(btn.getAttribute('data-dec') || '{}');
        form.action = btn.getAttribute('data-update-url') || '';
        methodEl.value = 'PUT';
        titleEl.textContent = 'تعديل بيانات القرار الإداري';
        document.getElementById('emp_dec_type_id').value = dec.decision_type_id || '';
        document.getElementById('emp_dec_number').value = dec.decision_number || '';
        document.getElementById('emp_dec_issue_date').value = dec.issue_date ? String(dec.issue_date).substring(0, 10) : '';
        document.getElementById('emp_dec_start_date').value = dec.effective_start_date ? String(dec.effective_start_date).substring(0, 10) : '';
        document.getElementById('emp_dec_end_date').value = dec.effective_end_date ? String(dec.effective_end_date).substring(0, 10) : '';
        document.getElementById('emp_dec_is_valid').value = dec.is_valid ? '1' : '0';
        if (stmtEl) stmtEl.value = dec.statement || '';
        document.getElementById('emp_dec_existing_doc_id').value = '';
    } else {
        form.action = cfg.decisionsStoreUrl || '';
        methodEl.value = 'POST';
        titleEl.textContent = 'إصدار قرار إداري للكادر';
        document.getElementById('emp_dec_type_id').selectedIndex = 0;
        document.getElementById('emp_dec_number').value = '';
        document.getElementById('emp_dec_issue_date').value = cfg.today || '';
        document.getElementById('emp_dec_start_date').value = cfg.today || '';
        document.getElementById('emp_dec_end_date').value = '';
        document.getElementById('emp_dec_is_valid').value = '1';
        if (stmtEl) stmtEl.value = '';
        document.getElementById('emp_dec_existing_doc_id').value = '';
    }
    window.openModal('modal-employee-decision');
};

window.editAssignment = function (btnOrHist) {
    const isEl = btnOrHist instanceof HTMLElement;
    const hist = isEl ? JSON.parse(btnOrHist.getAttribute('data-hist') || '{}') : btnOrHist;
    const actionUrl = isEl ? btnOrHist.getAttribute('data-update-url') : '';
    if (actionUrl) document.getElementById('form-edit-assignment').action = actionUrl;
    document.getElementById('edit_assign_status_id').value = hist.employment_status_id || '';
    document.getElementById('edit_assign_position_id').value = hist.job_position_id || '';
    document.getElementById('edit_assign_job_title_id').value = hist.job_title_id || '';
    document.getElementById('edit_assign_start_date').value = hist.start_date ? hist.start_date.substring(0, 10) : '';
    document.getElementById('edit_assign_end_date').value = hist.end_date ? hist.end_date.substring(0, 10) : '';
    window.openModal('modal-edit-assignment');
};

window.openUnitModal = function (btn) {
    const cfg = getEmployeeShowConfig();
    const form = document.getElementById('form-unit-assignment');
    const methodInput = document.getElementById('unit_form_method');
    const title = document.getElementById('unit_modal_title');
    if (btn) {
        const ua = JSON.parse(btn.getAttribute('data-unit') || '{}');
        form.action = btn.getAttribute('data-update-url');
        methodInput.value = 'PUT';
        title.textContent = 'تعديل سجل الوحدة التنظيمية';
        window.setUnitTreeDropdownValue?.('unit_modal_org_tree', ua.organizational_unit_id || '', false);
        document.getElementById('unit_modal_start_date').value = ua.start_date ? ua.start_date.substring(0, 10) : '';
        document.getElementById('unit_modal_is_primary').checked = !!ua.is_primary_unit;
    } else {
        form.action = cfg.unitsStoreUrl || '';
        methodInput.value = 'POST';
        title.textContent = 'تسجيل انتقال / وحدة تنظيمية';
        window.setUnitTreeDropdownValue?.('unit_modal_org_tree', '', false);
        document.getElementById('unit_modal_start_date').value = cfg.today || '';
        document.getElementById('unit_modal_is_primary').checked = true;
    }
    window.openModal('modal-unit-assignment');
};

window.openRankModal = function (btn) {
    const cfg = getEmployeeShowConfig();
    const form = document.getElementById('form-rank-history');
    if (!form) return;
    const methodInput = document.getElementById('rank_form_method');
    const title = document.getElementById('rank_modal_title');
    const rankSelect = document.getElementById('rank_modal_rank_id');
    if (btn) {
        Array.from(rankSelect.options).forEach((opt) => {
            opt.disabled = false;
        });
        const rh = JSON.parse(btn.getAttribute('data-rank') || '{}');
        form.action = btn.getAttribute('data-update-url');
        methodInput.value = 'PUT';
        title.textContent = 'تعديل سجل الرتبة العلمية';
        rankSelect.value = rh.academic_rank_id || '';
        const decEl = document.getElementById('rank_modal_decision_id');
        if (decEl) decEl.value = rh.decision_id || '';
        document.getElementById('rank_modal_start_date').value = rh.start_date ? rh.start_date.substring(0, 10) : '';
    } else {
        Array.from(rankSelect.options).forEach((opt) => {
            opt.disabled = opt.getAttribute('data-allowed') === '0';
        });
        const firstAllowed = Array.from(rankSelect.options).find((opt) => !opt.disabled);
        if (firstAllowed) rankSelect.value = firstAllowed.value;
        form.action = cfg.ranksStoreUrl || '';
        methodInput.value = 'POST';
        title.textContent = 'إضافة رتبة علمية جديدة';
        const decEl = document.getElementById('rank_modal_decision_id');
        if (decEl) decEl.value = '';
        document.getElementById('rank_modal_start_date').value = cfg.today || '';
    }
    window.openModal('modal-rank-history');
};

const CR_ALL_GROUPS = [
    'personal',
    'academic_profile',
    'admin_profile',
    'hourly_profile',
    'rank',
    'grade',
    'contract',
    'unit_assignment',
    'employment',
    'qualification',
    'document',
    'custom',
];

const CR_CATEGORY_META = {
    personal: { table: 'employees', category: 'personal_data', reqType: 'modification', empIdAsRecord: true },
    academic_profile: { table: 'academic_staff', category: 'academic_data', reqType: 'modification', empIdAsRecord: true },
    admin_profile: { table: 'administrative_staff', category: 'admin_data', reqType: 'modification', empIdAsRecord: true },
    hourly_profile: { table: 'hourly_contractors', category: 'hourly_data', reqType: 'modification', empIdAsRecord: true },
    rank: { table: 'academic_rank_histories', category: 'rank_data', reqType: 'modification', targetSelectId: 'cr_target_rank_history_id' },
    grade: { table: 'administrative_grade_histories', category: 'admin_data', reqType: 'modification', targetSelectId: 'cr_target_grade_history_id' },
    contract: { table: 'contractor_contracts', category: 'hourly_data', reqType: 'modification', targetSelectId: 'cr_target_contract_id' },
    unit_assignment: { table: 'employee_organizational_units', category: 'unit_data', reqType: 'modification', targetSelectId: 'cr_target_unit_assignment_id' },
    employment: { table: 'employment_records', category: 'employment_data', reqType: 'modification', targetSelectId: 'cr_target_employment_id' },
    qualification: { table: 'employee_qualifications', category: 'qualification', reqType: 'modification', targetSelectId: 'cr_target_qual_id' },
    document: { table: 'documents', category: 'document_upload', reqType: 'document_attachment', targetSelectId: 'cr_target_doc_id' },
};

function setFieldVal(id, value) {
    const el = document.getElementById(id);
    if (!el) return;
    if (el.type === 'checkbox') {
        const checked = Boolean(value && value !== '0' && value !== 'false');
        el.checked = checked;
        el.setAttribute('data-initial', checked ? '1' : '0');
    } else {
        const strVal = value ?? '';
        el.value = strVal;
        el.setAttribute('data-initial', String(strVal));
    }
}

function getReadableInitialValue(rowEl) {
    const input = rowEl.querySelector('[data-field]');
    if (!input) return '—';
    const initRaw = input.getAttribute('data-initial') ?? '';
    if (input.type === 'checkbox') {
        return initRaw === '1' ? 'نعم' : 'لا';
    }
    if (input.tagName === 'SELECT') {
        if (!initRaw) return 'غير محدد';
        const match = Array.from(input.options).find((o) => String(o.value) === String(initRaw));
        return match ? match.textContent.trim() : initRaw;
    }
    return initRaw !== '' ? initRaw : 'فارغ';
}

function resetInputToInitial(rowEl) {
    const input = rowEl.querySelector('[data-field]');
    if (!input) return;
    const initVal = input.getAttribute('data-initial') ?? '';
    if (input.type === 'checkbox') {
        input.checked = initVal === '1';
    } else {
        input.value = initVal;
    }
}

function updateCrPickerEmptyHint(groupEl) {
    const hint = groupEl.querySelector('[data-cr-empty-fields-hint]');
    if (!hint) return;
    const hasActive = groupEl.querySelectorAll('[data-cr-field-row][data-cr-active="1"]').length > 0;
    hint.classList.toggle('hidden', hasActive);
}

function deactivateCrFieldRow(groupEl, fieldKey) {
    const row = groupEl.querySelector(`[data-cr-field-row="${fieldKey}"]`);
    if (!row) return;
    row.setAttribute('data-cr-active', '0');
    row.classList.add('hidden');
    row.classList.remove('bg-white', 'border', 'border-indigo-200', 'rounded-md', 'p-2.5');
    row.querySelector('.cr-field-meta-bar')?.remove();
    resetInputToInitial(row);

    const picker = groupEl.querySelector('[data-cr-field-picker]');
    if (picker) {
        const opt = picker.querySelector(`option[value="${fieldKey}"]`);
        if (opt) opt.disabled = false;
        const anyActive = groupEl.querySelectorAll('[data-cr-field-row][data-cr-active="1"]').length > 0;
        if (picker.options[0]) {
            picker.options[0].textContent = anyActive
                ? '-- إضافة حقل آخر للتعديل (اختياري) --'
                : '-- اختر الحقل المطلوب تعديله --';
        }
    }
    updateCrPickerEmptyHint(groupEl);
}

function activateCrFieldRow(groupEl, fieldKey) {
    const row = groupEl.querySelector(`[data-cr-field-row="${fieldKey}"]`);
    if (!row) return;

    row.setAttribute('data-cr-active', '1');
    row.classList.remove('hidden');
    row.classList.add('bg-white', 'border', 'border-indigo-200', 'rounded-md', 'p-2.5');

    row.querySelector('.cr-field-meta-bar')?.remove();
    const currentText = getReadableInitialValue(row);
    const bar = document.createElement('div');
    bar.className = 'cr-field-meta-bar flex items-center justify-between gap-2 pb-1.5 mb-1.5 border-b border-slate-100 text-2xs-plus';
    bar.innerHTML = `
        <span class="text-slate-500 truncate">القيمة الحالية: <strong class="text-slate-800 font-semibold">${escapeCrHtml(currentText)}</strong></span>
        <button type="button" class="text-rose-600 hover:text-rose-800 font-bold shrink-0 px-1.5 py-0.5 rounded hover:bg-rose-50 transition" title="إلغاء تعديل هذا الحقل">× إزالة</button>
    `;
    bar.querySelector('button')?.addEventListener('click', () => deactivateCrFieldRow(groupEl, fieldKey));
    row.prepend(bar);

    const picker = groupEl.querySelector('[data-cr-field-picker]');
    if (picker) {
        const opt = picker.querySelector(`option[value="${fieldKey}"]`);
        if (opt) opt.disabled = true;
        picker.value = '';
        if (picker.options[0]) {
            picker.options[0].textContent = '-- إضافة حقل آخر للتعديل (اختياري) --';
        }
    }

    updateCrPickerEmptyHint(groupEl);
    const input = row.querySelector('[data-field]');
    if (input && typeof input.focus === 'function') {
        input.focus();
    }
}

function resetCrGroupFieldPicker(groupEl, isEditMode) {
    if (!groupEl) return;
    const pickerWrap = groupEl.querySelector('[data-cr-picker-wrap]');
    const rows = Array.from(groupEl.querySelectorAll('[data-cr-field-row]'));

    if (!isEditMode) {
        if (pickerWrap) {
            pickerWrap.innerHTML = '';
            pickerWrap.classList.add('hidden');
        }
        rows.forEach((row) => {
            row.setAttribute('data-cr-active', '1');
            row.classList.remove('hidden', 'bg-white', 'border', 'border-indigo-200', 'rounded-md', 'p-2.5');
            row.querySelector('.cr-field-meta-bar')?.remove();
        });
        return;
    }

    rows.forEach((row) => {
        row.setAttribute('data-cr-active', '0');
        row.classList.add('hidden');
        row.classList.remove('bg-white', 'border', 'border-indigo-200', 'rounded-md', 'p-2.5');
        row.querySelector('.cr-field-meta-bar')?.remove();
        resetInputToInitial(row);
    });

    if (!pickerWrap) return;
    pickerWrap.classList.remove('hidden');
    const stepNum = groupEl.getAttribute('data-cr-mode') === 'edit-only' ? '2' : '3';
    const optionsHtml = rows
        .map((r) => {
            const k = r.getAttribute('data-cr-field-row') || '';
            const lbl = r.getAttribute('data-cr-label') || k;
            return `<option value="${escapeCrHtml(k)}">${escapeCrHtml(lbl)}</option>`;
        })
        .join('');

    pickerWrap.innerHTML = `
        <div>
            <label class="block text-2xs-plus font-bold text-slate-700 mb-1">${stepNum}. اختر الحقل المطلوب تعديله</label>
            <select data-cr-field-picker class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-800 focus:border-indigo-600 focus:outline-none">
                <option value="">-- اختر الحقل المطلوب تعديله --</option>
                ${optionsHtml}
            </select>
        </div>
        <div data-cr-empty-fields-hint class="text-2xs-plus text-slate-500 bg-white border border-dashed border-slate-300 rounded px-2.5 py-2">
            اختر حقلاً من القائمة أعلاه لتعديله وإدخال القيمة الجديدة. يمكنك اختيار أكثر من حقل في نفس الطلب.
        </div>
    `;

    const picker = pickerWrap.querySelector('[data-cr-field-picker]');
    picker?.addEventListener('change', (e) => {
        const key = e.target.value;
        if (key) {
            activateCrFieldRow(groupEl, key);
        }
    });
}

window.hydrateCrRecordSelection = function (selectEl, groupKey) {
    if (!selectEl) return;
    const hiddenRecordId = document.getElementById('cr_hidden_target_record_id');
    const hiddenReqType = document.getElementById('cr_hidden_request_type');
    if (hiddenRecordId) hiddenRecordId.value = selectEl.value || '';

    const opt = selectEl.options[selectEl.selectedIndex];
    let rec = {};
    try {
        rec = opt ? JSON.parse(opt.getAttribute('data-record') || '{}') : {};
    } catch (_) {
        rec = {};
    }

    if (groupKey === 'rank') {
        setFieldVal('cr_academic_rank_id', rec.academic_rank_id);
        setFieldVal('cr_rank_start_date', rec.start_date);
    } else if (groupKey === 'grade') {
        setFieldVal('cr_job_grade_id', rec.job_grade_id);
        setFieldVal('cr_grade_start_date', rec.start_date);
    } else if (groupKey === 'contract') {
        setFieldVal('cr_contract_number', rec.contract_number);
        setFieldVal('cr_weekly_hours', rec.weekly_hours);
        setFieldVal('cr_contract_start_date', rec.contract_start_date);
        setFieldVal('cr_contract_end_date', rec.contract_end_date);
    } else if (groupKey === 'unit_assignment') {
        setFieldVal('cr_unit_org_id', rec.organizational_unit_id);
        setFieldVal('cr_unit_start_date', rec.start_date);
        setFieldVal('cr_unit_is_primary', rec.is_primary_unit);
    } else if (groupKey === 'employment') {
        setFieldVal('cr_job_position_id', rec.job_position_id);
        setFieldVal('cr_employment_status_id', rec.employment_status_id);
        setFieldVal('cr_job_title_id', rec.job_title_id);
        setFieldVal('cr_emp_rec_start', rec.start_date);
        setFieldVal('cr_emp_rec_end', rec.end_date);
        setFieldVal('cr_emp_rec_is_primary', rec.is_primary);
    } else if (groupKey === 'qualification') {
        setFieldVal('cr_qual_level_id', rec.qualification_level_id);
        setFieldVal('cr_qual_spec_id', rec.specialization_id);
        setFieldVal('cr_qual_university_id', rec.university_id);
        setFieldVal('cr_qual_grade_id', rec.qualification_grade_id);
        setFieldVal('cr_qual_grad_date', rec.graduation_date);
    } else if (groupKey === 'document') {
        setFieldVal('cr_doc_type_id', rec.document_type_id);
        setFieldVal('cr_doc_title', rec.document_title);
        setFieldVal('cr_doc_date', rec.document_date);
        setFieldVal('cr_doc_qual_id', rec.qualification_id);
        setFieldVal('cr_doc_dec_id', rec.decision_id);
        setFieldVal('cr_doc_contract_id', rec.contract_id);
        setFieldVal('cr_doc_is_confidential', rec.is_confidential);
        const fileWrap = document.getElementById('cr_doc_file_wrap');
        if (fileWrap) {
            fileWrap.classList.toggle('hidden', Boolean(selectEl.value));
        }
        if (hiddenReqType) {
            hiddenReqType.value = selectEl.value ? 'modification' : 'document_attachment';
        }
    }

    const groupEl = document.getElementById('cr-group-' + groupKey);
    resetCrGroupFieldPicker(groupEl, Boolean(selectEl.value));
};

function escapeCrHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

window.refreshCrRoutePreview = async function () {
    const form = document.getElementById('cr-form');
    const authBadge = document.getElementById('cr-route-authority-badge');
    const stagesBox = document.getElementById('cr-route-stages-list');
    if (!form || !authBadge || !stagesBox) return;

    const previewUrl = form.getAttribute('data-preview-url');
    const employeeId = form.getAttribute('data-employee-id');
    const targetTable = document.getElementById('cr_hidden_target_table')?.value || 'employees';
    const changeCategory = document.getElementById('cr_hidden_change_category')?.value || 'personal_data';
    const requestType = document.getElementById('cr_hidden_request_type')?.value || 'modification';
    if (!previewUrl || !employeeId) return;

    try {
        const qs = new URLSearchParams({
            employee_id: employeeId,
            target_table: targetTable,
            change_category: changeCategory,
            request_type: requestType,
        });
        const resp = await fetch(`${previewUrl}?${qs.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        const json = await resp.json();
        if (!resp.ok || !json.ok || !json.data) return;

        authBadge.textContent = json.data.competent_authority_label || 'تلقائي';
        const stages = Array.isArray(json.data.stages) ? json.data.stages : [];
        if (stages.length === 0) {
            stagesBox.innerHTML = '<span class="text-slate-600">يُرفع مباشرة للاعتماد النهائي.</span>';
            return;
        }

        stagesBox.innerHTML = stages
            .map((st, idx) => {
                const names = Array.isArray(st.approvers) && st.approvers.length > 0
                    ? st.approvers.map((a) => `${escapeCrHtml(a.name)}`).join(' / ')
                    : '';
                const chip = `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-indigo-200 text-indigo-950 font-semibold">
                    <span class="font-mono text-indigo-600">${idx + 1}.</span>
                    <span>${escapeCrHtml(st.label)}</span>
                    ${names ? `<span class="text-2xs text-slate-500">(${names})</span>` : ''}
                </span>`;
                return idx < stages.length - 1 ? `${chip}<i class="fa-solid fa-arrow-left text-2xs text-indigo-400"></i>` : chip;
            })
            .join(' ');
    } catch (_) {
        // Keep fallback descriptive badge silently on transient network error
    }
};

window.toggleCrFields = function (val) {
    CR_ALL_GROUPS.forEach((g) => {
        document.getElementById('cr-group-' + g)?.classList.add('hidden');
    });

    const emptyState = document.getElementById('cr-empty-state');
    const wizardBody = document.getElementById('cr-wizard-body');
    if (!val) {
        emptyState?.classList.remove('hidden');
        wizardBody?.classList.add('hidden');
        return;
    }
    emptyState?.classList.add('hidden');
    wizardBody?.classList.remove('hidden');

    const form = document.getElementById('cr-form');
    const hiddenTable = document.getElementById('cr_hidden_target_table');
    const hiddenRecordId = document.getElementById('cr_hidden_target_record_id');
    const hiddenCategory = document.getElementById('cr_hidden_change_category');
    const hiddenReqType = document.getElementById('cr_hidden_request_type');
    const meta = CR_CATEGORY_META[val];
    const groupEl = document.getElementById('cr-group-' + val);

    if (meta) {
        groupEl?.classList.remove('hidden');
        hiddenTable.value = meta.table;
        hiddenCategory.value = meta.category;
        if (hiddenReqType) hiddenReqType.value = meta.reqType;

        if (meta.empIdAsRecord) {
            hiddenRecordId.value = form?.getAttribute('data-employee-id') || '';
            resetCrGroupFieldPicker(groupEl, true);
        } else if (meta.targetSelectId) {
            const sel = document.getElementById(meta.targetSelectId);
            if (sel) {
                window.hydrateCrRecordSelection(sel, val);
            } else {
                hiddenRecordId.value = '';
                resetCrGroupFieldPicker(groupEl, false);
            }
        } else {
            hiddenRecordId.value = '';
        }
    } else {
        document.getElementById('cr-group-custom')?.classList.remove('hidden');
        const customTableEl = document.getElementById('cr_custom_target_table');
        hiddenTable.value = customTableEl ? customTableEl.value : 'employees';
        hiddenRecordId.value = '';
        hiddenCategory.value = 'other';
        if (hiddenReqType) hiddenReqType.value = 'modification';
    }

    window.refreshCrRoutePreview();
};

function collectDiffFields(containerId, onlyActive = true) {
    const out = {};
    const container = document.getElementById(containerId);
    if (!container) return out;

    const selector = onlyActive ? '[data-cr-field-row][data-cr-active="1"] [data-field]' : '[data-field]';
    container.querySelectorAll(selector).forEach((el) => {
        const key = el.getAttribute('data-field');
        if (!key) return;
        const initVal = el.getAttribute('data-initial') ?? '';
        const currVal = el.type === 'checkbox' ? (el.checked ? '1' : '0') : String(el.value ?? '').trim();
        if (currVal !== initVal) {
            out[key] = el.type === 'checkbox' ? (el.checked ? 1 : 0) : (currVal === '' ? null : currVal);
        }
    });

    return out;
}

window.prepareChangeRequest = function (event) {
    const cat = document.getElementById('cr_category_select')?.value || '';
    const rawInput = document.getElementById('cr_proposed_changes_raw');
    const payload = {};

    if (!cat) {
        if (event) event.preventDefault();
        alert('يرجى اختيار التصنيف المطلوب تعديله أو إضافته أولاً.');
        return false;
    }

    const meta = CR_CATEGORY_META[cat];
    const targetSel = meta?.targetSelectId ? document.getElementById(meta.targetSelectId) : null;
    const isEditingExistingMulti = Boolean(targetSel && targetSel.value !== '');

    if (cat === 'personal' || cat === 'academic_profile' || cat === 'admin_profile' || cat === 'hourly_profile') {
        Object.assign(payload, collectDiffFields('cr-group-' + cat, true));
    } else if (isEditingExistingMulti) {
        document.getElementById('cr_hidden_target_record_id').value = targetSel.value;
        Object.assign(payload, collectDiffFields('cr-group-' + cat, true));
    } else if (cat === 'rank') {
        const targetSel = document.getElementById('cr_target_rank_history_id');
        document.getElementById('cr_hidden_target_record_id').value = targetSel ? targetSel.value : '';
        const rk = document.getElementById('cr_academic_rank_id')?.value;
        const sd = document.getElementById('cr_rank_start_date')?.value;
        if (rk) payload.academic_rank_id = rk;
        if (sd) payload.start_date = sd;
    } else if (cat === 'grade') {
        const targetSel = document.getElementById('cr_target_grade_history_id');
        document.getElementById('cr_hidden_target_record_id').value = targetSel ? targetSel.value : '';
        const grd = document.getElementById('cr_job_grade_id')?.value;
        const sd = document.getElementById('cr_grade_start_date')?.value;
        if (grd) payload.job_grade_id = grd;
        if (sd) payload.start_date = sd;
    } else if (cat === 'contract') {
        const targetSel = document.getElementById('cr_target_contract_id');
        document.getElementById('cr_hidden_target_record_id').value = targetSel ? targetSel.value : '';
        const cNum = document.getElementById('cr_contract_number')?.value.trim();
        const hrs = document.getElementById('cr_weekly_hours')?.value.trim();
        const sDate = document.getElementById('cr_contract_start_date')?.value;
        const eDate = document.getElementById('cr_contract_end_date')?.value;
        if (cNum) payload.contract_number = cNum;
        if (hrs !== '' && hrs !== undefined) payload.weekly_hours = hrs;
        if (sDate) payload.contract_start_date = sDate;
        if (eDate) payload.contract_end_date = eDate;
    } else if (cat === 'unit_assignment') {
        const targetSel = document.getElementById('cr_target_unit_assignment_id');
        document.getElementById('cr_hidden_target_record_id').value = targetSel ? targetSel.value : '';
        const unitId = document.getElementById('cr_unit_org_id')?.value;
        const sd = document.getElementById('cr_unit_start_date')?.value;
        const isPrim = document.getElementById('cr_unit_is_primary')?.checked ? 1 : 0;
        if (unitId) payload.organizational_unit_id = unitId;
        if (sd) payload.start_date = sd;
        payload.is_primary_unit = isPrim;
    } else if (cat === 'employment') {
        const targetSel = document.getElementById('cr_target_employment_id');
        document.getElementById('cr_hidden_target_record_id').value = targetSel ? targetSel.value : '';
        const pos = document.getElementById('cr_job_position_id')?.value;
        const st = document.getElementById('cr_employment_status_id')?.value;
        const ttl = document.getElementById('cr_job_title_id')?.value;
        const sd = document.getElementById('cr_emp_rec_start')?.value;
        const ed = document.getElementById('cr_emp_rec_end')?.value;
        const isPrim = document.getElementById('cr_emp_rec_is_primary')?.checked ? 1 : 0;
        if (pos) payload.job_position_id = pos;
        if (st) payload.employment_status_id = st;
        if (ttl) payload.job_title_id = ttl;
        if (sd) payload.start_date = sd;
        if (ed) payload.end_date = ed;
        payload.is_primary = isPrim;
    } else if (cat === 'qualification') {
        const targetSel = document.getElementById('cr_target_qual_id');
        document.getElementById('cr_hidden_target_record_id').value = targetSel ? targetSel.value : '';
        const lvl = document.getElementById('cr_qual_level_id')?.value;
        const spec = document.getElementById('cr_qual_spec_id')?.value;
        const univ = document.getElementById('cr_qual_university_id')?.value;
        const qgId = document.getElementById('cr_qual_grade_id')?.value;
        const gd = document.getElementById('cr_qual_grad_date')?.value;
        if (lvl) payload.qualification_level_id = lvl;
        if (spec) payload.specialization_id = spec;
        if (univ) payload.university_id = univ;
        if (qgId) payload.qualification_grade_id = qgId;
        if (gd) payload.graduation_date = gd;
    } else if (cat === 'document') {
        const targetSel = document.getElementById('cr_target_doc_id');
        const targetDocId = targetSel ? targetSel.value : '';
        document.getElementById('cr_hidden_target_record_id').value = targetDocId;
        const dt = document.getElementById('cr_doc_type_id')?.value;
        const title = document.getElementById('cr_doc_title')?.value.trim();
        const dd = document.getElementById('cr_doc_date')?.value;
        const qid = document.getElementById('cr_doc_qual_id')?.value;
        const did = document.getElementById('cr_doc_dec_id')?.value;
        const cid = document.getElementById('cr_doc_contract_id')?.value;
        const conf = document.getElementById('cr_doc_is_confidential');
        const fileEl = document.getElementById('cr_doc_file');

        if (!targetDocId && (!fileEl || !fileEl.files || fileEl.files.length === 0)) {
            if (event) event.preventDefault();
            alert('يرجى إرفاق ملف الوثيقة الرقمي (PDF أو صورة) عند طلب أرشفة وثيقة جديدة.');
            return false;
        }
        if (dt) payload.document_type_id = dt;
        if (title) payload.document_title = title;
        if (dd) payload.document_date = dd;
        if (qid) payload.qualification_id = qid;
        if (did) payload.decision_id = did;
        if (cid) payload.contract_id = cid;
        if (conf) payload.is_confidential = conf.checked ? 1 : 0;
    } else {
        const rawText = document.getElementById('cr_custom_raw')?.value.trim() || '';
        try {
            const parsed = JSON.parse(rawText);
            if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed) || Object.keys(parsed).length === 0) {
                throw new Error('empty');
            }
        } catch (_) {
            if (event) event.preventDefault();
            alert('يرجى إدخال كائن JSON صالح يحتوي على حقل واحد على الأقل.');
            return false;
        }
        rawInput.value = rawText;
        return true;
    }

    if (Object.keys(payload).length === 0) {
        if (event) event.preventDefault();
        alert('لم تقم بتعديل أو إدخال أي بيانات لإرسالها في الطلب.');
        return false;
    }

    rawInput.value = JSON.stringify(payload);
    return true;
};

document.addEventListener('click', (e) => {
    const trigger = e.target?.closest?.('[onclick*="modal-new-change-request"], [data-modal-open="modal-new-change-request"]');
    if (trigger) {
        setTimeout(() => {
            const sel = document.getElementById('cr_category_select');
            if (sel) window.toggleCrFields(sel.value || '');
        }, 30);
    }
});

document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('cr-form')) {
        const sel = document.getElementById('cr_category_select');
        window.toggleCrFields(sel?.value || '');
    }
});
document.addEventListener('uas:page-load', () => {
    if (document.getElementById('cr-form')) {
        const sel = document.getElementById('cr_category_select');
        window.toggleCrFields(sel?.value || '');
    }
});

if (!window.__uasEmployeeShowRealtimeBound) {
    window.__uasEmployeeShowRealtimeBound = true;
    let pendingProfileRefresh = false;

    async function refreshEmployeeShowSections() {
        const container = document.getElementById('employee-show-sections');
        if (!container || !window.UasRealtime) return;
        if (window.UasRealtime.hasOpenModal()) {
            pendingProfileRefresh = true;
            window.showUasToast?.('تم تحديث بيانات هذا الكادر؛ سيتم تطبيق العرض فور إغلاق النافذة.', 'info', 3000);
            return;
        }
        pendingProfileRefresh = false;
        await window.UasRealtime.refreshContainer('#employee-show-sections');
    }

    function handleEmployeeShowEvent(e) {
        const container = document.getElementById('employee-show-sections');
        if (!container) return;
        const empId = container.getAttribute('data-employee-id') || '';
        const detail = e?.detail || {};
        if (detail.employee_id && empId && String(detail.employee_id) !== String(empId)) {
            return;
        }
        window.UasRealtime?.debounce('employee-show', 400, refreshEmployeeShowSections);
    }

    ['uas:live-form:employees', 'uas:live-form:change-requests'].forEach((evName) => {
        document.addEventListener(evName, handleEmployeeShowEvent);
    });

    document.addEventListener('uas:modal-close', () => {
        if (pendingProfileRefresh && document.getElementById('employee-show-sections')) {
            refreshEmployeeShowSections();
        }
    });
}


if (!window.__uasEmployeeModalHelpersBound) {
    window.__uasEmployeeModalHelpersBound = true;

    const syncCountryDisplay = (selectId, displayId) => {
        const uni = document.getElementById(selectId);
        const countryDisp = document.getElementById(displayId);
        if (!uni || !countryDisp) return;
        const opt = uni.options[uni.selectedIndex];
        countryDisp.value = (opt && opt.dataset.country) ? opt.dataset.country : '—';
    };

    window.syncEditQualDerivedUI = () => syncCountryDisplay('edit_qual_university_id', 'edit_qual_country_display');

    document.addEventListener('change', (ev) => {
        const target = ev.target;
        if (!(target instanceof HTMLSelectElement)) return;

        if (target.matches('#modal-edit-doc-meta .doc-meta-exclusive') && target.value) {
            document.querySelectorAll('#modal-edit-doc-meta .doc-meta-exclusive').forEach((other) => {
                if (other !== target) other.value = '';
            });
        } else if (target.matches('#modal-new-doc .doc-exclusive-link') && target.value) {
            document.querySelectorAll('#modal-new-doc .doc-exclusive-link').forEach((other) => {
                if (other !== target) other.value = '';
            });
        } else if (target.id === 'edit_qual_university_id') {
            syncCountryDisplay('edit_qual_university_id', 'edit_qual_country_display');
        } else if (target.id === 'new_qual_university_select') {
            syncCountryDisplay('new_qual_university_select', 'new_qual_country_display');
        }
    });

    document.addEventListener('uas:page-load', () => {
        syncCountryDisplay('new_qual_university_select', 'new_qual_country_display');
    });
    syncCountryDisplay('new_qual_university_select', 'new_qual_country_display');
}

/* ======================================================
   Employee Alerts Bell Modal (Persisted + Live Merged)
   ====================================================== */
if (!window.__uasEmployeeAlertsBound) {
    window.__uasEmployeeAlertsBound = true;
    let activeEmpAlertsTab = 'open';
    let cachedEmpAlertsData = null;

    function getEmpShowCfg() {
        const el = document.getElementById('employee-show-config');
        if (!el) return {};
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (_) {
            return {};
        }
    }

    function escapeAlertHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function syncEmpAlertsBellCount(openCount, resolvedCount) {
        const badge = document.getElementById('emp-alerts-bell-badge');
        const btn = document.getElementById('emp-alerts-bell-btn');
        const openEl = document.getElementById('emp-alerts-tab-open-count');
        const resEl = document.getElementById('emp-alerts-tab-resolved-count');
        const count = Number(openCount) || 0;

        if (badge) {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.classList.toggle('hidden', count <= 0);
        }
        if (btn) {
            btn.classList.toggle('bg-amber-50', count > 0);
            btn.classList.toggle('border-amber-300', count > 0);
            btn.classList.toggle('text-amber-700', count > 0);
            btn.classList.toggle('hover:bg-amber-100', count > 0);
            btn.classList.toggle('bg-slate-50', count <= 0);
            btn.classList.toggle('border-slate-200', count <= 0);
            btn.classList.toggle('text-slate-500', count <= 0);
        }
        if (openEl) openEl.textContent = String(count);
        if (resEl) resEl.textContent = String(Number(resolvedCount) || 0);
    }

    function renderEmployeeAlerts() {
        const listEl = document.getElementById('emp-alerts-list');
        if (!listEl) return;

        const data = cachedEmpAlertsData || { items: [], open_count: 0, resolved_count: 0 };
        const allItems = Array.isArray(data.items) ? data.items : [];
        syncEmpAlertsBellCount(data.open_count, data.resolved_count);

        const filtered = allItems.filter((item) => (activeEmpAlertsTab === 'open' ? Boolean(item.is_open) : !item.is_open));

        if (filtered.length === 0) {
            listEl.innerHTML = `<div class="py-8 text-center text-slate-400">${
                activeEmpAlertsTab === 'open' ? 'لا توجد تنبيهات نشطة.' : 'لا توجد تنبيهات معالَجة.'
            }</div>`;
            return;
        }

        listEl.innerHTML = filtered.map((item) => {
            const metaParts = [];
            if (item.summary) metaParts.push(escapeAlertHtml(item.summary));
            else if (item.due_date) metaParts.push(`تاريخ الاستحقاق: ${escapeAlertHtml(item.due_date)}`);
            if (item.handled_by) metaParts.push(`عولج بواسطة: ${escapeAlertHtml(item.handled_by)}`);

            const metaHtml = metaParts.length > 0
                ? `<div class="text-compact text-slate-500 leading-relaxed">${metaParts.join(' · ')}</div>`
                : '';

            const controlsHtml = item.can_manage && item.update_url
                ? `<select onchange="updateEmployeeAlertStatus(this, '${escapeAlertHtml(item.update_url)}')"
                           data-prev-status="${escapeAlertHtml(item.status)}"
                           class="bg-white border border-slate-300 rounded px-2 py-1 text-2xs font-semibold text-slate-700 focus:outline-none focus:border-primary shrink-0">
                        <option value="open" ${item.status === 'open' ? 'selected' : ''}>مفتوح</option>
                        <option value="in_progress" ${item.status === 'in_progress' ? 'selected' : ''}>قيد المعالجة</option>
                        <option value="resolved" ${item.status === 'resolved' ? 'selected' : ''}>تمت المعالجة</option>
                        <option value="dismissed" ${item.status === 'dismissed' ? 'selected' : ''}>متجاهل</option>
                   </select>`
                : '';

            return `
                <div class="py-2.5 flex items-start justify-between gap-3">
                    <div class="min-w-0 space-y-0.5">
                        <div class="font-bold text-slate-900 leading-snug">${escapeAlertHtml(item.title)}</div>
                        ${metaHtml}
                    </div>
                    ${controlsHtml}
                </div>
            `;
        }).join('');
    }

    window.filterEmployeeAlertsTab = function (tab) {
        activeEmpAlertsTab = tab === 'resolved' ? 'resolved' : 'open';
        document.querySelectorAll('[data-emp-alert-tab]').forEach((btn) => {
            const isActive = btn.getAttribute('data-emp-alert-tab') === activeEmpAlertsTab;
            btn.classList.toggle('border-primary', isActive);
            btn.classList.toggle('text-primary', isActive);
            btn.classList.toggle('border-transparent', !isActive);
            btn.classList.toggle('text-slate-500', !isActive);
        });
        renderEmployeeAlerts();
    };

    window.refreshEmployeeAlerts = async function () {
        const cfg = getEmpShowCfg();
        if (!cfg.empAlertsUrl) return;
        const listEl = document.getElementById('emp-alerts-list');
        if (listEl) {
            listEl.innerHTML = '<div class="py-6 text-center text-slate-400 font-semibold">جارٍ تحديث التنبيهات...</div>';
        }
        try {
            const res = await fetch(cfg.empAlertsUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            cachedEmpAlertsData = await res.json();
            renderEmployeeAlerts();
        } catch (err) {
            if (listEl) {
                listEl.innerHTML = '<div class="py-6 text-center text-rose-600 font-semibold">تعذر تحميل تنبيهات الكادر.</div>';
            }
        }
    };

    window.openEmployeeAlertsModal = function () {
        const cfg = getEmpShowCfg();
        if (!cachedEmpAlertsData && cfg.empAlertsSummary) {
            cachedEmpAlertsData = cfg.empAlertsSummary;
        }
        activeEmpAlertsTab = 'open';
        window.openModal?.('modal-employee-alerts');
        window.filterEmployeeAlertsTab('open');
        window.refreshEmployeeAlerts();
    };

    window.updateEmployeeAlertStatus = async function (selectEl, updateUrl) {
        if (!selectEl || !updateUrl) return;
        const prev = selectEl.getAttribute('data-prev-status') || 'open';
        const nextStatus = selectEl.value;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        selectEl.disabled = true;

        try {
            const body = new FormData();
            body.append('status', nextStatus);
            const res = await fetch(updateUrl, {
                method: 'POST',
                body,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                },
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                selectEl.value = prev;
                window.showUasToast?.(data.message || 'تعذر تحديث حالة التنبيه.', 'error', 4000);
                return;
            }
            window.showUasToast?.('تم تحديث حالة التنبيه بنجاح.', 'success', 2800);
            await window.refreshEmployeeAlerts();
        } catch (_) {
            selectEl.value = prev;
            window.showUasToast?.('حدث خطأ في الاتصال أثناء تحديث التنبيه.', 'error', 4000);
        } finally {
            selectEl.disabled = false;
        }
    };

    document.addEventListener('uas:page-load', () => {
        cachedEmpAlertsData = null;
    });
}
