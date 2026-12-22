@php
    $m = $matrixData['matrices'] ?? [];
    $canvasPrefixVal = $canvasPrefix ?? '';
    $containerIdVal = $containerId ?? 'star1-container';
    $star1CardCls = ($noCardBorders ?? false)
        ? 'bg-white p-1.5 flex flex-col'
        : 'bg-white p-1.5 flex flex-col print:flex-1 print:min-h-0';

    $columns = $customColumns ?? [
        [
            [
                'key' => 'gender',
                'canvas' => 'chart-gender',
                'defaultLabel' => 'الجنس',
                'defaultTitle' => 'احصائية عدد الذكور والاناث',
                'headBg' => 'bg-[#244c6b]',
                'rowBg' => 'bg-[#d9e6f2]',
                'cellPad' => 'py-1 px-1.5',
                'colW' => 'w-12',
                'textSize' => 'text-xs lg:text-xs print:text-[8pt]',
                'align' => 'items-center',
                'chartBox' => 'w-40 h-32 sm:w-36 sm:h-28 lg:w-44 lg:h-32 print:w-28 print:h-20',
                'chartWrap' => 'justify-center',
                'chartCardCls' => 'bg-white p-1.5 border border-[#7f7f7f]',
                'titleCls' => 'text-slate-700 mb-1',
                'cardCls' => 'justify-center',
                'tableWrapCls' => '',
                'cellTextCls' => '',
            ],
            [
                'key' => 'ranks',
                'canvas' => 'chart-rank',
                'defaultLabel' => 'الدرجة الحالية',
                'defaultTitle' => 'احصائية بحسب الدرجة الحالية',
                'headBg' => 'bg-[#1c6b82]',
                'rowBg' => 'bg-[#d2ebf2]',
                'cellPad' => 'py-0.5 px-1',
                'colW' => 'w-11',
                'textSize' => 'text-[11px] lg:text-xs print:text-[7.5pt]',
                'align' => 'items-stretch',
                'chartBox' => 'w-full h-44 sm:h-auto sm:flex-1 sm:min-h-[120px] print:h-24',
                'chartWrap' => '',
                'chartCardCls' => 'bg-[#dce6f1] p-1.5 border border-[#7f7f7f]',
                'titleCls' => 'text-slate-700 mb-0.5',
                'cardCls' => 'justify-center',
                'tableWrapCls' => '',
                'cellTextCls' => '',
            ],
            [
                'key' => 'position',
                'canvas' => 'chart-appointment',
                'defaultLabel' => 'الموقف الوظيفي',
                'defaultTitle' => 'احصائية بحسب الموقف الوظيفي',
                'headBg' => 'bg-[#5c467d]',
                'rowBg' => 'bg-[#e4ddf0]',
                'cellPad' => 'py-0.5 px-1',
                'colW' => 'w-11',
                'textSize' => 'text-[11px] lg:text-xs print:text-[7.5pt]',
                'align' => 'items-stretch',
                'chartBox' => 'w-full h-44 sm:h-auto sm:flex-1 sm:min-h-[120px] print:h-24',
                'chartWrap' => '',
                'chartCardCls' => 'bg-[#e7e6e6] p-1.5 border border-[#7f7f7f]',
                'titleCls' => 'text-slate-700 mb-0.5',
                'cardCls' => 'justify-center',
                'tableWrapCls' => '',
                'cellTextCls' => '',
            ],
        ],
        [
            [
                'key' => 'payroll',
                'canvas' => 'chart-payroll',
                'defaultLabel' => 'الحالة بكشف الراتب',
                'defaultTitle' => 'احصائية بحسب الحالة ك راتب',
                'headBg' => 'bg-[#4d6637]',
                'rowBg' => 'bg-[#c8deb3]',
                'cellPad' => 'py-0.5 px-1',
                'colW' => 'w-11',
                'textSize' => 'text-[11px] lg:text-xs print:text-[7.5pt]',
                'align' => 'items-stretch',
                'chartBox' => 'w-full h-48 sm:h-auto sm:flex-1 sm:min-h-[180px] print:h-36',
                'chartWrap' => '',
                'chartCardCls' => 'bg-[#c5e0b4] p-1.5 border border-[#7f7f7f]',
                'titleCls' => 'text-slate-800 mb-0.5',
                'cardCls' => 'justify-center',
                'tableWrapCls' => '',
                'cellTextCls' => '',
            ],
            [
                'key' => 'qualifications',
                'canvas' => 'chart-qualification',
                'defaultLabel' => 'المؤهل العلمي',
                'defaultTitle' => 'احصائية بحسب المؤهل العلمي',
                'headBg' => 'bg-[#6b582b]',
                'rowBg' => 'bg-[#ded0ae]',
                'cellPad' => 'py-0.5 px-1',
                'colW' => 'w-11',
                'textSize' => 'text-[11px] lg:text-xs print:text-[7.5pt]',
                'align' => 'items-stretch',
                'chartBox' => 'w-full h-48 sm:h-auto sm:flex-1 sm:min-h-[180px] print:h-36',
                'chartWrap' => '',
                'chartCardCls' => 'bg-[#ded0ae] p-1.5 border border-[#7f7f7f]',
                'titleCls' => 'text-slate-800 mb-0.5',
                'cardCls' => 'justify-center',
                'tableWrapCls' => '',
                'cellTextCls' => '',
            ],
        ],
        [
            [
                'key' => 'academicStatus',
                'canvas' => 'chart-academic',
                'defaultLabel' => 'الحالة الوظيفية',
                'defaultTitle' => 'توزيع الكادر حسب الحالة الوظيفية',
                'headBg' => 'bg-[#783636]',
                'rowBg' => 'bg-[#f0d8d8]',
                'cellPad' => 'py-0.5 px-1',
                'colW' => 'w-10',
                'textSize' => 'text-[11px] lg:text-[11px] print:text-[7pt]',
                'align' => 'items-stretch',
                'chartBox' => 'w-full h-64 sm:h-auto sm:flex-1 sm:min-h-[300px] print:min-h-[260px]',
                'chartWrap' => '',
                'chartCardCls' => 'bg-[#f2f2f2] p-1.5 border border-[#7f7f7f] sm:justify-between',
                'titleCls' => 'text-slate-800 mb-0.5',
                'cardCls' => 'lg:justify-between',
                'tableWrapCls' => 'flex flex-col sm:justify-between sm:h-full print:h-full',
                'cellTextCls' => 'text-[11px] lg:text-[11px] print:text-[6.5pt]',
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

<div id="{{ $containerIdVal }}" class="star1-print-sheet bg-white select-none flex flex-col lg:h-full lg:min-h-0 print:flex-1 print:justify-between print:min-h-0">

    <!-- ترويسة لوحة star1 المطابقة للملف: الشعار على اليمين والعنوان المركزي فقط -->
    <div class="pb-1.5 mb-1.5 items-center justify-between gap-2 flex-row print:flex-row {{ ($hideScreenHeader ?? false) ? 'hidden print:flex' : 'flex' }}">
        <div class="flex items-center justify-start shrink-0">
            <x-university-logo class="h-12 w-auto max-w-[170px] print:h-10 print:max-w-[140px]" imgClass="h-full w-auto object-contain" />
        </div>

        <h1 class="text-base sm:text-lg print:text-[15pt] font-black text-black tracking-wide leading-tight text-center flex-1">
            احصائيات اجمالية ومخططات بيانية
        </h1>

        <div class="w-[140px] sm:w-[170px] print:w-[140px] shrink-0"></div>
    </div>

    <!-- شبكة الجداول الستة والمخططات البيانية -->
    @php
        $colCount = max(1, count($columns));
        $colSpanCls = match ($colCount) {
            1 => 'lg:col-span-12 print:col-span-12',
            2 => 'lg:col-span-6 print:col-span-6',
            default => 'lg:col-span-4 print:col-span-4',
        };
    @endphp
    <div class="grid grid-cols-1 lg:grid-cols-12 print:grid-cols-12 gap-2.5 lg:gap-2.5 lg:flex-1 lg:min-h-0 print:flex-1 print:min-h-0 items-stretch w-full max-w-full">
        @foreach($columns as $colBlocks)
            <div class="{{ $colSpanCls }} flex flex-col gap-2.5 lg:gap-2.5 lg:min-h-0 print:justify-between print:min-h-0 h-full">
                @foreach($colBlocks as $blk)
                    @php
                        $data = $m[$blk['key']] ?? [];
                        $columnLabel = $data['col_label'] ?? $data['header_label'] ?? $blk['defaultLabel'];
                        $chartTitle = $data['chart_title'] ?? $blk['defaultTitle'];
                    @endphp
                    <div class="{{ $star1CardCls }} {{ $blk['cardCls'] }} dashboard-matrix-card flex-1 lg:min-h-0">
                        <div class="flex flex-col sm:flex-row print:flex-row {{ $blk['align'] }} sm:justify-between gap-2.5 sm:gap-2 lg:flex-1 lg:min-h-0 print:h-full">
                            <div class="w-full sm:w-[44%] print:w-[44%] shrink-0 min-w-0 {{ $blk['tableWrapCls'] }}">
                                <table class="dashboard-matrix-table w-full table-fixed text-center {{ $blk['textSize'] }} border border-black border-collapse">
                                    <thead class="{{ $blk['headBg'] }} text-white font-bold">
                                        <tr>
                                            <th class="py-1 px-1.5 border border-black {{ $blk['colW'] }}">العدد</th>
                                            <th class="py-1 px-1.5 border border-black">{{ $columnLabel }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($data['rows'] ?? [] as $row)
                                            <tr class="{{ $blk['rowBg'] }} font-bold text-black">
                                                <td class="{{ $blk['cellPad'] }} border border-black font-mono {{ $blk['textSize'] }}">{{ $row['count'] }}</td>
                                                <td class="{{ $blk['cellPad'] }} border border-black truncate {{ $blk['cellTextCls'] }}" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                            </tr>
                                        @endforeach
                                        <tr class="{{ $blk['headBg'] }} text-white font-bold">
                                            <td class="py-1 px-1 border border-black font-mono {{ $blk['textSize'] }}">{{ $data['total'] ?? 0 }}</td>
                                            <td class="py-1 px-1 border border-black">اجمالي</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="w-full sm:flex-1 print:flex-1 min-w-0 flex flex-col items-center lg:min-h-0 print:h-full {{ $blk['chartWrap'] }} {{ $blk['chartCardCls'] }}">
                                <span class="text-xs lg:text-xs print:text-[7.5pt] font-bold {{ $blk['titleCls'] }} text-center shrink-0">{{ $chartTitle }}</span>
                                <div class="{{ $blk['chartBox'] }} relative">
                                    <canvas id="{{ $canvasPrefixVal . $blk['canvas'] }}"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

</div>
