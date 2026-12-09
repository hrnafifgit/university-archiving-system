@php
    $cards = $topCards ?? [];
    $panels = $modulePanels ?? [];
    $panelCount = count($panels);
    $cardCount = count($cards);
    $gridColsCount = max(1, $cardCount);
    $isCompactTopRow = $cardCount >= 5;
    $mode = $densityMode ?? ($panelCount >= 3 ? 'executive' : ($panelCount === 2 ? 'balanced' : 'detailed'));

    $chartModulesPayload = collect($panels)->map(function (array $mod) use ($panelCount, $mode): array {
        if ($mode === 'executive') {
            $moduleMatrices = $mod['matrixData']['matrices'] ?? [];
            $execCharts = match ($mod['key']) {
                'employees' => [],
                'reports' => [
                ['canvasId' => 'exec-' . $mod['key'] . '-chart', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#14532d', '#15803d', '#94a3b8'], 'options' => ['cutout' => '72%', 'plugins' => ['legend' => ['display' => false], 'datalabels' => ['display' => false]]]],
                ],
                'archive' => [
                ['canvasId' => 'exec-archive-chart', 'key' => 'academicStatus', 'type' => 'doughnut', 'color' => ['#14532d', '#15803d', '#4ade80', '#a3e635', '#64748b'], 'options' => ['cutout' => '72%', 'plugins' => ['legend' => ['display' => false], 'datalabels' => ['display' => false]]]],
                ],
                'decisions' => [
                    ['canvasId' => 'exec-decisions-chart', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#15803d', '#dc2626', '#94a3b8'], 'options' => ['circumference' => 180, 'rotation' => 270, 'cutout' => '64%', 'plugins' => ['legend' => ['display' => false], 'datalabels' => ['display' => false]]]],
                ],
                'change_requests' => [
                    ['canvasId' => 'exec-change_requests-chart', 'key' => 'gender', 'type' => 'doughnut', 'color' => ['#d97706', '#0284c7', '#15803d', '#dc2626'], 'options' => ['cutout' => '72%', 'plugins' => ['legend' => ['display' => false], 'datalabels' => ['display' => false]]]],
                ],
                'users_roles', 'master_data', 'audit_logs' => [],
                default => [],
            };

            return [
                'key' => $mod['key'],
                'matrices' => $moduleMatrices,
                'charts' => $execCharts,
            ];
        }

        if ($mode === 'balanced') {
            $key = $mod['key'];
            $prefix = $key . '-';
            $m = $mod['matrixData']['matrices'] ?? [];
            $firstKey = array_key_exists('gender', $m) ? 'gender' : array_key_first($m);
            $secondKey = array_key_exists('ranks', $m) ? 'ranks' : (array_key_exists('position', $m) ? 'position' : null);
            $thirdKey = match ($key) {
                'employees', 'reports' => 'payroll',
                'archive' => 'payroll',
                'decisions' => 'position',
                'change_requests' => 'payroll',
                'users_roles' => array_key_exists('position', $m) && $secondKey !== 'position' ? 'position' : null,
                'audit_logs' => 'position',
                default => null,
            };

            $charts = [];
            if ($firstKey) {
                $charts[] = [
                    'canvasId' => $prefix . 'chart-gender',
                    'key' => $firstKey,
                    'type' => 'doughnut',
                    'color' => ['#15803d', '#0284c7', '#0d9488', '#d97706', '#94a3b8'],
                ];
            }
            if ($secondKey) {
                $charts[] = [
                    'canvasId' => $prefix . 'chart-rank',
                    'key' => $secondKey,
                    'type' => 'bar',
                    'color' => ['#14532d', '#0284c7', '#4f46e5', '#0d9488', '#d97706', '#7c3aed', '#64748b'],
                    'options' => $key === 'archive' ? ['indexAxis' => 'y'] : [],
                ];
            }
            if ($thirdKey && array_key_exists($thirdKey, $m)) {
                $isTrend = in_array($key, ['archive', 'decisions', 'audit_logs'], true);
                $charts[] = [
                    'canvasId' => $prefix . 'chart-third',
                    'key' => $thirdKey,
                    'type' => $isTrend ? 'line' : 'bar',
                    'color' => $isTrend ? '#4f46e5' : ['#0284c7', '#15803d', '#d97706', '#4f46e5', '#64748b'],
                    'options' => $isTrend ? ['fill' => true, 'tension' => 0.35] : [],
                ];
            }

            return [
                'key' => $key,
                'matrices' => $m,
                'charts' => $charts,
            ];
        }

        $prefix = $panelCount > 1 ? ($mod['key'] . '-') : '';
        $charts = [];
        if (!empty($mod['chartSpecs'])) {
            foreach ($mod['chartSpecs'] as $spec) {
                $charts[] = [
                    'canvasId' => $prefix . $spec['canvas'],
                    'key' => $spec['key'],
                    'type' => $spec['type'] ?? 'bar',
                    'color' => $spec['color'] ?? '#15803d',
                    'options' => $spec['options'] ?? [],
                ];
            }
        } else {
            foreach ($mod['blocks'] ?? [] as $col) {
                foreach ($col as $blk) {
                    $charts[] = [
                        'canvasId' => $prefix . $blk['canvas'],
                        'key' => $blk['key'],
                        'type' => $blk['chartType'] ?? 'bar',
                        'color' => $blk['chartColor'] ?? '#15803d',
                        'options' => $blk['chartOptions'] ?? [],
                    ];
                }
            }
        }

        return [
            'key' => $mod['key'],
            'matrices' => $mod['matrixData']['matrices'] ?? [],
            'charts' => $charts,
        ];
    })->values()->all();
@endphp

<div class="flex flex-col lg:flex-1 lg:min-h-0 lg:h-full lg:overflow-hidden gap-2.5 pb-2 lg:pb-0">

    {{-- بطاقات المؤشرات السريعة: سطر واحد على سطح المكتب مع تخطيط مكدس عمودياً عند 5+ بطاقات لمنع التزاحم والتداخل --}}
    @if(!empty($cards))
    <div class="shrink-0 print:hidden">
        <div class="dashboard-summary-grid grid {{ $isCompactTopRow ? 'dashboard-summary-compact gap-2' : 'gap-2.5' }}" style="--summary-card-count: {{ $gridColsCount }};">
            @foreach($cards as $card)
                <x-stat-card
                    :label="$card['label']"
                    :value="$card['value']"
                    :subtitle="$card['subtitle'] ?? null"
                    :secondary-label="$card['secondaryLabel'] ?? null"
                    :secondary-value="$card['secondaryValue'] ?? null"
                    :icon="$card['icon']"
                    :icon-bg="$card['iconBg']"
                    :value-class="$card['valueClass']"
                    :href="$card['href'] ?? null"
                    :compact="$isCompactTopRow"
                    data-module-key="{{ $card['moduleKey'] ?? '' }}"
                    class="dashboard-stat-card"
                />
            @endforeach
        </div>
    </div>
    @endif

    {{-- ملء الشاشة بدون سكرول على سطح المكتب لجميع الحالات، مع تمرير طبيعي على الهاتف --}}
    @if($panelCount === 0)
        <div class="bg-white border border-slate-200 rounded-xl p-8 text-center text-slate-600 lg:flex-1 flex flex-col items-center justify-center">
            <i class="fa-solid fa-shield-halved text-2xl text-slate-400 mb-2 block"></i>
            <p class="font-bold text-slate-800">لا توجد إحصائيات متاحة لصلاحياتك الحالية</p>
            <p class="text-xs text-slate-500 mt-1">تُعرض مؤشرات كل وحدة حسب الصلاحيات الممنوحة لدورك أو لحسابك الخاص ضمن نطاقك.</p>
        </div>
    @elseif($mode === 'executive')
        @include('dashboard._executive', ['modulePanels' => $panels, 'dashboardStaffTypes' => $dashboardStaffTypes ?? ['all']])
    @elseif($mode === 'balanced')
        @include('dashboard._balanced', ['modulePanels' => $panels])
    @else
        @php $onlyPanel = $panels[0]; @endphp
        <div class="bg-white lg:flex-1 lg:min-h-0 lg:h-full lg:overflow-hidden flex flex-col print:border-none print:shadow-none print:p-0" data-dashboard-density="detailed">
            @include($onlyPanel['viewPartial'] ?? 'reports.partials._star1_content', [
                'hideScreenHeader' => true,
                'noCardBorders' => false,
                'matrixData' => $onlyPanel['matrixData'] ?? [],
                'customColumns' => $onlyPanel['blocks'] ?? null,
                'canvasPrefix' => '',
                'containerId' => 'star1-container',
            ])
        </div>
    @endif

</div>

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
<script src="{{ asset('vendor/chartjs/chartjs-plugin-datalabels.min.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
<script type="application/json" id="matrices-chart-config">@json(['matrixCode' => 'star1', 'matrices' => $matrixData['matrices'] ?? [], 'modules' => $chartModulesPayload])</script>
@endpush
