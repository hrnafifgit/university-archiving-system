<div id="md-panel-org_units" data-tab-panel="org_units" class="{{ $tab === 'org_units' ? '' : 'hidden' }} flex-1 min-h-0 flex flex-col lg:flex-row gap-1.5 overflow-hidden">

    {{-- البطاقة الوسطى: شجرة الهيكل التنظيمي --}}
    <div class="flex-1 min-w-0 min-h-0 bg-white rounded-lg border border-slate-200 shadow-xs flex flex-col overflow-hidden">

        {{-- شريط الأدوات العلوي --}}
        <div class="px-3 py-2 border-b border-slate-200 bg-white flex flex-wrap lg:flex-nowrap items-center justify-between gap-2 shrink-0 select-none">
            <div class="flex items-center gap-1.5 text-xs min-w-0">
                <i class="fa-solid fa-building-columns text-primary text-sm shrink-0"></i>
                <span class="font-extrabold text-slate-800 truncate">{{ $rootUniv ? $rootUniv->unit_name_ar : 'الهيكل التنظيمي' }}</span>
                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10.5px] shrink-0">{{ $faculties->count() }} جهة</span>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <div class="relative w-40 sm:w-44">
                    <input type="text" id="org-tree-search" placeholder="بحث..."
                           oninput="filterOrgTree(this.value)"
                           class="w-full bg-slate-50 border border-slate-300 rounded-md pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                </div>
                <button type="button" onclick="toggleAllOrgNodes(true)" class="bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-1 rounded-md text-[11px] font-semibold cursor-pointer transition" title="توسيع الكل">توسيع</button>
                <button type="button" onclick="toggleAllOrgNodes(false)" class="bg-slate-50 hover:bg-slate-100 text-slate-600 border border-slate-200 px-2 py-1 rounded-md text-[11px] font-semibold cursor-pointer transition" title="طي الكل">طي</button>
                @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
                    <button type="button" onclick="openModal('modal-add-unit')" class="bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded-md text-xs font-bold flex items-center gap-1 cursor-pointer transition shrink-0">
                        <i class="fa-solid fa-plus text-[10px]"></i> إضافة جهة
                    </button>
                @endif
            </div>
        </div>

        {{-- الشجرة --}}
        @php
            $totalUnivMembers = max(1, (int) ($allParentUnits ?? $faculties)->sum('unit_assignments_count'));
            $totalUnivDocs = max(1, (int) collect($docCountsByUnit ?? [])->sum());
        @endphp
        <div class="flex-1 overflow-y-auto no-scrollbar px-2.5 py-2 text-xs" id="org-tree-list">
            @if($faculties->count() > 0)
                <ul class="space-y-0.5">
                    @foreach($faculties as $fac)
                        @include('master_data.partials._org_tree_node', [
                            'node'             => $fac,
                            'depth'            => 2,
                            'parentName'       => $rootUniv ? $rootUniv->unit_name_ar : '—',
                            'orgUnitsByParent' => $orgUnitsByParent ?? collect(),
                            'docCountsByUnit'  => $docCountsByUnit,
                            'staffStatsByUnit' => $staffStatsByUnit ?? collect(),
                            'totalUnivMembers' => $totalUnivMembers,
                            'totalUnivDocs'    => $totalUnivDocs,
                            'rootUniv'         => $rootUniv,
                            'currentUser'      => $currentUser ?? null,
                        ])
                    @endforeach
                </ul>
            @else
                <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
            @endif
        </div>
    </div>

    {{-- البطاقة اليسرى: صندوق الإحصائيات والتفاصيل (تظهر عند اختيار وحدة) --}}
    <div id="org-detail-panel"
         class="hidden w-full lg:w-72 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-3.5 overflow-y-auto no-scrollbar flex flex-col gap-3 min-h-0 text-xs">

        {{-- اسم الوحدة على العرض الكامل --}}
        <div class="pb-2 border-b border-slate-100">
            <div class="font-extrabold text-slate-900 text-sm leading-snug w-full truncate" id="od-name">—</div>
        </div>

        {{-- إحصائيات رسومية مبسطة --}}
        <div class="grid grid-cols-3 gap-1.5 text-center">
            <div class="bg-slate-50 border border-slate-200/80 rounded-md p-2">
                <div class="text-base font-extrabold font-mono text-slate-900 leading-none" id="od-members">0</div>
                <div class="text-[10.5px] text-slate-500 mt-1">الكادر</div>
            </div>
            <div id="od-children-card" class="bg-slate-50 border border-slate-200/80 rounded-md p-2">
                <div class="text-base font-extrabold font-mono text-slate-900 leading-none" id="od-children">0</div>
                <div class="text-[10.5px] text-slate-500 mt-1">الأقسام</div>
            </div>
            <div class="bg-slate-50 border border-slate-200/80 rounded-md p-2">
                <div class="text-base font-extrabold font-mono text-slate-900 leading-none" id="od-docs-num">0</div>
                <div class="text-[10.5px] text-slate-500 mt-1">الوثائق</div>
            </div>
        </div>

        {{-- مؤشر دائري وأشرطة نسبية --}}
        <div class="bg-slate-50/70 border border-slate-200/80 rounded-lg p-2.5 flex items-center gap-3">
            <div class="relative w-14 h-14 shrink-0 flex items-center justify-center">
                <svg class="w-14 h-14 -rotate-90" viewBox="0 0 36 36">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="#e2e8f0" stroke-width="3"></circle>
                    <circle id="od-ring-circle" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-primary transition-[stroke-dashoffset] duration-300" stroke-width="3"
                            stroke-dasharray="97.4" stroke-dashoffset="97.4" stroke-linecap="round"></circle>
                </svg>
                <span id="od-members-pct" class="absolute font-mono text-[10.5px] font-extrabold text-slate-800">0%</span>
            </div>
            <div class="flex-1 min-w-0 space-y-2 text-[11px]">
                <div>
                    <div class="flex items-center justify-between text-slate-600 mb-0.5">
                        <span>حصة الكادر</span>
                        <span class="font-mono font-bold text-slate-800" id="od-members-pct-label">0%</span>
                    </div>
                    <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                        <div id="od-bar-members" class="h-full bg-primary rounded-full transition-[width] duration-300" style="width: 0%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex items-center justify-between text-slate-600 mb-0.5">
                        <span>حصة الأرشيف</span>
                        <span class="font-mono font-bold text-slate-800" id="od-docs-pct-label">0%</span>
                    </div>
                    <div class="w-full h-1.5 bg-slate-200 rounded-full overflow-hidden">
                        <div id="od-bar-docs" class="h-full bg-amber-500 rounded-full transition-[width] duration-300" style="width: 0%"></div>
                    </div>
                </div>
            </div>
        </div>

        {{-- توزيع الكادر حسب الأقسام الفرعية (للجهات التي تحتوي أقساماً) --}}
        <div id="od-dept-chart-wrap" class="hidden bg-white border border-slate-200/80 rounded-lg p-2.5 space-y-1.5">
            <div class="text-[11px] font-bold text-slate-700 flex items-center justify-between">
                <span>توزيع الكادر بالأقسام</span>
                <i class="fa-solid fa-chart-bar text-primary text-[10px]"></i>
            </div>
            <div id="od-dept-chart" class="space-y-1.5"></div>
        </div>

        {{-- أيقونات التعديل والحذف البسيطة أسفل اللوحة --}}
        @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update') || ($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
            <div class="mt-auto pt-2.5 border-t border-slate-100 flex items-center justify-end gap-1.5">
                @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                    <button type="button"
                            id="od-btn-edit"
                            onclick="openEditUnitFromDetail()"
                            title="تعديل بيانات الوحدة"
                            aria-label="تعديل بيانات الوحدة"
                            class="w-8 h-8 rounded-md bg-white border border-slate-200 hover:border-primary hover:text-primary text-slate-600 flex items-center justify-center transition cursor-pointer">
                        <i class="fa-regular fa-pen-to-square text-sm"></i>
                    </button>
                @endif

                @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                    <form id="od-form-delete" method="POST" action="#" class="inline" onsubmit="return confirm('تأكيد حذف هذه الوحدة؟')">
                        @csrf @method('DELETE')
                        <button type="submit"
                                title="حذف الوحدة"
                                aria-label="حذف الوحدة"
                                class="w-8 h-8 rounded-md bg-white border border-slate-200 hover:border-rose-400 hover:text-rose-600 hover:bg-rose-50 text-slate-500 flex items-center justify-center transition cursor-pointer">
                            <i class="fa-regular fa-trash-can text-sm"></i>
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </div>

</div>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    /* ======================================================
       Org-Tree: toggle expand/collapse
    ====================================================== */
    window.setOrgNodeExpanded = function (card, expanded) {
        const list = card.querySelector('.dept-list');
        const btn  = card.querySelector('.org-toggle-btn');
        if (list) list.classList.toggle('hidden', !expanded);
        if (btn)  btn.textContent = expanded ? '−' : '+';
        if (!expanded) {
            card.querySelectorAll('.org-dept-node').forEach(d => window.setDeptNodeExpanded(d, false));
        }
    };

    window.toggleOrgNode = function (btn) {
        const card = btn ? btn.closest('.org-unit-card') : null;
        const list = card ? card.querySelector('.dept-list') : null;
        if (!card || !list) return;
        window.setOrgNodeExpanded(card, list.classList.contains('hidden'));
    };

    window.setDeptNodeExpanded = function (deptNode, expanded) {
        const list = deptNode.querySelector('.dept-actions-list');
        const btn  = deptNode.querySelector('.dept-toggle-btn');
        const icon = deptNode.querySelector('.dept-folder-icon');
        if (list) list.classList.toggle('hidden', !expanded);
        if (btn)  btn.textContent = expanded ? '−' : '+';
        if (icon) {
            icon.classList.toggle('fa-folder-open', expanded);
            icon.classList.toggle('fa-folder',      !expanded);
        }
    };

    window.toggleDeptNode = function (btn) {
        const deptNode = btn ? btn.closest('.org-dept-node') : null;
        const list     = deptNode ? deptNode.querySelector('.dept-actions-list') : null;
        if (!deptNode || !list) return;
        window.setDeptNodeExpanded(deptNode, list.classList.contains('hidden'));
    };

    window.toggleAllOrgNodes = function (expanded) {
        document.querySelectorAll('.org-unit-card').forEach(function (card) {
            window.setOrgNodeExpanded(card, expanded);
        });
    };

    /* ======================================================
       Org-Tree: search / filter
    ====================================================== */
    window.filterOrgTree = function (query) {
        const q = (query || '').trim().toLowerCase();
        document.querySelectorAll('.org-unit-card').forEach(function (card) {
            const text = (card.getAttribute('data-search-text') || '').toLowerCase();
            const matchCard = q === '' || text.includes(q);
            card.classList.toggle('hidden', !matchCard);
            if (q !== '' && matchCard) window.setOrgNodeExpanded(card, true);
        });
    };

    /* ======================================================
       Org-Tree: selection & detail panel
    ====================================================== */
    let _orgSelected = null;

    window.selectOrgUnit = function (rowEl, payloadArg) {
        let payload = payloadArg;
        if (!payload && rowEl) {
            try {
                payload = JSON.parse(rowEl.getAttribute('data-unit') || '{}');
            } catch (e) {
                payload = {};
            }
        }
        if (!payload || !payload.id) return;

        document.querySelectorAll('.org-row').forEach(r => {
            r.classList.remove('bg-primary/5', 'border-primary/30');
            r.classList.add('border-transparent');
        });

        rowEl.classList.remove('border-transparent');
        rowEl.classList.add('bg-primary/5', 'border-primary/30');

        const card = rowEl.closest('.org-unit-card');
        if (card && !rowEl.classList.contains('org-dept-row')) {
            window.setOrgNodeExpanded(card, true);
        }

        const deptNode = rowEl.closest('.org-dept-node');
        if (deptNode) {
            window.setDeptNodeExpanded(deptNode, true);
        }

        _orgSelected = payload;
        populateDetailPanel(payload);

        const panel = document.getElementById('org-detail-panel');
        if (panel) panel.classList.remove('hidden');
    };

    window.openAddDepartmentModal = function (parentUnitId) {
        const modal = document.getElementById('modal-add-unit');
        if (modal) {
            const parentSelect = modal.querySelector('select[name="parent_unit_id"]');
            const typeSelect   = modal.querySelector('select[name="unit_type_id"]');
            if (parentSelect && parentUnitId) parentSelect.value = parentUnitId;
            if (typeSelect) {
                const deptOpt = Array.from(typeSelect.options).find(o => o.dataset.code === 'department');
                if (deptOpt) typeSelect.value = deptOpt.value;
            }
        }
        openModal('modal-add-unit');
    };

    function initOrgTree() {
        const treeList = document.getElementById('org-tree-list');
        if (!treeList || treeList.dataset.uasInit === '1') return;
        treeList.dataset.uasInit = '1';
        const firstRow = treeList.querySelector('.org-unit-card > .org-row');
        if (firstRow) {
            window.selectOrgUnit(firstRow);
        }
    }

    if (!window.__uasOrgTreeBound) {
        window.__uasOrgTreeBound = true;
        document.addEventListener('uas:page-load', initOrgTree);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initOrgTree, { once: true });
    } else {
        initOrgTree();
    }

    function populateDetailPanel(d) {
        const typeLabel = d.unit_type_name || formatUnitType(d.unit_type);
        const members = Number(d.members_count ?? 0);
        const docs = Number(d.docs_count ?? 0);
        const totalM = Math.max(1, Number(d.total_univ_members ?? 1));
        const totalD = Math.max(1, Number(d.total_univ_docs ?? 1));
        const mPct = Math.min(100, Math.round((members / totalM) * 100));
        const dPct = Math.min(100, Math.round((docs / totalD) * 100));

        setText('od-name',        d.unit_name_ar || '—');
        setText('od-parent-sub',  d.parent_name  || '—');
        setText('od-members',     String(members));
        setText('od-children',    String(d.children_count ?? 0));
        setText('od-docs-num',    String(docs));
        setText('od-code',        d.unit_code || '—');
        setText('od-archive-label', 'ملفات وأرشيف ' + (d.unit_name_ar || 'الوحدة'));

        setText('od-members-pct', mPct + '%');
        setText('od-members-pct-label', mPct + '%');
        setText('od-docs-pct-label', dPct + '%');

        const ring = document.getElementById('od-ring-circle');
        if (ring) {
            const circ = 97.4;
            ring.style.strokeDashoffset = String(circ - (circ * mPct / 100));
        }
        const barM = document.getElementById('od-bar-members');
        if (barM) barM.style.width = mPct + '%';
        const barD = document.getElementById('od-bar-docs');
        if (barD) barD.style.width = dPct + '%';

        const childrenCard = document.getElementById('od-children-card');
        if (childrenCard) {
            childrenCard.classList.toggle('opacity-50', d.unit_type === 'department');
        }

        const chartWrap = document.getElementById('od-dept-chart-wrap');
        const chartEl = document.getElementById('od-dept-chart');
        const stats = Array.isArray(d.children_stats) ? d.children_stats : [];
        if (chartWrap && chartEl) {
            chartEl.textContent = '';
            if (stats.length > 0) {
                const maxM = Math.max(1, ...stats.map(s => Number(s.members || 0)));
                stats.forEach(s => {
                    const countVal = Number(s.members || 0);
                    const w = Math.max(0, Math.min(100, Math.round((countVal / maxM) * 100)));

                    const item = document.createElement('div');
                    item.className = 'text-[10.5px]';

                    const labelRow = document.createElement('div');
                    labelRow.className = 'flex items-center justify-between gap-2 text-slate-600 mb-0.5';

                    const nameSpan = document.createElement('span');
                    nameSpan.className = 'truncate';
                    nameSpan.textContent = String(s.name ?? '');

                    const valSpan = document.createElement('span');
                    valSpan.className = 'font-mono font-bold text-slate-800 shrink-0';
                    valSpan.textContent = String(countVal);

                    labelRow.appendChild(nameSpan);
                    labelRow.appendChild(valSpan);

                    const track = document.createElement('div');
                    track.className = 'w-full h-1.5 bg-slate-100 rounded-full overflow-hidden';

                    const bar = document.createElement('div');
                    bar.className = 'h-full bg-primary/80 rounded-full';
                    bar.style.width = w + '%';

                    track.appendChild(bar);
                    item.appendChild(labelRow);
                    item.appendChild(track);
                    chartEl.appendChild(item);
                });
                chartWrap.classList.remove('hidden');
            } else {
                chartWrap.classList.add('hidden');
            }
        }

        const typeBadge = document.getElementById('od-type-badge');
        if (typeBadge) typeBadge.textContent = typeLabel;

        const statusBadge = document.getElementById('od-status-badge');
        const statusText  = document.getElementById('od-status-text');
        if (statusBadge) {
            if (d.is_active) {
                statusBadge.textContent = 'نشط';
                statusBadge.className = 'px-2 py-0.5 rounded text-[10.5px] font-semibold border border-emerald-200 bg-emerald-50 text-emerald-700 shrink-0';
            } else {
                statusBadge.textContent = 'معطل';
                statusBadge.className = 'px-2 py-0.5 rounded text-[10.5px] font-semibold border border-rose-200 bg-rose-50 text-rose-700 shrink-0';
            }
        }
        if (statusText) {
            if (d.is_active) {
                statusText.className = 'font-semibold text-[11px] text-emerald-700 flex items-center gap-1.5';
                statusText.innerHTML = '<span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span> نشط ومعتمد';
            } else {
                statusText.className = 'font-semibold text-[11px] text-rose-600 flex items-center gap-1.5';
                statusText.innerHTML = '<span class="w-1.5 h-1.5 rounded-full bg-rose-500 inline-block"></span> معطل';
            }
        }

        setHref('od-link-employees',    d.employees_url    || '#');
        setHref('od-link-add-employee', d.add_employee_url || '#');
        setHref('od-link-archive',      d.archive_url      || '#');

        const editBtn = document.getElementById('od-btn-edit');
        if (editBtn) {
            editBtn.dataset.updateUrl = d.update_url;
            editBtn.dataset.payload   = JSON.stringify({
                unit_name_ar:   d.unit_name_ar,
                unit_name_en:   d.unit_name_en,
                unit_code:      d.unit_code,
                unit_type_id:   d.unit_type_id,
                unit_type:      d.unit_type,
                parent_unit_id: d.parent_unit_id,
                is_active:      d.is_active,
            });
        }

        const deleteForm = document.getElementById('od-form-delete');
        if (deleteForm) deleteForm.action = d.destroy_url || '#';
    }

    window.openEditUnitFromDetail = function () {
        const btn = document.getElementById('od-btn-edit');
        if (btn) openEditUnit(btn);
    };

    window.deleteOrgUnitRow = function (rowEl) {
        if (!rowEl) return;
        window.selectOrgUnit(rowEl);
        const form = document.getElementById('od-form-delete');
        const name = (_orgSelected && _orgSelected.unit_name_ar) ? _orgSelected.unit_name_ar : 'هذه الوحدة';
        if (form && confirm('تأكيد حذف [' + name + ']؟')) {
            form.submit();
        }
    };

    window.clearOrgSelection = function () {
        _orgSelected = null;
        document.querySelectorAll('.org-row').forEach(r => {
            r.classList.remove('bg-primary/5', 'border-primary/30');
            r.classList.add('border-transparent');
        });
        const panel = document.getElementById('org-detail-panel');
        if (panel) panel.classList.add('hidden');
    };

    /* ======================================================
       Helpers
    ====================================================== */
    function setText(id, text) {
        const el = document.getElementById(id);
        if (el) el.textContent = text;
    }
    function setHref(id, href) {
        const el = document.getElementById(id);
        if (el) el.href = href;
    }
    function formatUnitType(type) {
        const map = {
            faculty:        'كلية',
            college:        'كلية',
            department:     'قسم أكاديمي',
            center:         'مركز',
            institute:      'معهد',
            administration: 'إدارة',
            office:         'مكتب',
            unit:           'وحدة',
            university:     'جامعة',
        };
        return map[type] || type || '—';
    }
})();
</script>
