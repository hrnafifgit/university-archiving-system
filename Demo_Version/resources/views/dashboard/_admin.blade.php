@php
    $m = $matrixData['matrices'] ?? [];
    $totalStaff = (int) ($matrixData['totalStaff'] ?? $m['gender']['total'] ?? 0);
    $genderRows = collect($m['gender']['rows'] ?? []);
    $maleCount = (int) ($genderRows->firstWhere('name', 'ذكر')['count'] ?? 0);
    $femaleCount = (int) ($genderRows->firstWhere('name', 'أنثى')['count'] ?? 0);

    $ranksTotal = (int) ($m['ranks']['total'] ?? 0);
    $payrollRows = collect($m['payroll']['rows'] ?? []);
    $activePayroll = (int) ($payrollRows->firstWhere('name', 'مستمر')['count'] ?? 0);
    $payrollTotal = (int) ($m['payroll']['total'] ?? 0);

    $qualRows = collect($m['qualifications']['rows'] ?? []);
    $postgradCount = (int) $qualRows
        ->filter(fn ($r) => str_contains((string) ($r['name'] ?? ''), 'دكتوراه') || str_contains((string) ($r['name'] ?? ''), 'ماجستير'))
        ->sum('count');
    $phdCount = (int) $qualRows
        ->filter(fn ($r) => str_contains((string) ($r['name'] ?? ''), 'دكتوراه'))
        ->sum('count');

    $capChart = function (array $rows, int $limit = 10): array {
        $nonZero = array_values(array_filter($rows, fn ($r) => (int) ($r['count'] ?? 0) > 0));
        if (empty($nonZero)) {
            $nonZero = array_slice($rows, 0, $limit);
        } else {
            usort($nonZero, fn ($a, $b) => ((int) $b['count']) <=> ((int) $a['count']));
            if (count($nonZero) > $limit) {
                $otherSum = array_sum(array_map(fn ($r) => (int) $r['count'], array_slice($nonZero, $limit)));
                $nonZero = array_slice($nonZero, 0, $limit);
                if ($otherSum > 0) {
                    $nonZero[] = ['name' => 'أخرى', 'count' => $otherSum];
                }
            }
        }
        $chartData  = array_map('intval', array_column($nonZero, 'count'));
        $chartTotal = array_sum($chartData);
        return [
            'labels' => array_column($nonZero, 'name'),
            'data'   => $chartData,
            'total'  => $chartTotal,
            // توزيع منحاز (فئة واحدة ≥ 85%): الأعمدة الصغيرة لا تُرى، فيُعرض جدول بدل الرسم
            'skewed' => count($chartData) > 1 && $chartTotal > 0 && (max($chartData) / $chartTotal) >= 0.85,
        ];
    };

    $acadChart    = $capChart($m['academicStatus']['rows'] ?? [], 10);
    $ranksChart   = $capChart($m['ranks']['rows'] ?? [], 10);
    $qualChart    = $capChart($m['qualifications']['rows'] ?? [], 10);
    $payrollChart = $capChart($m['payroll']['rows'] ?? [], 8);
    $genderLabels = $m['gender']['labels'] ?? ['ذكر', 'أنثى'];
    $genderData   = $m['gender']['data'] ?? [$maleCount, $femaleCount];
@endphp

<div class="flex-1 flex flex-col gap-4 pb-4 overflow-y-auto no-scrollbar">

    {{-- 1. بطاقات المؤشرات السريعة (هوية جامعة إب: الأخضر والأبيض) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 shrink-0">
        <div class="bg-white border border-slate-200 rounded-2xl p-4 flex items-center justify-between gap-3 shadow-2xs">
            <div class="min-w-0">
                <div class="text-xs font-bold text-slate-500 truncate">إجمالي الكادر</div>
                <div class="text-2xl font-black font-mono text-slate-900 leading-tight mt-1">{{ number_format($totalStaff) }}</div>
                <div class="text-xs text-slate-500 mt-1 font-mono">ذكر {{ $maleCount }} · أنثى {{ $femaleCount }}</div>
            </div>
            <span class="w-11 h-11 rounded-xl bg-primary-surface text-primary border border-primary/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-users text-base"></i>
            </span>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-4 flex items-center justify-between gap-3 shadow-2xs">
            <div class="min-w-0">
                <div class="text-xs font-bold text-slate-500 truncate">أعضاء هيئة التدريس</div>
                <div class="text-2xl font-black font-mono text-primary leading-tight mt-1">{{ number_format($ranksTotal) }}</div>
                <div class="text-xs text-slate-500 mt-1">المسجلون برتب علمية</div>
            </div>
            <span class="w-11 h-11 rounded-xl bg-primary-surface text-primary border border-primary/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-graduation-cap text-base"></i>
            </span>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-4 flex items-center justify-between gap-3 shadow-2xs">
            <div class="min-w-0">
                <div class="text-xs font-bold text-slate-500 truncate">المستمرون بكشف الراتب</div>
                <div class="text-2xl font-black font-mono text-primary leading-tight mt-1">{{ number_format($activePayroll) }}</div>
                <div class="text-xs text-slate-500 mt-1 font-mono">من أصل {{ number_format($payrollTotal) }}</div>
            </div>
            <span class="w-11 h-11 rounded-xl bg-primary-surface text-primary border border-primary/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-money-check-dollar text-base"></i>
            </span>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-4 flex items-center justify-between gap-3 shadow-2xs">
            <div class="min-w-0">
                <div class="text-xs font-bold text-slate-500 truncate">حملة الدراسات العليا</div>
                <div class="text-2xl font-black font-mono text-primary leading-tight mt-1">{{ number_format($postgradCount) }}</div>
                <div class="text-xs text-slate-500 mt-1 font-mono">دكتوراه {{ $phdCount }}</div>
            </div>
            <span class="w-11 h-11 rounded-xl bg-primary-surface text-primary border border-primary/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-award text-base"></i>
            </span>
        </div>
    </div>

    {{-- بانتظار إجرائي: طلبات التعديل المفتوحة --}}
    @if(($pendingActionCount ?? 0) > 0)
        <div class="bg-white border border-slate-200 rounded-lg shadow-2xs shrink-0">
            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-900">
                    بانتظار إجرائي
                    <span class="text-xs font-semibold text-slate-500">({{ number_format($pendingActionCount) }})</span>
                </h2>
                <a href="{{ route('change_requests.index') }}" class="text-xs font-semibold text-primary hover:underline">عرض الكل</a>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach($pendingActionItems as $pendingItem)
                    <li>
                        <a href="{{ route('change_requests.index') }}" class="flex items-center justify-between gap-3 px-4 py-2.5 hover:bg-slate-50">
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-slate-800 truncate">{{ $pendingItem->employee?->full_name_ar ?? '—' }}</span>
                                <span class="block text-xs text-slate-500">{{ $pendingItem->submitted_at?->format('Y-m-d') }}</span>
                            </span>
                            <span class="badge shrink-0">{{ $pendingItem->status_label }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 2. المخططات البيانية النقية (بدون جداول مكررة وبدون صفوف صفرية) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">

        {{-- الحالة الأكاديمية / الوظيفية --}}
        <div class="lg:col-span-7 bg-white border border-slate-200 rounded-2xl p-5 shadow-2xs flex flex-col">
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-primary-surface text-primary flex items-center justify-center text-sm font-bold">
                        <i class="fa-solid fa-university"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-slate-900">الحالة الوظيفية والشؤون الأكاديمية</h2>
                        <span class="text-xs text-slate-400">أعلى التصنيفات النشطة للكادر</span>
                    </div>
                </div>
                <span class="px-3 py-1 bg-primary-surface text-primary border border-primary/15 rounded-lg text-xs font-bold font-mono">
                    {{ count($acadChart['labels']) }} فئة
                </span>
            </div>
            @if($acadChart['skewed'])
                <x-dist-table :chart="$acadChart" />
            @else
                <div class="relative w-full" style="height: {{ max(260, count($acadChart['labels']) * 36) }}px">
                    <canvas id="dashChartAcad"></canvas>
                </div>
            @endif
        </div>

        {{-- الرتب العلمية --}}
        <div class="lg:col-span-5 bg-white border border-slate-200 rounded-2xl p-5 shadow-2xs flex flex-col">
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-primary-surface text-primary flex items-center justify-center text-sm font-bold">
                        <i class="fa-solid fa-award"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-slate-900">توزيع الرتب العلمية</h2>
                        <span class="text-xs text-slate-400">أستاذ، مشارك، مساعد، مدرس، معيد</span>
                    </div>
                </div>
                <span class="px-3 py-1 bg-primary-surface text-primary border border-primary/15 rounded-lg text-xs font-bold font-mono">
                    إجمالي: {{ $ranksChart['total'] }}
                </span>
            </div>
            @if($ranksChart['skewed'])
                <x-dist-table :chart="$ranksChart" />
            @else
                <div class="relative w-full" style="height: {{ max(260, count($ranksChart['labels']) * 40) }}px">
                    <canvas id="dashChartRanks"></canvas>
                </div>
            @endif
        </div>

    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">

        {{-- توزيع النوع الاجتماعي --}}
        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-2xs flex flex-col justify-between">
            <div class="flex items-center justify-between mb-3 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-primary-surface text-primary flex items-center justify-center text-sm font-bold">
                        <i class="fa-solid fa-venus-mars"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-slate-900">توزيع النوع الاجتماعي</h2>
                        <span class="text-xs text-slate-400">نسبة الذكور والإناث</span>
                    </div>
                </div>
            </div>
            <div class="h-56 relative w-full flex items-center justify-center">
                <canvas id="dashChartGender"></canvas>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 grid grid-cols-2 gap-2 text-center">
                <div class="p-2 rounded-xl bg-primary-surface border border-primary/15">
                    <span class="block text-xs text-slate-500 font-bold">ذكور</span>
                    <span class="text-primary font-black font-mono text-base">{{ $maleCount }}</span>
                </div>
                <div class="p-2 rounded-xl bg-emerald-50/70 border border-emerald-200">
                    <span class="block text-xs text-slate-500 font-bold">إناث</span>
                    <span class="text-emerald-700 font-black font-mono text-base">{{ $femaleCount }}</span>
                </div>
            </div>
        </div>

        {{-- المؤهلات العلمية --}}
        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-2xs flex flex-col">
            <div class="flex items-center justify-between mb-3 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-primary-surface text-primary flex items-center justify-center text-sm font-bold">
                        <i class="fa-solid fa-graduation-cap"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-slate-900">المؤهلات العلمية المعتمدة</h2>
                        <span class="text-xs text-slate-400">دكتوراه، ماجستير، بكالوريوس</span>
                    </div>
                </div>
            </div>
            @if($qualChart['skewed'])
                <x-dist-table :chart="$qualChart" />
            @else
                <div class="relative w-full" style="height: {{ max(250, count($qualChart['labels']) * 34) }}px">
                    <canvas id="dashChartQuals"></canvas>
                </div>
            @endif
        </div>

        {{-- الحالة بكشف الراتب --}}
        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-2xs flex flex-col">
            <div class="flex items-center justify-between mb-3 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-primary-surface text-primary flex items-center justify-center text-sm font-bold">
                        <i class="fa-solid fa-file-invoice-dollar"></i>
                    </div>
                    <div>
                        <h2 class="text-sm font-black text-slate-900">الحالة بكشف الراتب المالي</h2>
                        <span class="text-xs text-slate-400">مطابقة الكادر مع السجلات المالية</span>
                    </div>
                </div>
            </div>
            @if($payrollChart['skewed'])
                <x-dist-table :chart="$payrollChart" />
            @else
                <div class="relative w-full" style="height: {{ max(250, count($payrollChart['labels']) * 34) }}px">
                    <canvas id="dashChartPayroll"></canvas>
                </div>
            @endif
        </div>

    </div>

</div>

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
<script src="{{ asset('vendor/chartjs/chartjs-plugin-datalabels.min.js') }}"></script>
<script>
    (function () {
        let initAttempts = 0;

        function initGreenDashboardCharts() {
            if (typeof Chart === 'undefined') {
                if (initAttempts < 50) {
                    initAttempts++;
                    setTimeout(initGreenDashboardCharts, 50);
                }
                return;
            }

            if (typeof ChartDataLabels !== 'undefined') {
                try { Chart.register(ChartDataLabels); } catch (e) {}
            }

            Chart.defaults.font.family = 'Cairo, sans-serif';
            Chart.defaults.color = '#334155';

            function createHorizBar(canvasId, labels, data, colors) {
                const canvas = document.getElementById(canvasId);
                if (!canvas) return;
                const existing = Chart.getChart(canvas);
                if (existing) existing.destroy();

                new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            data: data,
                            backgroundColor: colors,
                            borderRadius: 6,
                            barPercentage: 0.65,
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        layout: { padding: { left: 28, right: 44 } },
                        plugins: {
                            legend: { display: false },
                            datalabels: {
                                anchor: 'end',
                                align: 'end',
                                offset: 4,
                                clip: false,
                                font: { weight: 'bold', size: 12 },
                                color: '#14532d',
                                formatter: v => v > 0 ? v : ''
                            }
                        },
                        scales: {
                            x: {
                                beginAtZero: true,
                                grace: '12%',
                                grid: { color: '#f1f5f9' },
                                ticks: { font: { size: 11 }, precision: 0 },
                                border: { display: false }
                            },
                            y: {
                                grid: { display: false },
                                ticks: { font: { size: 12, weight: 'bold' }, color: '#1e293b' }
                            }
                        }
                    }
                });
            }

            createHorizBar('dashChartAcad', {!! json_encode($acadChart['labels']) !!}, {!! json_encode($acadChart['data']) !!}, '#14532d');
            createHorizBar('dashChartRanks', {!! json_encode($ranksChart['labels']) !!}, {!! json_encode($ranksChart['data']) !!}, '#15803d');
            createHorizBar('dashChartQuals', {!! json_encode($qualChart['labels']) !!}, {!! json_encode($qualChart['data']) !!}, '#166534');
            createHorizBar('dashChartPayroll', {!! json_encode($payrollChart['labels']) !!}, {!! json_encode($payrollChart['data']) !!}, '#16a34a');

            const gCanvas = document.getElementById('dashChartGender');
            if (gCanvas) {
                const ex = Chart.getChart(gCanvas);
                if (ex) ex.destroy();
                new Chart(gCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: {!! json_encode($genderLabels) !!},
                        datasets: [{
                            data: {!! json_encode($genderData) !!},
                            backgroundColor: ['#14532d', '#16a34a'],
                            borderWidth: 3,
                            borderColor: '#ffffff',
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        cutout: '62%',
                        plugins: {
                            legend: { position: 'bottom', labels: { font: { size: 12, weight: 'bold' } } },
                            datalabels: {
                                color: '#ffffff',
                                font: { weight: 'bold', size: 13 },
                                formatter: v => v > 0 ? v : ''
                            }
                        }
                    }
                });
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initGreenDashboardCharts);
        } else {
            initGreenDashboardCharts();
        }
        window.addEventListener('load', initGreenDashboardCharts);
    })();
</script>
@endpush
