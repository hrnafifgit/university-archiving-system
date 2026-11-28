@php
    $navTabs = [
        ['key' => 'org_units', 'label' => 'الهيكل التنظيمي', 'count' => ($faculties->count() + ($rootUniv ? 1 : 0))],
        ['key' => 'ranks', 'label' => 'الرتب الأكاديمية', 'count' => $ranks->count()],
        ['key' => 'grades', 'label' => 'الدرجات الوظيفية', 'count' => $grades->count()],
        ['key' => 'statuses', 'label' => 'الحالات الوظيفية', 'count' => $statuses->count()],
        ['key' => 'job_positions', 'label' => 'المواقف الوظيفية', 'count' => $jobPositions->count()],
        ['key' => 'payroll_statuses', 'label' => 'حالات الراتب', 'count' => $payrollStatuses->count()],
        ['key' => 'doc_types', 'label' => 'أنواع الوثائق', 'count' => $documentTypes->count()],
        ['key' => 'job_titles', 'label' => 'المسميات الوظيفية', 'count' => $jobTitles->count()],
        ['key' => 'decision_types', 'label' => 'أنواع القرارات', 'count' => $decisionTypes->count()],
        ['key' => 'universities', 'label' => 'الجامعات المانحة', 'count' => $universities->count()],
        ['key' => 'specializations', 'label' => 'التخصصات العلمية', 'count' => $specializations->count()],
        ['key' => 'qualification_levels', 'label' => 'المستويات العلمية', 'count' => $qualificationLevels->count()],
        ['key' => 'countries', 'label' => 'الدول والجنسيات', 'count' => $countries->count()],
    ];
    $currentTabLabel = collect($navTabs)->firstWhere('key', $tab)['label'] ?? 'الأقسام';
@endphp

<aside id="md-sidebar"
       data-collapsed="true"
       class="w-full lg:w-9 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-2 lg:p-1.5 lg:h-full lg:overflow-y-auto no-scrollbar select-none transition-all duration-200 flex flex-col">

    <!-- قائمة الهاتف -->
    <div class="lg:hidden flex items-center gap-2">
        <label for="md-mobile-tab-select" class="text-xs font-bold text-slate-600 shrink-0">القسم:</label>
        <select id="md-mobile-tab-select" onchange="switchMasterTab(this.value)"
                class="flex-1 bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
            @foreach($navTabs as $item)
                <option value="{{ $item['key'] }}" {{ $tab === $item['key'] ? 'selected' : '' }}>
                    {{ $item['label'] }} ({{ $item['count'] }})
                </option>
            @endforeach
        </select>
    </div>

    <!-- زر السهم لفتح/طي القائمة الجانبية (ديسكتوب) -->
    <div id="md-sidebar-header" class="hidden lg:flex items-center justify-center pb-1.5 mb-1 border-b border-slate-100">
        <span id="md-sidebar-title" class="hidden text-xs font-bold text-slate-700 truncate">الأقسام</span>
        <button type="button"
                id="md-sidebar-toggle"
                onclick="toggleMasterSidebar()"
                title="إظهار / إخفاء الأقسام"
                class="w-6 h-6 rounded-md bg-slate-50 hover:bg-slate-100 text-slate-500 hover:text-slate-800 border border-slate-200 flex items-center justify-center transition cursor-pointer shrink-0">
            <i id="md-sidebar-arrow" class="fa-solid fa-chevron-left text-[10px]"></i>
        </button>
    </div>

    <!-- التسمية العمودية الخفيفة عند الطي -->
    <button type="button"
            id="md-collapsed-label"
            onclick="toggleMasterSidebar()"
            title="{{ $currentTabLabel }} — اضغط لفتح القائمة"
            class="hidden lg:flex flex-1 items-start justify-center pt-2 text-[11px] font-bold text-slate-400 hover:text-primary cursor-pointer"
            style="writing-mode: vertical-rl;">
        {{ $currentTabLabel }}
    </button>

    <!-- قائمة الأقسام (تظهر عند الفتح) -->
    <div id="md-sidebar-list" class="hidden flex-col gap-0.5 pt-0.5">
        @foreach($navTabs as $item)
            @php $active = ($tab === $item['key']); @endphp
            <button type="button"
                    id="md-nav-{{ $item['key'] }}"
                    data-tab-btn="{{ $item['key'] }}"
                    data-tab-label="{{ $item['label'] }}"
                    onclick="switchMasterTab('{{ $item['key'] }}')"
                    class="w-full text-right px-2.5 py-1.5 rounded-md text-xs font-semibold flex items-center justify-between gap-2 transition cursor-pointer {{ $active ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
                <span class="truncate">{{ $item['label'] }}</span>
                <span class="md-sidebar-count px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 {{ $active ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                    {{ $item['count'] }}
                </span>
            </button>
        @endforeach
    </div>
</aside>

<script>
function toggleMasterSidebar() {
    const aside = document.getElementById('md-sidebar');
    const header = document.getElementById('md-sidebar-header');
    const title = document.getElementById('md-sidebar-title');
    const list = document.getElementById('md-sidebar-list');
    const collapsedLabel = document.getElementById('md-collapsed-label');
    const arrow = document.getElementById('md-sidebar-arrow');
    if (!aside) return;

    const nextCollapsed = aside.getAttribute('data-collapsed') !== 'true';
    aside.setAttribute('data-collapsed', nextCollapsed ? 'true' : 'false');

    aside.classList.toggle('lg:w-9', nextCollapsed);
    aside.classList.toggle('lg:w-52', !nextCollapsed);
    aside.classList.toggle('lg:p-1.5', nextCollapsed);
    aside.classList.toggle('lg:p-2', !nextCollapsed);

    header.classList.toggle('justify-center', nextCollapsed);
    header.classList.toggle('justify-between', !nextCollapsed);
    title.classList.toggle('hidden', nextCollapsed);

    if (collapsedLabel) {
        collapsedLabel.classList.toggle('lg:flex', nextCollapsed);
        collapsedLabel.classList.toggle('lg:hidden', !nextCollapsed);
    }

    list.classList.toggle('hidden', nextCollapsed);
    list.classList.toggle('flex', !nextCollapsed);

    if (arrow) {
        arrow.classList.toggle('fa-chevron-left', nextCollapsed);
        arrow.classList.toggle('fa-chevron-right', !nextCollapsed);
    }
}
</script>
