@php
    $m = $matrixData['matrices'] ?? [];
    $dept = $m['department'] ?? [];
    $jobTitle = $m['jobTitle'] ?? [];
    $appQual = $m['appointmentQualification'] ?? [];
    $entity = $m['entity'] ?? [];
    $status = $m['payrollAndCurrentStatus'] ?? [];
    $gender = $m['gender'] ?? [];
@endphp

<div id="star2-container" class="star2-print-sheet bg-white select-none flex flex-col gap-6 print:gap-0 p-2 sm:p-3 print:p-0">

    {{-- ==================== الصفحة الأولى: الإدارة ==================== --}}
    <section class="star2-page flex flex-col gap-3 print:gap-2 print:h-[282mm] print:max-h-[282mm] print:overflow-hidden print:break-after-page">
        <div class="flex items-center justify-between px-1 pt-1 shrink-0">
            <div class="flex items-center justify-start shrink-0">
                <x-university-logo class="h-12 w-auto max-w-[170px] print:h-10 print:max-w-[140px]" imgClass="h-full w-auto object-contain" />
            </div>
            <h1 class="text-base sm:text-lg print:text-[15pt] font-black text-black text-center flex-1">
                احصائيات اجمالية ورسوم بيانية
            </h1>
            <div class="w-[140px] sm:w-[170px] print:w-[140px] shrink-0"></div>
        </div>

        <div class="flex flex-col lg:flex-row print:flex-row items-stretch gap-3 print:gap-2.5 flex-1 min-h-0">
            {{-- جدول الإدارة (يمين) --}}
            <div class="w-full lg:w-[270px] print:w-[58mm] shrink-0">
                <table class="w-full text-center text-[10.5px] print:text-[7pt] border border-black border-collapse">
                    <thead class="bg-[#d6dce4] text-black font-bold">
                        <tr>
                            <th class="py-0.5 px-1.5 border border-black">{{ $dept['col_label'] ?? 'الادارة' }}</th>
                            <th class="py-0.5 px-1 border border-black w-11 print:w-9">العدد</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dept['rows'] ?? [] as $row)
                            <tr class="bg-white font-bold text-black">
                                <td class="py-[1.5px] px-1.5 border border-black text-right truncate max-w-[190px]" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                <td class="py-[1.5px] px-1 border border-black font-mono">{{ $row['count'] }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-[#d6dce4] text-black font-black">
                            <td class="py-0.5 px-1.5 border border-black">الاجمـــــــــالي</td>
                            <td class="py-0.5 px-1 border border-black font-mono">{{ $dept['total'] ?? 0 }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- رسم بياني بحسب الإدارة (يسار) --}}
            <div class="flex-1 min-w-0 bg-[#dce6f1] border border-[#7f7f7f] p-2.5 print:p-2 flex flex-col justify-center">
                <div class="text-xs sm:text-sm print:text-[10pt] font-bold text-black text-center mb-1 shrink-0">
                    {{ $dept['chart_title'] ?? 'رسم بياني بعدد الموظفين بحسب الادارة' }}
                </div>
                <div class="w-full h-80 lg:h-[480px] print:h-[135mm] relative">
                    <canvas id="star2-chart-department"></canvas>
                </div>
            </div>
        </div>
    </section>

    {{-- ==================== الصفحة الثانية: الوظيفة الحالية + المؤهل عند التعيين ==================== --}}
    <section class="star2-page flex flex-col gap-3 print:gap-2 print:h-[282mm] print:max-h-[282mm] print:overflow-hidden print:break-after-page">
        <div class="flex items-center justify-between px-1 pt-1 shrink-0">
            <div class="flex items-center justify-start shrink-0">
                <x-university-logo class="h-12 w-auto max-w-[170px] print:h-10 print:max-w-[140px]" imgClass="h-full w-auto object-contain" />
            </div>
            <h1 class="text-base sm:text-lg print:text-[15pt] font-black text-black text-center flex-1">
                احصائيات اجمالية ورسوم بيانية
            </h1>
            <div class="w-[140px] sm:w-[170px] print:w-[140px] shrink-0"></div>
        </div>

        {{-- الوظيفة الحالية --}}
        <div class="flex flex-col lg:flex-row print:flex-row items-stretch gap-3 print:gap-2.5 flex-1 min-h-0">
            <div class="w-full lg:w-[250px] print:w-[54mm] shrink-0">
                <table class="w-full text-center text-[10.5px] print:text-[6.8pt] border border-black border-collapse">
                    <thead class="bg-[#b4c6e7] text-black font-bold">
                        <tr>
                            <th class="py-0.5 px-1.5 border border-black">{{ $jobTitle['col_label'] ?? 'الوظيفة الحالية' }}</th>
                            <th class="py-0.5 px-1 border border-black w-11 print:w-9">العدد</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($jobTitle['rows'] ?? [] as $row)
                            <tr class="bg-[#fce4d6] font-bold text-black">
                                <td class="py-[1.5px] px-1.5 border border-black text-right truncate max-w-[170px]" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                <td class="py-[1.5px] px-1 border border-black font-mono">{{ $row['count'] }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-[#b4c6e7] text-black font-black">
                            <td class="py-0.5 px-1.5 border border-black">الاجمـــــــــالي</td>
                            <td class="py-0.5 px-1 border border-black font-mono">{{ $jobTitle['total'] ?? 0 }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex-1 min-w-0 bg-[#dce6f1] border border-[#7f7f7f] p-2.5 print:p-2 flex flex-col">
                <div class="text-xs sm:text-sm print:text-[10pt] font-bold text-black text-center mb-1 shrink-0">
                    {{ $jobTitle['chart_title'] ?? 'رسم بياني بعدد الموظفين بحسب الوظيفة الحالية' }}
                </div>
                <div class="w-full h-72 lg:h-[320px] print:flex-1 print:min-h-0 relative">
                    <canvas id="star2-chart-job-title"></canvas>
                </div>
            </div>
        </div>

        {{-- المؤهل عند التعيين --}}
        <div class="flex flex-col lg:flex-row print:flex-row items-stretch gap-3 print:gap-2.5 shrink-0">
            <div class="w-full lg:w-[250px] print:w-[54mm] shrink-0">
                <table class="w-full text-center text-[10.5px] print:text-[7pt] border border-black border-collapse">
                    <thead class="bg-[#f4b084] text-black font-bold">
                        <tr>
                            <th class="py-0.5 px-1.5 border border-black">{{ $appQual['col_label'] ?? 'المؤهل عند التعيين' }}</th>
                            <th class="py-0.5 px-1 border border-black w-11 print:w-9">العدد</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($appQual['rows'] ?? [] as $row)
                            <tr class="bg-white font-bold text-black">
                                <td class="py-0.5 px-1.5 border border-black text-right truncate max-w-[170px]" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                <td class="py-0.5 px-1 border border-black font-mono">{{ $row['count'] > 0 ? $row['count'] : '' }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-[#f4b084] text-black font-black">
                            <td class="py-0.5 px-1.5 border border-black">الاجمـــــــــالي</td>
                            <td class="py-0.5 px-1 border border-black font-mono">{{ $appQual['total'] ?? 0 }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex-1 min-w-0 bg-[#f2e6d9] border border-[#7f7f7f] p-2.5 print:p-2 flex flex-col">
                <div class="text-xs sm:text-sm print:text-[10pt] font-bold text-black text-center mb-1 shrink-0">
                    {{ $appQual['chart_title'] ?? 'رسم بياني بعدد الموظفين بحسب المؤهل عند التعيين' }}
                </div>
                <div class="w-full h-60 lg:h-[240px] print:h-[68mm] relative">
                    <canvas id="star2-chart-app-qual"></canvas>
                </div>
            </div>
        </div>
    </section>

    {{-- ==================== الصفحة الثالثة: الجهة + الحالة ك راتب والوضع الحالي + الجنس ==================== --}}
    <section class="star2-page flex flex-col gap-3 print:gap-2 print:h-[282mm] print:max-h-[282mm] print:overflow-hidden">
        <div class="flex items-center justify-between px-1 pt-1 shrink-0">
            <div class="flex items-center justify-start shrink-0">
                <x-university-logo class="h-12 w-auto max-w-[170px] print:h-10 print:max-w-[140px]" imgClass="h-full w-auto object-contain" />
            </div>
            <h1 class="text-base sm:text-lg print:text-[15pt] font-black text-black text-center flex-1">
                احصائيات اجمالية ورسوم بيانية
            </h1>
            <div class="w-[140px] sm:w-[170px] print:w-[140px] shrink-0"></div>
        </div>

        {{-- الجهة --}}
        <div class="flex flex-col lg:flex-row print:flex-row items-stretch gap-3 print:gap-2.5 shrink-0">
            <div class="w-full lg:w-[250px] print:w-[56mm] shrink-0">
                <table class="w-full text-center text-[10.5px] print:text-[6.8pt] border border-black border-collapse">
                    <thead class="bg-[#d6dce4] text-black font-bold">
                        <tr>
                            <th class="py-0.5 px-1.5 border border-black">{{ $entity['col_label'] ?? 'الجهة' }}</th>
                            <th class="py-0.5 px-1 border border-black w-11 print:w-9">العدد</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($entity['rows'] ?? [] as $row)
                            <tr class="bg-white font-bold text-black">
                                <td class="py-[1.5px] px-1.5 border border-black text-right truncate max-w-[175px]" title="{{ $row['name'] }}">{{ $row['name'] }}</td>
                                <td class="py-[1.5px] px-1 border border-black font-mono">{{ $row['count'] }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-[#d6dce4] text-black font-black">
                            <td class="py-0.5 px-1.5 border border-black">الاجمـــــــــالي</td>
                            <td class="py-0.5 px-1 border border-black font-mono">{{ $entity['total'] ?? 0 }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex-1 min-w-0 bg-[#f2f2f2] border border-[#7f7f7f] p-2.5 print:p-2 flex flex-col">
                <div class="text-xs sm:text-sm print:text-[10pt] font-bold text-black text-center mb-1 shrink-0">
                    {{ $entity['chart_title'] ?? 'رسم بياني بعدد الموظفين بحسب الجهة' }}
                </div>
                <div class="w-full h-64 lg:h-[270px] print:h-[78mm] relative">
                    <canvas id="star2-chart-entity"></canvas>
                </div>
            </div>
        </div>

        {{-- الحالة بكشف الراتب والوضع الحالي --}}
        <div class="flex flex-col lg:flex-row print:flex-row items-stretch gap-3 print:gap-2.5 shrink-0">
            <div class="w-full lg:w-[270px] print:w-[60mm] shrink-0">
                <table class="w-full text-center text-[10.5px] print:text-[7pt] border border-black border-collapse">
                    <thead class="bg-[#e7e6e6] text-black font-bold">
                        <tr>
                            <th class="py-0.5 px-1.5 border border-black">{{ $status['col_label'] ?? 'حالة الموظف' }}</th>
                            <th class="py-0.5 px-1 border border-black w-14 print:w-12">الحالة ك راتب</th>
                            <th class="py-0.5 px-1 border border-black w-14 print:w-12">الوضع الحالي</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($status['rows'] ?? [] as $row)
                            <tr class="bg-[#f2e2d9] font-bold text-black">
                                <td class="py-[1.5px] px-1.5 border border-black text-right">{{ $row['name'] }}</td>
                                <td class="py-[1.5px] px-1 border border-black font-mono">{{ $row['payroll_count'] > 0 ? $row['payroll_count'] : '' }}</td>
                                <td class="py-[1.5px] px-1 border border-black font-mono">{{ $row['current_count'] > 0 ? $row['current_count'] : '' }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-[#e7e6e6] text-black font-black">
                            <td class="py-0.5 px-1.5 border border-black">الاجمالي</td>
                            <td class="py-0.5 px-1 border border-black font-mono">{{ $status['payroll_total'] ?? 0 }}</td>
                            <td class="py-0.5 px-1 border border-black font-mono">{{ $status['current_total'] ?? 0 }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex-1 min-w-0 bg-[#d9d9d9] border border-[#7f7f7f] p-2.5 print:p-2 flex flex-col">
                <div class="text-xs sm:text-sm print:text-[10pt] font-bold text-black text-center mb-1 shrink-0">
                    {{ $status['chart_title'] ?? 'رسم بياني بعدد الموظفين بحسب الحالة بكشف الراتب والوضع الحالي' }}
                </div>
                <div class="w-full h-56 lg:h-[220px] print:h-[62mm] relative">
                    <canvas id="star2-chart-status"></canvas>
                </div>
            </div>
        </div>

        {{-- الجنس --}}
        <div class="flex flex-col lg:flex-row print:flex-row items-center gap-3 print:gap-2.5 shrink-0">
            <div class="w-full lg:w-[220px] print:w-[50mm] shrink-0">
                <table class="w-full text-center text-xs print:text-[8pt] border border-black border-collapse">
                    <thead class="bg-[#b4c6e7] text-black font-bold">
                        <tr>
                            <th class="py-0.5 px-2 border border-black">{{ $gender['col_label'] ?? 'الجنس' }}</th>
                            <th class="py-0.5 px-2 border border-black w-14 print:w-12">العدد</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($gender['rows'] ?? [] as $row)
                            <tr class="bg-[#d9e1f2] font-bold text-black">
                                <td class="py-0.5 px-2 border border-black">{{ $row['name'] }}</td>
                                <td class="py-0.5 px-2 border border-black font-mono">{{ $row['count'] }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-[#b4c6e7] text-black font-black">
                            <td class="py-0.5 px-2 border border-black">الاجمالي</td>
                            <td class="py-0.5 px-2 border border-black font-mono">{{ $gender['total'] ?? 0 }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex-1 min-w-0 bg-white border border-[#7f7f7f] p-2 print:p-1.5 flex flex-col items-center w-full">
                <div class="text-xs sm:text-sm print:text-[9.5pt] font-bold text-black text-center mb-1">
                    {{ $gender['chart_title'] ?? 'رسم بياني بعدد الموظفين بحسب الجنس' }}
                </div>
                <div class="w-60 h-40 sm:w-64 sm:h-40 print:w-[75mm] print:h-[36mm] relative">
                    <canvas id="star2-chart-gender"></canvas>
                </div>
            </div>
        </div>
    </section>

</div>
