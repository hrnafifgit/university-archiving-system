@php
    $m = $matrixData['matrices'] ?? [];
@endphp

<div id="star1-container" class="star1-print-sheet bg-white select-none flex-1 flex flex-col justify-between lg:min-h-full lg:min-h-0">
    
    <!-- ترويسة لوحة star1 مع الشعار والعنوان المركزي -->
    <div class="border-b-2 border-slate-700 pb-2 mb-2.5 items-center justify-between gap-2 flex-col sm:flex-row print:flex-row {{ ($hideScreenHeader ?? false) ? 'hidden print:flex' : 'flex' }}">
        <div class="flex items-center gap-2.5 self-start sm:self-center">
            <x-university-logo class="w-11 h-11 sm:w-12 sm:h-12 print:w-10 print:h-10 shrink-0" />
            <div class="text-right">
                <div class="text-[10px] font-bold text-slate-700 leading-tight">الجمهورية اليمنية</div>
                <div class="text-xs font-black text-primary leading-tight">جامعة إب</div>
                <div class="text-[9px] font-bold text-slate-500 leading-tight">الإدارة العامة للشؤون الأكاديمية والتوثيق</div>
            </div>
        </div>

        <div class="text-center">
            <h1 class="text-sm sm:text-base font-black text-slate-900 tracking-wide leading-tight">
                احصائيات اجمالية ومخططات بيانية
            </h1>
            <p class="text-[10px] sm:text-[9.5px] text-slate-600 font-bold mt-0.5">لوحة المؤشرات المركزية الرسمية لكادر الجامعة</p>
        </div>

        <div class="w-full sm:w-auto print:w-auto flex sm:block items-center justify-between text-left font-mono text-[10px] sm:text-[9.5px] text-slate-700 bg-slate-50 px-2.5 py-1 rounded border border-slate-300 shrink-0">
            <div>التاريخ: <strong>{{ date('Y-m-d') }}م</strong></div>
            <div>{{ $matrixData['totalLabel'] ?? 'إجمالي الكادر:' }} <strong class="text-primary text-xs font-black">{{ $matrixData['totalStaff'] ?? $m['gender']['total'] ?? 0 }}</strong></div>
        </div>
    </div>

    <!-- شبكة الجداول الستة والمخططات البيانية -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 lg:gap-2 flex-1 lg:min-h-0 items-stretch w-full max-w-full">
        
        <!-- العمود الأول (الأيمن): 1. الجنس + 2. الدرجة الحالية + 3. الموقف الوظيفي -->
        <div class="lg:col-span-4 flex flex-col justify-between gap-2.5 lg:gap-2 lg:min-h-0">
            
            <!-- 1. إحصائية الجنس ورسمها البياني الدائري -->
            <div class="border border-slate-300 rounded-md lg:rounded bg-white p-2.5 lg:p-2 shadow-2xs flex-1 lg:min-h-0 flex flex-col justify-center">
                <div class="flex flex-col sm:flex-row print:flex-row items-center justify-between gap-2.5 sm:gap-2 h-full">
                    <div class="w-full sm:w-[44%] print:w-[44%] shrink-0 min-w-0">
                        <table class="w-full table-fixed text-center text-xs lg:text-xs print:text-[8pt] border border-slate-400 border-collapse">
                            <thead class="bg-[#244c6b] text-white font-bold">
                                <tr>
                                    <th class="py-1 px-1.5 border border-slate-400 w-12">العدد</th>
                                    <th class="py-1 px-1.5 border border-slate-400">{{ $m['gender']['col_label'] ?? 'الجنس' }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($m['gender']['rows'] ?? [] as $row)
                                    <tr class="bg-[#d9e6f2] font-bold text-slate-800">
                                        <td class="py-1 px-1.5 border border-slate-400 font-mono text-xs print:text-[8pt]">{{ $row['count'] }}</td>
                                        <td class="py-1 px-1.5 border border-slate-400 truncate" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="bg-[#244c6b] text-white font-bold">
                                    <td class="py-1 px-1.5 border border-slate-400 font-mono text-xs print:text-[8pt]">{{ $m['gender']['total'] ?? 0 }}</td>
                                    <td class="py-1 px-1.5 border border-slate-400">اجمالي</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="w-full sm:flex-1 print:flex-1 min-w-0 overflow-hidden flex flex-col items-center justify-center h-full">
                        <span class="text-xs lg:text-xs print:text-[7.5pt] font-bold text-slate-700 mb-1 text-center">{{ $m['gender']['chart_title'] ?? 'احصائية عدد الذكور والاناث' }}</span>
                        <div class="w-36 h-36 sm:w-28 sm:h-28 lg:w-32 lg:h-32 print:w-20 print:h-20 relative">
                            <canvas id="chart-gender"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. إحصائية بحسب الدرجة الحالية ورسمها البياني -->
            <div class="border border-slate-300 rounded-md lg:rounded bg-white p-2.5 lg:p-2 shadow-2xs flex-1 lg:min-h-0 flex flex-col justify-center">
                <div class="flex flex-col sm:flex-row print:flex-row items-stretch justify-between gap-2.5 sm:gap-2 h-full">
                    <div class="w-full sm:w-[44%] print:w-[44%] shrink-0 min-w-0">
                        <table class="w-full table-fixed text-center text-[11px] lg:text-xs print:text-[7.5pt] border border-slate-400 border-collapse">
                            <thead class="bg-[#1c6b82] text-white font-bold">
                                <tr>
                                    <th class="py-1 px-1.5 border border-slate-400 w-11">العدد</th>
                                    <th class="py-1 px-1.5 border border-slate-400">{{ $m['ranks']['col_label'] ?? 'الدرجة الحالية' }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($m['ranks']['rows'] ?? [] as $row)
                                    <tr class="bg-[#d2ebf2] font-bold text-slate-800">
                                        <td class="py-0.5 px-1 border border-slate-400 font-mono text-[11px] lg:text-xs print:text-[7.5pt]">{{ $row['count'] }}</td>
                                        <td class="py-0.5 px-1 border border-slate-400 truncate" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="bg-[#1c6b82] text-white font-bold">
                                    <td class="py-1 px-1 border border-slate-400 font-mono text-[11px] lg:text-xs print:text-[7.5pt]">{{ $m['ranks']['total'] ?? 0 }}</td>
                                    <td class="py-1 px-1 border border-slate-400">اجمالي</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="w-full sm:flex-1 print:flex-1 min-w-0 overflow-hidden flex flex-col items-center h-full">
                        <span class="text-xs lg:text-xs print:text-[7.5pt] font-bold text-slate-700 mb-0.5 text-center">{{ $m['ranks']['chart_title'] ?? 'احصائية بحسب الدرجة الحالية' }}</span>
                        <div class="w-full flex-1 min-h-[160px] sm:min-h-[120px] print:h-24 relative">
                            <canvas id="chart-rank"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. إحصائية بحسب الموقف الوظيفي ورسمها البياني -->
            <div class="border border-slate-300 rounded-md lg:rounded bg-white p-2.5 lg:p-2 shadow-2xs flex-1 lg:min-h-0 flex flex-col justify-center">
                <div class="flex flex-col sm:flex-row print:flex-row items-stretch justify-between gap-2.5 sm:gap-2 h-full">
                    <div class="w-full sm:w-[44%] print:w-[44%] shrink-0 min-w-0">
                        <table class="w-full table-fixed text-center text-[11px] lg:text-xs print:text-[7.5pt] border border-slate-400 border-collapse">
                            <thead class="bg-[#5c467d] text-white font-bold">
                                <tr>
                                    <th class="py-1 px-1.5 border border-slate-400 w-11">العدد</th>
                                    <th class="py-1 px-1.5 border border-slate-400">{{ $m['position']['col_label'] ?? 'الموقف الوظيفي' }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($m['position']['rows'] ?? [] as $row)
                                    <tr class="bg-[#e4ddf0] font-bold text-slate-800">
                                        <td class="py-0.5 px-1 border border-slate-400 font-mono text-[11px] lg:text-xs print:text-[7.5pt]">{{ $row['count'] }}</td>
                                        <td class="py-0.5 px-1 border border-slate-400 truncate" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="bg-[#5c467d] text-white font-bold">
                                    <td class="py-1 px-1 border border-slate-400 font-mono text-[11px] lg:text-xs print:text-[7.5pt]">{{ $m['position']['total'] ?? 0 }}</td>
                                    <td class="py-1 px-1 border border-slate-400">اجمالي</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="w-full sm:flex-1 print:flex-1 min-w-0 overflow-hidden flex flex-col items-center h-full">
                        <span class="text-xs lg:text-xs print:text-[7.5pt] font-bold text-slate-700 mb-0.5 text-center">{{ $m['position']['chart_title'] ?? 'احصائية بحسب الموقف الوظيفي' }}</span>
                        <div class="w-full flex-1 min-h-[160px] sm:min-h-[120px] print:h-24 relative">
                            <canvas id="chart-appointment"></canvas>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- العمود الثاني (الأوسط): 4. الحالة بكشف الراتب + 5. المؤهل العلمي -->
        <div class="lg:col-span-4 flex flex-col justify-between gap-2.5 lg:gap-2 lg:min-h-0">
            
            <!-- 4. إحصائية بحسب الحالة بكشف الراتب ورسمها البياني -->
            <div class="border border-slate-300 rounded-md lg:rounded bg-white p-2.5 lg:p-2 shadow-2xs flex-1 lg:min-h-0 flex flex-col justify-center">
                <div class="flex flex-col sm:flex-row print:flex-row items-stretch justify-between gap-2.5 sm:gap-2 h-full">
                    <div class="w-full sm:w-[44%] print:w-[44%] shrink-0 min-w-0">
                        <table class="w-full table-fixed text-center text-[11px] lg:text-xs print:text-[7.5pt] border border-slate-400 border-collapse">
                            <thead class="bg-[#4d6637] text-white font-bold">
                                <tr>
                                    <th class="py-1 px-1.5 border border-slate-400 w-11">العدد</th>
                                    <th class="py-1 px-1.5 border border-slate-400">{{ $m['payroll']['col_label'] ?? 'الحالة بكشف الراتب' }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($m['payroll']['rows'] ?? [] as $row)
                                    <tr class="bg-[#c8deb3] font-bold text-slate-800">
                                        <td class="py-0.5 px-1 border border-slate-400 font-mono text-[11px] lg:text-xs print:text-[7.5pt]">{{ $row['count'] }}</td>
                                        <td class="py-0.5 px-1 border border-slate-400 truncate" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="bg-[#4d6637] text-white font-bold">
                                    <td class="py-1 px-1 border border-slate-400 font-mono text-[11px] lg:text-xs print:text-[7.5pt]">{{ $m['payroll']['total'] ?? 0 }}</td>
                                    <td class="py-1 px-1 border border-slate-400">اجمالي</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="w-full sm:flex-1 print:flex-1 min-w-0 overflow-hidden flex flex-col items-center bg-[#c8deb3]/60 p-2 sm:p-1.5 rounded border border-[#b2cf97] h-full">
                        <span class="text-xs lg:text-xs print:text-[7.5pt] font-bold text-slate-800 mb-0.5 text-center">{{ $m['payroll']['chart_title'] ?? 'احصائية بحسب الحالة ك راتب' }}</span>
                        <div class="w-full flex-1 min-h-[180px] print:h-36 relative">
                            <canvas id="chart-payroll"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 5. إحصائية بحسب المؤهل العلمي ورسمها البياني -->
            <div class="border border-slate-300 rounded-md lg:rounded bg-white p-2.5 lg:p-2 shadow-2xs flex-1 lg:min-h-0 flex flex-col justify-center">
                <div class="flex flex-col sm:flex-row print:flex-row items-stretch justify-between gap-2.5 sm:gap-2 h-full">
                    <div class="w-full sm:w-[44%] print:w-[44%] shrink-0 min-w-0">
                        <table class="w-full table-fixed text-center text-[11px] lg:text-xs print:text-[7.5pt] border border-slate-400 border-collapse">
                            <thead class="bg-[#6b582b] text-white font-bold">
                                <tr>
                                    <th class="py-1 px-1.5 border border-slate-400 w-11">العدد</th>
                                    <th class="py-1 px-1.5 border border-slate-400">{{ $m['qualifications']['col_label'] ?? 'المؤهل العلمي' }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($m['qualifications']['rows'] ?? [] as $row)
                                    <tr class="bg-[#ded0ae] font-bold text-slate-800">
                                        <td class="py-0.5 px-1 border border-slate-400 font-mono text-[11px] lg:text-xs print:text-[7.5pt]">{{ $row['count'] }}</td>
                                        <td class="py-0.5 px-1 border border-slate-400 truncate" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="bg-[#6b582b] text-white font-bold">
                                    <td class="py-1 px-1 border border-slate-400 font-mono text-[11px] lg:text-xs print:text-[7.5pt]">{{ $m['qualifications']['total'] ?? 0 }}</td>
                                    <td class="py-1 px-1 border border-slate-400">اجمالي</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="w-full sm:flex-1 print:flex-1 min-w-0 overflow-hidden flex flex-col items-center bg-[#ded0ae]/60 p-2 sm:p-1.5 rounded border border-[#cfbe95] h-full">
                        <span class="text-xs lg:text-xs print:text-[7.5pt] font-bold text-slate-800 mb-0.5 text-center">{{ $m['qualifications']['chart_title'] ?? 'احصائية بحسب المؤهل العلمي' }}</span>
                        <div class="w-full flex-1 min-h-[180px] print:h-36 relative">
                            <canvas id="chart-qualification"></canvas>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- العمود الثالث (الأيسر): 6. الحالة شؤون أكاديمية -->
        <div class="lg:col-span-4 flex flex-col justify-between gap-2.5 lg:gap-2 lg:min-h-0">
            
            <div class="border border-slate-300 rounded-md lg:rounded bg-white p-2.5 lg:p-2 shadow-2xs flex-1 lg:min-h-0 flex flex-col justify-between">
                <div class="flex flex-col sm:flex-row print:flex-row items-stretch justify-between gap-2.5 sm:gap-2 h-full">
                    <div class="w-full sm:w-[44%] print:w-[44%] shrink-0 min-w-0 flex flex-col justify-between h-full">
                        <table class="w-full table-fixed text-center text-[11px] lg:text-[11px] print:text-[7pt] border border-slate-400 border-collapse">
                            <thead class="bg-[#783636] text-white font-bold">
                                <tr>
                                    <th class="py-1 px-1 border border-slate-400 w-10">العدد</th>
                                    <th class="py-1 px-1 border border-slate-400">{{ $m['academicStatus']['col_label'] ?? 'الحالة شؤون اكاديمية' }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($m['academicStatus']['rows'] ?? [] as $row)
                                    <tr class="bg-[#f0d8d8] font-bold text-slate-800">
                                        <td class="py-0.5 px-1 border border-slate-400 font-mono text-[11px] lg:text-[11px] print:text-[7pt]">{{ $row['count'] }}</td>
                                        <td class="py-0.5 px-1 border border-slate-400 truncate text-[11px] lg:text-[11px] print:text-[6.5pt]" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                    </tr>
                                @endforeach
                                <tr class="bg-[#783636] text-white font-bold">
                                    <td class="py-1 px-1 border border-slate-400 font-mono text-[11px] lg:text-[11px] print:text-[7pt]">{{ $m['academicStatus']['total'] ?? 0 }}</td>
                                    <td class="py-1 px-1 border border-slate-400">اجمالي</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="w-full sm:flex-1 print:flex-1 min-w-0 overflow-hidden flex flex-col items-center bg-[#f0d8d8]/50 p-2 sm:p-1 rounded border border-[#dfc2c2] h-full justify-between">
                        <span class="text-xs lg:text-xs print:text-[7.5pt] font-bold text-slate-800 mb-0.5 text-center">{{ $m['academicStatus']['chart_title'] ?? 'احصائية بحسب الحالة ش اكاديمية' }}</span>
                        <div class="w-full flex-1 relative min-h-[240px] sm:min-h-[300px] print:min-h-[260px]">
                            <canvas id="chart-academic"></canvas>
                        </div>
                    </div>
                </div>
            </div>

        </div>

    </div>

</div>
