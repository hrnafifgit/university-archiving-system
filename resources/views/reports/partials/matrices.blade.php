        <div class="flex-1 bg-white border border-slate-300 shadow-xs flex flex-col min-h-0 rounded-xs w-full max-w-full overflow-hidden">
            
            <!-- شريط التبديل السريع للمصفوفات والمؤشرات (قائمة اختيار للهاتف + شريط أزرار للديسكتوب) -->
            <div class="p-1.5 px-2 border-b border-slate-300 bg-slate-50 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center justify-between gap-1.5 print:hidden select-none shrink-0 w-full max-w-full">
                
                <!-- محول المصفوفات للهواتف بدون شريط تمرير أفقي مزدحم -->
                <div class="sm:hidden flex items-center gap-1.5 w-full">
                    <label for="mobile-matrix-select" class="text-[11px] font-bold text-slate-700 shrink-0">المصفوفة:</label>
                    <select id="mobile-matrix-select" onchange="window.navigateReportsWorkspace ? window.navigateReportsWorkspace(this.value) : (window.location.href = this.value)"
                            class="flex-1 bg-white border border-slate-300 rounded px-2 py-1 text-xs font-bold text-primary focus:border-primary focus:outline-none">
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'star1']) }}" {{ $matrixCode === 'star1' ? 'selected' : '' }}>لوحة المؤشرات المركزية (star1)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh1']) }}" {{ $matrixCode === 'eh1' ? 'selected' : '' }}>حسب القسم (eh1)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh2']) }}" {{ $matrixCode === 'eh2' ? 'selected' : '' }}>حالة الراتب (eh2)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh3']) }}" {{ $matrixCode === 'eh3' ? 'selected' : '' }}>الحالة الأكاديمية (eh3)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh4']) }}" {{ $matrixCode === 'eh4' ? 'selected' : '' }}>درجة الراتب (eh4)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh5']) }}" {{ $matrixCode === 'eh5' ? 'selected' : '' }}>الدرجة الأكاديمية (eh5)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh6']) }}" {{ $matrixCode === 'eh6' ? 'selected' : '' }}>المؤهل العلمي (eh6)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh7']) }}" {{ $matrixCode === 'eh7' ? 'selected' : '' }}>الموقف الوظيفي (eh7)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh8']) }}" {{ $matrixCode === 'eh8' ? 'selected' : '' }}>النوع / الجنس (eh8)</option>
                        <option value="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh9']) }}" {{ $matrixCode === 'eh9' ? 'selected' : '' }}>تصنيف المتعاقدين (eh9)</option>
                    </select>
                </div>

                <!-- أزرار الإحصائيات للديسكتوب -->
                <div class="hidden sm:flex items-center gap-1 text-xs flex-wrap max-w-full flex-1">
                    <!-- لوحة المؤشرات المركزية -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'star1']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'star1' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="لوحة المؤشرات الإجمالية والمخططات البيانية">
                        <i class="fa-solid fa-gauge-high text-[11px] {{ $matrixCode === 'star1' ? 'text-gold' : 'text-primary' }}"></i>
                        <span>لوحة المؤشرات</span>
                    </a>

                    <span class="w-[1px] h-3.5 bg-slate-300 mx-0.5 hidden sm:inline-block shrink-0"></span>

                    <!-- 1. القسم -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh1']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh1' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية أعضاء هيئة التدريس بحسب القسم">
                        <span>حسب القسم</span>
                    </a>

                    <!-- 2. حالة الراتب -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh2']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh2' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية بحسب الحالة بكشف الراتب">
                        <span>حالة الراتب</span>
                    </a>

                    <!-- 3. الحالة الأكاديمية -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh3']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh3' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية بحسب الحالة بالشؤون الأكاديمية">
                        <span>الحالة الأكاديمية</span>
                    </a>

                    <!-- 4. درجة الراتب -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh4']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh4' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية بحسب الدرجة بكشف الراتب">
                        <span>درجة الراتب</span>
                    </a>

                    <!-- 5. الدرجة الأكاديمية -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh5']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh5' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية بحسب الدرجة بالشؤون الأكاديمية">
                        <span>الدرجة الأكاديمية</span>
                    </a>

                    <!-- 6. المؤهل -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh6']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh6' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية بحسب المؤهل العلمي">
                        <span>المؤهل العلمي</span>
                    </a>

                    <!-- 7. الموقف الوظيفي -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh7']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh7' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية بحسب الموقف الوظيفي">
                        <span>الموقف الوظيفي</span>
                    </a>

                    <!-- 8. الجنس -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh8']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh8' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية بحسب النوع / الجنس">
                        <span>النوع / الجنس</span>
                    </a>

                    <!-- 9. المتعاقدون -->
                    <a href="{{ route('reports.index', ['type' => 'matrices', 'matrix' => 'eh9']) }}"
                       class="px-2 py-0.5 rounded text-xs font-bold transition flex items-center gap-1 border shrink-0 {{ $matrixCode === 'eh9' ? 'bg-primary text-white border-primary-dark shadow-xs' : 'bg-white text-slate-700 hover:bg-slate-100 hover:text-slate-900 border-slate-300' }}"
                       title="إحصائية المتعاقدين بحسب تصنيف الوظيفة">
                        <span>المتعاقدون</span>
                    </a>
                </div>

                <!-- أدوات العرض (كلاهما / الجدول / المخطط) لمصفوفات الإحصاء -->
                @if($matrixCode !== 'star1')
                    <div class="inline-flex items-center bg-white border border-slate-300 rounded p-0.5 text-xs shadow-2xs">
                        <button type="button" onclick="toggleMatrixView('both')" id="btn-view-both" class="px-2 py-0.5 rounded font-bold transition bg-primary text-white shadow-2xs cursor-pointer">
                            كلاهما
                        </button>
                        <button type="button" onclick="toggleMatrixView('table')" id="btn-view-table" class="px-2 py-0.5 rounded font-bold transition text-slate-600 hover:text-primary cursor-pointer">
                            الجدول
                        </button>
                        <button type="button" onclick="toggleMatrixView('chart')" id="btn-view-chart" class="px-2 py-0.5 rounded font-bold transition text-slate-600 hover:text-primary cursor-pointer">
                            المخطط
                        </button>
                    </div>
                @endif
            </div>

            <!-- محتوى المصفوفة المحددة -->
            <div class="flex-1 overflow-auto p-3 bg-slate-50 print:bg-white print:p-0">
                <div class="bg-white p-4 border border-slate-300 shadow-sm print:border-none print:shadow-none print:p-0">
                    
                    {{-- 1. لوحة المؤشرات والمخططات البيانية star1 (مطابقة للواجهة الرئيسية والإكسل 1:1) --}}
                    @if($matrixCode === 'star1')
                        @include('reports.partials._star1_content')
                    @else
                        <!-- =================== الصفحة الأولى: ورقة الجدول الإحصائي A4 كاملة بالعرض =================== -->
                        <div id="matrix-table-container" class="print-table-sheet">
                            <!-- ترويسة التقرير الرسمية لصفحة الجدول المطابقة للإكسل 1:1 -->
                            <div class="border-b-2 border-slate-700 pb-2 mb-3 flex items-center justify-between flex-wrap gap-2 select-none print:pb-1.5 print:mb-2">
                                <!-- الجانب الأيمن: شعار الجمهورية اليمنية وجامعة إب -->
                                <div class="flex items-center gap-2.5">
                                    <x-university-logo class="w-12 h-12 print:w-11 print:h-11" />
                                    <div class="text-right">
                                        <div class="text-[10px] font-bold text-slate-700 leading-tight">الجمهورية اليمنية</div>
                                        <div class="text-xs font-black text-primary leading-tight">جامعة إب</div>
                                        <div class="text-[9.5px] font-bold text-slate-500 leading-tight">نيابة الشؤون الأكاديمية</div>
                                    </div>
                                </div>

                                <!-- الوسط: العنوان الرسمي للإحصائية -->
                                <div class="text-center w-full md:w-auto md:flex-1 print:flex-1">
                                    <h2 class="text-sm sm:text-base font-black text-slate-900 leading-tight print:text-sm">
                                        احصائية بعدد اعضاء هيئة التدريس في الكليات والمراكز بحسب {{ $matrixData['colHeader'] }}
                                    </h2>
                                    <p class="text-[10px] font-mono text-slate-500 mt-0.5">رمز المصفوفة المرجعية: <strong class="text-primary font-bold">{{ strtoupper($matrixCode) }}</strong> | التاريخ: <strong>{{ date('Y/m/d') }}م</strong></p>
                                </div>

                                <!-- الجانب الأيسر: شارة التصفية الرسمية المطابقة للإكسل (مستمر) -->
                                <div class="flex items-center gap-2">
                                    <span class="bg-white border-2 border-black px-3 py-0.5 text-xs font-black shadow-2xs print:px-2.5 print:py-0 print:text-[11px]">
                                        مستمر
                                    </span>
                                </div>
                            </div>

                            <!-- هيكلية الهاتف: ملخص الإجماليات + بطاقة لكل كلية بدون تمرير أفقي عريض -->
                            <div class="md:hidden print:hidden space-y-2.5 mb-3">
                                <div class="bg-[#d9e1f2] border border-slate-400 rounded-lg p-2.5 shadow-2xs text-xs">
                                    <div class="flex items-center justify-between font-black text-slate-900 border-b border-slate-300 pb-1 mb-1.5">
                                        <span>الإجمالي العام لكل التصنيفات</span>
                                        <span class="px-2 py-0.5 rounded bg-primary text-white font-mono">{{ $matrixData['grandTotal'] }}</span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                        @foreach($matrixData['columns'] as $col)
                                            @php $cTotal = $matrixData['colTotals'][$col] ?? 0; @endphp
                                            <div class="bg-white/90 rounded px-2 py-1 flex items-center justify-between gap-1">
                                                <span class="font-bold text-slate-700 truncate">{{ $col }}</span>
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
                                    <div class="border border-slate-200 rounded-lg bg-white p-2.5 shadow-2xs text-xs">
                                        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-1.5 mb-2">
                                            <span class="font-extrabold text-slate-900">{{ $fName }}</span>
                                            <span class="px-2 py-0.5 rounded bg-[#d9e1f2] text-slate-900 font-mono font-black text-[11px] shrink-0">الإجمالي: {{ $rTotal }}</span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                                            @foreach($matrixData['columns'] as $col)
                                                @php $val = $matrixData['matrix'][$fName][$col] ?? 0; @endphp
                                                <div class="rounded px-2 py-1 flex items-center justify-between gap-1 {{ $val > 0 ? 'bg-[#fce4d6]/60 text-slate-900' : 'bg-slate-50 text-slate-400' }}">
                                                    <span class="truncate">{{ $col }}</span>
                                                    <strong class="font-mono {{ $val > 0 ? 'text-black font-black' : '' }}">{{ $val }}</strong>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <!-- 1. جدول المصفوفة الشبكي المعتمد للديسكتوب والطباعة 1:1 -->
                            <div class="hidden md:block print:block overflow-x-auto pb-1 print:pb-0 w-full">
                                <table class="w-full text-right text-xs border-collapse border border-black shadow-2xs matrix-table">
                                    <thead>
                                        <tr>
                                            <!-- العمود الأول من اليمين: رأس مشترك للتصنيف والجهة -->
                                            <th class="p-1.5 border border-black bg-[#fce4d6] text-black font-black text-center min-w-[190px] print:min-w-0 print:py-1">
                                                <div class="text-[10.5px] font-black print:text-[10px]">{{ $matrixData['colHeader'] }}</div>
                                                <div class="border-t border-black my-0.5"></div>
                                                <div class="text-[10.5px] font-black print:text-[10px]">{{ $matrixData['rowHeader'] }}</div>
                                            </th>

                                            <!-- أعمدة التصنيفات باللون البيج الأصلي للإكسل #fce4d6 -->
                                            @foreach($matrixData['columns'] as $col)
                                                <th class="p-1.5 border border-black bg-[#fce4d6] text-black font-black text-center text-xs print:text-[10px] print:py-1 min-w-[65px] print:min-w-0">
                                                    {{ $col }}
                                                </th>
                                            @endforeach

                                            <!-- عمود الإجمالي على أقصى اليسار باللون الأزرق الفاتح #d9e1f2 -->
                                            <th class="p-1.5 border border-black bg-[#d9e1f2] text-black font-black text-center text-xs print:text-[10px] print:py-1 min-w-[70px] print:min-w-0">
                                                الإجمالي
                                            </th>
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
                                                <td class="p-1 px-2.5 border border-black font-bold text-black text-right text-xs print:text-[9.5px] print:py-0.5 bg-white">
                                                    {{ $fName }}
                                                </td>

                                                <!-- خلايا البيانات المتوافقة مع الإكسل -->
                                                @foreach($matrixData['columns'] as $col)
                                                    @php $val = $matrixData['matrix'][$fName][$col] ?? 0; @endphp
                                                    <td class="p-1 border border-black text-center font-mono font-black text-xs print:text-[9.5px] print:py-0.5 bg-white text-black">
                                                        {{ $val }}
                                                    </td>
                                                @endforeach

                                                <!-- إجمالي الصف باللون الأزرق الفاتح #d9e1f2 -->
                                                <td class="p-1 border border-black text-center font-mono font-black text-xs print:text-[9.5px] print:py-0.5 bg-[#d9e1f2] text-black">
                                                    {{ $rTotal }}
                                                </td>
                                            </tr>
                                        @endforeach

                                        <!-- سطر الإجمالي العام في قاع الجدول باللون الأزرق الفاتح #d9e1f2 كاملاً -->
                                        <tr class="bg-[#d9e1f2] font-black text-black border-t-2 border-black">
                                            <td class="p-1.5 px-2.5 border border-black text-center font-black text-xs print:text-[10px] print:py-1 bg-[#d9e1f2] text-black">
                                                الإجمالي العام
                                            </td>
                                            @foreach($matrixData['columns'] as $col)
                                                @php $cTotal = $matrixData['colTotals'][$col] ?? 0; @endphp
                                                <td class="p-1.5 border border-black text-center font-mono font-black text-xs print:text-[10px] print:py-1 bg-[#d9e1f2] text-black">
                                                    {{ $cTotal }}
                                                </td>
                                            @endforeach
                                            <td class="p-1.5 border border-black text-center font-mono font-black text-sm print:text-[11px] bg-[#d9e1f2] text-black">
                                                {{ $matrixData['grandTotal'] }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <!-- تذييل التوقيعات لصفحة الجدول عند الطباعة -->
                            <div class="mt-4 pt-2 border-t border-slate-400 grid grid-cols-3 gap-4 text-center text-[10px] font-bold select-none print:mt-3 print:pt-1.5">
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
                        <div id="matrix-chart-container" class="print-chart-sheet mt-6 pt-4 border-t-2 border-slate-300 print:mt-0 print:pt-0 print:border-none">
                            
                            <!-- ترويسة التقرير الرسمية لصفحة المخطط البياني في الطباعة -->
                            <div class="border-b-2 border-slate-700 pb-2 mb-3 hidden print:flex items-center justify-between select-none print:pb-1.5 print:mb-2">
                                <div class="flex items-center gap-2.5">
                                    <x-university-logo class="w-12 h-12 print:w-11 print:h-11" />
                                    <div class="text-right">
                                        <div class="text-[10px] font-bold text-slate-700 leading-tight">الجمهورية اليمنية</div>
                                        <div class="text-xs font-black text-primary leading-tight">جامعة إب</div>
                                        <div class="text-[9.5px] font-bold text-slate-500 leading-tight">نيابة الشؤون الأكاديمية</div>
                                    </div>
                                </div>
                                <div class="text-center flex-1">
                                    <h2 class="text-sm font-black text-slate-900 leading-tight">
                                        المخطط البياني لإحصائية أعضاء هيئة التدريس بالكليات والمراكز بحسب {{ $matrixData['colHeader'] }}
                                    </h2>
                                    <p class="text-[10px] font-mono text-slate-500 mt-0.5">رمز المصفوفة المرجعية: <strong class="text-primary font-bold">{{ strtoupper($matrixCode) }}</strong> | التاريخ: <strong>{{ date('Y/m/d') }}م</strong></p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="bg-white border-2 border-black px-3 py-0.5 text-xs font-black">مستمر</span>
                                </div>
                            </div>

                            <div class="bg-white p-3 border border-slate-300 rounded shadow-xs print:border-none print:p-0">
                                <h3 class="text-sm font-black text-slate-900 text-center mb-2 print:hidden">
                                    رسم بياني لاعداد اعضاء هيئة التدريس بالكليات والمراكز بحسب {{ $matrixData['colHeader'] }}
                                </h3>
                                <div class="h-[320px] sm:h-[460px] print:h-[135mm] w-full">
                                    <canvas id="chart-matrix-clustered"></canvas>
                                </div>
                            </div>

                            <!-- تذييل التوقيعات لصفحة الرسم البياني عند الطباعة -->
                            <div class="mt-4 pt-2 border-t border-slate-400 grid grid-cols-3 gap-4 text-center text-[10px] font-bold select-none print:mt-3 print:pt-1.5">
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
{{-- تكامل مكتبة Chart.js (محملة مركزياً في layouts.app) وإضافة DataLabels لكافة تقارير المصفوفات (star1 و eh1 إلى eh8) --}}
@if($reportType === 'matrices')
    <script src="{{ asset('vendor/chartjs/chartjs-plugin-datalabels.min.js') }}"></script>
    <script>
        // دالة التبديل بين عرض الجدول والمخطط البياني في تقارير المصفوفات
        function toggleMatrixView(mode) {
            const tbl = document.getElementById('matrix-table-container');
            const chrt = document.getElementById('matrix-chart-container');
            const btnBoth = document.getElementById('btn-view-both');
            const btnTbl = document.getElementById('btn-view-table');
            const btnChrt = document.getElementById('btn-view-chart');

            [btnBoth, btnTbl, btnChrt].forEach(b => {
                if (b) {
                    b.className = 'px-2 py-0.5 rounded font-bold transition text-slate-600 hover:text-primary cursor-pointer';
                }
            });

            if (mode === 'table') {
                if (tbl) tbl.classList.remove('hidden');
                if (chrt) chrt.classList.add('hidden');
                if (btnTbl) btnTbl.className = 'px-2 py-0.5 rounded font-bold transition bg-primary text-white shadow-2xs cursor-pointer';
            } else if (mode === 'chart') {
                if (tbl) tbl.classList.add('hidden');
                if (chrt) chrt.classList.remove('hidden');
                if (btnChrt) btnChrt.className = 'px-2 py-0.5 rounded font-bold transition bg-primary text-white shadow-2xs cursor-pointer';
            } else {
                if (tbl) tbl.classList.remove('hidden');
                if (chrt) chrt.classList.remove('hidden');
                if (btnBoth) btnBoth.className = 'px-2 py-0.5 rounded font-bold transition bg-primary text-white shadow-2xs cursor-pointer';
            }
            if (window.matrixChartInstance && (mode === 'chart' || mode === 'both')) {
                setTimeout(function() {
                    try { window.matrixChartInstance.resize(); } catch(e) {}
                }, 50);
            }
        }

        (function() {
            let initAttempts = 0;

            function initMatricesCharts() {
                if (typeof Chart === 'undefined') {
                    if (initAttempts < 50) {
                        initAttempts++;
                        setTimeout(initMatricesCharts, 50);
                    }
                    return;
                }

                // تسجيل إضافة كتابة الأرقام أعلى الأعمدة كما في إكسل (DataLabels)
                if (typeof ChartDataLabels !== 'undefined') {
                    try { Chart.register(ChartDataLabels); } catch(e) {}
                }

                function safeCreateChart(canvasId, config) {
                    const canvas = document.getElementById(canvasId);
                    if (!canvas) return null;
                    try {
                        const existing = Chart.getChart(canvas);
                        if (existing) {
                            existing.destroy();
                        }
                    } catch (e) {
                        console.warn('Destroy error on ' + canvasId, e);
                    }
                    try {
                        return new Chart(canvas, config);
                    } catch (e) {
                        console.error('Create error on ' + canvasId, e);
                        return null;
                    }
                }

                @if($matrixCode === 'star1')
                    @include('reports.partials._star1_scripts')
                @else
                    // رسم المخطط الشريطي لمصفوفات الكليات (eh1 إلى eh8)
                    window.matrixChartInstance = safeCreateChart('chart-matrix-clustered', {
                        type: 'bar',
                        data: {
                            labels: {!! json_encode($matrixData['chartLabels'] ?? []) !!},
                            datasets: {!! json_encode($matrixData['chartDatasets'] ?? []) !!}
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'left',
                                    labels: {
                                        boxWidth: 12,
                                        font: { size: 10, weight: 'bold' },
                                        padding: 8
                                    }
                                },
                                datalabels: {
                                    anchor: 'end',
                                    align: 'top',
                                    offset: 1,
                                    font: { weight: 'bold', size: 9 },
                                    color: '#000000',
                                    formatter: function(val) {
                                        return val > 0 ? val : '';
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1,
                                        font: { size: 10, weight: 'bold' }
                                    },
                                    grid: { color: '#e2e8f0' }
                                },
                                x: {
                                    ticks: {
                                        font: { size: 9, weight: 'bold' },
                                        maxRotation: 45,
                                        minRotation: 20
                                    },
                                    grid: { display: false }
                                }
                            }
                        }
                    });
                @endif
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initMatricesCharts);
            } else {
                initMatricesCharts();
            }
            window.addEventListener('load', initMatricesCharts);
            window.addEventListener('pageshow', initMatricesCharts);
        })();
    </script>
@endif
