@php
    $m = $matrixData['matrices'] ?? [];
    $canvasPrefixVal = $canvasPrefix ?? '';
    $containerIdVal = $containerId ?? 'star1-container';
    $grandTotal = (int) ($m['gender']['total'] ?? $m['ranks']['total'] ?? $m['academicStatus']['total'] ?? 0);

    $columns = $customColumns ?? [
        [
            [
                'key' => 'gender',
                'canvas' => 'chart-gender',
                'defaultLabel' => 'الجنس',
                'defaultTitle' => 'توزيع الكادر حسب الجنس',
                'colW' => 'w-12',
                'chartBox' => 'w-44 h-32 lg:h-36 print:w-28 print:h-20',
                'chartWrap' => 'justify-center',
            ],
            [
                'key' => 'ranks',
                'canvas' => 'chart-rank',
                'defaultLabel' => 'الدرجة الحالية',
                'defaultTitle' => 'توزيع الكادر حسب الدرجة الحالية',
                'colW' => 'w-11',
                'chartBox' => 'w-full flex-1 min-h-[125px] print:h-24',
                'chartWrap' => '',
            ],
            [
                'key' => 'position',
                'canvas' => 'chart-appointment',
                'defaultLabel' => 'الموقف الوظيفي',
                'defaultTitle' => 'توزيع الكادر حسب الموقف الوظيفي',
                'colW' => 'w-11',
                'chartBox' => 'w-full flex-1 min-h-[125px] print:h-24',
                'chartWrap' => '',
            ],
        ],
        [
            [
                'key' => 'payroll',
                'canvas' => 'chart-payroll',
                'defaultLabel' => 'الحالة بكشف الراتب',
                'defaultTitle' => 'توزيع الكادر حسب الحالة بكشف الراتب',
                'colW' => 'w-11',
                'chartBox' => 'w-full flex-1 min-h-[185px] print:h-36',
                'chartWrap' => '',
            ],
            [
                'key' => 'qualifications',
                'canvas' => 'chart-qualification',
                'defaultLabel' => 'المؤهل العلمي',
                'defaultTitle' => 'توزيع الكادر حسب المؤهل العلمي',
                'colW' => 'w-11',
                'chartBox' => 'w-full flex-1 min-h-[185px] print:h-36',
                'chartWrap' => '',
            ],
        ],
        [
            [
                'key' => 'academicStatus',
                'canvas' => 'chart-academic',
                'defaultLabel' => 'الحالة الوظيفية',
                'defaultTitle' => 'توزيع الكادر حسب الحالة الوظيفية',
                'colW' => 'w-11',
                'chartBox' => 'w-full flex-1 min-h-[300px] print:min-h-[260px]',
                'chartWrap' => '',
            ],
        ],
    ];

    $isRoleScopedDashboard = isset($dashboardStaffTypes) && ! isset($customColumns);
    if ($isRoleScopedDashboard) {
        $staffTypes = $dashboardStaffTypes;
        if (! in_array('all', $staffTypes, true) && ! in_array('academic', $staffTypes, true)) {
            $columns = array_map(
                fn ($column) => array_values(array_filter($column, fn ($block) => $block['key'] !== 'ranks')),
                $columns
            );
        }
    }
@endphp

<div id="{{ $containerIdVal }}" class="star1-print-sheet bg-white select-none flex flex-col h-full min-h-0 print:flex-1 print:justify-between print:min-h-0">

    <!-- ترويسة رسمية موحّدة لجامعة إب -->
    <div class="pb-2 mb-2.5 border-b-2 border-primary items-center justify-between gap-3 flex-row print:flex-row {{ ($hideScreenHeader ?? false) ? 'hidden print:flex' : 'flex' }}">
        <div class="flex items-center gap-2 shrink-0 min-w-[165px] print:min-w-[130px]">
            <x-university-logo class="h-11 w-auto print:h-9" imgClass="h-full w-auto object-contain" />
            <div class="text-right leading-tight">
                <div class="text-2xs font-bold text-slate-600 print:text-[7pt]">الجمهورية اليمنية</div>
                <div class="text-xs font-black text-primary print:text-[8.5pt]">جامعة إب</div>
            </div>
        </div>

        <div class="text-center flex-1 min-w-0">
            <h1 class="text-base print:text-[12pt] font-black text-slate-900 leading-tight">
                لوحة المؤشرات الإحصائية الإجمالية لكادر الجامعة
            </h1>
            <p class="text-2xs font-semibold text-slate-500 mt-0.5 print:text-[6.8pt]">
                نيابة الشؤون الأكاديمية — مركز التقارير والإحصائيات
            </p>
        </div>

        <div class="flex flex-col items-end gap-0.5 shrink-0 min-w-[165px] print:min-w-[130px] text-2xs font-mono text-slate-600 print:text-[7pt]">
            <div>التاريخ: <strong class="text-slate-900">{{ date('Y/m/d') }}</strong></div>
            <div>الإجمالي العام: <strong class="text-primary font-black">{{ number_format($grandTotal) }}</strong></div>
        </div>
    </div>

    <!-- شبكة الجداول الستة والمخططات البيانية بتنسيق رسمي موحّد -->
    @php
        $colCount = max(1, count($columns));
        $colSpanCls = match ($colCount) {
            1 => 'col-span-12',
            2 => 'col-span-6',
            default => 'col-span-4',
        };
    @endphp
    <div class="grid grid-cols-12 gap-2.5 flex-1 min-h-0 items-stretch w-full max-w-full">
        @foreach($columns as $colBlocks)
            <div class="{{ $colSpanCls }} flex flex-col gap-2.5 min-h-0 print:justify-between h-full">
                @foreach($colBlocks as $blk)
                    @php
                        $data = $m[$blk['key']] ?? [];
                        $columnLabel = $data['col_label'] ?? $data['header_label'] ?? $blk['defaultLabel'];
                        $chartTitle = $data['chart_title'] ?? $blk['defaultTitle'];
                    @endphp
                    <div class="dashboard-matrix-card bg-white border border-slate-200 rounded-lg p-2.5 flex flex-col flex-1 min-h-0 shadow-2xs">
                        <div class="flex items-center justify-center shrink-0 w-full border-b border-slate-100 pb-1.5 mb-2">
                            <span class="text-xs print:text-[7.5pt] font-extrabold text-slate-800 truncate">{{ $chartTitle }}</span>
                        </div>
                        <div class="flex-1 min-w-0 w-full flex flex-col items-center min-h-0 {{ $blk['chartWrap'] }}">
                            <div class="w-full flex-1 {{ $blk['key'] === 'gender' ? 'min-h-[160px] print:min-h-[110px]' : ($blk['key'] === 'academicStatus' ? 'min-h-[280px] print:min-h-[230px]' : 'min-h-[155px] print:min-h-[120px]') }} relative">
                                <canvas id="{{ $canvasPrefixVal . $blk['canvas'] }}"></canvas>
                            </div>
                        </div>
                        <div class="mt-2 pt-1.5 border-t border-slate-100 flex items-center justify-center shrink-0">
                            <span class="inline-flex items-center gap-1.5 px-3 py-0.5 rounded-full bg-slate-50 text-slate-700 border border-slate-200 text-2xs font-bold">
                                <span>الإجمالي:</span>
                                <strong class="font-mono text-primary font-extrabold">{{ number_format((int) ($data['total'] ?? 0)) }}</strong>
                            </span>
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

</div>
