window.toggleReferenceTreeNode = function (button) {
    const row = button.closest('.reference-tree-row');
    if (!row) return;
    const list = row.nextElementSibling;
    if (!list || !list.classList.contains('reference-child-list')) return;
    const expanded = list.classList.contains('hidden');
    list.classList.toggle('hidden', !expanded);
    button.textContent = expanded ? '−' : '+';
};

const numberFormatter = new Intl.NumberFormat('en-US');

window.selectReferenceTreeNode = function (row, openMobileSheet = false) {
    if (!row) return;
    document.querySelectorAll('[data-reference-tab] .reference-tree-row, [data-reference-tab] .org-row')
        .forEach((node) => node.classList.remove('bg-primary/5', 'border-primary/30'));
    row.classList.remove('border-transparent');
    row.classList.add('bg-primary/5', 'border-primary/30');

    let node = {};
    try {
        node = JSON.parse(row.getAttribute('data-node') || '{}');
    } catch (_) {
        node = {};
    }

    const panel = document.getElementById('reference-detail-panel');
    if (panel) {
        panel.dataset.selectedEntity = node.entity_type || '';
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

    const setText = (id, value) => {
        const el = document.getElementById(id);
        if (el) el.textContent = value == null || value === '' ? '—' : String(value);
    };
    const typeLabels = {
        country: 'دولة',
        unassigned_universities: 'جامعة',
        university: 'جامعة',
        rank: 'رتبة',
        ranks: 'رتبة',
        qualification_level: 'مؤهل',
        qualification_levels: 'مؤهل',
        qualification_grades: 'تقدير',
        appointing_authorities: 'جهة',
        governorates: 'محافظة',
        specialization: 'تخصص',
        unit_types: 'وحدة',
        grades: 'درجة',
        statuses: 'حالة',
        job_positions: 'موقف',
        doc_types: 'وثيقة',
        organizational_unit: 'وحدة',
        job_titles: 'مسمى',
        decision_types: 'قرار',
    };
    const childLabels = {
        country: 'جامعات',
        unassigned_universities: 'جامعات',
        university: 'مستويات',
        specialization: 'فروع',
        organizational_unit: 'فروع',
    };
    const usageLabels = {
        'موظف/مؤهل': 'موظفون',
        'موظف حاصل على المؤهل': 'موظفون',
        'وثيقة من هذا النوع': 'وثائق',
        'وحدة من هذا النوع': 'وحدات',
        'موظف يشغل الرتبة': 'موظفون',
        'موظف مرتبط بالدرجة': 'موظفون',
        'سجل وظيفي': 'سجلات',
        'ارتباط بالمسمى': 'ارتباطات',
        'قرار مرتبط': 'قرارات',
        'موظف مرتبط بالتخصص': 'موظفون',
        'مؤهل أو تعيين مرتبط بالمستوى': 'ارتباطات',
        'مؤهل مرتبط بالتقدير': 'مؤهلات',
        'موظف معين بالجهة': 'موظفون',
        'موظف مولود بالمحافظة': 'موظفون',
        'ارتباط القرار بالوحدة': 'قرارات',
    };
    const entityIcons = {
        country: 'fa-earth-americas',
        unassigned_universities: 'fa-building-columns',
        university: 'fa-building-columns',
        rank: 'fa-award',
        ranks: 'fa-award',
        qualification_level: 'fa-graduation-cap',
        qualification_levels: 'fa-graduation-cap',
        qualification_grades: 'fa-star-half-stroke',
        appointing_authorities: 'fa-building-user',
        governorates: 'fa-location-dot',
        specialization: 'fa-flask',
        unit_types: 'fa-tags',
        grades: 'fa-briefcase',
        statuses: 'fa-user-check',
        job_positions: 'fa-user-tie',
        doc_types: 'fa-file-lines',
        organizational_unit: 'fa-building',
        job_titles: 'fa-id-badge',
        decision_types: 'fa-gavel',
    };
    const entityType = node.entity_type || '';
    const rankScopeNotice = document.getElementById('rd-rank-scope-notice');
    const hasRankBranches = Number(node.children_count || 0) > 0;
    const hasVisibleRankStaff = Number(node.members_count || 0) > 0;
    if (rankScopeNotice) {
        rankScopeNotice.classList.toggle('hidden', entityType !== 'ranks' || hasRankBranches);
        rankScopeNotice.textContent = hasVisibleRankStaff
            ? 'لا توجد كليات أو وحدات مرتبطة بالكادر الظاهر بهذه الرتبة.'
            : 'لا تتوفر بيانات الكادر لهذه الرتبة ضمن نطاق صلاحياتك الحالي.';
    }

    const usageLabel = usageLabels[node.usage_label] || 'استخدامات';
    setText('rd-name', node.name);
    setText('rd-type', typeLabels[entityType] || 'سجل');
    setText('rd-children', numberFormatter.format(Number(node.children_count || 0)));
    setText('rd-usage', numberFormatter.format(Number(node.members_count || 0)));
    setText('rd-children-label', childLabels[entityType] || 'كليات');
    setText('rd-usage-label', usageLabel);
    const hasChildCount = entityType !== 'qualification_level';
    document.getElementById('rd-children-card')?.classList.toggle('hidden', !hasChildCount);
    document.getElementById('rd-summary-grid')?.classList.toggle('grid-cols-1', !hasChildCount);
    const childrenIcon = document.getElementById('rd-children-icon');
    if (childrenIcon) {
        const icon = entityType === 'country' || entityType === 'unassigned_universities'
            ? 'fa-building-columns'
            : entityType === 'university' || entityType === 'qualification_level'
                ? 'fa-graduation-cap'
                : entityType === 'specialization'
                    ? 'fa-diagram-project'
                    : 'fa-sitemap';
        childrenIcon.className = `fa-solid ${icon}`;
    }
    const usageIcon = document.getElementById('rd-usage-icon');
    if (usageIcon) usageIcon.className = `fa-solid ${entityIcons[entityType] || 'fa-chart-simple'}`;

    const chart = node.chart && typeof node.chart === 'object' ? node.chart : null;
    const chartValue = Number(chart?.value);
    const chartTotal = Number(chart?.total);
    const chartWrap = document.getElementById('rd-chart-wrap');
    const chartRing = document.getElementById('rd-chart-ring');
    const chartGraphic = document.getElementById('rd-chart-graphic');
    if (chartWrap && chartRing && chartGraphic) {
        const hasChart = Number.isFinite(chartValue) && Number.isFinite(chartTotal) && chartTotal > 0;
        const chartPercent = hasChart ? Math.min(100, Math.max(0, Math.round((chartValue / chartTotal) * 100))) : 0;
        chartWrap.classList.toggle('hidden', !hasChart);
        setText('rd-chart-title', 'مقارنة');
        setText('rd-chart-percent', `${chartPercent}%`);
        const chartValueLabel = ['university', 'qualification_level'].includes(entityType) ? 'الأعلى' : usageLabel;
        const chartTotalLabel = entityType === 'university' ? 'مؤهلات' : entityType === 'qualification_level' ? 'سجلات' : 'الأعلى';
        setText('rd-chart-value-label', `${chartValueLabel}: ${numberFormatter.format(hasChart ? chartValue : 0)}`);
        setText('rd-chart-total-label', `${chartTotalLabel}: ${numberFormatter.format(hasChart ? chartTotal : 0)}`);
        const circumference = 97.4;
        chartRing.style.strokeDashoffset = String(circumference - (circumference * chartPercent) / 100);
        chartGraphic.setAttribute(
            'aria-label',
            `مقارنة: ${chartValueLabel} ${hasChart ? chartValue : 0}، ${chartTotalLabel} ${hasChart ? chartTotal : 0}`
        );
    }

    const setHeaderBtnEnabled = (btn, enabled) => {
        if (!btn) return;
        btn.disabled = !enabled;
        btn.classList.toggle('opacity-40', !enabled);
        btn.classList.toggle('pointer-events-none', !enabled);
        btn.classList.toggle('cursor-not-allowed', !enabled);
        btn.classList.toggle('cursor-pointer', enabled);
    };

    const editButton = document.getElementById('rd-btn-edit');
    const hdrEditBtn = document.getElementById('md-hdr-edit');
    const editTrigger = document.getElementById(`rd-edit-trigger-${node.entity_type}`)
        || document.getElementById('rd-edit-trigger');
    const canEditNode = lazyReferenceContainer()?.dataset.canUpdate === '1'
        && Boolean(node.can_manage && node.update_url && editTrigger);
    if (canEditNode && editTrigger) {
        editTrigger.dataset.payload = JSON.stringify(node.payload || {});
        editTrigger.dataset.updateUrl = node.update_url;
    }
    setHeaderBtnEnabled(hdrEditBtn, canEditNode);
    if (editButton) {
        editButton.classList.toggle('hidden', !canEditNode);
    }

    const deleteForm = document.getElementById('rd-form-delete');
    const hdrDeleteBtn = document.getElementById('md-hdr-delete');
    const canDeleteNode = lazyReferenceContainer()?.dataset.canDelete === '1'
        && Boolean(node.can_delete && node.destroy_url);
    if (deleteForm) {
        deleteForm.classList.toggle('hidden', !canDeleteNode);
        if (canDeleteNode) {
            deleteForm.action = node.destroy_url;
            deleteForm.dataset.recordName = node.name || '';
        }
    }
    setHeaderBtnEnabled(hdrDeleteBtn, canDeleteNode);
};

function referenceActionButtons(row, item) {
    const actions = document.createElement('span');
    actions.className = 'mr-auto inline-flex items-center gap-1 shrink-0';

    const statsBtn = document.createElement('button');
    statsBtn.type = 'button';
    statsBtn.className = 'lg:hidden w-7 h-7 rounded-md bg-slate-100 hover:bg-primary/10 text-slate-600 hover:text-primary border border-slate-200 inline-flex items-center justify-center shrink-0 cursor-pointer';
    statsBtn.title = 'إحصائيات وتفاصيل السجل';
    statsBtn.setAttribute('aria-label', 'إحصائيات وتفاصيل ' + (item.name || 'السجل'));
    statsBtn.innerHTML = '<i class="fa-solid fa-chart-pie text-xs"></i>';
    statsBtn.onclick = (event) => {
        event.preventDefault();
        event.stopPropagation();
        window.selectReferenceTreeNode(row, true);
    };
    actions.appendChild(statsBtn);

    return actions;
}

window.closeReferenceDetailMobile = function () {
    const panel = document.getElementById('reference-detail-panel');
    if (!panel) return;
    panel.classList.add('hidden');
    panel.classList.remove('flex');
    panel.style.display = '';
    if (panel._origParent && panel.parentElement === document.body) {
        panel._origParent.appendChild(panel);
    }
};

window.openEditReferenceDetail = function () {
    const panel = document.getElementById('reference-detail-panel');
    const entityType = panel?.dataset.selectedEntity;
    const trigger = document.getElementById(`rd-edit-trigger-${entityType}`)
        || document.getElementById('rd-edit-trigger');
    trigger?.click();
};

window.deleteReferenceSelection = function () {
    const form = document.getElementById('rd-form-delete');
    if (!form || !form.action || form.action.endsWith('#')) return;
    const name = form.dataset.recordName || 'هذا السجل';
    form.setAttribute('data-confirm', `تأكيد حذف [${name}]؟`);
    form.requestSubmit();
};

let lazyReferenceSearchTimer = null;
let lazyReferenceRootAbortCtrl = null;

export function lazyReferenceContainer() {
    return document.querySelector('[data-reference-tab]');
}

function lazyReferenceTab() {
    return lazyReferenceContainer()?.dataset.referenceTab || 'countries';
}

function lazyReferenceUrl(params) {
    const container = lazyReferenceContainer();
    const url = new URL(container?.dataset.treeUrl || '/master-data/tree/nodes', window.location.origin);
    Object.entries(params).forEach(([key, value]) => {
        if (value !== undefined && value !== null && value !== '') url.searchParams.set(key, String(value));
    });
    return url;
}

function lazyNodePayload(item, level, context = {}) {
    return {
        id: item.id,
        unit_name_ar: item.name,
        parent_name: context.parentName || '—',
        is_active: item.is_active !== false,
        children_count: Number(item.children_count || 0),
        members_count: Number(item.members_count || 0),
        docs_count: 0,
        direct_members_count: Number(item.members_count || 0),
        direct_academic_count: Number(item.members_count || 0),
        direct_admin_contractors_count: 0,
        direct_docs_count: 0,
        total_univ_members: Math.max(1, Number(item.members_count || 0)),
        total_univ_docs: 1,
        children_stats: [],
    };
}

function createLazyListLoadMore(container, onClick) {
    const wrap = document.createElement('div');
    wrap.className = 'py-1.5 text-center';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'px-3 py-1.5 rounded-md border border-slate-200 bg-slate-50 text-slate-600 hover:border-primary hover:text-primary text-xs font-bold';
    button.textContent = 'تحميل 10 التالية';
    button.onclick = () => {
        wrap.remove();
        onClick();
    };
    wrap.appendChild(button);
    container.appendChild(wrap);
    return wrap;
}

function lazyChildLevel(tab, level) {
    if (tab === 'countries') {
        return level === 'root' ? 'universities' : (level === 'universities' ? 'qualification_levels' : null);
    }
    if (level === 'root') return 'reference_units';
    if (level === 'reference_units' || level === 'reference_unit_children') return 'reference_unit_children';
    return null;
}

function lazyItemCountText(item, tab, level) {
    const children = Number(item.children_count || 0);
    const usage = Number(item.members_count || 0);
    if (tab === 'countries') {
        if (level === 'root') return `${children} جامعة · ${usage} موظف/مؤهل`;
        if (level === 'universities') return `${children} مؤهل · ${usage} موظف/مؤهل`;
        if (level === 'qualification_levels') return `${usage} موظف`;
        return item.is_active ? 'نشط' : 'غير نشط';
    }
    const usageLabels = {
        unit_types: 'وحدة',
        ranks: 'موظف',
        grades: 'موظف',
        statuses: 'سجل وظيفي',
        job_positions: 'سجل وظيفي',
        doc_types: 'وثيقة',
        job_titles: 'ارتباط',
        decision_types: 'قرار',
        specializations: 'موظف',
        qualification_levels: 'مؤهل/تعيين',
        qualification_grades: 'مؤهل',
        appointing_authorities: 'موظف',
        governorates: 'موظف',
    };
    const usageLabel = usageLabels[tab] || 'سجل';
    return `${children} وحدة فرعية · ${usage} ${usageLabel}`;
}

function createLazyReferenceNode(item, level, context = {}) {
    const tab = lazyReferenceTab();
    const hasChildren = Number(item.children_count || 0) > 0 && lazyChildLevel(tab, level);
    const node = document.createElement('li');
    node.className = level === 'root' ? 'org-unit-card' : 'org-dept-node';
    node.setAttribute('data-search-text', `${item.name || ''} ${item.code || ''}`.toLocaleLowerCase());

    const row = document.createElement('div');
    row.className = `reference-tree-row org-row group flex flex-wrap lg:flex-nowrap items-center gap-x-2 gap-y-1 px-2 lg:px-2.5 py-2.5 lg:py-1.5 rounded-lg lg:rounded-md border border-transparent hover:bg-slate-50 transition-colors cursor-pointer select-none ${level === 'root' ? 'org-root-row' : 'org-dept-row'}`;
    row.dataset.node = JSON.stringify({
        ...item,
        parent_name: item.parent_name || context.parentName || '',
        tab,
    });
    row.onclick = function () {
        window.selectReferenceTreeNode(this);
        const children = node.querySelector(':scope > .dept-list');
        const toggle = this.querySelector(':scope > button');
        if (children && toggle) toggle.click();
    };

    if (hasChildren) {
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = `${level === 'root' ? 'org-toggle-btn' : 'dept-toggle-btn'} w-5 h-5 lg:w-4 lg:h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-compact font-mono leading-none shrink-0 rounded-sm`;
        toggle.textContent = '+';
        toggle.setAttribute('aria-label', 'توسيع ' + item.name);
        row.appendChild(toggle);
    } else {
        const spacer = document.createElement('span');
        spacer.className = 'w-5 h-5 lg:w-4 lg:h-4 shrink-0 inline-flex items-center justify-center text-slate-300 text-2xs';
        spacer.textContent = '•';
        row.appendChild(spacer);
    }

    const icon = document.createElement('i');
    icon.className = `${level === 'root' ? 'org-folder-icon' : 'dept-folder-icon'} fa-solid ${item.icon || 'fa-folder'} ${level === 'root' ? 'text-primary' : 'text-amber-500'} text-xs shrink-0`;
    const name = document.createElement('span');
    name.className = `${level === 'root' ? 'font-bold text-slate-900' : 'font-semibold text-slate-800'} min-w-0 flex-1 lg:flex-initial leading-snug line-clamp-2 lg:line-clamp-none lg:truncate`;
    name.textContent = item.name || '';
    const count = document.createElement('span');
    count.className = 'w-full lg:w-auto order-last lg:order-none pr-7 lg:pr-0 text-slate-400 font-normal text-compact shrink-0';
    count.textContent = lazyItemCountText(item, tab, level);
    row.append(icon, name, count);

    const actions = referenceActionButtons(row, item);
    if (actions) row.appendChild(actions);
    node.appendChild(row);

    if (hasChildren) {
        const children = document.createElement('ul');
        children.className = `${level === 'root' ? 'dept-list' : 'dept-list'} hidden border-r border-slate-200 mr-2 pr-2 lg:mr-4 lg:pr-3 py-1 space-y-1`;
        node.appendChild(children);
        const toggle = row.querySelector('button');
        toggle.onclick = function (event) {
            event.stopPropagation();
            const expanded = children.classList.contains('hidden');
            children.classList.toggle('hidden', !expanded);
            toggle.textContent = expanded ? '−' : '+';
            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            toggle.setAttribute('aria-label', `${expanded ? 'طي' : 'توسيع'} ${item.name}`);
            if (expanded && children.dataset.loaded !== '1') {
                const nextLevel = lazyChildLevel(tab, level);
                loadLazyChildrenForList(children, nextLevel, item.id, {
                    countryId: level === 'root' ? item.id : context.countryId,
                    universityId: level === 'universities' ? item.id : context.universityId,
                    referenceId: level === 'root' ? item.id : context.referenceId,
                    parentName: item.name,
                });
            }
        };
    }

    context.list.appendChild(node);
}

async function loadLazyChildrenForList(list, level, parentId, context = {}, offset = 0) {
    if (!list || !level) return;
    if (offset === 0 && list.dataset.loaded === '1') return;
    if (offset === 0) {
        list.dataset.loaded = '1';
        list.innerHTML = '<li class="px-2.5 py-1 text-slate-400">جاري التحميل...</li>';
    }

    const tab = lazyReferenceTab();
    let response;
    let data;
    try {
        response = await fetch(lazyReferenceUrl({
            tab,
            level,
            parent_id: parentId,
            country_id: context.countryId,
            university_id: context.universityId,
            reference_id: context.referenceId,
            offset,
            limit: 10,
        }).toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        data = await response.json();
    } catch (error) {
        if (error?.name === 'AbortError') return;
        list.innerHTML = '<li class="px-2.5 py-1 text-rose-500">تعذر تحميل السجلات.</li>';
        list.dataset.loaded = '0';
        return;
    }
    if (!response.ok || !data?.ok) {
        list.innerHTML = '<li class="px-2.5 py-1 text-rose-500">تعذر تحميل السجلات.</li>';
        list.dataset.loaded = '0';
        return;
    }
    if (offset === 0) list.innerHTML = '';

    data.items.forEach((item) => createLazyReferenceNode(item, level, { ...context, list }));

    if (data.items.length === 0 && offset === 0) {
        list.innerHTML = '<li class="px-2.5 py-1 text-slate-400">لا توجد عناصر تابعة.</li>';
    }
    if (data.has_more) {
        const nextOffset = offset + data.items.length;
        createLazyListLoadMore(list, () => loadLazyChildrenForList(list, level, parentId, context, nextOffset));
    } else if (data.browse_cap_reached && data.browse_cap_message) {
        const capItem = document.createElement('li');
        capItem.className = 'px-2 py-1 rounded bg-rose-50/75 border border-rose-200 text-rose-700 text-[11px] leading-tight font-semibold cursor-pointer';
        capItem.dataset.focusSearch = '#org-tree-search';
        capItem.textContent = data.browse_cap_message;
        list.appendChild(capItem);
        window.uasSetBrowseCapSearchState?.('#org-tree-search', true, data.browse_cap_message);
    }
}

export async function loadLazyReferenceRoot(search = '') {
    const root = document.getElementById('lazy-reference-root');
    const empty = document.getElementById('lazy-reference-empty');
    if (!root) return;
    if (lazyReferenceRootAbortCtrl) {
        lazyReferenceRootAbortCtrl.abort();
    }
    const ctrl = new AbortController();
    lazyReferenceRootAbortCtrl = ctrl;
    root.innerHTML = '<li class="px-2.5 py-2 text-slate-400">جاري التحميل...</li>';

    const tab = lazyReferenceTab();
    const url = lazyReferenceUrl({ tab, level: 'root', search });
    let response;
    let data;
    try {
        response = await fetch(url.toString(), {
            signal: ctrl.signal,
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        data = await response.json();
    } catch (error) {
        if (ctrl.signal.aborted || error?.name === 'AbortError') return;
        if (document.body.contains(root)) {
            root.innerHTML = '<li class="px-2.5 py-2 text-rose-500">تعذر تحميل البيانات.</li>';
        }
        return;
    } finally {
        if (lazyReferenceRootAbortCtrl === ctrl) {
            lazyReferenceRootAbortCtrl = null;
        }
    }
    if (!response.ok || !data?.ok) {
        root.innerHTML = '<li class="px-2.5 py-2 text-rose-500">تعذر تحميل البيانات.</li>';
        return;
    }
    root.innerHTML = '';

    data.items.forEach((item) => {
        createLazyReferenceNode(item, 'root', { list: root });
    });

    if (data.browse_cap_reached && data.browse_cap_message) {
        const capItem = document.createElement('li');
        capItem.className = 'px-2 py-1 mt-1 rounded bg-rose-50/75 border border-rose-200 text-rose-700 text-[11px] leading-tight font-semibold cursor-pointer';
        capItem.dataset.focusSearch = '#org-tree-search';
        capItem.textContent = data.browse_cap_message;
        root.appendChild(capItem);
    }
    window.uasSetBrowseCapSearchState?.('#org-tree-search', Boolean(data.browse_cap_reached), data.browse_cap_message || '');

    if (empty) empty.classList.toggle('hidden', data.total !== 0);
};

window.searchLazyReferenceTree = function (query) {
    clearTimeout(lazyReferenceSearchTimer);
    lazyReferenceSearchTimer = setTimeout(() => loadLazyReferenceRoot(query), 250);
};
