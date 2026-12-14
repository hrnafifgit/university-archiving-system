@php
    $nodeId = $node->organizational_unit_id;
    $nodeChildren = ($orgUnitsByParent[$nodeId] ?? collect());
    $unitStats = ($staffStatsByUnit ?? collect())[$nodeId] ?? null;
    $directMembers = (int) ($unitStats->active_total ?? $node->unit_assignments_count ?? 0);
    $directAcademic = (int) ($unitStats->academic_count ?? 0);
    $directAdminAndContractors = (int) ($unitStats->admin_count ?? 0) + (int) ($unitStats->contractor_count ?? 0);
    $directDocs = (int) ($docCountsByUnit[$nodeId] ?? 0);
    $nodeStats = $orgNodeStatsById[(string) $nodeId] ?? [
        'members' => (int) ($node->unit_assignments_count ?? 0),
        'docs' => $directDocs,
        'children_stats' => [],
    ];
    $nodeTotalMembers = $nodeStats['members'];
    $nodeTotalDocs = $nodeStats['docs'];
    $childrenStats = $nodeStats['children_stats'];

    $isTopBranch = ($depth ?? 2) <= 2;
    $unitTypeCode = strtolower((string) $node->unit_type);
    $unitIcon = match ($unitTypeCode) {
        'faculty', 'college', 'center', 'institute', 'administration' => 'fa-building-columns',
        'department' => 'fa-sitemap',
        'office', 'unit', 'other' => 'fa-building',
        default => 'fa-building',
    };
    $nodePayload = [
        'id'                 => $nodeId,
        'unit_name_ar'       => $node->unit_name_ar,
        'unit_name_en'       => $node->unit_name_en,
        'unit_type_id'       => $node->unit_type_id,
        'unit_type'          => $node->unit_type,
        'unit_type_name'     => $node->unit_type_name,
        'parent_name'        => $parentName ?? ($rootUniv ? $rootUniv->unit_name_ar : '—'),
        'parent_unit_id'     => $node->parent_unit_id,
        'is_active'          => (bool) $node->is_active,
        'children_count'     => $nodeChildren->count(),
        'members_count'      => $nodeTotalMembers,
        'docs_count'         => $nodeTotalDocs,
        'academic_count' => $nodeStats['academic'] ?? 0,
        'administrative_count' => $nodeStats['administrative'] ?? 0,
        'contractor_count' => $nodeStats['contractors'] ?? 0,
        'gender_male_count' => $nodeStats['gender_male'] ?? (int) ($unitStats->male_count ?? 0),
        'gender_female_count' => $nodeStats['gender_female'] ?? (int) ($unitStats->female_count ?? 0),
        'gender_unspecified_count' => $nodeStats['gender_unspecified'] ?? (int) ($unitStats->unspecified_gender_count ?? 0),
        'active_units_count' => $nodeStats['active_units'] ?? 0,
        'units_count' => $nodeStats['units'] ?? 1,
        'direct_members_count' => $nodeStats['direct_members'] ?? $directMembers,
        'direct_academic_count' => $nodeStats['direct_academic'] ?? $directAcademic,
        'direct_administrative_count' => $nodeStats['direct_administrative'] ?? (int) ($unitStats->admin_count ?? 0),
        'direct_contractors_count' => $nodeStats['direct_contractors'] ?? (int) ($unitStats->contractor_count ?? 0),
        'direct_gender_male_count' => $nodeStats['direct_gender_male'] ?? (int) ($unitStats->male_count ?? 0),
        'direct_gender_female_count' => $nodeStats['direct_gender_female'] ?? (int) ($unitStats->female_count ?? 0),
        'direct_gender_unspecified_count' => $nodeStats['direct_gender_unspecified'] ?? (int) ($unitStats->unspecified_gender_count ?? 0),
        'direct_admin_contractors_count' => ($nodeStats['direct_administrative'] ?? (int) ($unitStats->admin_count ?? 0))
            + ($nodeStats['direct_contractors'] ?? (int) ($unitStats->contractor_count ?? 0)),
        'direct_docs_count' => $nodeStats['direct_docs'] ?? $directDocs,
        'children_stats'     => $childrenStats,
        'children_stats_total' => $nodeStats['children_stats_total'] ?? count($childrenStats),
        'update_url'         => route('master_data.units.update', $nodeId),
        'destroy_url'        => route('master_data.units.destroy', $nodeId),
        'employees_url'      => route('employees.index', [$isTopBranch ? 'college_id' : 'unit_id' => $nodeId]),
        'add_employee_url'   => route('employees.create', ['unit_id' => $nodeId]),
        'archive_url'        => route('archive.index', ['unit_id' => $nodeId]),
    ];
@endphp

<li class="{{ $isTopBranch ? 'org-unit-card' : 'org-dept-node' }}" data-tree-depth="{{ $depth ?? 2 }}"
    @if($isTopBranch)
        data-search-text="{{ $orgSearchTextById[(string) $nodeId] ?? $node->unit_name_ar }}"
    @else
        data-dept-text="{{ trim(implode(' ', array_filter([$node->unit_name_ar, $node->unit_name_en]))) }}"
    @endif>

    <div class="{{ $isTopBranch ? 'org-row org-root-row' : 'org-dept-row org-row' }} group flex flex-wrap lg:flex-nowrap items-center gap-x-2 gap-y-1 px-2 lg:px-2.5 py-2.5 lg:py-1.5 rounded-lg lg:rounded-md border border-transparent hover:bg-slate-50 transition-colors cursor-pointer select-none"
         data-unit="{{ json_encode($nodePayload, JSON_UNESCAPED_UNICODE) }}"
         onclick="selectOrgUnit(this); toggleOrgTreeNode(this)">
        @if($nodeChildren->isNotEmpty())
            <x-button type="button"
                    variant="plain"
                    size="none"
                    onclick="event.stopPropagation(); {{ $isTopBranch ? 'toggleOrgNode(this)' : 'toggleDeptNode(this)' }}"
                    class="{{ $isTopBranch ? 'org-toggle-btn' : 'dept-toggle-btn' }} w-5 h-5 lg:w-4 lg:h-4 border border-slate-300 bg-white text-slate-500 hover:border-primary hover:text-primary text-compact font-mono leading-none shrink-0 rounded-sm">+</x-button>
        @else
            <span class="w-5 h-5 lg:w-4 lg:h-4 shrink-0 inline-flex items-center justify-center text-slate-300 text-2xs">•</span>
        @endif

        <i class="{{ $isTopBranch ? 'org-folder-icon' : 'dept-folder-icon' }} fa-solid {{ $unitIcon }} {{ $isTopBranch ? 'text-primary' : 'text-amber-500' }} text-xs shrink-0"></i>

        <span class="{{ $isTopBranch ? 'font-bold text-slate-900' : 'font-semibold ' . ($node->is_active ? 'text-slate-800' : 'text-slate-400 line-through') }} min-w-0 flex-1 lg:flex-initial leading-snug line-clamp-2 lg:line-clamp-none lg:truncate">{{ $node->unit_name_ar }}</span>
        <span class="w-full lg:w-auto order-last lg:order-none pr-7 lg:pr-0 text-slate-400 font-normal text-compact shrink-0">
            @if($nodeChildren->isNotEmpty())
                ({{ $nodeChildren->count() }} {{ $nodeChildren->count() === 1 ? 'فرع' : 'فروع' }} · {{ $nodeTotalMembers }} كادر نشط)
            @else
                ({{ $nodeTotalMembers }} كادر نشط)
            @endif
        </span>
        @if(!$node->is_active)
            <span class="text-2xs text-rose-600 bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded shrink-0">معطلة</span>
        @endif
        <div class="mr-auto flex items-center gap-1 shrink-0" onclick="event.stopPropagation()">
            <button type="button"
                    data-org-mobile-stats-btn
                    class="lg:hidden w-7 h-7 rounded-md bg-slate-100 hover:bg-primary/10 text-slate-600 hover:text-primary border border-slate-200 inline-flex items-center justify-center shrink-0 cursor-pointer"
                    title="إحصائيات وتفاصيل الوحدة"
                    aria-label="إحصائيات وتفاصيل الوحدة">
                <i class="fa-solid fa-chart-pie text-xs"></i>
            </button>
            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update'))
                <x-button type="button"
                        variant="bordered-icon"
                        size="icon-xs"
                        onclick="selectOrgUnit(this.closest('.org-row')); openEditUnitFromDetail()"
                        class="hidden lg:inline-flex text-compact"
                        title="تعديل">
                    <i class="fa-solid fa-pen-to-square"></i>
                </x-button>
            @endif
            @if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete'))
                <x-button type="button"
                        variant="secondary"
                        size="icon-xs"
                        onclick="deleteOrgUnitRow(this.closest('.org-row'))"
                        class="hidden lg:inline-flex hover:bg-rose-50 text-slate-500 hover:text-rose-600 border-slate-200 hover:border-rose-300 text-compact"
                        title="حذف">
                    <i class="fa-solid fa-trash-can"></i>
                </x-button>
            @endif
        </div>
    </div>

    <ul class="dept-list hidden border-r border-slate-200 mr-2 pr-2 lg:mr-4 lg:pr-3 py-1 space-y-1">
        @forelse($nodeChildren as $childNode)
            @include('master_data.partials._org_tree_node', [
                'node'             => $childNode,
                'depth'            => ($depth ?? 2) + 1,
                'parentName'       => $node->unit_name_ar,
                'orgUnitsByParent' => $orgUnitsByParent,
                'docCountsByUnit'  => $docCountsByUnit,
                'staffStatsByUnit' => $staffStatsByUnit ?? collect(),
                'rootUniv'         => $rootUniv,
                'currentUser'      => $currentUser ?? null,
            ])
        @empty
            <li class="dept-empty-node px-2.5 py-1 text-compact text-slate-400 italic">لا توجد وحدات تابعة لهذه الوحدة.</li>
        @endforelse
    </ul>
</li>
