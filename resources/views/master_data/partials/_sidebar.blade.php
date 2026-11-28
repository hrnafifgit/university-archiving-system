@php
    $navTabs = [
        ['key' => 'org_units', 'label' => 'الهيكل التنظيمي والكليات', 'icon' => 'fa-solid fa-sitemap', 'count' => ($faculties->count() + ($rootUniv ? 1 : 0))],
        ['key' => 'ranks', 'label' => 'الرتب الأكاديمية', 'icon' => 'fa-solid fa-graduation-cap', 'count' => $ranks->count()],
        ['key' => 'grades', 'label' => 'الدرجات الوظيفية', 'icon' => 'fa-solid fa-layer-group', 'count' => $grades->count()],
        ['key' => 'statuses', 'label' => 'الحالات الوظيفية', 'icon' => 'fa-solid fa-user-check', 'count' => $statuses->count()],
        ['key' => 'job_positions', 'label' => 'المواقف الوظيفية', 'icon' => 'fa-solid fa-briefcase', 'count' => $jobPositions->count()],
        ['key' => 'payroll_statuses', 'label' => 'حالات كشف الراتب', 'icon' => 'fa-solid fa-money-check-dollar', 'count' => $payrollStatuses->count()],
        ['key' => 'doc_types', 'label' => 'أنواع الوثائق', 'icon' => 'fa-solid fa-file-lines', 'count' => $documentTypes->count()],
        ['key' => 'job_titles', 'label' => 'المسميات الوظيفية', 'icon' => 'fa-solid fa-id-badge', 'count' => $jobTitles->count()],
        ['key' => 'decision_types', 'label' => 'أنواع القرارات', 'icon' => 'fa-solid fa-gavel', 'count' => $decisionTypes->count()],
        ['key' => 'universities', 'label' => 'الجامعات المانحة', 'icon' => 'fa-solid fa-building-columns', 'count' => $universities->count()],
        ['key' => 'specializations', 'label' => 'التخصصات العلمية', 'icon' => 'fa-solid fa-microscope', 'count' => $specializations->count()],
        ['key' => 'qualification_levels', 'label' => 'المستويات العلمية', 'icon' => 'fa-solid fa-award', 'count' => $qualificationLevels->count()],
        ['key' => 'countries', 'label' => 'الدول والجنسيات', 'icon' => 'fa-solid fa-earth-americas', 'count' => $countries->count()],
    ];
@endphp

<aside id="md-sidebar"
       data-collapsed="true"
       class="w-full lg:w-12 shrink-0 bg-white rounded-lg border border-slate-200 border-r-3 border-r-gold shadow-xs p-2 lg:p-1.5 lg:h-full lg:overflow-y-auto no-scrollbar select-none transition-all duration-200 flex flex-col gap-1.5 lg:gap-0">

    <!-- محول الأقسام السريع للهواتف والأجهزة اللوحية -->
    <div class="lg:hidden flex items-center gap-2">
        <label for="md-mobile-tab-select" class="text-[11px] font-extrabold text-slate-700 shrink-0 flex items-center gap-1.5">
            <span class="w-1.5 h-1.5 rounded-full bg-gold"></span>
            <span>القسم:</span>
        </label>
        <select id="md-mobile-tab-select" onchange="switchMasterTab(this.value)"
                class="flex-1 bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 text-xs font-bold text-primary focus:border-primary focus:outline-none">
            @foreach($navTabs as $item)
                <option value="{{ $item['key'] }}" {{ $tab === $item['key'] ? 'selected' : '' }}>
                    {{ $item['label'] }} ({{ $item['count'] }})
                </option>
            @endforeach
        </select>
    </div>

    <!-- رأس القائمة وزر الفتح والإغلاق (للديسكتوب) -->
    <div class="hidden lg:flex items-center justify-center px-1 pb-1.5 mb-1 border-b border-gold/25" id="md-sidebar-header">
        <span id="md-sidebar-title" class="lg:hidden text-[11px] font-extrabold text-slate-700 flex items-center gap-1.5 truncate">
            <span class="w-1.5 h-1.5 rounded-full bg-gold"></span>
            أقسام الهيكل والبيانات
        </span>
        <button type="button"
                id="md-sidebar-toggle"
                onclick="toggleMasterSidebar()"
                title="فتح / طي القائمة الجانبية"
                class="w-7 h-7 rounded-md bg-gold/15 hover:bg-gold text-amber-800 hover:text-white border border-gold/40 flex items-center justify-center transition cursor-pointer shrink-0">
            <i id="md-sidebar-arrow" class="fa-solid fa-chevron-left text-[11px]"></i>
        </button>
    </div>

    <!-- روابط الأقسام -->
    <div id="md-sidebar-list" class="hidden lg:flex flex-col gap-0.5">
        @foreach($navTabs as $item)
            @php $active = ($tab === $item['key']); @endphp
            <button type="button"
                    id="md-nav-{{ $item['key'] }}"
                    data-tab-btn="{{ $item['key'] }}"
                    onclick="switchMasterTab('{{ $item['key'] }}')"
                    title="{{ $item['label'] }} ({{ $item['count'] }})"
                    class="group w-full text-right px-2 py-1.5 rounded-md text-xs font-bold flex items-center justify-center lg:justify-center gap-2 transition cursor-pointer {{ $active ? 'bg-primary text-white shadow-2xs ring-1 ring-gold/60' : 'text-slate-700 hover:bg-amber-50/70 hover:text-slate-900' }}">
                <span class="flex items-center gap-2 min-w-0">
                    <i class="{{ $item['icon'] }} w-4 text-center text-xs shrink-0 {{ $active ? 'text-gold' : 'text-slate-500 group-hover:text-gold' }}"></i>
                    <span class="md-sidebar-label hidden truncate">{{ $item['label'] }}</span>
                </span>
                <span class="md-sidebar-count hidden px-1.5 py-0.5 rounded text-[10px] font-mono shrink-0 {{ $active ? 'bg-gold/25 text-gold-light' : 'bg-slate-100 text-slate-600' }}">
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
    const arrow = document.getElementById('md-sidebar-arrow');
    const isCollapsed = aside.getAttribute('data-collapsed') === 'true';
    const nextCollapsed = !isCollapsed;

    aside.setAttribute('data-collapsed', nextCollapsed ? 'true' : 'false');

    aside.classList.toggle('lg:w-12', nextCollapsed);
    aside.classList.toggle('lg:w-56', !nextCollapsed);
    aside.classList.toggle('p-1.5', nextCollapsed);
    aside.classList.toggle('p-2', !nextCollapsed);

    header.classList.toggle('lg:justify-center', nextCollapsed);
    header.classList.toggle('lg:justify-between', !nextCollapsed);
    title.classList.toggle('lg:hidden', nextCollapsed);

    list.classList.toggle('hidden', nextCollapsed);
    list.classList.toggle('flex', !nextCollapsed);

    aside.querySelectorAll('.md-sidebar-label').forEach(el => el.classList.toggle('hidden', nextCollapsed));
    aside.querySelectorAll('.md-sidebar-count').forEach(el => el.classList.toggle('hidden', nextCollapsed));
    aside.querySelectorAll('[data-tab-btn]').forEach(btn => {
        btn.classList.toggle('justify-center', nextCollapsed);
        btn.classList.toggle('lg:justify-center', nextCollapsed);
        btn.classList.toggle('justify-between', !nextCollapsed);
    });

    if (arrow) {
        arrow.classList.toggle('fa-chevron-left', nextCollapsed);
        arrow.classList.toggle('fa-chevron-right', !nextCollapsed);
    }
}
</script>
