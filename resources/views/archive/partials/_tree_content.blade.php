@php
    $centerActiveUnitId = (string) request('unit_id', '');
    $centerActiveRootId = '';
    if ($centerActiveUnitId !== '') {
        $findCenterRoot = function ($node, string $targetId) use (&$findCenterRoot, $archiveUnitsByParent): bool {
            if ((string) $node->organizational_unit_id === $targetId) return true;
            foreach ($archiveUnitsByParent[$node->organizational_unit_id] ?? [] as $child) {
                if ($findCenterRoot($child, $targetId)) return true;
            }
            return false;
        };
        foreach ($faculties as $fac) {
            if ($findCenterRoot($fac, $centerActiveUnitId)) {
                $centerActiveRootId = (string) $fac->organizational_unit_id;
                break;
            }
        }
    }
    $isSelfArchiveView = \App\Models\AppUser::current()?->isSelfOnly() ?? false;
@endphp

@if($isSelfArchiveView && isset($documents) && $documents->count() > 0)
    <div class="space-y-1.5">
        <div class="px-2 py-1 text-2xs font-bold text-slate-500 border-b border-slate-100">وثائقي الشخصية ({{ $documents->count() }})</div>
        <table class="w-full text-right text-xs border-collapse">
            <tbody class="divide-y divide-slate-100">
                @include('archive.partials._rows', [
                    'documents' => $documents,
                    'canUpdateArchive' => \App\Models\AppUser::canCurrent('archive.update'),
                    'canCreateArchive' => \App\Models\AppUser::canCurrent('archive.create'),
                    'canDeleteArchive' => (\App\Models\AppUser::current()?->isSystemOwner() ?? false) && \App\Models\AppUser::canCurrent('archive.delete'),
                ])
            </tbody>
        </table>
    </div>
@elseif($faculties->count() > 0)
    <ul id="archive-center-tree-list" class="space-y-1 lg:space-y-0.5">
        @foreach($faculties as $fac)
            @php
                $isRootVisible = $centerActiveRootId === '' || $centerActiveRootId === (string) $fac->organizational_unit_id;
            @endphp
            <div class="archive-center-root-group {{ $isRootVisible ? '' : 'lg:hidden' }}" data-root-group-id="{{ $fac->organizational_unit_id }}">
                @include('archive.partials._folder_tree_node', [
                    'node'                 => $fac,
                    'depth'                => 2,
                    'rootId'               => $fac->organizational_unit_id,
                    'archiveUnitsByParent' => $archiveUnitsByParent ?? collect(),
                    'staffCountsByUnit'    => $staffCountsByUnit,
                    'docCountsByUnit'      => $docCountsByUnit,
                ])
            </div>
        @endforeach
    </ul>
@else
    <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
@endif
