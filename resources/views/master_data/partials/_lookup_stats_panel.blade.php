@php
    $lookupStatsMap = [
        'unit_types' => [
            'title' => 'أنواع الوحدات التنظيمية',
            'total' => ($unitTypes ?? collect())->count(),
            'bars' => ($unitTypes ?? collect())->sortByDesc('organizational_units_count')->take(5)->map(fn ($ut) => ['label' => $ut->type_name_ar, 'value' => (int) ($ut->organizational_units_count ?? 0)])->values()->all(),
        ],
        'ranks' => [
            'title' => 'الرتب الأكاديمية',
            'total' => $ranks->count(),
            'bars' => $ranks->take(5)->map(fn ($r, $i) => ['label' => $r->rank_name_ar, 'value' => max(1, $ranks->count() - $i)])->values()->all(),
        ],
        'grades' => [
            'title' => 'الدرجات الوظيفية',
            'total' => $grades->count(),
            'bars' => $grades->take(5)->map(fn ($g, $i) => ['label' => $g->grade_code . ' — ' . $g->grade_name_ar, 'value' => max(1, $grades->count() - $i)])->values()->all(),
        ],
        'statuses' => [
            'title' => 'الحالات الوظيفية',
            'total' => $statuses->count(),
            'bars' => $statuses->take(5)->map(fn ($s, $i) => ['label' => $s->status_name_ar, 'value' => max(1, $statuses->count() - $i)])->values()->all(),
        ],
        'job_positions' => [
            'title' => 'المواقف الوظيفية',
            'total' => $jobPositions->count(),
            'bars' => $jobPositions->take(5)->map(fn ($p, $i) => ['label' => $p->position_name_ar, 'value' => max(1, $jobPositions->count() - $i)])->values()->all(),
        ],
        'payroll_statuses' => [
            'title' => 'حالات الراتب',
            'total' => $payrollStatuses->count(),
            'bars' => $payrollStatuses->take(5)->map(fn ($p, $i) => ['label' => $p->status_name_ar, 'value' => max(1, $payrollStatuses->count() - $i)])->values()->all(),
        ],
        'doc_types' => [
            'title' => 'أنواع الوثائق',
            'total' => $documentTypes->count(),
            'bars' => $documentTypes->groupBy('applies_to_entity')->map(fn ($g, $k) => ['label' => $k ?: 'عام', 'value' => $g->count()])->values()->take(5)->all(),
        ],
        'job_titles' => [
            'title' => 'المسميات الوظيفية',
            'total' => $jobTitles->count(),
            'bars' => $jobTitles->take(5)->map(fn ($j, $i) => ['label' => $j->title_name_ar, 'value' => max(1, $jobTitles->count() - $i)])->values()->all(),
        ],
        'decision_types' => [
            'title' => 'أنواع القرارات',
            'total' => $decisionTypes->count(),
            'bars' => $decisionTypes->take(5)->map(fn ($d, $i) => ['label' => $d->type_name_ar, 'value' => max(1, $decisionTypes->count() - $i)])->values()->all(),
        ],
        'universities' => [
            'title' => 'الجامعات المانحة',
            'total' => $universities->count(),
            'bars' => $universities->groupBy(fn ($u) => $u->country?->country_name_ar ?? 'غير محدد')->map(fn ($g, $k) => ['label' => $k, 'value' => $g->count()])->sortByDesc('value')->values()->take(5)->all(),
        ],
        'specializations' => [
            'title' => 'التخصصات العلمية',
            'total' => $specializations->count(),
            'bars' => $specializations->groupBy('specialization_type')->map(fn ($g, $k) => ['label' => $k === 'general' ? 'تخصص عام' : 'تخصص دقيق', 'value' => $g->count()])->values()->all(),
        ],
        'qualification_levels' => [
            'title' => 'المستويات العلمية',
            'total' => $qualificationLevels->count(),
            'bars' => $qualificationLevels->take(5)->map(fn ($q, $i) => ['label' => $q->level_name_ar, 'value' => max(1, $qualificationLevels->count() - $i)])->values()->all(),
        ],
        'countries' => [
            'title' => 'الدول والجنسيات',
            'total' => $countries->count(),
            'bars' => $countries->take(5)->map(fn ($c, $i) => ['label' => $c->country_name_ar, 'value' => max(1, $countries->count() - $i)])->values()->all(),
        ],
    ];
    $totalAllLookup = max(1, collect($lookupStatsMap)->sum('total'));
@endphp

<div id="md-lookup-stats-panel"
     class="{{ $tab === 'org_units' ? 'hidden' : '' }} w-full lg:w-72 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-3.5 overflow-y-auto no-scrollbar flex flex-col gap-3 min-h-0 text-xs">
    <div class="pb-2 border-b border-slate-100 flex items-center justify-between gap-2">
        <div class="font-extrabold text-slate-900 text-sm leading-snug min-w-0 truncate" id="mls-title">—</div>
        <button type="button" onclick="toggleLookupStatsPanel()" id="mls-collapse-btn"
                title="طي / توسيع لوحة الإحصائيات"
                class="w-6 h-6 rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-500 hover:text-slate-800 flex items-center justify-center shrink-0 cursor-pointer transition-colors">
            <i id="mls-collapse-icon" class="fa-solid fa-angles-left text-[10px]"></i>
        </button>
    </div>

    <div id="md-lookup-stats-body" class="flex flex-col gap-3">
        <div class="bg-slate-50/70 border border-slate-200/80 rounded-lg p-2.5 flex items-center gap-3">
            <div class="relative w-14 h-14 shrink-0 flex items-center justify-center">
                <svg class="w-14 h-14 -rotate-90" viewBox="0 0 36 36">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="#e2e8f0" stroke-width="3"></circle>
                    <circle id="mls-ring" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-primary transition-[stroke-dashoffset] duration-300" stroke-width="3"
                            stroke-dasharray="97.4" stroke-dashoffset="97.4" stroke-linecap="round"></circle>
                </svg>
                <span id="mls-total" class="absolute font-mono text-xs font-extrabold text-slate-800">0</span>
            </div>
            <div class="flex-1 min-w-0">
                <div class="text-[11px] text-slate-500">إجمالي السجلات المسجلة</div>
                <div class="text-xs font-bold text-slate-800 mt-0.5" id="mls-share-label">0% من المراجع</div>
            </div>
        </div>

        <div class="bg-white border border-slate-200/80 rounded-lg p-2.5 space-y-1.5">
            <div class="text-[11px] font-bold text-slate-700 flex items-center justify-between">
                <span>التوزيع</span>
                <i class="fa-solid fa-chart-bar text-primary text-[10px]"></i>
            </div>
            <div id="mls-bars" class="space-y-1.5"></div>
        </div>
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
window._mdLookupStatsMap = @json($lookupStatsMap);
window._mdLookupTotalAll = {{ $totalAllLookup }};

function applyLookupStatsCollapsedState(collapsed) {
    const panel = document.getElementById('md-lookup-stats-panel');
    const body = document.getElementById('md-lookup-stats-body');
    const titleEl = document.getElementById('mls-title');
    const iconEl = document.getElementById('mls-collapse-icon');
    if (!panel || !body) return;
    body.classList.toggle('hidden', collapsed);
    panel.classList.toggle('lg:w-72', !collapsed);
    panel.classList.toggle('lg:w-auto', collapsed);
    if (titleEl) titleEl.classList.toggle('lg:hidden', collapsed);
    if (iconEl) {
        iconEl.classList.toggle('fa-angles-left', !collapsed);
        iconEl.classList.toggle('fa-angles-right', collapsed);
    }
}

window.toggleLookupStatsPanel = function () {
    let collapsed = false;
    try {
        collapsed = localStorage.getItem('uas_md_stats_collapsed') !== '1';
        localStorage.setItem('uas_md_stats_collapsed', collapsed ? '1' : '0');
    } catch (e) {
        const body = document.getElementById('md-lookup-stats-body');
        collapsed = body ? !body.classList.contains('hidden') : false;
    }
    applyLookupStatsCollapsedState(collapsed);
};

window.updateLookupStatsPanel = function (tabKey) {
    const panel = document.getElementById('md-lookup-stats-panel');
    if (!panel) return;
    if (tabKey === 'org_units') {
        panel.classList.add('hidden');
        return;
    }
    panel.classList.remove('hidden');
    const info = (window._mdLookupStatsMap || {})[tabKey];
    if (!info) return;

    const titleEl = document.getElementById('mls-title');
    const totalEl = document.getElementById('mls-total');
    const shareEl = document.getElementById('mls-share-label');
    const ringEl  = document.getElementById('mls-ring');
    const barsEl  = document.getElementById('mls-bars');

    if (titleEl) titleEl.textContent = info.title || '—';
    if (totalEl) totalEl.textContent = String(info.total ?? 0);

    const pct = Math.min(100, Math.round(((info.total || 0) / Math.max(1, window._mdLookupTotalAll || 1)) * 100));
    if (shareEl) shareEl.textContent = pct + '% من إجمالي المراجع';
    if (ringEl) {
        const circ = 97.4;
        ringEl.style.strokeDashoffset = String(circ - (circ * pct / 100));
    }

    if (barsEl) {
        barsEl.textContent = '';
        const bars = Array.isArray(info.bars) ? info.bars : [];
        const maxVal = Math.max(1, ...bars.map(b => Number(b.value || 0)));
        bars.forEach(b => {
            const valNum = Number(b.value || 0);
            const w = Math.max(0, Math.min(100, Math.round((valNum / maxVal) * 100)));

            const row = document.createElement('div');
            row.className = 'text-[10.5px]';

            const labelRow = document.createElement('div');
            labelRow.className = 'flex items-center justify-between gap-2 text-slate-600 mb-0.5';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'truncate';
            nameSpan.textContent = String(b.label ?? '');

            const valSpan = document.createElement('span');
            valSpan.className = 'font-mono font-bold text-slate-800 shrink-0';
            valSpan.textContent = String(valNum);

            labelRow.appendChild(nameSpan);
            labelRow.appendChild(valSpan);

            const track = document.createElement('div');
            track.className = 'w-full h-1.5 bg-slate-100 rounded-full overflow-hidden';

            const bar = document.createElement('div');
            bar.className = 'h-full bg-primary/80 rounded-full';
            bar.style.width = w + '%';

            track.appendChild(bar);
            row.appendChild(labelRow);
            row.appendChild(track);
            barsEl.appendChild(row);
        });
    }
};

function initLookupStatsPanel() {
    let collapsed = false;
    try {
        collapsed = localStorage.getItem('uas_md_stats_collapsed') === '1';
    } catch (e) {}
    applyLookupStatsCollapsedState(collapsed);
    const params = new URLSearchParams(window.location.search);
    const currentTab = params.get('tab') || @json($tab);
    window.updateLookupStatsPanel(currentTab);
}

if (!window.__uasLookupStatsBound) {
    window.__uasLookupStatsBound = true;
    document.addEventListener('uas:page-load', initLookupStatsPanel);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initLookupStatsPanel, { once: true });
} else {
    initLookupStatsPanel();
}
})();
</script>
