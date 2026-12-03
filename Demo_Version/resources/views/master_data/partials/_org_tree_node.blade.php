@php
    $nodeId = $node->organizational_unit_id;
    $nodeChildren = ($orgUnitsByParent[$nodeId] ?? collect());

    $sumMembers = function ($u) use (&$sumMembers, $orgUnitsByParent): int {
        $total = (int) ($u->unit_assignments_count ?? 0);
        foreach ($orgUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $total += $sumMembers($child);
        }
        return $total;
    };

    $sumDocs = function ($u) use (&$sumDocs, $orgUnitsByParent, $docCountsByUnit): int {
        $total = (int) ($docCountsByUnit[$u->organizational_unit_id] ?? 0);
        foreach ($orgUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $total += $sumDocs($child);
        }
        return $total;
    };

    $collectDescendantText = function ($u) use (&$collectDescendantText, $orgUnitsByParent): string {
        $parts = [$u->unit_name_ar, $u->unit_name_en, $u->unit_code];
        foreach ($orgUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $parts[] = $collectDescendantText($child);
        }
        return trim(implode(' ', array_filter($parts)));
    };

    $nodeTotalMembers = $sumMembers($node);
    $nodeTotalDocs = $sumDocs($node);
    $childrenStats = $nodeChildren->map(fn ($d) => [
        'name' => $d->unit_name_ar,
        'members' => $sumMembers($d),
        'docs' => $sumDocs($d),
    ])->sortByDesc('members')->take(5)->values()->all();

    $isTopBranch = ($depth ?? 2) <= 2;
    $nodePayload = [
        'id'                 => $nodeId,
        'unit_name_ar'       => $node->unit_name_ar,
        'unit_name_en'       => $node->unit_name_en,
        'unit_code'          => $node->unit_code,
        'unit_type_id'       => $node->unit_type_id,
        'unit_type'          => $node->unit_type,
        'unit_type_name'     => $node->unit_type_name,
        'parent_name'        => $parentName ?? ($rootUniv ? $rootUniv->unit_name_ar : '—'),
        'parent_unit_id'     => $node->parent_unit_id,
        'is_active'          => (bool) $node->is_active,
        'children_count'     => $nodeChildren->count(),
        'members_count'      => $nodeTotalMembers,
        'docs_count'         => $nodeTotalDocs,
        'total_univ_members' => $totalUnivMembers,
        'total_univ_docs'    => $totalUnivDocs,
        'children_stats'     => $childrenStats,
        'update_url'         => route('master_data.units.update', $nodeId),
        'destroy_url'        => route('master_data.units.destroy', $nodeId),
        'employees_url'      => route('employees.index', [$isTopBranch ? 'college_id' : 'unit_id' => $nodeId]),
        'add_employee_url'   => route('employees.create', ['unit_id' => $nodeId]),
        'archive_url'        => route('archive.index', ['unit_id' => $nodeId]),
    ];
@endphp

<li class="{{ $isTopBranch ? 'org-unit-card' : 'org-dept-node' }}"
    @if($isTopBranch)
        data-search-text="{{ $collectDescendantText($node) }}"
    @else
        data-dept-text="{{ $collectDescendantText($node) }}"
    @endif>

    <div class="{{ $isTopBranch ? 'org-row' : 'org-dept-row org-row' }} group flex items-center gap-2.5 px-3 py-2 rounded-lg border border-transparent hover:border-slate-200/70 hover:bg-slate-50/90 transition-colors cursor-pointer select-none"
         data-unit="{{ json_encode($nodePayload, JSON_UNESCAPED_UNICODE) }}"
         onclick="selectOrgUnit(this)">
        @if($isTopBranch || $nodeChildren->isNotEmpty() || !$isTopBranch)
            <button type="button"
                    onclick="event.stopPropagation(); {{ $isTopBranch ? 'toggleOrgNode(this)' : 'toggleDeptNode(this)' }}"
                    class="{{ $isTopBranch ? 'org-toggle-btn' : 'dept-toggle-btn' }} w-5 h-5 border border-slate-200 bg-white text-slate-500 hover:border-primary hover:text-primary flex items-center justify-center text-xs font-mono leading-none cursor-pointer shrink-0 rounded-md transition">+</button>
        @endif

        @if($isTopBranch)
            <i class="org-folder-icon fa-solid fa-building-columns text-primary text-sm shrink-0"></i>
        @else
            <i class="dept-folder-icon fa-solid fa-building text-slate-400 group-hover:text-primary/80 text-xs shrink-0 transition-colors"></i>
        @endif

        <span class="{{ $isTopBranch ? 'font-bold text-slate-900' : 'font-semibold ' . ($node->is_active ? 'text-slate-800' : 'text-slate-400 line-through') }} truncate">{{ $node->unit_name_ar }}</span>
        <span class="text-slate-400 font-normal text-[11px] shrink-0">
            @if($nodeChildren->isNotEmpty())
                ({{ $nodeChildren->count() }} {{ $nodeChildren->count() === 1 ? 'فرع' : 'فروع' }} · {{ $nodeTotalMembers }} كادر)
            @else
                ({{ $nodeTotalMembers }} كادر)
            @endif
        </span>
        @if(!$node->is_active)
            <span class="text-[10px] text-rose-600 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded shrink-0">معطلة</span>
        @endif
        <div class="mr-auto flex items-center gap-1 shrink-0 opacity-0 group-hover:opacity-100 transition-opacity" onclick="event.stopPropagation()">
            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create'))
                <button type="button"
                        onclick="openAddDepartmentModal('{{ $nodeId }}')"
                        class="px-2 py-0.5 rounded bg-primary hover:bg-primary-dark text-white text-[10.5px] font-bold inline-flex items-center gap-1 cursor-pointer transition"
                        title="إضافة وحدة فرعية">
                    <i class="fa-solid fa-plus text-[9px]"></i> {{ $isTopBranch ? 'قسم' : 'فرع' }}
                </button>
            @endif
            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                <button type="button"
                        onclick="selectOrgUnit(this.closest('.org-row')); openEditUnitFromDetail()"
                        class="p-1 px-1.5 rounded bg-white hover:bg-slate-100 text-slate-600 hover:text-primary border border-slate-200 text-[11px] cursor-pointer transition"
                        title="تعديل">
                    <i class="fa-solid fa-pen-to-square"></i>
                </button>
            @endif
            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                <button type="button"
                        onclick="deleteOrgUnitRow(this.closest('.org-row'))"
                        class="p-1 px-1.5 rounded bg-white hover:bg-rose-50 text-slate-500 hover:text-rose-600 border border-slate-200 hover:border-rose-300 text-[11px] cursor-pointer transition"
                        title="حذف">
                    <i class="fa-solid fa-trash-can"></i>
                </button>
            @endif
        </div>
    </div>

    @if(!$isTopBranch)
        @php
            $uStats = ($staffStatsByUnit ?? collect())[$nodeId] ?? null;
            $deptDirectMembers = (int) ($node->unit_assignments_count ?? 0);
            $deptActiveTotal = (int) ($uStats->active_total ?? $deptDirectMembers);
            $deptAcademic = (int) ($uStats->academic_count ?? 0);
            $deptAdminAndContractor = (int) ($uStats->admin_count ?? 0) + (int) ($uStats->contractor_count ?? 0);
            $deptDirectDocs = (int) ($docCountsByUnit[$nodeId] ?? 0);
            $barTotal = max(1, $deptActiveTotal);
            $acadPct = round(($deptAcademic / $barTotal) * 100);
            $otherPct = max(0, 100 - $acadPct);
        @endphp
        <div class="dept-actions-list hidden mr-5 pr-3 py-1.5 space-y-1.5">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-600">
                <span class="inline-flex items-center gap-1">
                    <i class="fa-solid fa-users text-slate-400 text-[10px]"></i>
                    <span>الكادر</span>
                    <strong class="font-mono text-slate-900">{{ $deptActiveTotal }}</strong>
                </span>
                <span class="inline-flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full bg-primary"></span>
                    <span>أكاديمي</span>
                    <strong class="font-mono text-primary">{{ $deptAcademic }}</strong>
                </span>
                <span class="inline-flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                    <span>إداري/متعاقد</span>
                    <strong class="font-mono text-slate-800">{{ $deptAdminAndContractor }}</strong>
                </span>
                <span class="inline-flex items-center gap-1">
                    <i class="fa-regular fa-file-lines text-amber-500 text-[10px]"></i>
                    <span>الوثائق</span>
                    <strong class="font-mono text-amber-700">{{ $deptDirectDocs }}</strong>
                </span>
            </div>
            @if($deptActiveTotal > 0)
                <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden flex">
                    <div class="h-full bg-primary" style="width: {{ $acadPct }}%" title="أكاديمي: {{ $acadPct }}%"></div>
                    <div class="h-full bg-slate-400" style="width: {{ $otherPct }}%" title="إداري/متعاقد: {{ $otherPct }}%"></div>
                </div>
            @endif
        </div>
    @endif

    @if($isTopBranch || $nodeChildren->isNotEmpty())
        <ul class="dept-list hidden mr-5 pr-2 py-1 space-y-0.5">
            @forelse($nodeChildren as $childNode)
                @include('master_data.partials._org_tree_node', [
                    'node'             => $childNode,
                    'depth'            => ($depth ?? 2) + 1,
                    'parentName'       => $node->unit_name_ar,
                    'orgUnitsByParent' => $orgUnitsByParent,
                    'docCountsByUnit'  => $docCountsByUnit,
                    'staffStatsByUnit' => $staffStatsByUnit ?? collect(),
                    'totalUnivMembers' => $totalUnivMembers,
                    'totalUnivDocs'    => $totalUnivDocs,
                    'rootUniv'         => $rootUniv,
                    'currentUser'      => $currentUser ?? null,
                ])
            @empty
                <li class="px-2.5 py-1 text-[11px] text-slate-400 italic">لا توجد وحدات فرعية مسجلة تحت هذه الوحدة حتى الآن.</li>
            @endforelse
        </ul>
    @endif
</li>
