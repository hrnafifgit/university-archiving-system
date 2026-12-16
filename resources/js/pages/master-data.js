import { getLookupStatsConfig, applyLookupStatsCollapsedState } from '../modules/master-data/lookup-stats';
import '../modules/master-data/org-tree';
import { lazyReferenceContainer, loadLazyReferenceRoot } from '../modules/master-data/reference-tree';

/**
 * Master Data tabs switcher and generic CRUD edit-modal hydrator.
 */
window.openMasterHeaderAddModal = function (buttonId = 'master-header-add-btn') {
    const button = document.getElementById(buttonId);
    const modalId = button?.getAttribute('data-modal');
    if (modalId && typeof window.openModal === 'function') {
        window.openModal(modalId);
    }
};

function clearModalValidationErrors(form) {
    if (!form) return;

    form.querySelectorAll('[data-validation-summary], [data-validation-field-error]').forEach((el) => el.remove());
    form.querySelectorAll('[aria-invalid="true"]').forEach((field) => {
        field.setAttribute('aria-invalid', 'false');
        field.removeAttribute('aria-describedby');
        field.classList.remove('border-rose-500');
        field.classList.add('border-slate-300');
    });
}

function openValidationModal() {
    document.querySelectorAll('[data-validation-open="true"]').forEach((modal) => {
        if (modal.classList.contains('hidden') && typeof window.openModal === 'function') {
            window.openModal(modal.id);
        }
        modal.querySelector('[aria-invalid="true"]')?.focus();
    });
}

function initModalValidation() {
    openValidationModal();

    document.querySelectorAll('form[data-validation-form]:not([data-validation-bound])').forEach((form) => {
        form.dataset.validationBound = 'true';
        form.addEventListener('input', clearFieldValidationError);
        form.addEventListener('change', clearFieldValidationError);
    });
}

function clearFieldValidationError(event) {
    const field = event.target;
    if (!(field instanceof HTMLElement) || !field.getAttribute('name')) return;

    const name = field.getAttribute('name');
    const form = field.closest('form[data-validation-form]');
    if (!form) return;

    form.querySelectorAll(`[data-validation-field-error="${CSS.escape(name)}"]`).forEach((error) => error.remove());
    form.querySelectorAll(`[name="${CSS.escape(name)}"][aria-invalid="true"]`).forEach((invalidField) => {
        invalidField.setAttribute('aria-invalid', 'false');
        invalidField.removeAttribute('aria-describedby');
        invalidField.classList.remove('border-rose-500');
        invalidField.classList.add('border-slate-300');
    });

    const summary = form.querySelector('[data-validation-summary]');
    summary?.querySelectorAll(`[data-validation-error-for="${CSS.escape(name)}"]`).forEach((error) => error.remove());
    if (summary && !summary.querySelector('li')) summary.remove();
}

document.addEventListener('DOMContentLoaded', initModalValidation);
document.addEventListener('uas:page-load', initModalValidation);
if (document.readyState !== 'loading') initModalValidation();

window.switchMasterTab = function (tabKey) {
    const url = new URL(window.location.href);
    if ((url.searchParams.get('tab') || 'org_units') === tabKey) return;
    url.searchParams.set('tab', tabKey);
    window.location.assign(url.toString());
};

window.openEditModalFromBtn = function (btn, formId, modalId, fieldMap) {
    const form = document.getElementById(formId);
    const data = JSON.parse(btn.getAttribute('data-payload') || '{}');
    if (form) {
        clearModalValidationErrors(form);
        form.action = btn.getAttribute('data-update-url');
        const recordIdInput = form.querySelector('[name="_modal_validation_record_id"]');
        const updateUrl = btn.getAttribute('data-update-url');
        if (recordIdInput && updateUrl) {
            const pathSegments = new URL(updateUrl, window.location.href).pathname.split('/').filter(Boolean);
            recordIdInput.value = pathSegments[pathSegments.length - 1] || '';
        }
    }

    Object.entries(fieldMap).forEach(([prop, inputId]) => {
        const el = document.getElementById(inputId);
        if (!el) return;
        if (el.type === 'checkbox') {
            el.checked = Boolean(data[prop]);
        } else if (el.tagName === 'SELECT' && typeof data[prop] === 'boolean') {
            el.value = data[prop] ? '1' : '0';
        } else {
            el.value = data[prop] ?? '';
        }
    });

    window.openModal(modalId);
};

window.syncUnitTreePickerValue = function (input) {
    const picker = input?.closest('[data-unit-tree-picker]');
    if (!picker) return;
    const val = String(input.value || '');
    const labelEl = picker.querySelector('[data-unit-picker-label]');
    const emptyLabel = picker.dataset.emptyLabel || '-- مستوى جذري --';
    let matchedLabel = emptyLabel;

    picker.querySelectorAll('[data-unit-picker-row]').forEach((row) => {
        const isMatch = String(row.dataset.unitPickerRow || '') === val;
        row.classList.toggle('bg-primary/10', isMatch);
        row.classList.toggle('text-primary', isMatch);
        if (isMatch) {
            matchedLabel = row.textContent.replace(/^[+−•]\s*/, '').trim() || emptyLabel;
            let parentList = row.closest('ul.unit-picker-children');
            while (parentList) {
                parentList.classList.remove('hidden');
                const parentLi = parentList.closest('li.unit-picker-item');
                const toggleBtn = parentLi?.querySelector(':scope > div .unit-picker-toggle');
                if (toggleBtn) toggleBtn.textContent = '−';
                parentList = parentLi?.parentElement?.closest('ul.unit-picker-children') || null;
            }
        }
    });

    if (labelEl) labelEl.textContent = matchedLabel;
};

window.toggleUnitTreePicker = function (btn) {
    const picker = btn?.closest('[data-unit-tree-picker]');
    const panel = picker?.querySelector('[data-unit-picker-panel]');
    if (!panel) return;
    panel.classList.toggle('hidden');
};

window.toggleUnitTreePickerBranch = function (btn) {
    const item = btn?.closest('li.unit-picker-item');
    const list = item?.querySelector(':scope > ul.unit-picker-children');
    if (!list) return;
    const isHidden = list.classList.contains('hidden');
    list.classList.toggle('hidden', !isHidden);
    btn.textContent = isHidden ? '−' : '+';
};

window.selectUnitTreePickerNode = function (row, unitId, label) {
    const picker = row?.closest('[data-unit-tree-picker]');
    const input = picker?.querySelector('input[type="hidden"]');
    const labelEl = picker?.querySelector('[data-unit-picker-label]');
    const panel = picker?.querySelector('[data-unit-picker-panel]');
    if (input) input.value = unitId || '';
    if (labelEl) labelEl.textContent = label || (picker?.dataset.emptyLabel || '-- مستوى جذري --');
    picker?.querySelectorAll('[data-unit-picker-row]').forEach((r) => {
        const active = r === row;
        r.classList.toggle('bg-primary/10', active);
        r.classList.toggle('text-primary', active);
    });
    if (panel) panel.classList.add('hidden');
};

window.openEditUnit = function (btn) {
    window.openEditModalFromBtn(btn, 'form-edit-unit', 'modal-edit-unit', {
        unit_name_ar: 'edit_unit_name_ar',
        unit_name_en: 'edit_unit_name_en',
        unit_type_id: 'edit_unit_type_id',
        parent_unit_id: 'edit_unit_parent_id',
        is_active: 'edit_unit_is_active',
    });
    window.syncUnitTreePickerValue(document.getElementById('edit_unit_parent_id'));
};

window.openEditUnitType = function (btn) {
    window.openEditModalFromBtn(btn, 'form-edit-unittype', 'modal-edit-unittype', {
        type_name_ar: 'edit_unittype_name_ar',
        type_name_en: 'edit_unittype_name_en',
        sort_order: 'edit_unittype_sort_order',
        scope_level: 'edit_unittype_scope_level',
        is_top_branch: 'edit_unittype_is_top_branch',
        is_scope_enabled: 'edit_unittype_is_scope_enabled',
        is_active: 'edit_unittype_is_active',
    });
};

window.openEditStatus = function (btn) {
    window.openEditModalFromBtn(btn, 'form-edit-status', 'modal-edit-status', {
        status_code: 'edit_status_code',
        status_name_ar: 'edit_status_name_ar',
        status_name_en: 'edit_status_name_en',
        is_active_status: 'edit_status_is_active',
    });
};

window.openEditJobTitle = function (btn) {
    const data = JSON.parse(btn.getAttribute('data-payload') || '{}');
    window.openEditModalFromBtn(btn, 'form-edit-jobtitle', 'modal-edit-jobtitle', {
        title_name_ar: 'edit_jobtitle_name_ar',
        title_name_en: 'edit_jobtitle_name_en',
        is_active: 'edit_jobtitle_is_active',
        is_unique_per_unit: 'edit_jobtitle_is_unique',
    });
    const allowed = Array.isArray(data.allowed_unit_type_ids)
        ? data.allowed_unit_type_ids.map(String)
        : [];
    document.querySelectorAll('.edit-jt-ut-cb').forEach((cb) => {
        cb.checked = allowed.includes(String(cb.value));
    });
};

window.openEditDecisionType = function (btn) {
    window.openEditModalFromBtn(btn, 'form-edit-decisiontype', 'modal-edit-decisiontype', {
        type_code: 'edit_decisiontype_code',
        type_name_ar: 'edit_decisiontype_name_ar',
        type_name_en: 'edit_decisiontype_name_en',
        requires_end_date: 'edit_decisiontype_requires_end_date',
        is_active: 'edit_decisiontype_is_active',
    });
};

window.openEditSpecialization = function (btn) {
    window.openEditModalFromBtn(btn, 'form-edit-specialization', 'modal-edit-specialization', {
        specialization_name_ar: 'edit_spec_name_ar',
        specialization_name_en: 'edit_spec_name_en',
        specialization_type: 'edit_spec_type',
        parent_specialization_id: 'edit_spec_parent_id',
        is_active: 'edit_spec_is_active',
    });
};


function initMasterDataPage() {
    if (lazyReferenceContainer()) {
        loadLazyReferenceRoot('');
    }
    const cfg = getLookupStatsConfig();
    if (cfg) {
        const panel = document.getElementById('md-lookup-stats-panel');
        if (panel && panel.dataset.uasInit !== '1') {
            panel.dataset.uasInit = '1';
            let collapsed = false;
            try {
                collapsed = localStorage.getItem('uas_md_stats_collapsed') === '1';
            } catch (_) {}
            applyLookupStatsCollapsedState(collapsed);
            const params = new URLSearchParams(window.location.search);
            window.updateLookupStatsPanel(params.get('tab') || cfg.tab);
        }
    }

}

async function refreshMasterDataWorkspace() {
    const sidebar = document.getElementById('md-sidebar');
    if (!sidebar || !window.UasRealtime) return false;

    const url = new URL(window.location.href);
    url.searchParams.set('ajax', '1');
    const currentTab = url.searchParams.get('tab') || 'org_units';

    const data = await window.UasRealtime.fetchJson(url.toString());
    if (!data || !data.ok) return false;

    if (data.lookup_counts && typeof data.lookup_counts === 'object') {
        document.querySelectorAll('[data-lookup-count]').forEach((badge) => {
            const key = badge.getAttribute('data-lookup-count');
            const val = key === 'countries'
                ? Number(data.lookup_counts.universities || 0) + Number(data.lookup_counts.countries || 0)
                : Number(data.lookup_counts[key] ?? 0);
            badge.textContent = String(val);
        });
        document.querySelectorAll('[data-lookup-option]').forEach((opt) => {
            const key = opt.getAttribute('data-lookup-option');
            const label = opt.getAttribute('data-lookup-label') || key;
            const val = key === 'countries'
                ? Number(data.lookup_counts.universities || 0) + Number(data.lookup_counts.countries || 0)
                : Number(data.lookup_counts[key] ?? 0);
            opt.textContent = `${label} (${val})`;
        });
    }

    const orgList = document.getElementById('org-tree-list');
    if (orgList && typeof data.org_tree_html === 'string') {
        orgList.innerHTML = data.org_tree_html;
        const searchVal = document.getElementById('org-tree-search')?.value || '';
        if (searchVal && typeof window.filterOrgTree === 'function') {
            window.filterOrgTree(searchVal);
        }
    }

    if (lazyReferenceContainer()) {
        const searchVal = document.getElementById('org-tree-search')?.value || '';
        await loadLazyReferenceRoot(searchVal);
    }

    if (typeof data.modals_html === 'string' && !window.UasRealtime.hasOpenModal()) {
        const modalsContainer = document.getElementById('md-modals-container');
        if (modalsContainer) {
            modalsContainer.innerHTML = data.modals_html;
            initModalValidation();
        }
    }

    if (typeof window.updateLookupStatsPanel === 'function') {
        window.updateLookupStatsPanel(currentTab);
    }

    return true;
}

if (!window.__uasMasterDataLiveBound) {
    window.__uasMasterDataLiveBound = true;

    document.addEventListener('uas:live-form:master-data', () => {
        refreshMasterDataWorkspace();
    });

    document.addEventListener('uas:rt:reference-data', () => {
        const sidebar = document.getElementById('md-sidebar');
        if (!sidebar || !window.UasRealtime || window.UasRealtime.hasOpenModal() || window.UasRealtime.isUserActivelyTyping()) {
            return;
        }
        window.UasRealtime.debounce('master-data-live', 500, () => {
            refreshMasterDataWorkspace();
        });
    });
}

document.addEventListener('uas:page-load', initMasterDataPage);
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initMasterDataPage, { once: true });
} else {
    initMasterDataPage();
}
