<div id="md-panel-{{ $panel['tabKey'] }}" data-tab-panel="{{ $panel['tabKey'] }}"
     class="flex-1 min-h-0 flex flex-col lg:flex-row gap-1.5 overflow-hidden"
     data-reference-tab="{{ $panel['tabKey'] }}"
     data-tree-url="{{ route('master_data.tree.nodes') }}"
     data-can-update="{{ $canUpdate ? '1' : '0' }}"
     data-can-delete="{{ $canDelete ? '1' : '0' }}"
     data-edit-click="{{ $panel['editClick'] }}">

    <div class="flex-1 min-w-0 min-h-0 bg-white rounded-lg border border-slate-200 shadow-xs flex flex-col overflow-hidden">
        <div class="flex-1 overflow-y-auto no-scrollbar px-2.5 py-2 text-xs" id="lazy-reference-list">
            <ul id="lazy-reference-root" class="org-tree-root-list space-y-0.5"></ul>
            <div id="lazy-reference-empty" class="hidden">
                <x-empty-state title="لا توجد سجلات مسجلة" />
            </div>
        </div>
    </div>

    @include('master_data.partials._reference_detail_panel', ['panel' => $panel, 'canUpdate' => $canUpdate, 'canDelete' => $canDelete])
</div>
