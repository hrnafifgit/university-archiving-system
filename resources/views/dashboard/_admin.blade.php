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
@endphp

<div class="flex-1 flex flex-col lg:min-h-0 gap-2.5 pb-0">

    {{-- بطاقات المؤشرات السريعة (تظهر على الشاشة وتُخفى عند طباعة star1) --}}
    <div class="shrink-0 print:hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2">
            <div class="bg-white border border-slate-200 rounded-xl px-3 py-2 flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold text-slate-500 truncate">إجمالي الكادر</div>
                    <div class="text-lg font-black font-mono text-slate-900 leading-tight mt-0.5">{{ number_format($totalStaff) }}</div>
                    <div class="text-[10px] text-slate-500 mt-0.5 font-mono">ذكر {{ $maleCount }} · أنثى {{ $femaleCount }}</div>
                </div>
                <span class="w-9 h-9 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-users text-sm"></i>
                </span>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl px-3 py-2 flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold text-slate-500 truncate">أعضاء هيئة التدريس</div>
                    <div class="text-lg font-black font-mono text-slate-900 leading-tight mt-0.5">{{ number_format($ranksTotal) }}</div>
                    <div class="text-[10px] text-slate-500 mt-0.5">المسجلون برتب علمية</div>
                </div>
                <span class="w-9 h-9 rounded-lg bg-sky-500/10 text-sky-700 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-graduation-cap text-sm"></i>
                </span>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl px-3 py-2 flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold text-slate-500 truncate">المستمرون بكشف الراتب</div>
                    <div class="text-lg font-black font-mono text-emerald-700 leading-tight mt-0.5">{{ number_format($activePayroll) }}</div>
                    <div class="text-[10px] text-slate-500 mt-0.5 font-mono">من أصل {{ number_format($payrollTotal) }}</div>
                </div>
                <span class="w-9 h-9 rounded-lg bg-emerald-500/10 text-emerald-700 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-money-check-dollar text-sm"></i>
                </span>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl px-3 py-2 flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-[11px] font-bold text-slate-500 truncate">حملة الدراسات العليا</div>
                    <div class="text-lg font-black font-mono text-amber-700 leading-tight mt-0.5">{{ number_format($postgradCount) }}</div>
                    <div class="text-[10px] text-slate-500 mt-0.5 font-mono">دكتوراه {{ $phdCount }}</div>
                </div>
                <span class="w-9 h-9 rounded-lg bg-gold/15 text-amber-700 flex items-center justify-center shrink-0">
                    <i class="fa-solid fa-award text-sm"></i>
                </span>
            </div>
        </div>
    </div>

    {{-- إحصائيات لوحة المؤشرات المركزية (star1) --}}
    <div class="flex-1 bg-white lg:overflow-auto no-scrollbar lg:min-h-0 flex flex-col print:border-none print:shadow-none print:p-0">
        @include('reports.partials._star1_content', ['hideScreenHeader' => true, 'noCardBorders' => false])
    </div>

</div>

@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
<script src="{{ asset('vendor/chartjs/chartjs-plugin-datalabels.min.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
<script nonce="{{ $cspNonce ?? '' }}">
    (function () {
        let initAttempts = 0;

        function initDashboardStar1Charts() {
            if (typeof Chart === 'undefined') {
                if (initAttempts < 50) {
                    initAttempts++;
                    setTimeout(initDashboardStar1Charts, 50);
                }
                return;
            }

            if (typeof ChartDataLabels !== 'undefined' && !window.__uasChartDataLabelsRegistered) {
                try {
                    Chart.register(ChartDataLabels);
                    window.__uasChartDataLabelsRegistered = true;
                } catch (e) {}
            }

            function safeCreateChart(canvasId, config) {
                const canvas = document.getElementById(canvasId);
                if (!canvas) return null;
                try {
                    const existing = Chart.getChart(canvas);
                    if (existing) existing.destroy();
                } catch (e) {}
                try {
                    return new Chart(canvas, config);
                } catch (e) {
                    return null;
                }
            }

            @include('reports.partials._star1_scripts')
        }

        window.__uasInitDashboardCharts = initDashboardStar1Charts;

        if (!window.__uasDashboardChartsBound) {
            window.__uasDashboardChartsBound = true;
            document.addEventListener('uas:page-load', function () {
                if (typeof window.__uasInitDashboardCharts === 'function') {
                    window.__uasInitDashboardCharts();
                }
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initDashboardStar1Charts, { once: true });
        } else {
            initDashboardStar1Charts();
        }
    })();
</script>
@endpush
