@php
    $navTabs = [
        ['key' => 'org_units',            'label' => 'الهيكل التنظيمي', 'icon' => 'fa-sitemap',         'count' => $lookupCounts['org_units'] ?? 0],
        ['key' => 'unit_types',           'label' => 'أنواع الوحدات', 'icon' => 'fa-tags',            'count' => $lookupCounts['unit_types'] ?? 0],
        ['key' => 'ranks',                'label' => 'الرتب الأكاديمية', 'icon' => 'fa-award',           'count' => $lookupCounts['ranks'] ?? 0],
        ['key' => 'grades',               'label' => 'الدرجات الوظيفية', 'icon' => 'fa-briefcase',       'count' => $lookupCounts['grades'] ?? 0],
        ['key' => 'statuses',             'label' => 'الوضع الحالي', 'icon' => 'fa-user-check',      'count' => $lookupCounts['statuses'] ?? 0],
        ['key' => 'job_positions',        'label' => 'المواقف الوظيفية', 'icon' => 'fa-user-tie',        'count' => $lookupCounts['job_positions'] ?? 0],
        ['key' => 'doc_types',            'label' => 'أنواع الوثائق', 'icon' => 'fa-file-lines',      'count' => $lookupCounts['doc_types'] ?? 0],
        ['key' => 'job_titles',           'label' => 'المسميات الوظيفية', 'icon' => 'fa-id-badge',        'count' => $lookupCounts['job_titles'] ?? 0],
        ['key' => 'decision_types',       'label' => 'أنواع القرارات', 'icon' => 'fa-gavel',           'count' => $lookupCounts['decision_types'] ?? 0],
        ['key' => 'specializations',      'label' => 'التخصصات العلمية', 'icon' => 'fa-flask',           'count' => $lookupCounts['specializations'] ?? 0],
        ['key' => 'qualification_levels', 'label' => 'المستويات العلمية', 'icon' => 'fa-graduation-cap',  'count' => $lookupCounts['qualification_levels'] ?? 0],
        ['key' => 'qualification_grades', 'label' => 'التقديرات العلمية', 'icon' => 'fa-star-half-stroke', 'count' => $lookupCounts['qualification_grades'] ?? 0],
        ['key' => 'countries',            'label' => 'الجامعات والدول', 'icon' => 'fa-earth-americas', 'count' => ($lookupCounts['universities'] ?? 0) + ($lookupCounts['countries'] ?? 0)],
        ['key' => 'governorates',         'label' => 'المحافظات', 'icon' => 'fa-location-dot', 'count' => $lookupCounts['governorates'] ?? 0],
        ['key' => 'appointing_authorities', 'label' => 'الجهات المعين بها', 'icon' => 'fa-building-user', 'count' => $lookupCounts['appointing_authorities'] ?? 0],
    ];
@endphp

<aside id="md-sidebar"
       class="w-full lg:w-64 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-2 lg:h-full flex flex-col select-none">
    <div class="lg:hidden flex items-center gap-2">
        <label for="md-mobile-tab-select" class="text-xs font-bold text-slate-600 shrink-0">القسم:</label>
        <select id="md-mobile-tab-select" onchange="switchMasterTab(this.value)"
                class="flex-1 bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
            @foreach($navTabs as $item)
                <option value="{{ $item['key'] }}" data-lookup-option="{{ $item['key'] }}" data-lookup-label="{{ $item['label'] }}" {{ $tab === $item['key'] ? 'selected' : '' }}>
                    {{ $item['label'] }} ({{ $item['count'] }})
                </option>
            @endforeach
        </select>
    </div>
    <div id="md-sidebar-list" class="hidden lg:flex flex-col gap-0.5 flex-1 overflow-y-auto no-scrollbar">
        @foreach($navTabs as $item)
            @php $active = ($tab === $item['key']); @endphp
            <x-button type="button"
                    variant="plain"
                    size="none"
                    id="md-nav-{{ $item['key'] }}"
                    data-tab-btn="{{ $item['key'] }}"
                    data-tab-label="{{ $item['label'] }}"
                    onclick="switchMasterTab('{{ $item['key'] }}')"
                    class="w-full shrink-0 whitespace-nowrap text-right px-2.5 py-1.5 rounded-md text-xs font-semibold justify-between gap-2 {{ $active ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
                <span class="flex flex-1 items-center gap-2 min-w-0">
                    <i class="fa-solid {{ $item['icon'] }} text-compact w-4 text-center shrink-0 opacity-80"></i>
                    <span class="flex-1 min-w-0 truncate text-right">{{ $item['label'] }}</span>
                </span>
                <span data-lookup-count="{{ $item['key'] }}" class="md-sidebar-count w-8 px-1.5 py-0.5 rounded text-2xs font-mono text-center shrink-0 {{ $active ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                    {{ $item['count'] }}
                </span>
            </x-button>
        @endforeach
    </div>
</aside>
