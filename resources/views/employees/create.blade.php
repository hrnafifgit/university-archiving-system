@extends('layouts.app')

@section('title', ($isEdit ?? false) ? 'جامعة إب - تعديل ملف الكادر' : 'جامعة إب - إضافة كادر جديد')

@section('content')
@php
    $isEdit = (bool) ($isEdit ?? false);
    $defaults = is_array($editDefaults ?? null) ? $editDefaults : [];
    $val = static fn (string $key, mixed $fallback = '') => old($key, array_key_exists($key, $defaults) ? $defaults[$key] : $fallback);

    $createAuthUser = \App\Models\AppUser::current();
    $canCreateAcademic = ! $createAuthUser || $createAuthUser->canAccessStaffType('academic');
    $canCreateAdmin = ! $createAuthUser || $createAuthUser->canAccessStaffType('administrative');
    $defaultType = $canCreateAcademic ? 'academic' : 'administrative';
    $selectedType = old('staff_type', $defaults['staff_type'] ?? $defaultType);
    if (! in_array($selectedType, ['academic', 'administrative', 'hourly'], true)) {
        $selectedType = $defaultType;
    }

    $canApproveDirect = $createAuthUser?->isSuperAdmin()
        ?? (bool) (session('logged_is_super_admin')
            ?? (in_array('SUPER_ADMIN', session('logged_role_codes', []), true) || session('logged_role_code') === 'SUPER_ADMIN'));
    $defaultApproval = $canApproveDirect ? 'approved' : 'pending';

    $inputCls = 'w-full bg-white border border-slate-300 rounded-lg px-3 py-1.5 text-sm text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none transition';
    $labelCls = 'block text-xs font-bold text-slate-700 mb-1';
    $cardCls = 'bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden';
    $cardHeaderCls = 'bg-slate-50/90 border-b border-slate-200 px-3.5 py-2 flex flex-wrap items-center justify-between gap-2';

    $oldRanks = old('rank_histories', $defaults['rank_histories'] ?? [[]]);
    if (!is_array($oldRanks) || empty($oldRanks)) { $oldRanks = [[]]; }

    $oldGrades = old('grade_histories', $defaults['grade_histories'] ?? [[]]);
    if (!is_array($oldGrades) || empty($oldGrades)) { $oldGrades = [[]]; }

    $oldQuals = old('qualifications', $defaults['qualifications'] ?? [[]]);
    if (!is_array($oldQuals) || empty($oldQuals)) { $oldQuals = [[]]; }

    $oldDocs = old('documents', [[]]);
    if (!is_array($oldDocs) || empty($oldDocs)) { $oldDocs = [[]]; }

    $createStepTabs = [
        'personal' => ['label' => 'الشخصية', 'icon' => 'fa-user'],
        'employment' => ['label' => 'الوظيفية', 'icon' => 'fa-building'],
        'specialty' => ['label' => 'التخصصية', 'icon' => 'fa-award'],
        'qualifications' => ['label' => 'المؤهلات', 'icon' => 'fa-graduation-cap'],
        'documents' => ['label' => 'الوثائق', 'icon' => 'fa-folder-open'],
    ];

    $allowedCreateTypes = array_filter([
        'academic' => $canCreateAcademic ? 'أكاديمي' : null,
        'administrative' => $canCreateAdmin ? 'إداري' : null,
        'hourly' => ($canCreateAcademic || $canCreateAdmin) ? 'متعاقد' : null,
    ]);
@endphp

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-end gap-1.5 sm:gap-2 flex-auto min-w-0 max-w-full text-xs select-none">
        <div id="create-step-tabs" class="flex items-center gap-1 overflow-x-auto no-scrollbar max-w-full" role="tablist">
            @foreach($createStepTabs as $tabKey => $tabMeta)
                <x-button type="button"
                        variant="plain"
                        size="none"
                        data-step-tab="{{ $tabKey }}"
                        class="h-7 md:h-8 px-2.5 rounded-md text-[11px] md:text-xs font-bold gap-1.5 shrink-0 whitespace-nowrap border {{ $loop->first ? 'bg-primary text-white border-primary shadow-2xs' : 'bg-slate-100/80 text-slate-600 border-slate-200 hover:bg-slate-200/70' }}">
                    <i class="fa-solid {{ $tabMeta['icon'] }} text-compact"></i>
                    <span>{{ $tabMeta['label'] }}</span>
                </x-button>
            @endforeach
        </div>

        <div class="h-5 w-px bg-slate-200 shrink-0 hidden md:block"></div>

        <div class="inline-flex items-center gap-1 bg-slate-50 border border-slate-200 rounded-md p-0.5 overflow-x-auto no-scrollbar shrink-0" role="radiogroup" aria-label="نوع الكادر">
            @foreach($allowedCreateTypes as $typeKey => $typeLabel)
                @php $isTypeSelected = ($selectedType === $typeKey); @endphp
                <label data-type-card="{{ $typeKey }}"
                       class="cursor-pointer rounded border px-2 h-6 md:h-7 text-[11px] md:text-xs font-bold flex items-center gap-1 transition select-none whitespace-nowrap {{ $isTypeSelected ? 'bg-white text-primary border-primary/40 shadow-2xs' : 'text-slate-600 border-transparent hover:text-slate-900' }}">
                    <input type="radio"
                           name="staff_type"
                           form="main-staff-form"
                           value="{{ $typeKey }}"
                           @checked($isTypeSelected)
                           onchange="handleStaffTypeChange(this.value)"
                           class="w-3 h-3 accent-[#14532d] cursor-pointer">
                    <span>{{ $typeLabel }}</span>
                </label>
            @endforeach
        </div>

        <div class="inline-flex items-center gap-1 shrink-0">
            @if($isEdit)
                <x-subnav-action :href="route('employees.show', $editEmployee->employee_id)"
                                 variant="secondary"
                                 icon="fa-solid fa-arrow-right"
                                 title="العودة لملف الكادر">
                    <span class="text-[11px] md:text-xs leading-none">رجوع</span>
                </x-subnav-action>
            @endif
            <x-subnav-action type="submit"
                             id="btn-save-staff"
                             form="main-staff-form"
                             variant="primary"
                             icon="fa-solid fa-floppy-disk"
                             :label="$isEdit ? 'حفظ تعديلات ملف الكادر' : 'حفظ ملف الكادر'"
                             :title="$isEdit ? 'حفظ تعديلات ملف الكادر' : 'حفظ ملف الكادر'" />
        </div>
    </div>
@endsection

@section('content')
<div class="w-full max-w-[1440px] mx-auto pb-2">
    <form id="main-staff-form" data-is-edit="{{ $isEdit ? '1' : '0' }}" data-has-validation-errors="{{ $errors->any() ? '1' : '0' }}" data-server-errors='@json(array_values(array_unique($errors->all())))' data-ocr-url="{{ route('employees.ocr_extract') }}" method="POST" action="{{ $isEdit ? route('employees.update', $editEmployee->employee_id) : route('employees.store') }}" enctype="multipart/form-data"
          class="bg-slate-50/50 border border-slate-200 rounded-xl shadow-xs overflow-hidden">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <div id="ocr-auto-documents-container" class="hidden" data-next-doc-index="100"></div>

        <div id="create-form-scroll-body" class="p-3 sm:p-3.5 space-y-3">
            @if($isEdit)
                <div class="rounded-xl border {{ $canApproveDirect ? 'border-emerald-200 bg-emerald-50/70 text-emerald-900' : 'border-amber-200 bg-amber-50/80 text-amber-900' }} px-3.5 py-2 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold flex items-center gap-2">
                        <i class="fa-solid {{ $canApproveDirect ? 'fa-pen-to-square text-emerald-600' : 'fa-code-pull-request text-amber-600' }}"></i>
                        <span>
                            تعديل ملف الكادر: <strong>{{ $editEmployee->full_name_ar }}</strong>
                            @if(! $canApproveDirect)
                                — تُرفع التعديلات إلى مسار الاعتماد التسلسلي ولا تُعتمد رسمياً إلا بعد موافقة مدير النظام.
                            @endif
                        </span>
                    </span>
                </div>
            @endif
            @include('employees.partials.create._step_personal')
            @include('employees.partials.create._step_employment')
            @include('employees.partials.create._step_specialty')
            @include('employees.partials.create._step_qualifications')
            @include('employees.partials.create._step_documents')
        </div>

        {{-- شريط التنقل السفلي بين الخطوات (السابق / التالي / الحفظ) --}}
        <div class="bg-white border-t border-slate-200 px-3 py-2 flex items-center justify-between gap-2 select-none">
            <x-button type="button" id="btn-step-prev" variant="secondary" size="sm" class="px-3 sm:px-4 rounded-lg hover:bg-slate-100 disabled:opacity-40 disabled:pointer-events-none shrink-0" icon="fa-solid fa-arrow-right">
                السابق
            </x-button>

            <span id="create-step-progress" class="text-compact sm:text-xs font-bold text-slate-500 whitespace-nowrap">الخطوة 1 من 5</span>

            <div class="flex items-center gap-2 shrink-0">
                <x-button type="button" id="btn-step-next" variant="primary" size="sm" class="px-3 sm:px-4 rounded-lg shadow-2xs">
                    <span>التالي</span>
                    <i class="fa-solid fa-arrow-left"></i>
                </x-button>
                <x-button type="submit" id="btn-step-submit" variant="primary" size="sm" class="hidden px-3 sm:px-4 rounded-lg shadow-2xs" icon="fa-solid fa-floppy-disk">
                    {{ $isEdit ? 'حفظ التعديلات' : 'حفظ الملف' }}
                </x-button>
            </div>
        </div>
    </form>
</div>

{{-- قوالب التكرار الديناميكية --}}
<template id="tpl-grade-history">
    <div class="repeater-row bg-white border border-slate-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
        <div class="lg:col-span-6">
            <label class="{{ $labelCls }}">الدرجة الوظيفية (المعين فيها / الحالية)</label>
            <select name="grade_histories[__INDEX__][job_grade_id]" class="{{ $inputCls }} font-bold">
                <option value="">-- اختر الدرجة الوظيفية --</option>
                @foreach($grades as $grd)
                    <option value="{{ $grd->job_grade_id }}">{{ $grd->grade_name_ar }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-5">
            <label class="{{ $labelCls }}">تاريخ الاستحقاق <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
            <x-iso-date name="grade_histories[__INDEX__][start_date]" :inputClass="$inputCls" class="grade-start-date" onchange="validateFormBusinessRules()" />
        </div>
        <div class="lg:col-span-1 flex items-center justify-end pb-1">
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs" title="حذف السجل"><i class="fa-solid fa-trash-can"></i></x-button>
        </div>
    </div>
</template>

<template id="tpl-qualification">
    <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3.5 space-y-3">
        <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-2">
            <span class="text-xs font-bold text-slate-600">يُشتق أعلى مؤهل علمي تلقائياً من أعلى مستوى علمي مسجل</span>
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            <div>
                <label class="{{ $labelCls }}">المؤهل / المستوى العلمي</label>
                <select name="qualifications[__INDEX__][qualification_level_id]" class="{{ $inputCls }} font-bold qual-level-select" onchange="toggleBachelorGpaField(this); validateFormBusinessRules()">
                    <option value="">-- لم يُحدد --</option>
                    @php
                        $tplQlMap = $qualLevels->keyBy('qualification_level_id');
                        $tplOrdered = $qualLevels->filter(fn ($ql) => $ql->level_order !== null)->values();
                        $tplUnordered = $qualLevels->filter(fn ($ql) => $ql->level_order === null)->values();
                    @endphp
                    @if($tplOrdered->isNotEmpty())
                        <optgroup label="مؤهلات جامعية وأكاديمية (متسلسلة)" data-track-group="ordered">
                            @foreach($tplOrdered as $ql)
                                @php $pre = $ql->prerequisite_level_id ? $tplQlMap->get($ql->prerequisite_level_id) : null; @endphp
                                <option value="{{ $ql->qualification_level_id }}"
                                        data-track="{{ $ql->applicable_track }}"
                                        data-level-order="{{ $ql->level_order }}"
                                        data-prereq-id="{{ $ql->prerequisite_level_id ?? '' }}"
                                        data-prereq-order="{{ $pre?->level_order ?? '' }}"
                                        data-prereq-name="{{ $pre?->level_name_ar ?? '' }}">{{ $ql->level_name_ar }}@if($pre) (يتطلب: {{ $pre->level_name_ar }})@endif</option>
                            @endforeach
                        </optgroup>
                    @endif
                    @if($tplUnordered->isNotEmpty())
                        <optgroup label="مؤهلات عامة / إدارية (غير متسلسلة)" data-track-group="administrative">
                            @foreach($tplUnordered as $ql)
                                <option value="{{ $ql->qualification_level_id }}"
                                        data-track="{{ $ql->applicable_track }}"
                                        data-level-order=""
                                        data-prereq-id=""
                                        data-prereq-order=""
                                        data-prereq-name="">{{ $ql->level_name_ar }}</option>
                            @endforeach
                        </optgroup>
                    @endif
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
            <div>
                <label class="{{ $labelCls }}">الجامعة</label>
                <select name="qualifications[__INDEX__][university_id]" class="{{ $inputCls }} qual-univ-select" onchange="syncQualRowCountry(this)">
                    <option value="" data-country="—">-- اختر الجامعة --</option>
                    @foreach($universities as $univ)
                        <option value="{{ $univ->university_id }}" data-country="{{ $univ->country?->country_name_ar ?? '—' }}">{{ $univ->university_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="{{ $labelCls }}">الدولة (من الجامعة)</label>
                <input type="text" readonly value="—" class="{{ $inputCls }} bg-slate-100 text-slate-600 qual-country-readonly">
            </div>
            <div>
                <label class="{{ $labelCls }}">تاريخ التخرج / الحصول <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                <x-iso-date name="qualifications[__INDEX__][graduation_date]" min="1950-01-01" :inputClass="$inputCls" class="qual-grad-date" onchange="validateFormBusinessRules()" />
            </div>
            <div>
                <label class="{{ $labelCls }}">التقدير</label>
                <select name="qualifications[__INDEX__][qualification_grade_id]" class="{{ $inputCls }} qual-grade-select">
                    <option value="">-- اختر التقدير --</option>
                    @foreach($qualificationGrades ?? [] as $qg)
                        <option value="{{ $qg->qualification_grade_id }}">{{ $qg->grade_name_ar }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="pt-2 border-t border-slate-200/80 flex flex-wrap items-center justify-between gap-2" data-ocr-box="qualification">
            <div class="flex flex-wrap items-center gap-2">
                <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="qualification">
                <button type="button" data-ocr-trigger="qualification"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/20 transition cursor-pointer">
                    <i class="fa-solid fa-file-waveform"></i>
                    <span>إدراج وثيقة المؤهل (OCR)</span>
                </button>
                <span class="text-2xs text-slate-500">يستخرج بيانات المؤهل ويُدرج الشهادة في الوثائق تلقائياً</span>
            </div>
            <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="qualification"></div>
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
                <label class="{{ $labelCls }}">نوع الوثيقة / القرار</label>
                <select name="documents[__INDEX__][document_type_id]" class="{{ $inputCls }}">
                    <option value="">-- اختر نوع الوثيقة --</option>
                    @foreach($documentTypes as $dt)
                        <option value="{{ $dt->document_type_id }}">{{ $dt->type_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="{{ $labelCls }}">اسم الملف الإلكتروني</label>
                <input type="text" name="documents[__INDEX__][document_title]" maxlength="250" placeholder="مثال: قرار التعيين / الشهادة" class="{{ $inputCls }}">
            </div>
            <div class="sm:col-span-2">
                <label class="{{ $labelCls }}">ملف الوثيقة الإلكتروني (PDF / صورة)</label>
                <input type="file" name="documents[__INDEX__][document_file]" accept=".pdf,image/jpeg,image/png"
                       class="w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200">
            </div>
        </div>
    </div>
</template>
@endsection
