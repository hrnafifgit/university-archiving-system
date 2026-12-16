@if($faculties->count() > 0)
    <ul class="org-tree-root-list space-y-1 lg:space-y-0.5">
        @foreach($faculties as $fac)
            @include('master_data.partials._org_tree_node', [
                'node'             => $fac,
                'depth'            => 2,
                'parentName'       => $rootUniv ? $rootUniv->unit_name_ar : '—',
                'orgUnitsByParent' => $orgUnitsByParent ?? collect(),
                'docCountsByUnit'  => $docCountsByUnit,
                'staffStatsByUnit' => $staffStatsByUnit ?? collect(),
                'rootUniv'         => $rootUniv,
                'currentUser'      => $currentUser ?? null,
            ])
        @endforeach
    </ul>
@else
    <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
@endif
