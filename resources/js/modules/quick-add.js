/**
 * Global Quick-Add modal controller using declarative entity->route/field mapping.
 */
const QUICK_ADD_CONFIG = {
    faculty: { routeKey: 'unit', buildPayload: (name) => ({ unit_name_ar: name, unit_type: 'faculty' }) },
    department: { routeKey: 'unit', buildPayload: (name, parentId) => ({ unit_name_ar: name, unit_type: 'department', parent_unit_id: parentId || null }) },
    rank: { routeKey: 'rank', buildPayload: (name) => ({ rank_name_ar: name }) },
    grade: { routeKey: 'grade', buildPayload: (name) => ({ grade_name_ar: name }) },
    status: { routeKey: 'status', buildPayload: (name) => ({ status_name_ar: name }) },
    job_position: { routeKey: 'jobposition', buildPayload: (name) => ({ position_name_ar: name }) },
    payroll_status: { routeKey: 'payrollstatus', buildPayload: (name) => ({ status_name_ar: name }) },
    doc_type: { routeKey: 'doctype', buildPayload: (name) => ({ type_name_ar: name }) },
    qual_level: { routeKey: 'quallevel', buildPayload: (name) => ({ level_name_ar: name }) },
    specialization: { routeKey: 'specialization', buildPayload: (name) => ({ specialization_name_ar: name }) },
    job_title: { routeKey: 'jobtitle', buildPayload: (name) => ({ title_name_ar: name }) },
    university: { routeKey: 'university', buildPayload: (name) => ({ university_name_ar: name }) },
    decision_type: { routeKey: 'decisiontype', buildPayload: (name) => ({ type_name_ar: name }) },
    appointing_authority: { routeKey: 'appointingauthority', buildPayload: (name) => ({ name_ar: name }) },
};

window.openQuickAdd = function (entityType, targetSelectId, labelText, titleText, parentId = null) {
    const modal = document.getElementById('globalQuickAddModal');
    if (!modal) return;
    document.getElementById('quickAddType').value = entityType || '';
    document.getElementById('quickAddTargetSelectId').value = targetSelectId || '';
    document.getElementById('quickAddParentId').value = parentId || '';
    document.getElementById('quickAddLabel').innerText = labelText || 'الاسم الجديد:';

    const titleEl = document.getElementById('quickAddTitle');
    if (titleEl) {
        titleEl.textContent = '';
        const icon = document.createElement('i');
        icon.className = 'fa-solid fa-plus-circle text-gold';
        titleEl.appendChild(icon);
        titleEl.appendChild(document.createTextNode(' ' + (titleText || 'إضافة جديدة')));
    }

    const input = document.getElementById('quickAddInput');
    input.value = '';
    document.getElementById('quickAddError')?.classList.add('hidden');

    modal.classList.remove('hidden');
    modal.style.display = 'flex';
    setTimeout(() => input.focus(), 100);
};

window.closeQuickAdd = function () {
    const modal = document.getElementById('globalQuickAddModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.style.display = 'none';
    }
    const targetSelectId = document.getElementById('quickAddTargetSelectId')?.value;
    if (targetSelectId) {
        const targetSelect = document.getElementById(targetSelectId);
        if (targetSelect && targetSelect.value === '__add_new__') {
            targetSelect.value = targetSelect.dataset.previousValue || '';
        }
    }
};

window.submitQuickAdd = function (e) {
    e.preventDefault();
    const modal = document.getElementById('globalQuickAddModal');
    const type = document.getElementById('quickAddType').value;
    const targetSelectId = document.getElementById('quickAddTargetSelectId').value;
    let parentId = document.getElementById('quickAddParentId').value;
    const name = document.getElementById('quickAddInput').value.trim();
    const btn = document.getElementById('quickAddSubmitBtn');
    const errBox = document.getElementById('quickAddError');

    if (!name || !modal) return;

    if (type === 'department' && !parentId) {
        const parentSelect =
            document.getElementById('desktop_faculty_select') ||
            document.getElementById('faculty_select') ||
            document.getElementById('college_id') ||
            document.getElementById('parent_unit_id');
        if (parentSelect && parentSelect.value && parentSelect.value !== '__add_new__') {
            parentId = parentSelect.value;
        }
    }

    const routes = JSON.parse(modal.getAttribute('data-quick-add-routes') || '{}');
    const config = QUICK_ADD_CONFIG[type];
    const url = config ? routes[config.routeKey] || '' : '';
    if (!url || !config) return;

    const payload = config.buildPayload(name, parentId);

    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> جاري الحفظ...';
    errBox?.classList.add('hidden');

    fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            Accept: 'application/json',
        },
        body: JSON.stringify(payload),
    })
        .then((res) => res.json())
        .then((data) => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-check"></i> حفظ وإدراج';
            if (data.success) {
                const select = document.getElementById(targetSelectId);
                if (select) {
                    const opt = document.createElement('option');
                    opt.value = data.id;
                    opt.text = data.name;
                    opt.selected = true;
                    if (type === 'department' && parentId) {
                        opt.setAttribute('data-parent', parentId);
                    }
                    const addNewOpt = select.querySelector('option[value="__add_new__"]');
                    if (addNewOpt) select.insertBefore(opt, addNewOpt);
                    else select.appendChild(opt);

                    select.dataset.previousValue = data.id;
                    select.dispatchEvent(new Event('change'));
                }
                window.closeQuickAdd();
            } else if (errBox) {
                errBox.innerText = data.message || 'حدث خطأ أثناء الحفظ.';
                errBox.classList.remove('hidden');
            }
        })
        .catch((err) => {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-check"></i> حفظ وإدراج';
            if (errBox) {
                errBox.innerText = 'فشل الاتصال: ' + err.message;
                errBox.classList.remove('hidden');
            }
        });
};
