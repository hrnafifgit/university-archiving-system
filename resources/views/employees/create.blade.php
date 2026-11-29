@extends('layouts.app')

@section('title', 'جامعة إب - إضافة كادر')

@section('content')
@php
    $selectedType = old('staff_type', 'academic');
    if (!in_array($selectedType, ['academic', 'administrative', 'dual', 'hourly'], true)) {
        $selectedType = 'academic';
    }

    $canApproveDirect = session('logged_scope_level') === 'system'
        || session('logged_role_code') === 'SUPER_ADMIN'
        || in_array('change_requests.approve', session('logged_permissions', []));
    $defaultApproval = $canApproveDirect ? 'approved' : 'pending';
    $inputCls = 'w-full bg-white border border-slate-300 rounded px-2 py-1 text-xs text-slate-800 focus:border-primary focus:outline-none';
    $labelCls = 'block text-[11px] font-bold text-slate-600 mb-0.5 truncate';
@endphp

<div class="w-full flex-1 flex flex-col min-h-0">
    <form id="main-staff-form" method="POST" action="{{ route('employees.store') }}" enctype="multipart/form-data" class="bg-white border border-slate-200 rounded-lg shadow-2xs flex-1 flex flex-col min-h-0 overflow-hidden">
        @csrf

        {{-- شريط علوي مضغوط: النوع + أفعال الحفظ والرجوع --}}
        <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2 shrink-0 select-none">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-extrabold text-slate-800">إضافة كادر</span>

                <div class="inline-flex flex-wrap items-center gap-0.5 bg-slate-200/70 p-0.5 rounded border border-slate-200">
                    @foreach(['academic' => 'أكاديمي', 'administrative' => 'إداري', 'dual' => 'مزدوج', 'hourly' => 'متعاقد'] as $typeKey => $typeLabel)
                        <label class="staff-type-pill cursor-pointer px-2.5 py-0.5 rounded text-[11px] font-bold transition {{ $selectedType === $typeKey ? 'bg-primary text-white' : 'text-slate-700 hover:bg-white/80' }}" data-type-card="{{ $typeKey }}">
                            <input type="radio" name="staff_type" value="{{ $typeKey }}" @checked($selectedType === $typeKey) onchange="handleStaffTypeChange(this.value)" class="sr-only">
                            <span>{{ $typeLabel }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <a href="{{ route('employees.index') }}" class="px-2.5 py-1 rounded bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 text-xs font-bold transition">
                    رجوع
                </a>
                <button type="submit" id="btn-save-staff" class="bg-primary hover:bg-primary-dark text-white font-bold px-3.5 py-1 rounded text-xs transition flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-floppy-disk text-[11px]"></i>
                    <span>حفظ</span>
                </button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-2.5 sm:p-3 space-y-2.5">
            {{-- الحقول الأساسية في شبكة عريضة ملائمة لشاشة الكمبيوتر --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs">
                <div class="sm:col-span-2">
                    <label class="{{ $labelCls }}">الاسم الكامل <span class="text-rose-600">*</span></label>
                    <input type="text" name="full_name_ar" required maxlength="150" autocomplete="name" value="{{ old('full_name_ar') }}" placeholder="الاسم الرباعي"
                           @class([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('full_name_ar')])>
                    @error('full_name_ar')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">الجنس <span class="text-rose-600">*</span></label>
                    <select name="gender" required @class([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('gender')])>
                        <option value="male" @selected(old('gender', 'male') === 'male')>ذكر</option>
                        <option value="female" @selected(old('gender') === 'female')>أنثى</option>
                    </select>
                    @error('gender')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div id="employee-number-field-wrapper">
                    <label class="{{ $labelCls }}">الرقم الوظيفي</label>
                    <input type="text" id="employee_number_input" name="employee_number" maxlength="50" dir="ltr" value="{{ old('employee_number') }}" placeholder="تلقائي"
                           @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('employee_number')])>
                    @error('employee_number')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">الرقم الوطني</label>
                    <input type="text" name="national_id" maxlength="30" inputmode="numeric" dir="ltr" value="{{ old('national_id') }}"
                           @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('national_id')])>
                    @error('national_id')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">الهاتف</label>
                    <input type="tel" name="phone_number" maxlength="25" inputmode="tel" dir="ltr" autocomplete="tel" value="{{ old('phone_number') }}"
                           @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('phone_number')])>
                    @error('phone_number')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">البريد الإلكتروني</label>
                    <input type="email" name="email" maxlength="120" dir="ltr" autocomplete="email" value="{{ old('email') }}"
                           @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('email')])>
                    @error('email')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">العنوان</label>
                    <input type="text" name="address" maxlength="200" value="{{ old('address') }}"
                           @class([$inputCls, 'border-rose-500' => $errors->has('address')])>
                    @error('address')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">تاريخ الميلاد</label>
                    <input type="date" name="date_of_birth" max="{{ date('Y-m-d') }}" value="{{ old('date_of_birth') }}"
                           @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('date_of_birth')])>
                    @error('date_of_birth')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">محل الميلاد</label>
                    <input type="text" name="place_of_birth" maxlength="100" value="{{ old('place_of_birth') }}"
                           @class([$inputCls, 'border-rose-500' => $errors->has('place_of_birth')])>
                    @error('place_of_birth')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">التعيين الأول</label>
                    <input type="date" name="first_appointment_date" value="{{ old('first_appointment_date') }}"
                           @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('first_appointment_date')])>
                    @error('first_appointment_date')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">جهة التعيين الأولى</label>
                    <input type="text" name="initial_appointing_entity" maxlength="150" value="{{ old('initial_appointing_entity') }}"
                           @class([$inputCls, 'border-rose-500' => $errors->has('initial_appointing_entity')])>
                    @error('initial_appointing_entity')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">التخصص الدقيق</label>
                    <select name="exact_specialization_id" @class([$inputCls, 'border-rose-500' => $errors->has('exact_specialization_id')])>
                        <option value="">--</option>
                        @foreach($specializations as $sp)
                            <option value="{{ $sp->specialization_id }}" @selected(old('exact_specialization_id') == $sp->specialization_id)>{{ $sp->specialization_name_ar }}</option>
                        @endforeach
                    </select>
                    @error('exact_specialization_id')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">المؤهل عند التعيين</label>
                    <select name="appointment_qual_level_id" @class([$inputCls, 'border-rose-500' => $errors->has('appointment_qual_level_id')])>
                        <option value="">--</option>
                        @foreach($qualLevels as $ql)
                            <option value="{{ $ql->qualification_level_id }}" @selected(old('appointment_qual_level_id') == $ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                        @endforeach
                    </select>
                    @error('appointment_qual_level_id')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">الاعتماد</label>
                    <select name="approval_status" @class([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('approval_status')])>
                        @foreach(\App\Support\StaffConstants::APPROVAL_STATUSES as $stKey => $stLabel)
                            <option value="{{ $stKey }}" @selected(old('approval_status', $defaultApproval) === $stKey)>{{ $stLabel }}</option>
                        @endforeach
                    </select>
                    @error('approval_status')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div class="sm:col-span-2">
                    <label class="{{ $labelCls }}">ملاحظات</label>
                    <input type="text" name="notes" maxlength="500" value="{{ old('notes') }}"
                           @class([$inputCls, 'border-rose-500' => $errors->has('notes')])>
                    @error('notes')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $labelCls }}">الصورة الشخصية</label>
                    <input type="file" name="photo_file" accept="image/jpeg,image/png,image/webp"
                           @class(['w-full bg-white border border-slate-300 rounded px-1.5 py-0.5 text-[11px] text-slate-700 file:py-0.5 file:px-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded file:font-bold', 'border-rose-500' => $errors->has('photo_file')])>
                    @error('photo_file')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- الحقول الخاصة بالتصنيف --}}
            <div class="pt-2 border-t border-slate-200 space-y-2">
                {{-- الأكاديمي --}}
                <div id="panel-academic" class="subtype-panel" data-staff-panel="academic">
                    <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs items-end">
                        <div class="lg:col-span-2">
                            <label class="{{ $labelCls }}">تاريخ التعيين الأكاديمي</label>
                            <input type="date" name="academic_appointment_date" value="{{ old('academic_appointment_date') }}"
                                   @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('academic_appointment_date')])>
                            @error('academic_appointment_date')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div class="lg:col-span-2">
                            <label class="{{ $labelCls }}">الرتبة العلمية</label>
                            <select name="academic_rank_id" @class([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('academic_rank_id')])>
                                <option value="">--</option>
                                @foreach($ranks as $rk)
                                    <option value="{{ $rk->academic_rank_id }}" @selected(old('academic_rank_id') == $rk->academic_rank_id)>{{ $rk->rank_name_ar }}</option>
                                @endforeach
                            </select>
                            @error('academic_rank_id')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div class="lg:col-span-2 pb-1">
                            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                                <input type="checkbox" name="is_department_head" value="1" @checked(old('is_department_head')) class="rounded text-primary">
                                <span>رئيس قسم علمي</span>
                            </label>
                        </div>
                    </div>
                </div>

                {{-- الإداري --}}
                <div id="panel-administrative" class="subtype-panel hidden" data-staff-panel="administrative">
                    <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs">
                        <div class="lg:col-span-2">
                            <label class="{{ $labelCls }}">تاريخ التعيين الإداري</label>
                            <input type="date" name="admin_appointment_date" value="{{ old('admin_appointment_date') }}"
                                   @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('admin_appointment_date')])>
                            @error('admin_appointment_date')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div class="lg:col-span-2">
                            <label class="{{ $labelCls }}">نوع العقد</label>
                            <select name="contract_type" @class([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('contract_type')])>
                                <option value="">--</option>
                                <option value="تعيين ثابت" @selected(old('contract_type') === 'تعيين ثابت')>تعيين ثابت</option>
                                <option value="دائم" @selected(old('contract_type') === 'دائم')>دائم</option>
                                <option value="مؤقت" @selected(old('contract_type') === 'مؤقت')>مؤقت</option>
                                <option value="انتداب" @selected(old('contract_type') === 'انتداب')>انتداب</option>
                            </select>
                            @error('contract_type')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div class="lg:col-span-2">
                            <label class="{{ $labelCls }}">الدرجة الوظيفية</label>
                            <select name="job_grade_id" @class([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('job_grade_id')])>
                                <option value="">--</option>
                                @foreach($grades as $grd)
                                    <option value="{{ $grd->job_grade_id }}" @selected(old('job_grade_id') == $grd->job_grade_id)>{{ $grd->grade_name_ar }}</option>
                                @endforeach
                            </select>
                            @error('job_grade_id')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>

                {{-- المتعاقد --}}
                <div id="panel-hourly" class="subtype-panel hidden" data-staff-panel="hourly">
                    <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs">
                        <div>
                            <label class="{{ $labelCls }}">تاريخ التعاقد الأول</label>
                            <input type="date" name="first_contract_date" value="{{ old('first_contract_date') }}"
                                   @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('first_contract_date')])>
                            @error('first_contract_date')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">تصنيف الوظيفة</label>
                            <select name="job_classification" @class([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('job_classification')])>
                                <option value="">--</option>
                                <option value="أكاديمي" @selected(old('job_classification') === 'أكاديمي')>أكاديمي</option>
                                <option value="إداري" @selected(old('job_classification') === 'إداري')>إداري</option>
                                <option value="فني" @selected(old('job_classification') === 'فني')>فني</option>
                            </select>
                            @error('job_classification')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">رقم العقد</label>
                            <input type="text" name="contract_number" maxlength="50" dir="ltr" value="{{ old('contract_number') }}"
                                   @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('contract_number')])>
                            @error('contract_number')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">نظام الأجر</label>
                            <select name="wage_system" @class([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('wage_system')])>
                                <option value="hourly" @selected(old('wage_system', 'hourly') === 'hourly')>بالساعة</option>
                                <option value="monthly" @selected(old('wage_system') === 'monthly')>شهري</option>
                            </select>
                            @error('wage_system')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">الأجر المعتمد</label>
                            <input type="number" step="0.01" min="0" name="approved_wage" dir="ltr" value="{{ old('approved_wage') }}" placeholder="0.00"
                                   @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('approved_wage')])>
                            @error('approved_wage')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">الساعات الأسبوعية</label>
                            <input type="number" min="1" max="168" name="weekly_hours" dir="ltr" value="{{ old('weekly_hours') }}"
                                   @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('weekly_hours')])>
                            @error('weekly_hours')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">بدء العقد</label>
                            <input type="date" name="contract_start_date" value="{{ old('contract_start_date') }}"
                                   @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('contract_start_date')])>
                            @error('contract_start_date')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $labelCls }}">انتهاء العقد</label>
                            <input type="date" name="contract_end_date" value="{{ old('contract_end_date') }}"
                                   @class([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('contract_end_date')])>
                            @error('contract_end_date')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                        <div class="sm:col-span-3 lg:col-span-4">
                            <label class="{{ $labelCls }}">ملاحظات العقد</label>
                            <input type="text" name="contract_notes" maxlength="500" value="{{ old('contract_notes') }}"
                                   @class([$inputCls, 'border-rose-500' => $errors->has('contract_notes')])>
                            @error('contract_notes')<p class="text-[10px] text-rose-600 mt-0.5">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    window.handleStaffTypeChange = function (type) {
        document.querySelectorAll('[data-type-card]').forEach(function (card) {
            const active = card.getAttribute('data-type-card') === type;
            card.classList.toggle('bg-primary', active);
            card.classList.toggle('text-white', active);
            card.classList.toggle('text-slate-700', !active);
            card.classList.toggle('hover:bg-white/80', !active);
        });

        const showEmpNum = (type !== 'hourly');
        const empNumWrap = document.getElementById('employee-number-field-wrapper');
        const empNumInput = document.getElementById('employee_number_input');
        if (empNumWrap) empNumWrap.classList.toggle('hidden', !showEmpNum);
        if (empNumInput) {
            empNumInput.disabled = !showEmpNum;
            if (!showEmpNum) empNumInput.value = '';
        }

        const activePanels = {
            academic: ['academic'],
            administrative: ['administrative'],
            dual: ['academic', 'administrative'],
            hourly: ['hourly'],
        }[type] || ['academic'];

        document.querySelectorAll('.subtype-panel').forEach(function (panel) {
            const panelKey = panel.getAttribute('data-staff-panel');
            const isActive = activePanels.includes(panelKey);
            panel.classList.toggle('hidden', !isActive);
            panel.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                ctrl.disabled = !isActive;
            });
        });
    };

    function initCreateEmployeePage() {
        const checked = document.querySelector('input[name="staff_type"]:checked');
        window.handleStaffTypeChange(checked ? checked.value : 'academic');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCreateEmployeePage);
    } else {
        initCreateEmployeePage();
    }
})();
</script>
@endpush
