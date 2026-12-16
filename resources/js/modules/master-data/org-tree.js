/* ======================================================
   Org-Tree: toggle, filter & detail panel
====================================================== */
const UNIT_TYPE_LABELS = {
    faculty: 'كلية',
    college: 'كلية',
    department: 'قسم أكاديمي',
    center: 'مركز',
    institute: 'معهد',
    administration: 'إدارة',
    office: 'مكتب',
    unit: 'وحدة',
    university: 'جامعة',
};
const numberFormatter = new Intl.NumberFormat('en-US');

let orgSelectedUnit = null;

function setElText(id, text) {
    const el = document.getElementById(id);
    if (el) el.textContent = text;
}

function setElHref(id, href) {
    const el = document.getElementById(id);
    if (el) el.href = href;
}

function populateOrgDetailPanel(d) {
    const typeLabel = d.unit_type_name || UNIT_TYPE_LABELS[d.unit_type] || d.unit_type || '—';
    const totalMembers = Number(d.members_count ?? d.direct_members_count ?? 0);
    const totalDocs = Number(d.docs_count ?? d.direct_docs_count ?? 0);
    const maleCount = Number(d.gender_male_count ?? d.direct_gender_male_count ?? 0);
    const femaleCount = Number(d.gender_female_count ?? d.direct_gender_female_count ?? 0);
    const unspecifiedGenderCount = Number(d.gender_unspecified_count ?? d.direct_gender_unspecified_count ?? 0);
    const genderTotal = maleCount + femaleCount + unspecifiedGenderCount;
    const ringCircumference = 97.4;
    let completedArc = 0;

    setElText('od-name', d.unit_name_ar || '—');
    setElText('od-members', numberFormatter.format(totalMembers));
    setElText('od-docs-num', numberFormatter.format(totalDocs));
    setElText('od-direct-total', numberFormatter.format(genderTotal));
    setElText('od-gender-male', numberFormatter.format(maleCount));
    setElText('od-gender-female', numberFormatter.format(femaleCount));
    setElText('od-gender-unknown', numberFormatter.format(unspecifiedGenderCount));

    [
        ['od-gender-ring-male', maleCount],
        ['od-gender-ring-female', femaleCount],
        ['od-gender-ring-unknown', unspecifiedGenderCount],
    ].forEach(([id, value]) => {
        const ring = document.getElementById(id);
        const arc = genderTotal > 0 ? (ringCircumference * value) / genderTotal : 0;
        if (ring) {
            ring.style.strokeDasharray = `${arc} ${ringCircumference - arc}`;
            ring.style.strokeDashoffset = String(-completedArc);
        }
        completedArc += arc;
    });

    const genderChart = document.getElementById('od-gender-chart');
    if (genderChart) {
        genderChart.setAttribute(
            'aria-label',
            `الجنس: ذكور ${maleCount}، إناث ${femaleCount}، مجهول ${unspecifiedGenderCount}`
        );
    }

    const typeBadge = document.getElementById('od-type-badge');
    if (typeBadge) typeBadge.textContent = typeLabel;

    const statusBadge = document.getElementById('od-status-badge');
    const statusText = document.getElementById('od-status-text');
    if (statusBadge) {
        statusBadge.textContent = d.is_active ? 'نشط' : 'معطل';
        statusBadge.className = d.is_active
            ? 'px-2 py-0.5 rounded text-2xs-plus font-semibold border border-emerald-200 bg-emerald-50 text-emerald-700 shrink-0'
            : 'px-2 py-0.5 rounded text-2xs-plus font-semibold border border-rose-200 bg-rose-50 text-rose-700 shrink-0';
    }
    if (statusText) {
        statusText.className = d.is_active
            ? 'font-semibold text-compact text-emerald-700 flex items-center gap-1.5'
            : 'font-semibold text-compact text-rose-600 flex items-center gap-1.5';
        statusText.innerHTML = d.is_active
            ? '<span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span> نشط ومعتمد'
            : '<span class="w-1.5 h-1.5 rounded-full bg-rose-500 inline-block"></span> معطل';
    }

    setElHref('od-link-employees', d.employees_url || '#');
    setElHref('od-link-add-employee', d.add_employee_url || '#');
    setElHref('od-link-archive', d.archive_url || '#');

    const editBtn = document.getElementById('od-btn-edit');
    if (editBtn) {
        editBtn.dataset.updateUrl = d.update_url;
        editBtn.dataset.payload = JSON.stringify({
            unit_name_ar: d.unit_name_ar,
            unit_name_en: d.unit_name_en,
            unit_type_id: d.unit_type_id,
            unit_type: d.unit_type,
            parent_unit_id: d.parent_unit_id,
            is_active: d.is_active,
        });
    }

    const deleteForm = document.getElementById('od-form-delete');
    if (deleteForm) deleteForm.action = d.destroy_url || '#';
}

window.setDeptNodeExpanded = function (deptNode, expanded) {
    const childrenList = Array.from(deptNode.children).find((child) => child.classList.contains('dept-list'));
    if (!childrenList) return;
    const btn = deptNode.querySelector('.dept-toggle-btn');
    childrenList.classList.toggle('hidden', !expanded);
    if (btn) btn.textContent = expanded ? '−' : '+';
};

window.setOrgNodeExpanded = function (card, expanded) {
    const list = Array.from(card.children).find((child) => child.classList.contains('dept-list'));
    const row = Array.from(card.children).find((child) => child.classList.contains('org-row'));
    const btn = row ? row.querySelector('.org-toggle-btn') : null;
    if (list) list.classList.toggle('hidden', !expanded);
    if (btn) btn.textContent = expanded ? '−' : '+';
    if (!expanded) {
        card.querySelectorAll('.org-dept-node').forEach((d) => window.setDeptNodeExpanded(d, false));
    }
};

window.toggleOrgNode = function (btn) {
    const card = btn ? btn.closest('.org-unit-card') : null;
    const list = card ? card.querySelector('.dept-list') : null;
    if (!card || !list) return;
    window.setOrgNodeExpanded(card, list.classList.contains('hidden'));
};

window.toggleOrgTreeNode = function (row) {
    const node = row ? row.closest('.org-unit-card, .org-dept-node') : null;
    if (!node) return;
    const list = Array.from(node.children).find((child) => child.classList.contains('dept-list'));
    if (!list) return;
    const expanded = list.classList.contains('hidden');
    if (node.classList.contains('org-unit-card')) {
        window.setOrgNodeExpanded(node, expanded);
        return;
    }
    window.setDeptNodeExpanded(node, expanded);
};

window.toggleDeptNode = function (btn) {
    const deptNode = btn ? btn.closest('.org-dept-node') : null;
    const childrenList = deptNode
        ? Array.from(deptNode.children).find((child) => child.classList.contains('dept-list'))
        : null;
    if (!deptNode || !childrenList) return;
    window.setDeptNodeExpanded(deptNode, childrenList.classList.contains('hidden'));
};

window.filterOrgTree = function (query) {
    const desktopSearch = document.getElementById('org-tree-search');
    const mobileSearch = document.getElementById('org-mobile-search');
    if (desktopSearch && desktopSearch.value !== query) desktopSearch.value = query;
    if (mobileSearch && mobileSearch.value !== query) mobileSearch.value = query;

    if (lazyReferenceContainer()) {
        searchLazyReferenceTree(query);
        return;
    }
    const q = (query || '').trim().toLowerCase();
    document.querySelectorAll('.org-unit-card').forEach((card) => {
        const selfText = (card.getAttribute('data-search-text') || '').toLowerCase();
        const descendantText = Array.from(card.querySelectorAll('[data-dept-text], [data-search-text]'))
            .map((node) => (node.getAttribute('data-dept-text') || node.getAttribute('data-search-text') || '').toLowerCase())
            .join(' ');
        const matchCard = q === '' || selfText.includes(q) || descendantText.includes(q);
        card.classList.toggle('hidden', !matchCard);
        if (q !== '' && matchCard) window.setOrgNodeExpanded(card, true);
    });
    document.querySelectorAll('.org-dept-node').forEach((dept) => {
        if (q === '') {
            dept.classList.remove('hidden');
            return;
        }
        const text = (dept.getAttribute('data-dept-text') || '').toLowerCase();
        dept.classList.toggle('hidden', text && !text.includes(q));
    });
};

window.selectOrgUnit = function (rowEl, payloadArg, openMobileSheet = false) {
    let payload = payloadArg;
    if (!payload && rowEl) {
        try {
            payload = JSON.parse(rowEl.getAttribute('data-unit') || '{}');
        } catch (_) {
            payload = {};
        }
    }
    if (!payload || !payload.id) return;

    document.querySelectorAll('.org-row').forEach((r) => {
        r.classList.remove('bg-primary/5', 'border-primary/30');
        r.classList.add('border-transparent');
    });

    rowEl.classList.remove('border-transparent');
    rowEl.classList.add('bg-primary/5', 'border-primary/30');

    orgSelectedUnit = payload;
    populateOrgDetailPanel(payload);

    const panel = document.getElementById('org-detail-panel');
    if (panel) {
        const isDesktop = window.matchMedia('(min-width: 1024px)').matches;
        if (isDesktop) {
            if (panel._origParent && panel.parentElement === document.body) {
                panel._origParent.appendChild(panel);
            }
            panel.style.display = '';
            panel.classList.remove('hidden');
            panel.classList.add('lg:flex');
        } else if (openMobileSheet) {
            if (!panel._origParent) panel._origParent = panel.parentElement;
            if (panel.parentElement !== document.body) {
                document.body.appendChild(panel);
            }
            panel.classList.remove('hidden');
            panel.classList.add('flex');
            panel.style.display = 'flex';
        }
    }

    ['md-hdr-edit', 'md-hdr-delete'].forEach((id) => {
        const btn = document.getElementById(id);
        if (!btn) return;
        btn.disabled = false;
        btn.classList.remove('hidden', 'opacity-40', 'pointer-events-none');
        btn.classList.add('inline-flex', 'cursor-pointer');
    });
};

window.closeOrgDetailMobile = function () {
    const panel = document.getElementById('org-detail-panel');
    if (!panel) return;
    panel.classList.add('hidden');
    panel.classList.remove('flex');
    panel.style.display = '';
    if (panel._origParent && panel.parentElement === document.body) {
        panel._origParent.appendChild(panel);
    }
};

if (!window.__orgTreeMobileStatsBound) {
    window.__orgTreeMobileStatsBound = true;
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const statsBtn = target?.closest('[data-org-mobile-stats-btn]');
        if (!statsBtn) return;
        event.preventDefault();
        event.stopPropagation();
        const row = statsBtn.closest('.org-row');
        if (row) window.selectOrgUnit(row, null, true);
    });
}

window.toggleOrgDetailPanel = function () {
    const panel = document.getElementById('org-detail-panel');
    if (!panel) return;
    panel.classList.toggle('hidden');
};

window.openEditUnitFromDetail = function () {
    const btn = document.getElementById('od-btn-edit');
    if (btn) window.openEditUnit(btn);
};

window.deleteSelectedOrgUnit = function () {
    const form = document.getElementById('od-form-delete');
    const name = orgSelectedUnit && orgSelectedUnit.unit_name_ar ? orgSelectedUnit.unit_name_ar : 'هذه الوحدة';
    if (form && orgSelectedUnit) {
        form.setAttribute('data-confirm', `تأكيد حذف [${name}]؟`);
        form.requestSubmit();
    }
};

window.deleteOrgUnitRow = function (rowEl) {
    if (!rowEl) return;
    window.selectOrgUnit(rowEl);
    const form = document.getElementById('od-form-delete');
    const name = orgSelectedUnit && orgSelectedUnit.unit_name_ar ? orgSelectedUnit.unit_name_ar : 'هذه الوحدة';
    if (form) {
        form.setAttribute('data-confirm', `تأكيد حذف [${name}]؟`);
        form.requestSubmit();
    }
};
