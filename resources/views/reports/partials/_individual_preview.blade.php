<!-- شريط الأدوات: زر قائمة الكادر + مبدل عرض الهاتف (بطاقات قراءة / ورقة A4) + أدوات الزوم -->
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
        </span>
    </div>

    @if($employee)
        <!-- مبدل وضع العرض للهاتف فقط: بطاقة واضحة للقراءة مقابل ورقة A4 التفاعلية -->
        <div class="md:hidden inline-flex items-center bg-slate-100 border border-slate-200 rounded-md p-0.5 text-[11px] shrink-0">
            <x-button type="button" variant="plain" size="none" id="ind-mode-cards-btn" onclick="switchIndividualMode('cards')" class="px-2 py-0.5 rounded bg-primary text-white whitespace-nowrap">
                بطاقات
            </x-button>
            <x-button type="button" variant="plain" size="none" id="ind-mode-a4-btn" onclick="switchIndividualMode('a4')" class="px-2 py-0.5 rounded text-slate-600 whitespace-nowrap">
                ورقة A4
            </x-button>
        </div>
    @endif

    <!-- أزرار التقريب والتبعيد والقرص باللمس (تظهر على الديسكتوب أو عند اختيار A4 في الهاتف) -->
    <div id="ind-zoom-controls" class="hidden md:flex items-center gap-1 text-xs shrink-0">
        <x-button type="button" variant="primary-soft" size="none" onclick="fitToPage()"
                class="bg-primary-surface border-primary/30 px-1.5 sm:px-2 py-0.5 rounded text-[11px] sm:text-xs gap-1 shadow-2xs"
                title="توسيط الشاشة وملاءمة أبعاد الوثيقة">
            <i class="fa-solid fa-expand text-gold text-[10px]"></i>
            <span class="hidden sm:inline">توسيط</span>
        </x-button>

        <div class="h-4 w-px bg-slate-300 mx-0.5"></div>

        <x-button type="button" variant="subtle" size="none" onclick="zoomStep(-0.05)"
                class="text-dark w-6 h-6 rounded shadow-2xs"
                title="تصغير (تبعيد الزوم)">
            <i class="fa-solid fa-minus text-[10px]"></i>
        </x-button>

        <span id="zoom-percentage-badge" class="font-mono font-bold text-[11px] sm:text-xs bg-slate-50 border border-slate-300 px-1 sm:px-2 py-0.5 rounded text-primary min-w-[42px] sm:min-w-[50px] text-center shadow-2xs">
            100%
        </span>

        <x-button type="button" variant="subtle" size="none" onclick="zoomStep(0.05)"
                class="text-dark w-6 h-6 rounded shadow-2xs"
                title="تكبير (تقريب الزوم)">
            <i class="fa-solid fa-plus text-[10px]"></i>
        </x-button>

        <x-button type="button" variant="subtle" size="none" onclick="setZoom(1.0)"
                class="text-dark px-1.5 py-0.5 rounded text-[10.5px] sm:text-[11px] hidden xs:inline-block"
                title="الحجم الأصلي الطبيعي 100%">
            100%
        </x-button>
    </div>

</div>

@if($employee)
    @php
        $mPrimaryRec = $employee->active_employment;
        $mOu = $employee->current_unit;
        $mFaculty = $mOu?->rootBranchUnit() ?? $mOu;
        $mDept = $mOu?->subUnitOrDepartment();
        $mPayroll = $employee->latestPayroll;
        $mEarliestRankHistory = $employee->academicStaff?->rankHistories->sortBy('start_date')->first();
        $mBachelor = $qualificationsByLevel['bachelor'];
        $mMaster = $qualificationsByLevel['master'];
        $mPhd = $qualificationsByLevel['phd'];
        $mExactSpec = $employee->exactSpecialization?->specialization_name_ar
            ?? $mPhd?->specialization?->specialization_name_ar
            ?? $mMaster?->specialization?->specialization_name_ar
            ?? $mBachelor?->specialization?->specialization_name_ar
            ?? ($mBachelor?->level?->level_name_ar ?? '—');
        $mFirstDoc = $employee->documents->first();
        $mFirstDocVersion = $mFirstDoc?->currentVersion ?? $mFirstDoc?->versions?->sortByDesc('version_number')->first();
        $mDocNum = $mFirstDoc?->auto_link_number ?? ($employee->employee_number ?: '—');
        $mGenderText = \App\Support\StaffConstants::genderLabel($employee->gender);
        $mFirstAppointDate = $employee->first_appointment_date
            ?? $employee->academicStaff?->academic_appointment_date
            ?? $employee->administrativeStaff?->admin_appointment_date
            ?? $mPrimaryRec?->start_date;
    @endphp

    <!-- هيكلية الهاتف المخصصة: بطاقات بيان الحالة القابلة للقراءة الواضحة بدون ألوان زائدة أو حشو -->
    <div id="individual-mobile-summary" class="md:hidden print:hidden flex-1 min-h-0 p-2.5 pb-16 space-y-2.5 bg-slate-50 overflow-y-auto no-scrollbar">
        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-2xs space-y-2.5">
            <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2">
                <div class="min-w-0 flex-1">
                    <div class="text-2xs font-bold text-primary">بيان حالة الكادر</div>
                    <h3 class="text-sm font-black text-slate-900 leading-snug mt-0.5">{{ $employee->full_name_ar }}</h3>
                    <div class="text-compact text-slate-500 mt-0.5 leading-snug">{{ $mFaculty?->unit_name_ar ?? 'غير محدد' }}{{ $mDept ? ' — ' . $mDept->unit_name_ar : '' }}</div>
                </div>
                <span class="px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 font-mono text-2xs font-bold text-slate-700 shrink-0">#{{ $mDocNum }}</span>
            </div>

            <div class="grid grid-cols-2 gap-2 text-xs">
                <div class="bg-slate-50/80 border border-slate-100 rounded-lg p-2">
                    <span class="block text-2xs text-slate-400">الموقف الوظيفي</span>
                    <strong class="text-slate-900 block mt-0.5">{{ $mPrimaryRec?->jobPosition?->position_name_ar ?? 'غير محدد' }}</strong>
                </div>
                <div class="bg-slate-50/80 border border-slate-100 rounded-lg p-2">
                    <span class="block text-2xs text-slate-400">الدرجة الحالية</span>
                    <strong class="text-slate-900 block mt-0.5">{{ $employee->current_academic_rank?->rank_name_ar ?? ($mPrimaryRec?->jobTitle?->title_name_ar ?? 'غير محدد') }}</strong>
                </div>
                <div class="bg-slate-50/80 border border-slate-100 rounded-lg p-2">
                    <span class="block text-2xs text-slate-400">الوضع الحالي</span>
                    <strong class="text-slate-900 block mt-0.5">{{ $mPrimaryRec?->employmentStatus?->status_name_ar ?? 'غير محدد' }}</strong>
                </div>
                <div class="bg-slate-50/80 border border-slate-100 rounded-lg p-2">
                    <span class="block text-2xs text-slate-400">التخصص الدقيق</span>
                    <strong class="text-slate-900 block mt-0.5">{{ $mExactSpec }}</strong>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-2.5 text-compact pt-2 border-t border-slate-100">
                <div><span class="text-2xs text-slate-400 block">الرقم الوظيفي</span><strong class="font-mono text-slate-800">{{ $employee->employee_number ?? '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">الرقم الوطني</span><strong class="font-mono text-slate-800">{{ $employee->national_id ?? '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">الجوال</span><strong class="font-mono text-slate-800">{{ $employee->phone_number ?? '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">الجنس / الميلاد</span><strong class="text-slate-800">{{ $mGenderText }} {{ $employee->date_of_birth ? '(' . $employee->date_of_birth->format('Y') . ')' : '' }}</strong></div>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-2xs text-xs space-y-2">
            <h4 class="font-black text-slate-800 border-b border-slate-100 pb-1.5">كشف الراتب والتعيين</h4>
            <div class="grid grid-cols-2 gap-2.5 text-compact">
                <div><span class="text-2xs text-slate-400 block">حالة الراتب</span><strong class="text-slate-800">{{ $mPayroll?->payrollStatus?->status_name_ar ?? 'غير محدد' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">الدرجة بالراتب</span><strong class="text-slate-800">{{ $mPayroll?->jobGrade?->grade_name_ar ?? $employee->current_job_grade?->grade_name_ar ?? 'غير محدد' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">أول تعيين</span><strong class="font-mono text-slate-800">{{ $mFirstAppointDate ? $mFirstAppointDate->format('Y/m/d') : '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">تعيين أكاديمي</span><strong class="font-mono text-slate-800">{{ $employee->academicStaff?->academic_appointment_date ? $employee->academicStaff->academic_appointment_date->format('Y/m/d') : '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">مؤهل التعيين</span><strong class="text-slate-800">{{ $employee->appointmentQualLevel?->level_name_ar ?? '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">الرتبة عند التعيين</span><strong class="text-slate-800">{{ $mEarliestRankHistory?->academicRank?->rank_name_ar ?? '—' }}</strong></div>
            </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-2xs text-xs space-y-2">
            <h4 class="font-black text-slate-800 border-b border-slate-100 pb-1.5">المؤهلات العلمية</h4>
            @foreach(['الدكتوراة' => $mPhd, 'الماجستير' => $mMaster, 'البكالوريوس' => $mBachelor] as $qHeading => $qObj)
                <div class="bg-slate-50/80 border border-slate-100 rounded-lg p-2.5 text-compact space-y-1.5">
                    <div class="font-bold text-slate-900">
                        <span class="text-primary">{{ $qHeading }}:</span>
                        {{ $qObj?->specialization?->specialization_name_ar ?? ($qObj?->level?->level_name_ar ?? '—') }}
                    </div>
                    <div class="grid grid-cols-2 gap-1.5 text-slate-600">
                        <div><span class="text-2xs text-slate-400 block">الجامعة</span><strong class="text-slate-800">{{ $qObj?->university?->university_name_ar ?? '—' }}</strong></div>
                        <div><span class="text-2xs text-slate-400 block">الدولة</span><strong class="text-slate-800">{{ $qObj?->country?->country_name_ar ?? '—' }}</strong></div>
                        <div><span class="text-2xs text-slate-400 block">التقدير</span><strong class="text-slate-800">{{ $qObj?->grade_or_gpa ?? '—' }}</strong></div>
                        <div><span class="text-2xs text-slate-400 block">السنة</span><strong class="font-mono text-slate-800">{{ $qObj?->graduation_date ? $qObj->graduation_date->format('Y') : '—' }}</strong></div>
                    </div>
                </div>
            @endforeach
        </div>

        @if($employee->isHourly())
            @php
                $mHourly = $employee->hourlyContractor;
                $mLatestContract = $mHourly?->latestContract;
            @endphp
            <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-2xs text-xs space-y-2">
                <h4 class="font-black text-slate-800 border-b border-slate-100 pb-1.5">التعاقد والعقد الحالي</h4>
                <div class="grid grid-cols-2 gap-2.5 text-compact">
                    <div><span class="text-2xs text-slate-400 block">تصنيف الوظيفة</span><strong class="text-slate-800">{{ $mHourly ? \App\Support\StaffConstants::hourlyClassificationLabel($mHourly->job_classification) : 'غير محدد' }}</strong></div>
                    <div><span class="text-2xs text-slate-400 block">أول تعاقد</span><strong class="font-mono text-slate-800">{{ $mHourly?->first_contract_date?->format('Y/m/d') ?? '—' }}</strong></div>
                    <div><span class="text-2xs text-slate-400 block">رقم العقد</span><strong class="font-mono text-slate-800">{{ $mLatestContract?->contract_number ?? '—' }}</strong></div>
                    <div><span class="text-2xs text-slate-400 block">الساعات الأسبوعية</span><strong class="text-slate-800">{{ $mLatestContract?->weekly_hours ?? $mHourly?->weekly_hours ?? '—' }} س</strong></div>
                    <div><span class="text-2xs text-slate-400 block">المدة</span><strong class="font-mono text-slate-800">{{ ($mLatestContract?->contract_start_date ?? $mHourly?->contract_start_date)?->format('Y/m/d') ?? '—' }} → {{ ($mLatestContract?->contract_end_date ?? $mHourly?->contract_end_date)?->format('Y/m/d') ?? 'مفتوح' }}</strong></div>
                    <div><span class="text-2xs text-slate-400 block">حالة العقد</span><strong class="text-slate-800">{{ $mLatestContract?->contract_status_label ?? '—' }}</strong></div>
                </div>
            </div>
        @endif

        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-2xs text-xs space-y-2">
            <div class="flex items-center justify-between border-b border-slate-100 pb-1.5">
                <h4 class="font-black text-slate-800">آخر قرار والملف الإلكتروني</h4>
                @if($mFirstDocVersion)
                    <a href="{{ route('archive.preview', $mFirstDocVersion->document_version_id) }}" target="_blank" class="px-2.5 py-0.5 rounded-md bg-primary/10 text-primary font-bold text-2xs">فتح الملف</a>
                @endif
            </div>
            <div class="grid grid-cols-2 gap-2.5 text-compact">
                <div><span class="text-2xs text-slate-400 block">رقم القرار</span><strong class="font-mono text-slate-800">{{ $latestDecision?->decision_number ?? '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">نوع القرار</span><strong class="text-slate-800">{{ $latestDecision?->type?->type_name_ar ?? '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">من / إلى</span><strong class="font-mono text-slate-800">{{ $latestDecision?->effective_start_date ? $latestDecision->effective_start_date->format('Y/m/d') : '—' }} → {{ $latestDecision?->effective_end_date ? $latestDecision->effective_end_date->format('Y/m/d') : '—' }}</strong></div>
                <div><span class="text-2xs text-slate-400 block">حالة القرار</span><strong class="text-slate-800">{{ $latestDecision ? ($latestDecision->is_valid ? 'سارٍ' : 'غير سارٍ') : '—' }}</strong></div>
            </div>
            @if($employee->notes)
                <div class="text-compact text-slate-600 pt-1.5 border-t border-slate-100"><span class="font-bold text-slate-700">ملاحظات:</span> {{ $employee->notes }}</div>
            @endif
        </div>
    </div>
@endif

<!-- مساحة المعاينة الحاوية القابلة للتمرير والقرص باللمس (مخفية افتراضياً على الهاتف حتى يضغط المستخدم ورقة A4، ودائمة الظهور في الطباعة والديسكتوب) -->
<div id="report-preview-container" data-employee-id="{{ $employee?->employee_id }}" class="allow-zoom {{ $employee ? 'hidden md:flex' : 'flex' }} print:!flex flex-1 overflow-auto no-scrollbar p-2 pb-12 md:pb-2 justify-center items-start min-h-0 relative select-none print:p-0 print:overflow-visible w-full max-w-full" data-allow-zoom="true">
    @if(!$employee)
        <div class="bg-white p-6 text-center rounded border border-slate-300 my-auto text-xs shadow-md max-w-sm mx-auto">
            <i class="fa-solid fa-user-tie text-3xl text-slate-300 mb-2 block"></i>
            <p class="font-bold text-slate-600 mb-3">اختر أحد أعضاء الكادر من القائمة لعرض بيان حالته الرسمي.</p>
            <x-button type="button" variant="primary" size="sm" onclick="openEmpDrawer()" class="md:hidden px-3 rounded gap-2 shadow">
                <i class="fa-solid fa-users text-gold"></i>
                <span>فتح قائمة الكادر للاختيار</span>
                <i class="fa-solid fa-chevron-left text-xs"></i>
            </x-button>
        </div>
    @else
        @php
            $primaryRec = $employee->active_employment;
            $ou = $employee->current_unit;
            $faculty = $ou?->rootBranchUnit() ?? $ou;
            $dept = $ou?->subUnitOrDepartment();
            $payroll = $employee->latestPayroll;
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
            $docNum = $firstDoc?->auto_link_number ?? ($employee->employee_number ?: '—');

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

        <!-- مستند A4 الرسمي مع التحجيم الأصلي المدمج دون انفصال الطبقات -->
        <div id="a4-paper" class="bg-white border border-slate-400 shadow-xl p-5 text-slate-900 text-xs space-y-2.5 print:border-none print:shadow-none print:p-0 print:max-w-none print:w-full shrink-0"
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
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ $employee->place_of_birth ?? '-' }}</td>
                </tr>
            </table>

            <!-- 3. جدول البيانات بحسب كشف الراتب -->
            <table class="w-full text-center border border-black border-collapse text-[11px] font-bold" style="border: 1.5px solid black;">
                <tr>
                    <td rowspan="2" style="background-color: #eae5d9; border: 1px solid black; width: 14%; padding: 4px; font-size: 10px;">البيانات بحسب كشف الراتب</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 28%; padding: 3px;">الحالة بحسب كشف الراتب</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 30%; padding: 3px;">الوظيفة الحالية بكشف الراتب</td>
                    <td style="background-color: #eae5d9; border: 1px solid black; width: 28%; padding: 3px;">الدرجة بحسب كشف الراتب</td>
                </tr>
                <tr>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ $payroll?->payrollStatus?->status_name_ar ?? 'غير محدد' }}</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ $payroll?->jobTitle?->title_name_ar ?? $primaryRec?->jobTitle?->title_name_ar ?? 'غير محدد' }}</td>
                    <td style="background-color: #ffffff; border: 1px solid black; padding: 3px;">{{ $payroll?->jobGrade?->grade_name_ar ?? $employee->current_job_grade?->grade_name_ar ?? 'غير محدد' }}</td>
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
                        {{ $bachelor?->grade_or_gpa ?? '—' }}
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
                        {{ $master?->grade_or_gpa ?? '—' }}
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
                        {{ $phd?->grade_or_gpa ?? '—' }}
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
                        {{ $latestDecision ? ($latestDecision->is_valid ? 'سارٍ' : 'غير سارٍ') : '—' }}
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
    @endif
</div>
