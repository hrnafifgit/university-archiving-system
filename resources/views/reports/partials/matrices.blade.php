@php
    $matrixTotalCols = count($matrixData['columns'] ?? []) + 2;
    $isWideScrollMatrix = ! in_array($matrixCode, ['star1', 'star2', 'eh1'], true) && $matrixTotalCols > 14;
@endphp
        <div class="flex-1 flex flex-col min-h-0 w-full max-w-full overflow-hidden bg-[#c9d3db] rounded-xs border border-slate-300 md:bg-white md:border-none md:rounded-none print:bg-white print:border-none print:rounded-none">
            <!-- محتوى المصفوفة المحددة: عرض كامل طبيعي على الكمبيوتر، وتحجيم زوم مطابق للكمبيوتر على الهاتف -->
            <div id="report-preview-container"
                 data-allow-zoom="true"
                 dir="ltr"
                 class="matrices-preview-container {{ $matrixCode === 'star1' ? 'is-star1-container' : '' }} isolate block print:!block flex-1 overflow-auto md:no-scrollbar min-h-0 relative p-2 sm:p-3 print:p-0 print:overflow-visible w-full max-w-full"
                 style="contain: layout paint; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; touch-action: pan-x pan-y;">
                <div id="a4-zoom-sizer">
                <div id="a4-paper" dir="rtl" class="report-sheet-canvas matrices-desktop-sheet matrices-desktop-native a4-landscape-sheet {{ $matrixCode === 'eh1' ? 'a4-landscape-eh1' : ($isWideScrollMatrix ? 'a4-landscape-fluid' : '') }} bg-white border border-slate-300 shadow-lg p-3 md:border-none md:shadow-none md:p-0 print:border-none print:shadow-none print:p-0 print:w-full print:min-w-0 shrink-0">
                    
                    {{-- 1. لوحة المؤشرات والمخططات البيانية star1 (مطابقة للواجهة الرئيسية والإكسل 1:1) --}}
                    @if($matrixCode === 'star1')
                        @include('reports.partials._star1_content')
                    @elseif($matrixCode === 'star2')
                        @include('reports.partials._star2_content')
                    @else
                        <!-- =================== الصفحة الأولى: ورقة الجدول الإحصائي A4 كاملة بالعرض =================== -->
                        <div id="matrix-table-container" class="print-table-sheet {{ $matrixCode === 'eh1' ? 'eh1-print-sheet' : '' }}">
                            <!-- ترويسة التقرير الرسمية لصفحة الجدول المطابقة للإكسل 1:1 -->
                            <x-report-print-header title="احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب {{ $matrixData['colHeader'] }}">
                                <x-slot:meta>
                                    <p class="text-2xs font-mono text-slate-500 mt-0.5">رمز المصفوفة المرجعية: <strong class="text-primary font-bold">{{ strtoupper($matrixCode) }}</strong> | التاريخ: <strong>{{ date('Y/m/d') }}م</strong></p>
                                </x-slot:meta>
                                <x-slot:right>
                                    <div class="flex items-center gap-2">
                                        <span class="bg-white border-2 border-black px-3 py-0.5 text-xs font-black shadow-2xs print:px-2.5 print:py-0 print:text-compact">
                                            مستمر
                                        </span>
                                    </div>
                                </x-slot:right>
                            </x-report-print-header>

                            <!-- هيكلية الهاتف: أُخفيت لتُعرض كافة المصفوفات بنفس نمط الكمبيوتر مع تحجيم الزوم تلقائياً -->
                            <div class="hidden print:hidden space-y-2.5 mb-3">
                                <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-2xs text-xs">
                                    <div class="flex items-center justify-between font-black text-slate-900 border-b border-slate-100 pb-2 mb-2">
                                        <span>الإجمالي العام</span>
                                        <span class="px-2 py-0.5 rounded-md bg-primary text-white font-mono">{{ $matrixData['grandTotal'] }}</span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-1.5 text-compact">
                                        @foreach($matrixData['columns'] as $col)
                                            @php $cTotal = $matrixData['colTotals'][$col] ?? 0; @endphp
                                            <div class="bg-slate-50/80 border border-slate-100 rounded-lg px-2 py-1.5 flex items-center justify-between gap-1">
                                                <span class="font-semibold text-slate-600 truncate">{{ $col }}</span>
                                                <strong class="font-mono text-slate-900">{{ $cTotal }}</strong>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>

                                @foreach($matrixData['faculties'] as $f)
                                    @php
                                        $fName = is_object($f) ? $f->unit_name_ar : (string)$f;
                                        $rTotal = $matrixData['rowTotals'][$fName] ?? 0;
                                    @endphp
                                    <div class="border border-slate-200 rounded-xl bg-white p-3 shadow-2xs text-xs">
                                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2 mb-2">
                                            <span class="font-extrabold text-slate-900">{{ $fName }}</span>
                                            <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-primary font-mono font-black text-compact shrink-0">{{ $rTotal }}</span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-1.5 text-compact">
                                            @foreach($matrixData['columns'] as $col)
                                                @php $val = $matrixData['matrix'][$fName][$col] ?? 0; @endphp
                                                <div class="rounded-lg border px-2 py-1.5 flex items-center justify-between gap-1 {{ $val > 0 ? 'bg-slate-50 border-slate-200 text-slate-900' : 'bg-slate-50/40 border-slate-100 text-slate-400' }}">
                                                    <span class="truncate">{{ $col }}</span>
                                                    <strong class="font-mono {{ $val > 0 ? 'text-slate-900 font-black' : '' }}">{{ (int) $val === 0 ? '-' : $val }}</strong>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <!-- 1. جدول المصفوفة الشبكي المعتمد لكافة الشاشات والطباعة 1:1 -->
                            <div class="block print:block md:overflow-x-auto md:no-scrollbar print:overflow-visible pb-1 print:pb-0 w-full">
                                <table class="w-full text-right text-xs border-collapse border border-black shadow-2xs matrix-table {{ $matrixCode === 'eh1' ? 'matrix-table-eh1' : '' }}">
                                    <thead>
                                        <tr>
                                            <!-- العمود الأول من اليمين: رأس مشترك للتصنيف والجهة -->
                                            <th class="p-1.5 border border-black bg-[#fce4d6] text-black font-black text-center {{ $matrixCode === 'eh1' ? 'eh1-corner-th' : 'min-w-[190px] print:min-w-0 print:py-1' }}">
                                                <div class="text-2xs-plus font-black print:text-2xs">{{ $matrixData['colHeader'] }}</div>
                                                <div class="border-t border-black my-0.5"></div>
                                                <div class="text-2xs-plus font-black print:text-2xs">{{ $matrixData['rowHeader'] }}</div>
                                            </th>

                                            <!-- أعمدة التصنيفات باللون البيج الأصلي للإكسل #fce4d6 -->
                                            @foreach($matrixData['columns'] as $col)
                                                @if($matrixCode === 'eh1')
                                                    <th class="border border-black bg-[#fce4d6] text-black font-black text-center eh1-col-th" title="{{ $col }}">
                                                        <span class="eh1-vlabel">{{ $col }}</span>
                                                    </th>
                                                @else
                                                    <th class="p-1.5 border border-black bg-[#fce4d6] text-black font-black text-center text-xs print:text-2xs print:py-1 min-w-[65px] print:min-w-0">
                                                        {{ $col }}
                                                    </th>
                                                @endif
                                            @endforeach

                                            <!-- عمود الإجمالي على أقصى اليسار باللون الأزرق الفاتح #d9e1f2 -->
                                            @if($matrixCode === 'eh1')
                                                <th class="border border-black bg-[#d9e1f2] text-black font-black text-center eh1-total-th" title="الإجمالي">
                                                    <span class="eh1-vlabel">الإجمالي</span>
                                                </th>
                                            @else
                                                <th class="p-1.5 border border-black bg-[#d9e1f2] text-black font-black text-center text-xs print:text-2xs print:py-1 min-w-[70px] print:min-w-0">
                                                    الإجمالي
                                                </th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($matrixData['faculties'] as $f)
                                            @php
                                                $fName = is_object($f) ? $f->unit_name_ar : (string)$f;
                                                $rTotal = $matrixData['rowTotals'][$fName] ?? 0;
                                            @endphp
                                            <tr class="hover:bg-amber-50/40">
                                                <!-- اسم الكلية / المركز -->
                                                <td class="p-1 px-2.5 border border-black font-bold text-black text-right text-xs print:text-micro-plus print:py-0.5 bg-white">
                                                    {{ $fName }}
                                                </td>

                                                <!-- خلايا البيانات المتوافقة مع الإكسل -->
                                                @foreach($matrixData['columns'] as $col)
                                                    @php $val = $matrixData['matrix'][$fName][$col] ?? 0; @endphp
                                                    <td class="p-1 border border-black text-center font-mono font-black text-xs print:text-micro-plus print:py-0.5 bg-white text-black">
                                                        {{ (int) $val === 0 ? '-' : $val }}
                                                    </td>
                                                @endforeach

                                                <!-- إجمالي الصف باللون الأزرق الفاتح #d9e1f2 -->
                                                <td class="p-1 border border-black text-center font-mono font-black text-xs print:text-micro-plus print:py-0.5 bg-[#d9e1f2] text-black">
                                                    {{ $rTotal }}
                                                </td>
                                            </tr>
                                        @endforeach

                                        <!-- سطر الإجمالي العام في قاع الجدول باللون الأزرق الفاتح #d9e1f2 كاملاً -->
                                        <tr class="bg-[#d9e1f2] font-black text-black border-t-2 border-black">
                                            <td class="p-1.5 px-2.5 border border-black text-center font-black text-xs print:text-2xs print:py-1 bg-[#d9e1f2] text-black">
                                                الإجمالي العام
                                            </td>
                                            @foreach($matrixData['columns'] as $col)
                                                @php $cTotal = $matrixData['colTotals'][$col] ?? 0; @endphp
                                                <td class="p-1.5 border border-black text-center font-mono font-black text-xs print:text-2xs print:py-1 bg-[#d9e1f2] text-black">
                                                    {{ $cTotal }}
                                                </td>
                                            @endforeach
                                            <td class="p-1.5 border border-black text-center font-mono font-black text-sm print:text-compact bg-[#d9e1f2] text-black">
                                                {{ $matrixData['grandTotal'] }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- تذييل التوقيعات لصفحة الجدول عند الطباعة -->
                            <div class="mt-4 pt-2 border-t border-slate-400 grid grid-cols-3 gap-4 text-center text-2xs font-bold select-none print:mt-3 print:pt-1.5">
                                <div class="space-y-4 print:space-y-3">
                                    <p>إعداد / أخصائي الإحصاء</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                                <div class="space-y-4 print:space-y-3">
                                    <p>مدير عام الشؤون الأكاديمية</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                                <div class="space-y-4 print:space-y-3">
                                    <p>رئيس الجامعة / نائب رئيس الجامعة</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                            </div>
                        </div>

                        <!-- =================== الصفحة الثانية: ورقة الرسم البياني A4 منفصلة بالعرض =================== -->
                        <div id="matrix-chart-container" class="print-chart-sheet mt-6 pt-4 border-t border-slate-200 print:mt-0 print:pt-0 print:border-none">
                            
                            <!-- ترويسة التقرير الرسمية لصفحة المخطط البياني في الطباعة -->
                            <div class="border-b-2 border-slate-700 pb-2 mb-3 hidden print:flex items-center justify-between select-none print:pb-1.5 print:mb-2">
                                <div class="flex items-center gap-2.5">
                                    <x-university-logo class="w-12 h-12 print:w-11 print:h-11" />
                                    <div class="text-right">
                                        <div class="text-2xs font-bold text-slate-700 leading-tight">الجمهورية اليمنية</div>
                                        <div class="text-xs font-black text-primary leading-tight">جامعة إب</div>
                                        <div class="text-micro-plus font-bold text-slate-500 leading-tight">نيابة الشؤون الأكاديمية</div>
                                    </div>
                                </div>
                                <div class="text-center flex-1">
                                    <h2 class="text-sm font-black text-slate-900 leading-tight">
                                        المخطط البياني لإحصائية أعضاء هيئة التدريس بالكليات والمراكز بحسب {{ $matrixData['colHeader'] }}
                                    </h2>
                                    <p class="text-2xs font-mono text-slate-500 mt-0.5">رمز المصفوفة المرجعية: <strong class="text-primary font-bold">{{ strtoupper($matrixCode) }}</strong> | التاريخ: <strong>{{ date('Y/m/d') }}م</strong></p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="bg-white border-2 border-black px-3 py-0.5 text-xs font-black">مستمر</span>
                                </div>
                            </div>

                            <div class="bg-white p-1 sm:p-2 print:p-0">
                                <h3 class="text-sm font-black text-slate-900 text-center mb-2 print:hidden">
                                    رسم بياني لاعداد اعضاء هيئة التدريس بالكليات والمراكز بحسب {{ $matrixData['colHeader'] }}
                                </h3>
                                <div class="relative h-[460px] print:h-[135mm] w-full">
                                    <canvas id="chart-matrix-clustered"></canvas>
                                </div>
                            </div>

                            <!-- تذييل التوقيعات لصفحة الرسم البياني عند الطباعة -->
                            <div class="mt-4 pt-2 border-t border-slate-400 grid grid-cols-3 gap-4 text-center text-2xs font-bold select-none print:mt-3 print:pt-1.5">
                                <div class="space-y-4 print:space-y-3">
                                    <p>إعداد / أخصائي الإحصاء</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                                <div class="space-y-4 print:space-y-3">
                                    <p>مدير عام الشؤون الأكاديمية</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                                <div class="space-y-4 print:space-y-3">
                                    <p>رئيس الجامعة / نائب رئيس الجامعة</p>
                                    <p class="text-slate-400 font-mono">........................</p>
                                </div>
                            </div>
                        </div>
                    @endif

                </div>
                </div>
            </div>

        </div>
{{-- تكامل مكتبة Chart.js (محملة مركزياً في layouts.app) وإضافة DataLabels لكافة تقارير المصفوفات (star1 و eh1 إلى eh8) --}}
@if($reportType === 'matrices')
    <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
    <script src="{{ asset('vendor/chartjs/chartjs-plugin-datalabels.min.js') }}" nonce="{{ $cspNonce ?? '' }}"></script>
    @php
        $matricesChartConfig = [
            'matrixCode' => $matrixCode,
            'matrices' => $matrixData['matrices'] ?? [],
            'chartLabels' => $matrixData['chartLabels'] ?? [],
            'chartDatasets' => $matrixData['chartDatasets'] ?? [],
        ];
    @endphp
    <script type="application/json" id="matrices-chart-config">@json($matricesChartConfig)</script>
@endif
