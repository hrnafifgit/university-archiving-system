<!-- شريط الأدوات: زر قائمة الكادر + أدوات الزوم -->
<div class="bg-white border-b border-slate-200 px-2.5 py-2 flex items-center justify-between gap-2 shrink-0 shadow-2xs z-30 select-none print:hidden w-full max-w-full">

    <div class="flex items-center gap-2 min-w-0 flex-1">
        <!-- زر السهم الجانبي لفتح قائمة الكادر واختيار موظف على شاشات الهاتف -->
        <x-button type="button" variant="primary" size="xs" onclick="toggleEmpDrawer()" id="btn-toggle-emp-drawer"
                class="md:hidden px-2.5 h-7 text-xs gap-1.5 rounded-md shadow-2xs border-primary-dark shrink-0"
                title="فتح / طي قائمة الكادر">
            <i class="fa-solid fa-users text-gold text-[10px]"></i>
            <span class="text-xs">الكادر</span>
            <i id="emp-drawer-icon" class="fa-solid fa-chevron-left text-[10px] text-emerald-200"></i>
        </x-button>

        <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5 min-w-0 flex-1">
            <i class="fa-solid fa-file-contract text-primary shrink-0 hidden sm:inline"></i>
            <span class="truncate">{{ $employee ? $employee->full_name_ar : 'معاينة بيان الحالة' }}</span>
            @if($employee)
                @if(($previewMode ?? 'statement') === 'id_card')
                    <span class="hidden sm:inline-flex items-center px-1.5 py-0.5 rounded text-micro font-bold bg-emerald-50 text-emerald-800 border border-emerald-200 shrink-0">
                        البطاقة الوظيفية
                    </span>
                @elseif(! empty($isAcademicStatement))
                    <span class="hidden sm:inline-flex items-center px-1.5 py-0.5 rounded text-micro font-bold bg-[#d6e8f0] text-[#0b3d6d] border border-[#9cc0cf] shrink-0">
                        نموذج أكاديمي (صفحتان)
                    </span>
                @else
                    <span class="hidden sm:inline-flex items-center px-1.5 py-0.5 rounded text-micro font-bold bg-[#eae5d9] text-slate-700 border border-slate-300 shrink-0">
                        نموذج إداري
                    </span>
                @endif
            @endif
        </span>
    </div>

    @if($employee)
        @php $curMode = $previewMode ?? 'statement'; @endphp
        <div class="inline-flex items-center bg-slate-100 border border-slate-200 rounded-md p-0.5 gap-0.5 shrink-0" role="tablist" aria-label="نمط المعاينة">
            <button type="button"
                    role="tab"
                    aria-selected="{{ $curMode === 'statement' ? 'true' : 'false' }}"
                    data-ind-mode-btn="statement"
                    onclick="switchIndividualViewMode('statement')"
                    class="px-2 py-0.5 rounded text-[11px] font-bold transition cursor-pointer whitespace-nowrap {{ $curMode === 'statement' ? 'bg-white text-primary shadow-2xs border border-slate-200' : 'text-slate-600 hover:text-slate-900 border border-transparent' }}">
                بيان الحالة
            </button>
            <button type="button"
                    role="tab"
                    aria-selected="{{ $curMode === 'id_card' ? 'true' : 'false' }}"
                    data-ind-mode-btn="id_card"
                    onclick="switchIndividualViewMode('id_card')"
                    class="px-2 py-0.5 rounded text-[11px] font-bold transition cursor-pointer whitespace-nowrap inline-flex items-center gap-1 {{ $curMode === 'id_card' ? 'bg-white text-primary shadow-2xs border border-slate-200' : 'text-slate-600 hover:text-slate-900 border border-transparent' }}">
                <i class="fa-solid fa-id-card text-[10px]"></i>
                <span>البطاقة</span>
            </button>
        </div>
    @endif

    <!-- أزرار تقريب وتبعيد بيان الحالة فقط (معزولة تماماً عن بقية الواجهة) -->
    <div id="ind-zoom-controls" class="flex items-center gap-1 text-xs shrink-0">
        <x-button type="button" variant="primary-soft" size="none" onclick="fitToPage()"
                class="bg-primary-surface border-primary/30 px-1.5 sm:px-2 py-0.5 rounded text-[11px] sm:text-xs gap-1 shadow-2xs"
                title="ملاءمة أبعاد بيان الحالة مع الشاشة">
            <i class="fa-solid fa-expand text-gold text-[10px]"></i>
            <span class="hidden sm:inline">ملاءمة</span>
        </x-button>

        <div class="h-4 w-px bg-slate-300 mx-0.5"></div>

        <x-button type="button" variant="subtle" size="none" onclick="zoomStep(-0.1)"
                class="text-dark w-6 h-6 rounded shadow-2xs"
                title="تصغير بيان الحالة">
            <i class="fa-solid fa-minus text-[10px]"></i>
        </x-button>

        <span id="zoom-percentage-badge" class="font-mono font-bold text-[11px] sm:text-xs bg-slate-50 border border-slate-300 px-1 sm:px-2 py-0.5 rounded text-primary min-w-[42px] sm:min-w-[50px] text-center shadow-2xs">
            100%
        </span>

        <x-button type="button" variant="subtle" size="none" onclick="zoomStep(0.1)"
                class="text-dark w-6 h-6 rounded shadow-2xs"
                title="تكبير بيان الحالة">
            <i class="fa-solid fa-plus text-[10px]"></i>
        </x-button>

        <x-button type="button" variant="subtle" size="none" onclick="setZoom(1.0)"
                class="text-dark px-1.5 py-0.5 rounded text-[10.5px] sm:text-[11px] hidden xs:inline-block"
                title="إعادة الحجم الطبيعي 100%">
            100%
        </x-button>
    </div>

</div>

<!-- مساحة معاينة بيان الحالة المعزولة (تقبل التقريب والتبعيد لورقة A4 فقط دون التأثير على بقية الواجهة) -->
<div id="report-preview-container"
     data-employee-id="{{ $employee?->employee_id }}"
     data-allow-zoom="true"
     dir="ltr"
     class="isolate block print:!block flex-1 overflow-auto no-scrollbar p-2 pb-20 sm:p-3 sm:pb-6 min-h-0 relative print:p-0 print:overflow-visible w-full max-w-full"
     style="contain: layout paint; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; touch-action: pan-x pan-y;">
    @if(!$employee)
        <div dir="rtl" class="bg-white p-6 text-center rounded border border-slate-300 my-6 text-xs shadow-md max-w-sm mx-auto">
            <i class="fa-solid fa-user-tie text-3xl text-slate-300 mb-2 block"></i>
            <p class="font-bold text-slate-600 mb-3">اختر أحد أعضاء الكادر من القائمة لعرض بيان حالته الرسمي.</p>
            <x-button type="button" variant="primary" size="sm" onclick="openEmpDrawer()" class="md:hidden px-3 rounded gap-2 shadow">
                <i class="fa-solid fa-users text-gold"></i>
                <span>فتح قائمة الكادر للاختيار</span>
                <i class="fa-solid fa-chevron-left text-xs"></i>
            </x-button>
        </div>
    @elseif(($previewMode ?? 'statement') === 'id_card' && ! empty($idCardData))
        <div id="a4-zoom-sizer">
            @include('reports.partials._individual_preview_id_card')
        </div>
    @elseif(! empty($isAcademicStatement) && ! empty($academicStatement))
        <div id="a4-zoom-sizer">
            @include('reports.partials._individual_preview_academic')
        </div>
    @else
        <div id="a4-zoom-sizer">
        @php
            $primaryRec = $employee->active_employment;
            $ou = $employee->current_unit;
            $faculty = $ou?->rootBranchUnit() ?? $ou;
            $dept = $ou?->subUnitOrDepartment();
            $earliestRankHistory = $employee->academicStaff?->rankHistories->sortBy('start_date')->first();

            $bachelor = $qualificationsByLevel['bachelor'];
            $master = $qualificationsByLevel['master'];
            $phd = $qualificationsByLevel['phd'];

            $exactSpec = $employee->exactSpecialization?->specialization_name_ar
                ?? $phd?->specialization?->specialization_name_ar
                ?? $master?->specialization?->specialization_name_ar
                ?? $bachelor?->specialization?->specialization_name_ar
                ?? ($bachelor?->level?->level_name_ar ?? '—');

            $firstDoc = $employee->documents->first();
            $firstDocVersion = $firstDoc?->currentVersion ?? $firstDoc?->versions?->sortByDesc('version_number')->first();
            $docNum = $employee->employee_number ?: '—';

            $genderText = \App\Support\StaffConstants::genderLabel($employee->gender);
            $firstAppointDate = $employee->first_appointment_date
                ?? $employee->academicStaff?->academic_appointment_date
                ?? $employee->administrativeStaff?->admin_appointment_date
                ?? $primaryRec?->start_date;
            $decisionDurationText = '—';
            if ($latestDecision?->effective_start_date && $latestDecision?->effective_end_date) {
                $days = $latestDecision->effective_start_date->diffInDays($latestDecision->effective_end_date);
                $decisionDurationText = $days >= 360 ? (round($days / 365, 1) . ' سنة') : ($days . ' يوماً');
            }
        @endphp

        <!-- مستند A4 الرسمي مع التحجيم المعزول GPU -->
        <div id="a4-paper" dir="rtl" class="bg-white border border-slate-400 shadow-xl p-5 text-slate-900 text-xs space-y-2.5 print:border-none print:shadow-none print:p-0 print:max-w-none print:w-full shrink-0"
             style="width: 800px; min-width: 800px; max-width: 800px; font-family: Arial, 'Cairo', Tahoma, sans-serif; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important;">

            <!-- 1. الترويسة المعتمدة -->
            <div class="flex justify-between items-start select-none pt-1">
                <div class="w-36 text-right">
                    <x-university-logo class="h-[88px] w-auto justify-start inline-flex" imgClass="h-full w-auto object-contain drop-shadow-xs" fallbackSize="text-2xl text-primary" />
                </div>

                <div class="flex-1 flex flex-col items-center justify-center text-center px-2">
                    <div class="px-8 py-1 rounded-sm border border-[#9bb7d4] text-[#113f67] font-black text-sm tracking-wide shadow-2xs"
                         style="background-color: #d8e5f2;">
                        بيان حالة الكادر التدريسي بالجامعة
                    </div>

                    <div class="font-bold text-[13px] text-dark mt-1">
                        الخاصة بـ / <span class="font-black text-black">{{ $employee->full_name_ar }}</span>
                    </div>

                    <table class="mt-1 text-center font-bold text-xs border border-black border-collapse" style="width: auto;">
                        <tr>
                            <td style="background-color: #eae5d9; border: 1px solid black; padding: 2px 10px; font-size: 11px;">الموقف الوظيفي</td>
                            <td style="background-color: #ffffff; border: 1px solid black; padding: 2px 14px; font-weight: bold; font-size: 11px;">{{ $primaryRec?->jobPosition?->position_name_ar ?? 'غير محدد' }}</td>
                        </tr>
                    </table>
                </div>

                <div class="w-32 flex justify-end">
                    <table class="border border-black border-collapse text-center font-bold text-xs" style="width: 75px;">
                        <tr>
                            <td style="background-color: #eae5d9; border: 1px solid black; padding: 2px; font-size: 10.5px;">رقم الملف</td>
                        </tr>
                        <tr>
                            <td style="background-color: #ffffff; border: 1px solid black; padding: 3px; font-size: 12px; font-family: monospace;">
                                {{ $docNum }}
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- 2. جدول البيانات الشخصية -->
            <table class="w-full text-center border border-black border-collapse text-[11px] font-bold" style="border: 1.5px solid black;">
                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 3px;">الرقم</td>
                    <td style="background-color: #ffffff; border: 1px solid black; width: 36%; padding: 3px; font-family: monospace;">{{ $docNum }}</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 16%; padding: 3px;">الرقم الوطني</td>
                    <td style="background-color: #ffffff; border: 1px solid black; width: 34%; padding: 3px; font-family: monospace;">{{ $employee->national_id ?? '-' }}</td>
                </tr>
                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">الاسم</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;" class="font-black">{{ $employee->full_name_ar }}</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">الرقم الوظيفي</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px; font-family: monospace;">{{ $employee->employee_number ?? '-' }}</td>
                </tr>
                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">الجنس</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ $genderText }}</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">رقم الجوال</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px; font-family: monospace;">{{ $employee->phone_number ?? '-' }}</td>
                </tr>
                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">تاريخ الميلاد</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px; font-family: monospace;">{{ $employee->date_of_birth ? $employee->date_of_birth->format('Y') : '-' }}</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 3px;">مكان الميلاد</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ collect([$employee->birthGovernorate?->name_ar, $employee->place_of_birth])->filter()->implode(' - ') ?: '-' }}</td>
                </tr>
            </table>

            <!-- 3. جدول البيانات الوظيفية الحالية -->
            <table class="w-full text-center border border-black border-collapse text-[11px] font-bold" style="border: 1.5px solid black;">
                <tr>
                    <td rowspan="2" style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 4px; font-size: 10px;">البيانات الوظيفية الحالية</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 28%; padding: 3px;">الوضع الوظيفي الحالي</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 30%; padding: 3px;">المسمى الوظيفي الحالي</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 28%; padding: 3px;">الدرجة الوظيفية</td>
                </tr>
                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ $primaryRec?->employmentStatus?->status_name_ar ?? 'غير محدد' }}</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ $primaryRec?->jobTitle?->title_name_ar ?? 'غير محدد' }}</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ $employee->current_job_grade?->grade_name_ar ?? 'غير محدد' }}</td>
                </tr>
            </table>

            <!-- 4. جدول الشؤون الأكاديمية والشهادات والقرارات -->
            <table class="w-full text-center border border-black border-collapse text-[10.5px] font-bold" style="border: 1.5px solid black;">
                <tr>
                    <td colspan="5" style="background-color: #eae5d9; border: 1px solid black; padding: 4px; font-size: 11.5px; font-weight: bold;">
                        البيانات بحسب الملفات بالادارة العامة للشئون الاكاديمية
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #fce4d6; border: 1px solid black; width: 44%; padding: 3px; font-size: 11px;">بيانات التعيين</td>
                    <td rowspan="19" style="background-color: #eae5d9; border: 1px solid black; width: 26px; padding: 4px; writing-mode: vertical-rl; transform: rotate(180deg); font-weight: bold; font-size: 11px; white-space: nowrap;">
                        بيانات الشهادات العلمية
                    </td>
                    <td colspan="3" style="background-color: #fce4d6; border: 1px solid black; width: 52%; padding: 3px; font-size: 11px;">شهادة البكالوريوس</td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخ التعيين بالوظيفة لاول مرة</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 2.5px;">التخصص</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $bachelor?->specialization?->specialization_name_ar ?? ($bachelor?->level?->level_name_ar ?? '—') }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        {{ $firstAppointDate ? $firstAppointDate->format('Y/m/d') : '—' }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التقدير</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $bachelor?->grade?->grade_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الجهة المعين بها</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخها</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        {{ $bachelor?->graduation_date ? $bachelor->graduation_date->format('Y') : '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">{{ $employee->appointingAuthority?->name_ar ?? ($faculty?->unit_name_ar ?? '—') }}</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الجامعة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $bachelor?->university?->university_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخ التعين بالجامعة اكاديمي</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدولة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $bachelor?->country?->country_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        {{ $employee->academicStaff?->academic_appointment_date ? $employee->academicStaff->academic_appointment_date->format('Y/m/d') : '—' }}
                    </td>
                    <td colspan="3" style="background-color: #fce4d6; border: 1px solid black; padding: 3px; font-size: 11px;">شهادة الماجستير</td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">المؤهل عند التعيين بالجامعة</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التخصص</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $master?->specialization?->specialization_name_ar ?? ($master?->level?->level_name_ar ?? '—') }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $employee->appointmentQualLevel?->level_name_ar ?? '—' }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التقدير</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $master?->grade?->grade_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدرجة المعين فيها</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخها</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        {{ $master?->graduation_date ? $master->graduation_date->format('Y') : '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $earliestRankHistory?->academicRank?->rank_name_ar ?? '—' }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الجامعة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $master?->university?->university_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الكلية</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدولة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $master?->country?->country_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $faculty?->unit_name_ar ?? 'غير محدد' }}
                    </td>
                    <td colspan="3" style="background-color: #fce4d6; border: 1px solid black; padding: 3px; font-size: 11px;">شهادة الدكتوراة</td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">القسم</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التخصص</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $phd?->specialization?->specialization_name_ar ?? ($phd?->level?->level_name_ar ?? '—') }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $dept?->unit_name_ar ?? '—' }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التقدير</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $phd?->grade?->grade_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدرجة الحالية</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخها</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        {{ $phd?->graduation_date ? $phd->graduation_date->format('Y') : '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #e6f0fa; border: 1px solid black; padding: 2.5px; font-weight: black; color: #000;">
                        {{ $employee->current_academic_rank?->rank_name_ar ?? ($primaryRec?->jobTitle?->title_name_ar ?? 'غير محدد') }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الجامعة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $phd?->university?->university_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الوضع الحالي</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الدولة</td>
                    <td colspan="2" style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $phd?->country?->country_name_ar ?? '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #fde8e8; border: 1px solid black; padding: 2.5px; font-weight: black; color: #000;">
                        {{ $primaryRec?->employmentStatus?->status_name_ar ?? 'غير محدد' }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">التخصص الدقيق</td>
                    <td colspan="2" style="background-color: #e2f5ee; border: 1px solid black; padding: 2.5px; font-weight: black;">
                        {{ $exactSpec }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الملف الالكتروني</td>
                    <td colspan="4" style="background-color: #fce4d6; border: 1px solid black; padding: 3px; font-size: 11px;">
                        خاص بأخر القرارات / ايفاد / تفرغ / اجازة
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        {{ $firstDoc?->document_title ?? ($docNum !== '—' ? $docNum . '.PDF' : '—') }}
                    </td>
                    <td colspan="2" style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 2.5px;">رقم اخر قرار</td>
                    <td style="background-color: #ffffff; border: 1px solid black; width: 12%; padding: 2.5px; font-family: monospace;">
                        {{ $latestDecision?->decision_number ?? '—' }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 13%; padding: 2.5px;">تاريخ بدايته</td>
                    <td style="background-color: #ffffff; border: 1px solid black; width: 15%; padding: 2.5px; font-family: monospace;">
                        {{ $latestDecision?->effective_start_date ? $latestDecision->effective_start_date->format('Y/m/d') : '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; color: #888;">
                        @if($firstDocVersion)
                            <a href="{{ route('archive.preview', $firstDocVersion->document_version_id) }}" target="_blank" class="text-primary underline">فتح الملف</a>
                        @else
                            غير مرفق
                        @endif
                    </td>
                    <td colspan="2" style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">نوعة</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $latestDecision?->type?->type_name_ar ?? '—' }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخ نهايته</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        {{ $latestDecision?->effective_end_date ? $latestDecision->effective_end_date->format('Y/m/d') : '—' }}
                    </td>
                </tr>

                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">
                        {{ $docNum }}
                    </td>
                    <td colspan="2" style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">مدته</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $decisionDurationText }}
                    </td>
                    <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">حالة القرار</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">
                        {{ $latestDecision ? $latestDecision->effective_status_label : '—' }}
                    </td>
                </tr>

                <tr>
                    <td colspan="5" style="border: none; padding: 0;">
                        <table class="w-full text-center border-collapse" style="border-top: 1px solid black;">
                            <tr>
                                <td style="background-color: #ffffff; border: 1px solid black; width: 85%; padding: 3px; font-weight: bold;">
                                    {{ $employee->notes ?: '—' }}
                                </td>
                                <td style="background-color: #eae5d9; border: 1px solid black; width: 15%; padding: 3px; font-weight: bold;">
                                    ملاحظات
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            @if($employee->isHourly())
                @php
                    $a4Hourly = $employee->hourlyContractor;
                    $a4Contract = $a4Hourly?->latestContract;
                @endphp
                <table class="w-full text-center border border-black border-collapse text-[10.5px] font-bold" style="border: 1.5px solid black;">
                    <tr>
                        <td colspan="6" style="background-color: #fce4d6; border: 1px solid black; padding: 3px; font-size: 11px;">
                            بيانات التعاقد والعقد الحالي (المتعاقدون)
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تصنيف الوظيفة</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px;">{{ $a4Hourly ? \App\Support\StaffConstants::hourlyClassificationLabel($a4Hourly->job_classification) : 'غير محدد' }}</td>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">تاريخ التعاقد الأول</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">{{ $a4Hourly?->first_contract_date?->format('Y/m/d') ?? '—' }}</td>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">رقم العقد</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">{{ $a4Contract?->contract_number ?? '—' }}</td>
                    </tr>
                    <tr>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">الساعات الأسبوعية</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">{{ $a4Contract?->weekly_hours ?? $a4Hourly?->weekly_hours ?? '—' }} س</td>
                        <td style="background-color: #eae5d9; border: 1px solid black; padding: 2.5px;">مدة وحالة العقد</td>
                        <td style="background-color: #ffffff; border: 1px solid black; padding: 2.5px; font-family: monospace;">{{ ($a4Contract?->contract_start_date ?? $a4Hourly?->contract_start_date)?->format('Y/m/d') ?? '—' }} → {{ ($a4Contract?->contract_end_date ?? $a4Hourly?->contract_end_date)?->format('Y/m/d') ?? 'مفتوح' }} ({{ $a4Contract?->contract_status_label ?? '—' }})</td>
                    </tr>
                </table>
            @endif

        </div>
        </div>
    @endif
</div>
