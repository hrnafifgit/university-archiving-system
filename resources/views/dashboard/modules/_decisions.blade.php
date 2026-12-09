@php
    $m = $matrixData['matrices'] ?? [];
    $prefix = $canvasPrefix ?? '';
@endphp

<div id="{{ $containerId ?? 'star1-container-decisions' }}" class="flex flex-col lg:h-full lg:min-h-0 gap-2.5 select-none">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 lg:flex-1 lg:min-h-0 items-stretch">
        <div class="lg:col-span-4 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['gender']['chart_title'] ?? 'إحصائية القرارات حسب السريان'"
                :col-label="$m['gender']['col_label'] ?? 'السريان'"
                :rows="$m['gender']['rows'] ?? []"
                :total="(int) ($m['gender']['total'] ?? 0)"
                :canvas-id="$prefix . 'chart-gender'"
                :circular="true"
            />
        </div>
        <div class="lg:col-span-4 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['payroll']['chart_title'] ?? 'حالة توثيق القرارات بالوثائق'"
                :col-label="$m['payroll']['col_label'] ?? 'التوثيق'"
                :rows="$m['payroll']['rows'] ?? []"
                :total="(int) ($m['payroll']['total'] ?? 0)"
                :canvas-id="$prefix . 'chart-payroll'"
                :circular="true"
            />
        </div>
        <div class="lg:col-span-4 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['academicStatus']['chart_title'] ?? 'توزيع القرارات حسب فئة الكادر'"
                :col-label="$m['academicStatus']['col_label'] ?? 'فئة الكادر'"
                :rows="$m['academicStatus']['rows'] ?? []"
                :total="(int) ($m['academicStatus']['total'] ?? 0)"
                :max-rows="5"
            />
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 lg:flex-1 lg:min-h-0 items-stretch">
        <div class="lg:col-span-5 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['ranks']['chart_title'] ?? 'إحصائية بحسب نوع القرار'"
                :col-label="$m['ranks']['col_label'] ?? 'نوع القرار'"
                :rows="$m['ranks']['rows'] ?? []"
                :total="(int) ($m['ranks']['total'] ?? 0)"
                :canvas-id="$prefix . 'chart-rank'"
                :max-rows="6"
            />
        </div>
        <div class="lg:col-span-4 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['position']['chart_title'] ?? 'إحصائية القرارات حسب السنة'"
                :col-label="$m['position']['col_label'] ?? 'السنة'"
                :rows="$m['position']['rows'] ?? []"
                :total="(int) ($m['position']['total'] ?? 0)"
                :canvas-id="$prefix . 'chart-appointment'"
                :max-rows="6"
            />
        </div>
        <div class="lg:col-span-3 lg:min-h-0">
            <x-dashboard.matrix-panel-card
                :title="$m['qualifications']['chart_title'] ?? 'توزيع القرارات حسب الجهات'"
                :col-label="$m['qualifications']['col_label'] ?? 'الجهة'"
                :rows="$m['qualifications']['rows'] ?? []"
                :total="(int) ($m['qualifications']['total'] ?? 0)"
                :max-rows="6"
            />
        </div>
    </div>
</div>
