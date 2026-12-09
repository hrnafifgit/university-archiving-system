@php
    $m = $matrixData['matrices'] ?? [];
    $prefix = $canvasPrefix ?? '';
    $statusRows = collect($m['gender']['rows'] ?? [])->keyBy('name');
    $totalCR = max(0, (int) ($matrixData['totalStaff'] ?? 0));
    $safeTotal = max(1, $totalCR);

    $stages = [
        ['label' => 'قيد الانتظار', 'count' => (int) ($statusRows->get('قيد الانتظار')['count'] ?? 0), 'bar' => 'bg-[#d97706]'],
        ['label' => 'قيد المراجعة', 'count' => (int) ($statusRows->get('قيد المراجعة')['count'] ?? 0), 'bar' => 'bg-[#0284c7]'],
        ['label' => 'معتمد / منفذ', 'count' => (int) ($statusRows->get('معتمد / منفذ')['count'] ?? 0), 'bar' => 'bg-[#15803d]'],
        ['label' => 'مرفوض', 'count' => (int) ($statusRows->get('مرفوض')['count'] ?? 0), 'bar' => 'bg-[#e11d48]'],
    ];
@endphp

<div id="{{ $containerId ?? 'star1-container-change_requests' }}" class="flex flex-col lg:h-full lg:min-h-0 gap-2.5 select-none">
    <div class="border border-[#dbe3ea] rounded-xl bg-white px-3 py-2 flex flex-wrap items-center justify-between gap-2 shrink-0">
        <span class="text-xs font-extrabold text-slate-800">خط سير الاعتمادات</span>
        <div class="flex-1 min-w-[180px] max-w-md h-2 bg-slate-100 rounded-full overflow-hidden flex">
            @foreach($stages as $st)
                @if($st['count'] > 0)
                    <div class="{{ $st['bar'] }} h-full" style="width: {{ round(($st['count'] / $safeTotal) * 100, 2) }}%" title="{{ $st['label'] }}: {{ $st['count'] }}"></div>
                @endif
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-3 text-[11px] font-semibold text-slate-600">
            @foreach($stages as $st)
                <span>{{ $st['label'] }}: <strong class="font-mono text-slate-900">{{ number_format($st['count']) }}</strong></span>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 lg:flex-1 lg:min-h-0 items-stretch">
        <div class="lg:col-span-6 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['gender']['chart_title'] ?? 'توزيع الطلبات حسب الحالة'"
                :col-label="$m['gender']['col_label'] ?? 'الحالة'"
                :rows="$m['gender']['rows'] ?? []"
                :total="(int) ($m['gender']['total'] ?? 0)"
                :canvas-id="$prefix . 'chart-gender'"
                :circular="true"
            />
        </div>
        <div class="lg:col-span-6 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['ranks']['chart_title'] ?? 'إحصائية بحسب نوع الطلب'"
                :col-label="$m['ranks']['col_label'] ?? 'فئة التعديل'"
                :rows="$m['ranks']['rows'] ?? []"
                :total="(int) ($m['ranks']['total'] ?? 0)"
                :canvas-id="$prefix . 'chart-rank'"
                :max-rows="6"
            />
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 lg:flex-1 lg:min-h-0 items-stretch">
        <div class="lg:col-span-4 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['position']['chart_title'] ?? 'توزيع الطلبات حسب المسار'"
                :col-label="$m['position']['col_label'] ?? 'الجهة المختصة'"
                :rows="$m['position']['rows'] ?? []"
                :total="(int) ($m['position']['total'] ?? 0)"
                :max-rows="5"
            />
        </div>
        <div class="lg:col-span-4 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['qualifications']['chart_title'] ?? 'الطلبات حسب الوحدات'"
                :col-label="$m['qualifications']['col_label'] ?? 'الوحدة'"
                :rows="$m['qualifications']['rows'] ?? []"
                :total="(int) ($m['qualifications']['total'] ?? 0)"
                :max-rows="5"
            />
        </div>
        <div class="lg:col-span-4 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['payroll']['chart_title'] ?? 'توزيع الطلبات حسب القناة'"
                :col-label="$m['payroll']['col_label'] ?? 'القناة'"
                :rows="$m['payroll']['rows'] ?? []"
                :total="(int) ($m['payroll']['total'] ?? 0)"
                :max-rows="5"
            />
        </div>
    </div>
</div>
