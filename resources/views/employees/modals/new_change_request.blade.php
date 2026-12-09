@php
    $crUser = \App\Models\AppUser::current();
    $crIsSuperAdmin = $crUser?->isSuperAdmin() ?? false;
    $crCanConfidential = $crUser?->canViewConfidentialDocuments() ?? false;
    $crCanAcad = $crUser?->canAccessStaffType('academic') ?? true;
    $crCanAdmin = $crUser?->canAccessStaffType('administrative') ?? true;
    $crRankMeta = $employee->isAcademic()
        ? app(\App\Services\CareerProgressionService::class)->rankSelectionMetaFor($employee)
        : ['current_rank' => null, 'next_rank' => null, 'allowed_ids' => [], 'held_ids' => []];
    $latestCrContract = $employee->hourlyContractor?->latestContract;
    $activeUnitAssign = $employee->currentUnitAssignment ?? $employee->latestUnitAssignment;
    $activeEmpRecord = $employee->active_employment;
    $activeRankHist = $employee->academicStaff?->currentRankAssignment;
    $activeGradeHist = $employee->administrativeStaff?->currentGradeAssignment;
    $latestPayrollRec = $employee->latestPayroll;
@endphp

<x-modal id="modal-new-change-request" title="تقديم طلب اعتماد أو تعديل رسمي" icon="fa-solid fa-code-pull-request" iconClass="text-amber-400" headerClass="bg-indigo-900 text-white border-b border-indigo-800" maxWidth="max-w-2xl">
    <form id="cr-form" method="POST" action="{{ route('change_requests.store') }}" enctype="multipart/form-data"
          data-employee-id="{{ $employee->employee_id }}"
          data-preview-url="{{ route('change_requests.preview_route') }}"
          onsubmit="return prepareChangeRequest(event)"
          class="p-3.5 sm:p-4 space-y-3 text-xs">
        @csrf
        <input type="hidden" name="employee_id" value="{{ $employee->employee_id }}">
        <input type="hidden" name="request_type" id="cr_hidden_request_type" value="modification">
        <input type="hidden" name="target_table" id="cr_hidden_target_table" value="employees">
        <input type="hidden" name="target_record_id" id="cr_hidden_target_record_id" value="{{ $employee->employee_id }}">
        <input type="hidden" name="change_category" id="cr_hidden_change_category" value="personal_data">
        <input type="hidden" name="proposed_changes_raw" id="cr_proposed_changes_raw">

        {{-- الخطوة 1: اختيار التصنيف --}}
        <div class="space-y-1.5">
            <x-form.select id="cr_category_select" label="1. اختر التصنيف / السجل المطلوب" required onchange="toggleCrFields(this.value)" class="font-bold focus:border-indigo-600">
                <option value="">-- اختر التصنيف المطلوب تعديله أو إضافته --</option>
                <option value="personal">البيانات الأساسية والشخصية (الاسم، الهوية، التواصل، التعيين الأول)</option>
                @if($employee->isAcademic() && $crCanAcad)
                    <option value="academic_profile">بيانات الكادر الأكاديمي (تاريخ التعيين الأكاديمي / رئاسة القسم)</option>
                    <option value="rank">الرتبة العلمية للأكاديمي (ترقية أو تعديل سجل)</option>
                @endif
                @if($employee->isAdministrative() && $crCanAdmin)
                    <option value="admin_profile">بيانات الكادر الإداري (تاريخ التعيين / طبيعة العقد)</option>
                    <option value="grade">الدرجة الوظيفية للإداري (إضافة أو تعديل درجة)</option>
                @endif
                @if($employee->isHourly())
                    <option value="hourly_profile">بيانات تصنيف المتعاقد (تاريخ التعاقد الأول / التصنيف)</option>
                    <option value="contract">عقود المتعاقد والأجر (إضافة أو تعديل عقد)</option>
                @endif
                <option value="unit_assignment">الوحدة التنظيمية والتكليف / النقل (هيكل الجامعة)</option>
                <option value="employment">السجل الوظيفي (الموقف، الحالة، المسمى الوظيفي)</option>
                <option value="qualification">المؤهلات العلمية والشهادات</option>
                <option value="payroll">كشف الراتب الشهري (الحالة، الوظيفة، الدرجة)</option>
                <option value="document">الأرشيف الرقمي والوثائق (إرفاق وثيقة أو تعديل بياناتها)</option>
                @if($crIsSuperAdmin)
                    <option value="custom">وضع متقدم (JSON مباشر لمدير النظام)</option>
                @endif
            </x-form.select>
        </div>

        {{-- رسالة إرشادية قبل اختيار التصنيف --}}
        <div id="cr-empty-state" class="p-4 bg-slate-50 border border-dashed border-slate-300 rounded-lg text-center text-slate-600 space-y-1">
            <i class="fa-solid fa-layer-group text-lg text-indigo-400"></i>
            <p class="font-bold text-slate-700">ابدأ باختيار التصنيف من القائمة أعلاه</p>
            <p class="text-2xs-plus text-slate-500">ستظهر لك خيارات السجل والحقول المحددة للتصنيف المختار فقط دون إظهار بقية البيانات.</p>
        </div>

        {{-- محتوى الخطوات التالية (يظهر فقط بعد اختيار التصنيف) --}}
        <div id="cr-wizard-body" class="hidden space-y-3">

            {{-- شريط مسار الاعتماد التلقائي --}}
            <div id="cr-auto-route-preview" class="p-2.5 bg-indigo-50/80 border border-indigo-200 rounded-lg text-indigo-950 text-compact space-y-1.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold flex items-center gap-1.5">
                        <i class="fa-solid fa-route text-indigo-600"></i>
                        <span>التوجيه ومسار الاعتماد التلقائي:</span>
                    </span>
                    <span id="cr-route-authority-badge" class="px-2 py-0.5 rounded bg-indigo-900 text-white font-bold text-2xs">
                        جارٍ تحديد الجهة المختصة...
                    </span>
                </div>
                <div id="cr-route-stages-list" class="flex flex-wrap items-center gap-1.5 text-2xs-plus text-indigo-900">
                    <span class="text-slate-500">يتم تلقائياً مطابقة المعتمدين الأعلى رتبة ضمن النطاق الجغرافي والتخصص الوظيفي...</span>
                </div>
            </div>

            {{-- 1. البيانات الأساسية والشخصية (employees) --}}
            <div id="cr-group-personal" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="edit-only">
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="full_name_ar" data-cr-label="الاسم الكامل بالعربية" class="sm:col-span-2 hidden">
                        <x-form.input id="cr_emp_full_name" label="الاسم الكامل بالعربية" :value="$employee->full_name_ar" data-initial="{{ $employee->full_name_ar }}" data-field="full_name_ar" class="font-bold focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="gender" data-cr-label="الجنس" class="hidden">
                        <x-form.select id="cr_emp_gender" label="الجنس" data-initial="{{ \App\Support\StaffConstants::normalizeGender($employee->gender) ?? '' }}" data-field="gender" class="font-bold focus:border-indigo-600">
                            <option value="male" @selected(\App\Support\StaffConstants::isMale($employee->gender))>ذكر</option>
                            <option value="female" @selected(\App\Support\StaffConstants::isFemale($employee->gender))>أنثى</option>
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="national_id" data-cr-label="الرقم الوطني / الهوية" class="hidden">
                        <x-form.input id="cr_emp_national_id" label="الرقم الوطني / الهوية" :value="$employee->national_id" data-initial="{{ $employee->national_id ?? '' }}" data-field="national_id" dir="ltr" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="phone_number" data-cr-label="رقم الهاتف" class="hidden">
                        <x-form.input id="cr_phone" label="رقم الهاتف" :value="$employee->phone_number" data-initial="{{ $employee->phone_number ?? '' }}" data-field="phone_number" dir="ltr" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="email" data-cr-label="البريد الإلكتروني" class="hidden">
                        <x-form.input type="email" id="cr_emp_email" label="البريد الإلكتروني" :value="$employee->email" data-initial="{{ $employee->email ?? '' }}" data-field="email" dir="ltr" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="address" data-cr-label="عنوان السكن" class="hidden">
                        <x-form.input id="cr_emp_address" label="عنوان السكن" :value="$employee->address" data-initial="{{ $employee->address ?? '' }}" data-field="address" class="focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="date_of_birth" data-cr-label="تاريخ الميلاد" class="hidden">
                        <x-form.input type="date" id="cr_emp_dob" label="تاريخ الميلاد" :value="$employee->date_of_birth?->format('Y-m-d') ?? ''" data-initial="{{ $employee->date_of_birth?->format('Y-m-d') ?? '' }}" data-field="date_of_birth" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="place_of_birth" data-cr-label="محل الميلاد" class="hidden">
                        <x-form.input id="cr_emp_pob" label="محل الميلاد" :value="$employee->place_of_birth" data-initial="{{ $employee->place_of_birth ?? '' }}" data-field="place_of_birth" class="focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="first_appointment_date" data-cr-label="تاريخ التعيين أول مرة" class="hidden">
                        <x-form.input type="date" id="cr_emp_first_appt" label="تاريخ التعيين أول مرة" :value="$employee->first_appointment_date?->format('Y-m-d') ?? ''" data-initial="{{ $employee->first_appointment_date?->format('Y-m-d') ?? '' }}" data-field="first_appointment_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="initial_appointing_entity" data-cr-label="الجهة المعين بها أول مرة" class="hidden">
                        <x-form.input id="cr_entity" label="الجهة المعين بها أول مرة" :value="$employee->initial_appointing_entity" data-initial="{{ $employee->initial_appointing_entity ?? '' }}" data-field="initial_appointing_entity" class="focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="exact_specialization_id" data-cr-label="التخصص الدقيق" class="hidden">
                        <x-form.select id="cr_emp_spec_id" label="التخصص الدقيق" placeholder="-- غير محدد --" data-initial="{{ $employee->exact_specialization_id ?? '' }}" data-field="exact_specialization_id" class="focus:border-indigo-600">
                            @foreach($specializations as $sp)
                                <option value="{{ $sp->specialization_id }}" @selected($employee->exact_specialization_id === $sp->specialization_id)>{{ $sp->specialization_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="appointment_qual_level_id" data-cr-label="المؤهل عند التعيين" class="hidden">
                        <x-form.select id="cr_emp_qual_level_id" label="المؤهل عند التعيين" placeholder="-- غير محدد --" data-initial="{{ $employee->appointment_qual_level_id ?? '' }}" data-field="appointment_qual_level_id" class="focus:border-indigo-600">
                            @foreach($qualLevels as $ql)
                                <option value="{{ $ql->qualification_level_id }}" @selected((int)$employee->appointment_qual_level_id === (int)$ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="notes" data-cr-label="ملاحظات الملف الوظيفي" class="sm:col-span-2 hidden">
                        <x-form.textarea id="cr_emp_notes" label="ملاحظات الملف الوظيفي" :value="$employee->notes" data-initial="{{ $employee->notes ?? '' }}" data-field="notes" rows="2" class="focus:border-indigo-600" />
                    </div>
                </div>
            </div>

            {{-- 2A. بيانات الكادر الأكاديمي --}}
            @if($employee->isAcademic() && $crCanAcad)
            <div id="cr-group-academic_profile" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="edit-only">
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="academic_appointment_date" data-cr-label="تاريخ التعيين الأكاديمي" class="hidden">
                        <x-form.input type="date" id="cr_acad_appt_date" label="تاريخ التعيين الأكاديمي" :value="$employee->academicStaff?->academic_appointment_date?->format('Y-m-d') ?? ''" data-initial="{{ $employee->academicStaff?->academic_appointment_date?->format('Y-m-d') ?? '' }}" data-field="academic_appointment_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="is_department_head" data-cr-label="منصب رئيس قسم علمي" class="hidden flex items-end pb-1">
                        <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                            <input type="checkbox" id="cr_acad_is_dept_head" data-initial="{{ $employee->academicStaff?->is_department_head ? '1' : '0' }}" data-field="is_department_head" value="1" @checked($employee->academicStaff?->is_department_head) class="rounded border-slate-300 text-indigo-700">
                            <span>يشغل حالياً منصب رئيس قسم علمي</span>
                        </label>
                    </div>
                </div>
            </div>
            @endif

            {{-- 2B. بيانات الكادر الإداري --}}
            @if($employee->isAdministrative() && $crCanAdmin)
            <div id="cr-group-admin_profile" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="edit-only">
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="admin_appointment_date" data-cr-label="تاريخ التعيين الإداري" class="hidden">
                        <x-form.input type="date" id="cr_admin_appt_date" label="تاريخ التعيين الإداري" :value="$employee->administrativeStaff?->admin_appointment_date?->format('Y-m-d') ?? ''" data-initial="{{ $employee->administrativeStaff?->admin_appointment_date?->format('Y-m-d') ?? '' }}" data-field="admin_appointment_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="contract_type" data-cr-label="طبيعة العقد / التعيين" class="hidden">
                        <x-form.select id="cr_admin_contract_type" label="طبيعة العقد / التعيين" data-initial="{{ $employee->administrativeStaff?->contract_type ?? '' }}" data-field="contract_type" class="font-bold focus:border-indigo-600">
                            <option value="تعيين ثابت" @selected(in_array($employee->administrativeStaff?->contract_type, ['تعيين ثابت', 'دائم', null], true))>تعيين ثابت / دائم</option>
                            <option value="مؤقت" @selected($employee->administrativeStaff?->contract_type === 'مؤقت')>تعاقد مؤقت</option>
                            <option value="انتداب" @selected($employee->administrativeStaff?->contract_type === 'انتداب')>انتداب / تكليف إداري</option>
                        </x-form.select>
                    </div>
                </div>
            </div>
            @endif

            {{-- 2C. بيانات تصنيف المتعاقد --}}
            @if($employee->isHourly())
            <div id="cr-group-hourly_profile" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="edit-only">
                @php $currHourlyClass = $employee->hourlyContractor?->normalizedClassification() ?? 'administrative'; @endphp
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="first_contract_date" data-cr-label="تاريخ التعاقد الأول" class="hidden">
                        <x-form.input type="date" id="cr_hourly_first_date" label="تاريخ التعاقد الأول" :value="$employee->hourlyContractor?->first_contract_date?->format('Y-m-d') ?? ''" data-initial="{{ $employee->hourlyContractor?->first_contract_date?->format('Y-m-d') ?? '' }}" data-field="first_contract_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="job_classification" data-cr-label="تصنيف المتعاقد" class="hidden">
                        <x-form.select id="cr_hourly_job_class" label="تصنيف المتعاقد" data-initial="{{ $currHourlyClass }}" data-field="job_classification" class="font-bold focus:border-indigo-600">
                            @if($crCanAcad || $currHourlyClass === 'academic')
                                <option value="academic" @selected($currHourlyClass === 'academic')>متعاقد أكاديمي</option>
                            @endif
                            @if($crCanAdmin || $currHourlyClass === 'administrative')
                                <option value="administrative" @selected($currHourlyClass === 'administrative')>متعاقد إداري</option>
                            @endif
                        </x-form.select>
                    </div>
                </div>
            </div>
            @endif

            {{-- 3A. الرتبة العلمية للأكاديمي --}}
            @if($employee->isAcademic() && $crCanAcad)
            <div id="cr-group-rank" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="multi">
                <x-form.select id="cr_target_rank_history_id" label="2. اختر العملية أو السجل المستهدف" onchange="hydrateCrRecordSelection(this, 'rank')" class="font-bold focus:border-indigo-600">
                    <option value="" data-record="{{ json_encode(['academic_rank_id' => $crRankMeta['next_rank']?->academic_rank_id ?? '', 'start_date' => date('Y-m-d'), 'end_date' => '', 'is_current' => true], JSON_UNESCAPED_UNICODE) }}">+ تسجيل ترقية / رتبة علمية جديدة</option>
                    @foreach($employee->academicStaff?->rankHistories ?? [] as $rh)
                        <option value="{{ $rh->rank_history_id }}"
                                @selected($activeRankHist?->rank_history_id === $rh->rank_history_id)
                                data-record="{{ json_encode(['academic_rank_id' => $rh->academic_rank_id, 'start_date' => $rh->start_date?->format('Y-m-d') ?? '', 'end_date' => $rh->end_date?->format('Y-m-d') ?? '', 'is_current' => (bool) $rh->is_current], JSON_UNESCAPED_UNICODE) }}">
                            تعديل سجل: {{ $rh->academicRank?->rank_name_ar ?? 'رتبة' }} ({{ $rh->start_date?->format('Y-m-d') }})
                        </option>
                    @endforeach
                </x-form.select>
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="academic_rank_id" data-cr-label="الرتبة العلمية" class="sm:col-span-2">
                        <x-form.select id="cr_academic_rank_id" label="الرتبة العلمية" placeholder="-- اختر الرتبة --" data-field="academic_rank_id" class="font-bold focus:border-indigo-600">
                            @foreach($ranks as $rk)
                                <option value="{{ $rk->academic_rank_id }}" @selected($activeRankHist?->academic_rank_id === $rk->academic_rank_id)>{{ $rk->rank_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="start_date" data-cr-label="تاريخ بدء الرتبة">
                        <x-form.input type="date" id="cr_rank_start_date" label="تاريخ بدء الرتبة" :value="$activeRankHist?->start_date?->format('Y-m-d') ?? date('Y-m-d')" data-field="start_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="end_date" data-cr-label="تاريخ الانتهاء">
                        <x-form.input type="date" id="cr_rank_end_date" label="تاريخ الانتهاء" :value="$activeRankHist?->end_date?->format('Y-m-d') ?? ''" data-field="end_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="is_current" data-cr-label="اعتماد كالرتبة العلمية الحالية" class="sm:col-span-2">
                        <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                            <input type="checkbox" id="cr_rank_is_current" value="1" data-field="is_current" @checked($activeRankHist ? (bool) $activeRankHist->is_current : true) class="rounded border-slate-300 text-indigo-700">
                            <span>اعتماد كالرتبة العلمية الحالية للكادر</span>
                        </label>
                    </div>
                </div>
            </div>
            @endif

            {{-- 3B. الدرجة الوظيفية للإداري --}}
            @if($employee->isAdministrative() && $crCanAdmin)
            <div id="cr-group-grade" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="multi">
                <x-form.select id="cr_target_grade_history_id" label="2. اختر العملية أو السجل المستهدف" onchange="hydrateCrRecordSelection(this, 'grade')" class="font-bold focus:border-indigo-600">
                    <option value="" data-record="{{ json_encode(['job_grade_id' => '', 'start_date' => date('Y-m-d'), 'end_date' => '', 'is_current' => true], JSON_UNESCAPED_UNICODE) }}">+ تسجيل درجة وظيفية جديدة</option>
                    @foreach($employee->administrativeStaff?->gradeHistories ?? [] as $gh)
                        <option value="{{ $gh->admin_grade_history_id }}"
                                @selected($activeGradeHist?->admin_grade_history_id === $gh->admin_grade_history_id)
                                data-record="{{ json_encode(['job_grade_id' => $gh->job_grade_id, 'start_date' => $gh->start_date?->format('Y-m-d') ?? '', 'end_date' => $gh->end_date?->format('Y-m-d') ?? '', 'is_current' => (bool) $gh->is_current], JSON_UNESCAPED_UNICODE) }}">
                            تعديل سجل: {{ $gh->jobGrade?->grade_name_ar ?? 'درجة' }} ({{ $gh->start_date?->format('Y-m-d') }})
                        </option>
                    @endforeach
                </x-form.select>
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="job_grade_id" data-cr-label="الدرجة الوظيفية" class="sm:col-span-2">
                        <x-form.select id="cr_job_grade_id" label="الدرجة الوظيفية" placeholder="-- اختر الدرجة الوظيفية --" data-field="job_grade_id" class="font-bold focus:border-indigo-600">
                            @foreach($grades as $jg)
                                <option value="{{ $jg->job_grade_id }}" @selected($activeGradeHist?->job_grade_id === $jg->job_grade_id)>{{ $jg->grade_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="start_date" data-cr-label="تاريخ بدء الدرجة">
                        <x-form.input type="date" id="cr_grade_start_date" label="تاريخ بدء الدرجة" :value="$activeGradeHist?->start_date?->format('Y-m-d') ?? date('Y-m-d')" data-field="start_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="end_date" data-cr-label="تاريخ الانتهاء">
                        <x-form.input type="date" id="cr_grade_end_date" label="تاريخ الانتهاء" :value="$activeGradeHist?->end_date?->format('Y-m-d') ?? ''" data-field="end_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="is_current" data-cr-label="اعتماد كالدرجة الوظيفية الحالية" class="sm:col-span-2">
                        <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                            <input type="checkbox" id="cr_grade_is_current" value="1" data-field="is_current" @checked($activeGradeHist ? (bool) $activeGradeHist->is_current : true) class="rounded border-slate-300 text-indigo-700">
                            <span>اعتماد كالدرجة الوظيفية الحالية</span>
                        </label>
                    </div>
                </div>
            </div>
            @endif

            {{-- 3C. عقود المتعاقدين --}}
            @if($employee->isHourly())
            <div id="cr-group-contract" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="multi">
                <x-form.select id="cr_target_contract_id" label="2. اختر العملية أو العقد المستهدف" onchange="hydrateCrRecordSelection(this, 'contract')" class="font-bold focus:border-indigo-600">
                    <option value="" data-record="{{ json_encode(['contract_number' => '', 'wage_system' => 'hourly', 'approved_wage' => '', 'weekly_hours' => '', 'contract_start_date' => date('Y-m-d'), 'contract_end_date' => '', 'notes' => ''], JSON_UNESCAPED_UNICODE) }}">+ إضافة عقد جديد</option>
                    @foreach($employee->hourlyContractor?->contracts ?? [] as $cntItem)
                        <option value="{{ $cntItem->contract_id }}"
                                @selected($latestCrContract?->contract_id === $cntItem->contract_id)
                                data-record="{{ json_encode(['contract_number' => $cntItem->contract_number ?? '', 'wage_system' => $cntItem->normalized_wage_system ?? 'hourly', 'approved_wage' => $cntItem->approved_wage ?? '', 'weekly_hours' => $cntItem->weekly_hours ?? '', 'contract_start_date' => $cntItem->contract_start_date?->format('Y-m-d') ?? '', 'contract_end_date' => $cntItem->contract_end_date?->format('Y-m-d') ?? '', 'notes' => $cntItem->notes ?? ''], JSON_UNESCAPED_UNICODE) }}">
                            تعديل العقد: {{ $cntItem->contract_number ?: $cntItem->contract_start_date?->format('Y-m-d') }}
                        </option>
                    @endforeach
                </x-form.select>
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="contract_number" data-cr-label="رقم العقد">
                        <x-form.input id="cr_contract_number" label="رقم العقد" :value="$latestCrContract?->contract_number ?? ''" placeholder="تلقائي عند الترك فارغاً" data-field="contract_number" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="wage_system" data-cr-label="نظام الأجر">
                        <x-form.select id="cr_wage_system" label="نظام الأجر" data-field="wage_system" class="font-bold focus:border-indigo-600">
                            <option value="hourly" @selected(($latestCrContract?->normalized_wage_system ?? 'hourly') === 'hourly')>بالساعة</option>
                            <option value="monthly" @selected(($latestCrContract?->normalized_wage_system ?? '') === 'monthly')>شهري</option>
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="approved_wage" data-cr-label="الأجر المعتمد">
                        <x-form.input type="number" step="0.01" min="0" id="cr_approved_wage" label="الأجر المعتمد" :value="$latestCrContract?->approved_wage ?? ''" data-field="approved_wage" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="weekly_hours" data-cr-label="الساعات الأسبوعية">
                        <x-form.input type="number" min="1" max="168" id="cr_weekly_hours" label="الساعات الأسبوعية" :value="$latestCrContract?->weekly_hours ?? ''" data-field="weekly_hours" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="contract_start_date" data-cr-label="تاريخ بدء العقد">
                        <x-form.input type="date" id="cr_contract_start_date" label="تاريخ بدء العقد" :value="$latestCrContract?->contract_start_date?->format('Y-m-d') ?? date('Y-m-d')" data-field="contract_start_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="contract_end_date" data-cr-label="تاريخ انتهاء العقد">
                        <x-form.input type="date" id="cr_contract_end_date" label="تاريخ انتهاء العقد" :value="$latestCrContract?->contract_end_date?->format('Y-m-d') ?? ''" data-field="contract_end_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="notes" data-cr-label="ملاحظات العقد" class="sm:col-span-2">
                        <x-form.textarea id="cr_contract_notes" label="ملاحظات العقد" :value="$latestCrContract?->notes ?? ''" data-field="notes" rows="2" class="focus:border-indigo-600" />
                    </div>
                </div>
            </div>
            @endif

            {{-- 4. الوحدة التنظيمية والتنقلات --}}
            <div id="cr-group-unit_assignment" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="multi">
                <x-form.select id="cr_target_unit_assignment_id" label="2. اختر العملية أو التكليف المستهدف" onchange="hydrateCrRecordSelection(this, 'unit_assignment')" class="font-bold focus:border-indigo-600">
                    <option value="" data-record="{{ json_encode(['organizational_unit_id' => '', 'start_date' => date('Y-m-d'), 'end_date' => '', 'is_primary_unit' => true], JSON_UNESCAPED_UNICODE) }}">+ طلب نقل أو تكليف لوحدة تنظيمية جديدة</option>
                    @foreach($employee->unitAssignments as $ua)
                        <option value="{{ $ua->unit_assignment_id }}"
                                @selected($activeUnitAssign?->unit_assignment_id === $ua->unit_assignment_id)
                                data-record="{{ json_encode(['organizational_unit_id' => $ua->organizational_unit_id, 'start_date' => $ua->start_date?->format('Y-m-d') ?? '', 'end_date' => $ua->end_date?->format('Y-m-d') ?? '', 'is_primary_unit' => (bool) $ua->is_primary_unit], JSON_UNESCAPED_UNICODE) }}">
                            تعديل تكليف: {{ $ua->organizationalUnit?->unit_name_ar ?? 'وحدة' }} ({{ $ua->start_date?->format('Y-m-d') }})
                        </option>
                    @endforeach
                </x-form.select>
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="organizational_unit_id" data-cr-label="الوحدة التنظيمية" class="sm:col-span-2">
                        <x-form.select id="cr_unit_org_id" label="الوحدة التنظيمية (الكلية / القسم / المركز)" placeholder="-- اختر الوحدة التنظيمية --" data-field="organizational_unit_id" class="font-bold focus:border-indigo-600">
                            @foreach($unitHierarchyOptions ?? [] as $opt)
                                <option value="{{ $opt['id'] }}" @selected($activeUnitAssign?->organizational_unit_id === $opt['id'])>
                                    {{ $opt['depth'] <= 2 ? $opt['name'].' (عام)' : $opt['indented_label'] }}
                                </option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="start_date" data-cr-label="تاريخ البدء">
                        <x-form.input type="date" id="cr_unit_start_date" label="تاريخ البدء" :value="$activeUnitAssign?->start_date?->format('Y-m-d') ?? date('Y-m-d')" data-field="start_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="end_date" data-cr-label="تاريخ الانتهاء">
                        <x-form.input type="date" id="cr_unit_end_date" label="تاريخ الانتهاء" :value="$activeUnitAssign?->end_date?->format('Y-m-d') ?? ''" data-field="end_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="is_primary_unit" data-cr-label="اعتماد كوحدة تنظيمية أساسية" class="sm:col-span-2">
                        <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                            <input type="checkbox" id="cr_unit_is_primary" value="1" data-field="is_primary_unit" @checked($activeUnitAssign ? (bool) $activeUnitAssign->is_primary_unit : true) class="rounded border-slate-300 text-indigo-700">
                            <span>اعتماد كوحدة تنظيمية أساسية للكادر</span>
                        </label>
                    </div>
                </div>
            </div>

            {{-- 5. السجل الوظيفي --}}
            <div id="cr-group-employment" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="multi">
                <x-form.select id="cr_target_employment_id" label="2. اختر العملية أو السجل الوظيفي" onchange="hydrateCrRecordSelection(this, 'employment')" class="font-bold focus:border-indigo-600">
                    <option value="" data-record="{{ json_encode(['job_position_id' => '', 'employment_status_id' => '', 'job_title_id' => '', 'start_date' => date('Y-m-d'), 'end_date' => '', 'is_primary' => true, 'notes' => ''], JSON_UNESCAPED_UNICODE) }}">+ إضافة سجل وظيفي جديد</option>
                    @foreach($employee->employmentRecords as $er)
                        <option value="{{ $er->employment_record_id }}"
                                @selected($activeEmpRecord?->employment_record_id === $er->employment_record_id)
                                data-record="{{ json_encode(['job_position_id' => (string) ($er->job_position_id ?? ''), 'employment_status_id' => (string) ($er->employment_status_id ?? ''), 'job_title_id' => $er->job_title_id ?? '', 'start_date' => $er->start_date?->format('Y-m-d') ?? '', 'end_date' => $er->end_date?->format('Y-m-d') ?? '', 'is_primary' => (bool) $er->is_primary, 'notes' => $er->notes ?? ''], JSON_UNESCAPED_UNICODE) }}">
                            تعديل سجل: {{ $er->jobTitle?->title_name_ar ?? ($er->employmentStatus?->status_name_ar ?? 'تكليف') }} ({{ $er->start_date?->format('Y-m-d') }})
                        </option>
                    @endforeach
                </x-form.select>
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="job_position_id" data-cr-label="الموقف الوظيفي">
                        <x-form.select id="cr_job_position_id" label="الموقف الوظيفي" placeholder="-- غير محدد --" data-field="job_position_id" class="font-bold focus:border-indigo-600">
                            @foreach($positions as $pos)
                                <option value="{{ $pos->job_position_id }}" @selected($activeEmpRecord?->job_position_id === $pos->job_position_id)>{{ $pos->position_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="employment_status_id" data-cr-label="الحالة الوظيفية">
                        <x-form.select id="cr_employment_status_id" label="الحالة الوظيفية" placeholder="-- غير محدد --" data-field="employment_status_id" class="font-bold focus:border-indigo-600">
                            @foreach($statuses as $st)
                                <option value="{{ $st->employment_status_id }}" @selected($activeEmpRecord?->employment_status_id === $st->employment_status_id)>{{ $st->status_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="job_title_id" data-cr-label="المسمى الوظيفي" class="sm:col-span-2">
                        <x-form.select id="cr_job_title_id" label="المسمى الوظيفي" placeholder="-- غير محدد --" data-field="job_title_id" class="font-bold focus:border-indigo-600">
                            @foreach($titles as $jt)
                                <option value="{{ $jt->job_title_id }}" @selected($activeEmpRecord?->job_title_id === $jt->job_title_id)>{{ $jt->title_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="start_date" data-cr-label="تاريخ البدء">
                        <x-form.input type="date" id="cr_emp_rec_start" label="تاريخ البدء" :value="$activeEmpRecord?->start_date?->format('Y-m-d') ?? date('Y-m-d')" data-field="start_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="end_date" data-cr-label="تاريخ الانتهاء">
                        <x-form.input type="date" id="cr_emp_rec_end" label="تاريخ الانتهاء" :value="$activeEmpRecord?->end_date?->format('Y-m-d') ?? ''" data-field="end_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="is_primary" data-cr-label="اعتماد كالسجل الوظيفي الرئيسي" class="sm:col-span-2">
                        <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                            <input type="checkbox" id="cr_emp_rec_is_primary" value="1" data-field="is_primary" @checked($activeEmpRecord ? (bool) $activeEmpRecord->is_primary : true) class="rounded border-slate-300 text-indigo-700">
                            <span>اعتماد كالسجل الوظيفي الرئيسي</span>
                        </label>
                    </div>
                    <div data-cr-field-row="notes" data-cr-label="ملاحظات السجل" class="sm:col-span-2">
                        <x-form.textarea id="cr_emp_rec_notes" label="ملاحظات السجل" :value="$activeEmpRecord?->notes ?? ''" data-field="notes" rows="2" class="focus:border-indigo-600" />
                    </div>
                </div>
            </div>

            {{-- 6. المؤهلات العلمية --}}
            <div id="cr-group-qualification" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="multi">
                <x-form.select id="cr_target_qual_id" label="2. اختر العملية أو المؤهل المستهدف" onchange="hydrateCrRecordSelection(this, 'qualification')" class="font-bold focus:border-indigo-600">
                    <option value="" data-record="{{ json_encode(['qualification_level_id' => '', 'degree_title' => '', 'specialization_id' => '', 'university_id' => '', 'country_id' => '', 'grade_or_gpa' => '', 'study_mode' => 'internal', 'dispatch_decision_id' => '', 'graduation_date' => '', 'award_date' => '', 'is_highest_qualification' => false], JSON_UNESCAPED_UNICODE) }}">+ إضافة مؤهل علمي جديد</option>
                    @foreach($employee->qualifications as $q)
                        <option value="{{ $q->qualification_id }}"
                                data-record="{{ json_encode(['qualification_level_id' => (string) ($q->qualification_level_id ?? ''), 'degree_title' => $q->degree_title ?? '', 'specialization_id' => $q->specialization_id ?? '', 'university_id' => $q->university_id ?? '', 'country_id' => (string) ($q->country_id ?? ''), 'grade_or_gpa' => $q->grade_or_gpa ?? '', 'study_mode' => $q->study_mode ?? 'internal', 'dispatch_decision_id' => $q->dispatch_decision_id ?? '', 'graduation_date' => $q->graduation_date?->format('Y-m-d') ?? '', 'award_date' => $q->award_date?->format('Y-m-d') ?? '', 'is_highest_qualification' => (bool) $q->is_highest_qualification], JSON_UNESCAPED_UNICODE) }}">
                            تعديل: {{ $q->level?->level_name_ar ?? 'مؤهل' }} — {{ $q->degree_title }}
                        </option>
                    @endforeach
                </x-form.select>
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="qualification_level_id" data-cr-label="المستوى العلمي">
                        <x-form.select id="cr_qual_level_id" label="المستوى العلمي" placeholder="-- اختر المستوى --" data-field="qualification_level_id" class="font-bold focus:border-indigo-600">
                            @foreach($qualLevels as $ql)
                                <option value="{{ $ql->qualification_level_id }}">{{ $ql->level_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="degree_title" data-cr-label="عنوان الدرجة العلمية">
                        <x-form.input id="cr_qual_degree_title" label="عنوان الدرجة العلمية" placeholder="مثال: دكتوراه في الهندسة" data-field="degree_title" class="font-bold focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="specialization_id" data-cr-label="التخصص العلمي الدقيق">
                        <x-form.select id="cr_qual_spec_id" label="التخصص العلمي الدقيق" placeholder="-- غير محدد --" data-field="specialization_id" class="focus:border-indigo-600">
                            @foreach($specializations as $sp)
                                <option value="{{ $sp->specialization_id }}">{{ $sp->specialization_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="university_id" data-cr-label="الجامعة المانحة">
                        <x-form.select id="cr_qual_university_id" label="الجامعة المانحة" placeholder="-- غير محدد --" data-field="university_id" class="focus:border-indigo-600">
                            @foreach($universities as $un)
                                <option value="{{ $un->university_id }}">{{ $un->university_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="country_id" data-cr-label="الدولة">
                        <x-form.select id="cr_qual_country_id" label="الدولة" placeholder="-- غير محدد --" data-field="country_id" class="focus:border-indigo-600">
                            @foreach($countries as $co)
                                <option value="{{ $co->country_id }}">{{ $co->country_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="grade_or_gpa" data-cr-label="التقدير / المعدل">
                        <x-form.input id="cr_qual_gpa" label="التقدير / المعدل" placeholder="امتياز / 92%" data-field="grade_or_gpa" class="focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="study_mode" data-cr-label="نمط الدراسة">
                        <x-form.select id="cr_qual_study_mode" label="نمط الدراسة" data-field="study_mode" class="focus:border-indigo-600">
                            <option value="internal">دراسة داخلية</option>
                            <option value="external">ابتعاث خارجي</option>
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="dispatch_decision_id" data-cr-label="قرار الابتعاث">
                        <x-form.select id="cr_qual_dispatch_dec_id" label="قرار الابتعاث (إن وجد)" placeholder="-- بدون --" data-field="dispatch_decision_id" class="focus:border-indigo-600">
                            @foreach($employee->decisions as $decItem)
                                <option value="{{ $decItem->decision_id }}">{{ $decItem->decision_number }} — {{ $decItem->type?->type_name_ar ?? 'قرار' }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="graduation_date" data-cr-label="تاريخ التخرج">
                        <x-form.input type="date" id="cr_qual_grad_date" label="تاريخ التخرج" data-field="graduation_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="award_date" data-cr-label="تاريخ المنح / المعادلة">
                        <x-form.input type="date" id="cr_qual_award_date" label="تاريخ المنح / المعادلة" data-field="award_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="is_highest_qualification" data-cr-label="اعتماد كأعلى مؤهل علمي" class="sm:col-span-2">
                        <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                            <input type="checkbox" id="cr_qual_is_highest" value="1" data-field="is_highest_qualification" class="rounded border-slate-300 text-indigo-700">
                            <span>اعتماد كأعلى مؤهل علمي للكادر</span>
                        </label>
                    </div>
                </div>
            </div>

            {{-- 7. كشف الراتب الشهري --}}
            <div id="cr-group-payroll" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="multi">
                <x-form.select id="cr_target_payroll_id" label="2. اختر العملية أو سجل كشف الراتب" onchange="hydrateCrRecordSelection(this, 'payroll')" class="font-bold focus:border-indigo-600">
                    <option value="" data-record="{{ json_encode(['payroll_month' => date('Y-m'), 'payroll_status_id' => '', 'job_title_id' => '', 'job_grade_id' => '', 'notes' => ''], JSON_UNESCAPED_UNICODE) }}">+ إضافة سجل كشف راتب جديد</option>
                    @foreach($employee->payrollRecords as $pr)
                        <option value="{{ $pr->payroll_id }}"
                                @selected($latestPayrollRec?->payroll_id === $pr->payroll_id)
                                data-record="{{ json_encode(['payroll_month' => $pr->payroll_month ?? date('Y-m'), 'payroll_status_id' => (string) ($pr->payroll_status_id ?? ''), 'job_title_id' => $pr->job_title_id ?? '', 'job_grade_id' => $pr->job_grade_id ?? '', 'notes' => $pr->notes ?? ''], JSON_UNESCAPED_UNICODE) }}">
                            تعديل كشف: {{ $pr->payroll_month }} ({{ $pr->payrollStatus?->status_name_ar ?? 'كشف' }})
                        </option>
                    @endforeach
                </x-form.select>
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="payroll_month" data-cr-label="شهر الكشف">
                        <x-form.input id="cr_payroll_month" label="شهر الكشف" :value="$latestPayrollRec?->payroll_month ?? date('Y-m')" placeholder="2026-12" data-field="payroll_month" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="payroll_status_id" data-cr-label="الحالة بكشف الراتب">
                        <x-form.select id="cr_payroll_status_id" label="الحالة بكشف الراتب" placeholder="-- بدون تغيير --" data-field="payroll_status_id" class="font-bold focus:border-indigo-600">
                            @foreach($payrollStatuses as $ps)
                                <option value="{{ $ps->payroll_status_id }}" @selected($latestPayrollRec?->payroll_status_id === $ps->payroll_status_id)>{{ $ps->status_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="job_title_id" data-cr-label="الوظيفة بكشف الراتب">
                        <x-form.select id="cr_payroll_job_title_id" label="الوظيفة بكشف الراتب" placeholder="-- بدون تغيير --" data-field="job_title_id" class="font-bold focus:border-indigo-600">
                            @foreach($titles as $jt)
                                <option value="{{ $jt->job_title_id }}" @selected($latestPayrollRec?->job_title_id === $jt->job_title_id)>{{ $jt->title_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="job_grade_id" data-cr-label="الدرجة بكشف الراتب">
                        <x-form.select id="cr_payroll_job_grade_id" label="الدرجة بكشف الراتب" placeholder="-- بدون تغيير --" data-field="job_grade_id" class="font-bold focus:border-indigo-600">
                            @foreach($grades as $jg)
                                <option value="{{ $jg->job_grade_id }}" @selected($latestPayrollRec?->job_grade_id === $jg->job_grade_id)>{{ $jg->grade_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="notes" data-cr-label="ملاحظات الكشف" class="sm:col-span-2">
                        <x-form.textarea id="cr_payroll_notes" label="ملاحظات الكشف" :value="$latestPayrollRec?->notes ?? ''" data-field="notes" rows="2" class="focus:border-indigo-600" />
                    </div>
                </div>
            </div>

            {{-- 8. الأرشيف الرقمي والوثائق --}}
            <div id="cr-group-document" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3" data-cr-mode="multi">
                <x-form.select id="cr_target_doc_id" label="2. اختر العملية الأرشيفية" onchange="hydrateCrRecordSelection(this, 'document')" class="font-bold focus:border-indigo-600">
                    <option value="" data-record="{{ json_encode(['document_type_id' => '', 'document_title' => '', 'auto_link_number' => '', 'document_date' => date('Y-m-d'), 'qualification_id' => '', 'decision_id' => '', 'contract_id' => '', 'is_confidential' => false], JSON_UNESCAPED_UNICODE) }}">+ طلب أرشفة وثيقة رقمية جديدة</option>
                    @foreach($employee->documents as $docItem)
                        <option value="{{ $docItem->document_id }}"
                                data-record="{{ json_encode(['document_type_id' => (string) ($docItem->document_type_id ?? ''), 'document_title' => $docItem->document_title ?? '', 'auto_link_number' => $docItem->auto_link_number ?? '', 'document_date' => $docItem->document_date?->format('Y-m-d') ?? '', 'qualification_id' => $docItem->qualification_id ?? '', 'decision_id' => $docItem->decision_id ?? '', 'contract_id' => $docItem->contract_id ?? '', 'is_confidential' => (bool) $docItem->is_confidential], JSON_UNESCAPED_UNICODE) }}">
                            تعديل بيانات وثيقة: {{ $docItem->document_title }}
                        </option>
                    @endforeach
                </x-form.select>
                <div data-cr-picker-wrap class="space-y-1.5"></div>
                <div data-cr-fields-list class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div data-cr-field-row="document_type_id" data-cr-label="نوع الوثيقة">
                        <x-form.select id="cr_doc_type_id" label="نوع الوثيقة" data-field="document_type_id" class="font-bold focus:border-indigo-600">
                            @foreach($docTypes as $dtp)
                                <option value="{{ $dtp->document_type_id }}">{{ $dtp->type_name_ar }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    <div data-cr-field-row="document_title" data-cr-label="عنوان الوثيقة">
                        <x-form.input id="cr_doc_title" label="عنوان الوثيقة" placeholder="مثال: شهادة خبرة أو قرار إداري" data-field="document_title" class="font-bold focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="auto_link_number" data-cr-label="رقم القيد / الربط الآلي">
                        <x-form.input id="cr_doc_link_number" label="رقم القيد / الربط الآلي" placeholder="اختياري" data-field="auto_link_number" class="font-mono focus:border-indigo-600" />
                    </div>
                    <div data-cr-field-row="document_date" data-cr-label="تاريخ الوثيقة">
                        <x-form.input type="date" id="cr_doc_date" label="تاريخ الوثيقة" :value="date('Y-m-d')" data-field="document_date" class="font-mono focus:border-indigo-600" />
                    </div>
                    @if($employee->qualifications->count() > 0)
                    <div data-cr-field-row="qualification_id" data-cr-label="مرتبطة بمؤهل">
                        <x-form.select id="cr_doc_qual_id" label="مرتبطة بمؤهل (اختياري)" placeholder="-- غير مرتبط --" data-field="qualification_id" class="focus:border-indigo-600">
                            @foreach($employee->qualifications as $qItem)
                                <option value="{{ $qItem->qualification_id }}">{{ $qItem->level?->level_name_ar ?? 'مؤهل' }} — {{ $qItem->degree_title }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    @endif
                    @if($employee->decisions->count() > 0)
                    <div data-cr-field-row="decision_id" data-cr-label="مرتبطة بقرار">
                        <x-form.select id="cr_doc_dec_id" label="مرتبطة بقرار (اختياري)" placeholder="-- غير مرتبط --" data-field="decision_id" class="focus:border-indigo-600">
                            @foreach($employee->decisions as $dItem)
                                <option value="{{ $dItem->decision_id }}">{{ $dItem->decision_number }} — {{ $dItem->type?->type_name_ar ?? 'قرار' }}</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    @endif
                    @if(($employee->hourlyContractor?->contracts?->count() ?? 0) > 0)
                    <div data-cr-field-row="contract_id" data-cr-label="مرتبطة بعقد">
                        <x-form.select id="cr_doc_contract_id" label="مرتبطة بعقد (اختياري)" placeholder="-- غير مرتبط --" data-field="contract_id" class="focus:border-indigo-600">
                            @foreach($employee->hourlyContractor->contracts as $cItem)
                                <option value="{{ $cItem->contract_id }}">{{ $cItem->contract_number ?: 'عقد' }} ({{ $cItem->contract_start_date?->format('Y-m-d') }})</option>
                            @endforeach
                        </x-form.select>
                    </div>
                    @endif
                    @if($crCanConfidential)
                    <div data-cr-field-row="is_confidential" data-cr-label="وثيقة سرية" class="sm:col-span-2">
                        <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                            <input type="checkbox" id="cr_doc_is_confidential" value="1" data-field="is_confidential" class="rounded border-slate-300 text-indigo-700">
                            <span>وثيقة سرية</span>
                        </label>
                    </div>
                    @endif
                    <div id="cr_doc_file_wrap" class="sm:col-span-2">
                        <x-form.input type="file" name="document_file" id="cr_doc_file" label="ملف الوثيقة الرقمي (PDF أو صورة)" accept="application/pdf,image/*" class="file:py-1 file:px-2.5 file:bg-indigo-800 file:text-white file:border-0 file:rounded file:text-xs" />
                    </div>
                </div>
            </div>

            @if($crIsSuperAdmin)
            {{-- 9. وضع متقدم لمدير النظام فقط --}}
            <div id="cr-group-custom" class="hidden space-y-2.5 bg-slate-50/70 border border-slate-200 rounded-lg p-3">
                <x-form.select id="cr_custom_target_table" label="الجدول المستهدف" onchange="document.getElementById('cr_hidden_target_table').value = this.value; refreshCrRoutePreview();" class="font-mono text-xs focus:border-indigo-600">
                    <option value="employees">employees</option>
                    <option value="academic_staff">academic_staff</option>
                    <option value="administrative_staff">administrative_staff</option>
                    <option value="hourly_contractors">hourly_contractors</option>
                    <option value="contractor_contracts">contractor_contracts</option>
                    <option value="employee_organizational_units">employee_organizational_units</option>
                    @if($employee->isAcademic())
                        <option value="academic_rank_histories">academic_rank_histories</option>
                    @endif
                    <option value="employment_records">employment_records</option>
                    <option value="administrative_grade_histories">administrative_grade_histories</option>
                    <option value="payroll_records">payroll_records</option>
                    <option value="employee_qualifications">employee_qualifications</option>
                    <option value="documents">documents</option>
                </x-form.select>
                <x-form.textarea id="cr_custom_raw" label="القيم المعدلة (JSON)" rows="3" placeholder='{"phone_number": "771234567"}' class="p-2.5 font-mono focus:border-indigo-600" />
            </div>
            @endif

            <x-form.textarea name="notes" id="cr_notes" label="مبرر التعديل / المرجع الرسمي" required rows="2" placeholder="بناءً على الوثائق الرسمية المرفقة..." class="focus:border-indigo-600" />
        </div>

        <x-modal-footer closeId="modal-new-change-request" submitLabel="إرسال للاعتماد التلقائي" submitClass="bg-indigo-800 hover:bg-indigo-900 text-white" submitIcon="fa-solid fa-paper-plane text-2xs" />
    </form>
</x-modal>
