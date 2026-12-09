@extends('layouts.app')

@section('title', 'جامعة إب - إضافة كادر جديد')

@section('content')
@php
    $createAuthUser = \App\Models\AppUser::current();
    $canCreateAcademic = ! $createAuthUser || $createAuthUser->canAccessStaffType('academic');
    $canCreateAdmin = ! $createAuthUser || $createAuthUser->canAccessStaffType('administrative');
    $canCreateDual = $canCreateAcademic && $canCreateAdmin;
    $defaultType = $canCreateAcademic ? 'academic' : 'administrative';
    $selectedType = old('staff_type', $defaultType);
    if (! in_array($selectedType, ['academic', 'administrative', 'dual', 'hourly'], true)) {
        $selectedType = $defaultType;
    }

    $canApproveDirect = $createAuthUser?->isSuperAdmin()
        ?? (bool) (session('logged_is_super_admin')
            ?? (in_array('SUPER_ADMIN', session('logged_role_codes', []), true) || session('logged_role_code') === 'SUPER_ADMIN'));
    $defaultApproval = $canApproveDirect ? 'approved' : 'pending';

    $inputCls = 'w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none transition';
    $labelCls = 'block text-xs font-bold text-slate-700 mb-1';
    $cardCls = 'bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden';
    $cardHeaderCls = 'bg-slate-50/90 border-b border-slate-200 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2';

    $oldRanks = old('rank_histories', [[]]);
    if (!is_array($oldRanks) || empty($oldRanks)) { $oldRanks = [[]]; }

    $oldGrades = old('grade_histories', [[]]);
    if (!is_array($oldGrades) || empty($oldGrades)) { $oldGrades = [[]]; }

    $oldQuals = old('qualifications', [[]]);
    if (!is_array($oldQuals) || empty($oldQuals)) { $oldQuals = [[]]; }

    $oldDocs = old('documents', [[]]);
    if (!is_array($oldDocs) || empty($oldDocs)) { $oldDocs = [[]]; }
@endphp

<div class="w-full max-w-[1440px] mx-auto flex-1 flex flex-col min-h-0">
    <form id="main-staff-form" data-has-validation-errors="{{ $errors->any() ? '1' : '0' }}" method="POST" action="{{ route('employees.store') }}" enctype="multipart/form-data"
          class="bg-slate-50/50 border border-slate-200 rounded-xl shadow-xs flex-1 flex flex-col min-h-0 overflow-hidden">
        @csrf

        {{-- شريط علوي مضغوط: أزرار التنقل الأفقية + زر الحفظ (أيقونة فقط) --}}
        @php
            $createStepTabs = [
                'personal' => ['label' => 'الشخصية', 'icon' => 'fa-user'],
                'employment' => ['label' => 'الوظيفية', 'icon' => 'fa-building'],
                'specialty' => ['label' => 'التخصصية', 'icon' => 'fa-award'],
                'qualifications' => ['label' => 'المؤهلات', 'icon' => 'fa-graduation-cap'],
                'payroll' => ['label' => 'المالية', 'icon' => 'fa-money-check-dollar'],
                'documents' => ['label' => 'الوثائق', 'icon' => 'fa-folder-open'],
            ];
        @endphp
        <div class="bg-white border-b border-slate-200 px-3 sm:px-4 py-2 flex flex-wrap items-center justify-between gap-2 shrink-0 select-none">
            <div id="create-step-tabs" class="flex flex-wrap items-center gap-1.5" role="tablist">
                @foreach($createStepTabs as $tabKey => $tabMeta)
                    <x-button type="button"
                            variant="plain"
                            size="none"
                            data-step-tab="{{ $tabKey }}"
                            onclick="switchCreateTab('{{ $tabKey }}')"
                            class="px-3 py-1.5 rounded-lg text-xs gap-1.5 {{ $loop->first ? 'bg-primary text-white shadow-2xs' : 'bg-slate-100/80 text-slate-600 hover:bg-slate-200/70' }}">
                        <i class="fa-solid {{ $tabMeta['icon'] }} text-compact"></i>
                        <span>{{ $tabMeta['label'] }}</span>
                    </x-button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <div class="inline-flex flex-wrap items-center gap-1 bg-slate-50 border border-slate-200 rounded-lg p-1" role="radiogroup" aria-label="نوع الكادر">
                    @php
                        $allowedCreateTypes = array_filter([
                            'academic' => $canCreateAcademic ? 'أكاديمي' : null,
                            'administrative' => $canCreateAdmin ? 'إداري' : null,
                            'hourly' => ($canCreateAcademic || $canCreateAdmin) ? 'متعاقد' : null,
                        ]);
                    @endphp
                    @foreach($allowedCreateTypes as $typeKey => $typeLabel)
                        @php $isTypeSelected = ($selectedType === $typeKey) || ($selectedType === 'dual' && $typeKey === 'academic'); @endphp
                        <label data-type-card="{{ $typeKey }}"
                               class="cursor-pointer rounded-md border px-2 py-1 text-xs font-bold flex items-center gap-1.5 transition select-none {{ $isTypeSelected ? 'bg-white text-primary border-primary/40 shadow-2xs' : 'text-slate-600 border-transparent hover:text-slate-900' }}">
                            <input type="radio"
                                   name="staff_type"
                                   value="{{ $typeKey }}"
                                   @checked($isTypeSelected)
                                   onchange="handleStaffTypeChange(this.value)"
                                   class="w-3.5 h-3.5 accent-[#14532d] cursor-pointer">
                            <span>{{ $typeLabel }}</span>
                        </label>
                    @endforeach
                    @if($canCreateDual)
                        <label class="cursor-pointer rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-bold flex items-center gap-1.5 text-amber-800"
                               title="عند وجود مهام أكاديمية وإدارية معاً يُسجّل في التصنيف الأساسي وتُضاف ملاحظة الازدواجية تلقائياً">
                            <input type="checkbox" name="is_dual_role" value="1" @checked(old('is_dual_role') || $selectedType === 'dual') class="rounded text-primary cursor-pointer">
                            <span>مزدوج (ملاحظة)</span>
                        </label>
                    @endif
                </div>

                <x-button type="submit" id="btn-save-staff"
                        variant="primary"
                        size="none"
                        title="حفظ ملف الكادر"
                        aria-label="حفظ ملف الكادر"
                        class="w-9 h-9 rounded-lg shadow-2xs shrink-0"
                        icon="fa-solid fa-floppy-disk text-sm" />
            </div>
        </div>

        <div id="create-form-scroll-body" class="flex-1 overflow-y-auto p-3.5 sm:p-4 space-y-4">
            {{-- صندوق تنبيه أخطاء التحقق الموحد في أعلى الواجهة --}}
            <div id="global-validation-alert" class="@if(!$errors->any()) hidden @endif bg-rose-50 border border-rose-300 text-rose-900 rounded-xl px-4 py-3 text-xs space-y-1.5 shadow-xs transition-colors">
                <div class="font-extrabold flex items-center justify-between text-sm text-rose-800 border-b border-rose-200/80 pb-2">
                    <span class="flex items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
                        <span>تنبيه: يرجى مراجعة وتصحيح الحقول المحددة باللون الأحمر أدناه قبل الحفظ</span>
                    </span>
                    <span class="text-2xs bg-rose-200/80 text-rose-900 px-2 py-0.5 rounded-full font-bold">الحفظ متوقف</span>
                </div>
                <ul id="global-validation-errors-list" class="list-disc list-inside space-y-1 pr-1 font-medium text-slate-800">
                    @if($errors->any())
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    @endif
                </ul>
            </div>

            @include('employees.partials.create._step_personal')
            @include('employees.partials.create._step_employment')
            @include('employees.partials.create._step_specialty')
            @include('employees.partials.create._step_qualifications')
            @include('employees.partials.create._step_payroll')
            @include('employees.partials.create._step_documents')
        </div>

        {{-- شريط التنقل السفلي بين الخطوات (السابق / التالي) --}}
        <div class="bg-white border-t border-slate-200 px-4 py-2.5 flex items-center justify-between gap-3 shrink-0 select-none">
            <x-button type="button" id="btn-step-prev" variant="secondary" size="sm" class="px-4 rounded-lg hover:bg-slate-100 disabled:opacity-40 disabled:pointer-events-none" onclick="prevCreateTab()" icon="fa-solid fa-arrow-right">
                السابق
            </x-button>

            <span id="create-step-progress" class="text-xs font-bold text-slate-500">الخطوة 1 من 6</span>

            <x-button type="button" id="btn-step-next" variant="primary" size="sm" class="px-4 rounded-lg shadow-2xs" onclick="nextCreateTab()">
                <span>التالي</span>
                <i class="fa-solid fa-arrow-left"></i>
            </x-button>
        </div>
    </form>
</div>

{{-- قوالب التكرار الديناميكية --}}
<template id="tpl-rank-history">
    <div class="repeater-row bg-white border border-sky-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
        <div class="lg:col-span-4">
            <label class="{{ $labelCls }}">الرتبة العلمية</label>
            <select name="rank_histories[__INDEX__][academic_rank_id]" class="{{ $inputCls }} font-bold rank-select" onchange="validateFormBusinessRules()">
                <option value="">-- اختر الرتبة العلمية --</option>
                @foreach($ranks as $rk)
                    <option value="{{ $rk->academic_rank_id }}"
                            data-rank-code="{{ $rk->rank_code }}"
                            data-rank-order="{{ $rk->rank_order }}">{{ $rk->rank_name_ar }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-3">
            <label class="{{ $labelCls }}">تاريخ الحصول / المباشرة</label>
            <input type="date" name="rank_histories[__INDEX__][start_date]" class="{{ $inputCls }} font-mono rank-start-date" onchange="validateFormBusinessRules()">
        </div>
        <div class="lg:col-span-3">
            <label class="{{ $labelCls }}">تاريخ الانتهاء (إن وُجد)</label>
            <input type="date" name="rank_histories[__INDEX__][end_date]" class="{{ $inputCls }} font-mono rank-end-date" onchange="validateFormBusinessRules()">
        </div>
        <div class="lg:col-span-2 flex items-center justify-between gap-2 pb-1">
            <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="rank_histories[__INDEX__][is_current]" value="1" class="rounded text-primary">
                <span>حالية</span>
            </label>
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs" title="حذف السجل"><i class="fa-solid fa-trash-can"></i></x-button>
        </div>
    </div>
</template>

<template id="tpl-grade-history">
    <div class="repeater-row bg-white border border-amber-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
        <div class="lg:col-span-4">
            <label class="{{ $labelCls }}">الدرجة الوظيفية</label>
            <select name="grade_histories[__INDEX__][job_grade_id]" class="{{ $inputCls }} font-bold">
                <option value="">-- اختر الدرجة الوظيفية --</option>
                @foreach($grades as $grd)
                    <option value="{{ $grd->job_grade_id }}">{{ $grd->grade_name_ar }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-3">
            <label class="{{ $labelCls }}">تاريخ الاستحقاق</label>
            <input type="date" name="grade_histories[__INDEX__][start_date]" class="{{ $inputCls }} font-mono grade-start-date" onchange="validateFormBusinessRules()">
        </div>
        <div class="lg:col-span-3">
            <label class="{{ $labelCls }}">تاريخ الانتهاء (إن وُجد)</label>
            <input type="date" name="grade_histories[__INDEX__][end_date]" class="{{ $inputCls }} font-mono grade-end-date" onchange="validateFormBusinessRules()">
        </div>
        <div class="lg:col-span-2 flex items-center justify-between gap-2 pb-1">
            <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="grade_histories[__INDEX__][is_current]" value="1" class="rounded text-primary">
                <span>حالية</span>
            </label>
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs" title="حذف السجل"><i class="fa-solid fa-trash-can"></i></x-button>
        </div>
    </div>
</template>

<template id="tpl-qualification">
    <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3.5 space-y-3">
        <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-2">
            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="qualifications[__INDEX__][is_highest_qualification]" value="1" class="rounded text-primary">
                <span>أعلى مؤهل علمي</span>
            </label>
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
                <label class="{{ $labelCls }}">المستوى العلمي</label>
                <select name="qualifications[__INDEX__][qualification_level_id]" class="{{ $inputCls }} font-bold qual-level-select" onchange="validateFormBusinessRules()">
                    <option value="">-- لم يُحدد --</option>
                    @foreach($qualLevels as $ql)
                        <option value="{{ $ql->qualification_level_id }}"
                                data-level-code="{{ $ql->level_code }}"
                                data-level-order="{{ $ql->level_order }}">{{ $ql->level_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="{{ $labelCls }}">تخصص المؤهل</label>
                <select name="qualifications[__INDEX__][specialization_id]" class="{{ $inputCls }}">
                    <option value="">-- مطابق للتخصص الدقيق --</option>
                    @foreach($specializations as $sp)
                        <option value="{{ $sp->specialization_id }}">{{ $sp->specialization_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="{{ $labelCls }}">مسمى الدرجة العلمية</label>
                <input type="text" name="qualifications[__INDEX__][degree_title]" maxlength="200" placeholder="مثال: دكتوراه في علوم الحاسوب" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="{{ $labelCls }}">الجامعة المانحة</label>
                <select name="qualifications[__INDEX__][university_id]" class="{{ $inputCls }}">
                    <option value="">-- اختر الجامعة --</option>
                    @foreach($universities as $univ)
                        <option value="{{ $univ->university_id }}">{{ $univ->university_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="{{ $labelCls }}">دولة التخرج</label>
                <select name="qualifications[__INDEX__][country_id]" class="{{ $inputCls }}">
                    <option value="">-- تلقائي حسب الجامعة --</option>
                    @foreach($countries as $ct)
                        <option value="{{ $ct->country_id }}">{{ $ct->country_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="{{ $labelCls }}">تاريخ التخرج</label>
                <input type="date" name="qualifications[__INDEX__][graduation_date]" class="{{ $inputCls }} font-mono qual-grad-date" onchange="validateFormBusinessRules()">
            </div>
            <div>
                <label class="{{ $labelCls }}">تاريخ المنح / المعادلة</label>
                <input type="date" name="qualifications[__INDEX__][award_date]" class="{{ $inputCls }} font-mono qual-award-date" onchange="validateFormBusinessRules()">
            </div>
            <div>
                <label class="{{ $labelCls }}">التقدير / المعدل</label>
                <input type="text" name="qualifications[__INDEX__][grade_or_gpa]" maxlength="100" placeholder="مثال: ممتاز / 3.85" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="{{ $labelCls }}">نظام الدراسة</label>
                <select name="qualifications[__INDEX__][study_mode]" class="{{ $inputCls }}">
                    <option value="">-- غير محدد --</option>
                    <option value="internal">انتظام (داخلي)</option>
                    <option value="external">انتساب / خارجي</option>
                </select>
            </div>
            <div>
                <label class="{{ $labelCls }}">حالة التحقق</label>
                <select name="qualifications[__INDEX__][verification_status]" class="{{ $inputCls }}">
                    <option value="verified" selected>موثق</option>
                    <option value="pending">قيد المراجعة</option>
                    <option value="unknown">غير معروف</option>
                </select>
            </div>
        </div>
    </div>
</template>

<template id="tpl-document">
    <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3 space-y-2.5">
        <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-600">وثيقة مرفقة</span>
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="{{ $labelCls }}">نوع الوثيقة</label>
                <select name="documents[__INDEX__][document_type_id]" class="{{ $inputCls }}">
                    <option value="">-- اختر نوع الوثيقة --</option>
                    @foreach($documentTypes as $dt)
                        <option value="{{ $dt->document_type_id }}">{{ $dt->type_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="{{ $labelCls }}">عنوان الوثيقة</label>
                <input type="text" name="documents[__INDEX__][document_title]" maxlength="250" placeholder="مثال: قرار التعيين / الشهادة" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="{{ $labelCls }}">رقم المرجع / الربط</label>
                <input type="text" name="documents[__INDEX__][auto_link_number]" maxlength="100" dir="ltr" placeholder="رقم القرار أو العقد" class="{{ $inputCls }} font-mono">
            </div>
            <div>
                <label class="{{ $labelCls }}">ملف الوثيقة (PDF / صورة)</label>
                <input type="file" name="documents[__INDEX__][document_file]" accept=".pdf,image/jpeg,image/png"
                       class="w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200">
            </div>
        </div>
    </div>
</template>
@endsection
