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

    $canUseStaffOcr = ! $isEdit
        && (bool) config('services.ai_system.enabled', true)
        && \App\Models\AppUser::canCurrent('employees.create');

    $inputCls = 'w-full bg-white border border-slate-300 rounded-md px-2.5 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:border-primary focus:ring-1 focus:ring-primary/20 focus:outline-none transition';
    $labelCls = 'block text-compact font-bold text-slate-700 mb-1';
    $cardCls = 'bg-white border border-slate-200 rounded-lg overflow-hidden';
    $cardHeaderCls = 'bg-slate-50 border-b border-slate-200 px-3.5 py-2 flex flex-wrap items-center justify-between gap-2';

    $oldRanks = old('rank_histories', $defaults['rank_histories'] ?? [[]]);
    if (! is_array($oldRanks) || empty($oldRanks)) { $oldRanks = [[]]; }

    $oldGrades = old('grade_histories', $defaults['grade_histories'] ?? [[]]);
    if (! is_array($oldGrades) || empty($oldGrades)) { $oldGrades = [[]]; }

    $oldQuals = old('qualifications', $defaults['qualifications'] ?? [[]]);
    if (! is_array($oldQuals) || empty($oldQuals)) { $oldQuals = [[]]; }

    $oldDocs = old('documents', [[]]);
    if (! is_array($oldDocs) || empty($oldDocs)) { $oldDocs = [[]]; }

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
    <div class="flex flex-wrap items-center justify-end gap-1.5 flex-auto min-w-0 max-w-full text-xs select-none">
        <div id="create-step-tabs" class="inline-flex items-center bg-slate-100 border border-slate-200 rounded-md p-0.5 gap-0.5 overflow-x-auto no-scrollbar max-w-full" role="tablist">
            @foreach($createStepTabs as $tabKey => $tabMeta)
                <x-button type="button"
                        variant="plain"
                        size="none"
                        data-step-tab="{{ $tabKey }}"
                        class="h-7 px-2.5 rounded text-compact font-bold gap-1 shrink-0 whitespace-nowrap {{ $loop->first ? 'bg-primary text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900 hover:bg-white' }}">
                    <i class="fa-solid {{ $tabMeta['icon'] }} text-2xs"></i>
                    <span>{{ $tabMeta['label'] }}</span>
                </x-button>
            @endforeach
        </div>

        <div class="h-5 w-px bg-slate-200 shrink-0 hidden md:block"></div>

        <div class="inline-flex items-center gap-0.5 bg-slate-100 border border-slate-200 rounded-md p-0.5 shrink-0" role="radiogroup" aria-label="نوع الكادر">
            @foreach($allowedCreateTypes as $typeKey => $typeLabel)
                @php $isTypeSelected = ($selectedType === $typeKey); @endphp
                <label data-type-card="{{ $typeKey }}"
                       class="cursor-pointer rounded border px-2 h-7 text-compact font-bold flex items-center gap-1 transition select-none whitespace-nowrap {{ $isTypeSelected ? 'bg-white text-primary border-slate-200 shadow-2xs' : 'text-slate-600 border-transparent hover:text-slate-900' }}">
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
                                 label="رجوع"
                                 title="العودة لملف الكادر" />
            @endif
            <x-subnav-action type="submit"
                             id="btn-save-staff"
                             form="main-staff-form"
                             variant="primary"
                             icon="fa-solid fa-floppy-disk"
                             :label="$isEdit ? 'حفظ التعديلات' : 'حفظ الملف'"
                             :title="$isEdit ? 'حفظ تعديلات ملف الكادر' : 'حفظ ملف الكادر'" />
        </div>
    </div>
@endsection

@section('content')
<div class="w-full max-w-[1440px] mx-auto pb-3">
    <form id="main-staff-form" data-is-edit="{{ $isEdit ? '1' : '0' }}" data-has-validation-errors="{{ $errors->any() ? '1' : '0' }}" data-server-errors='@json(array_values(array_unique($errors->all())))' data-policies='@json(\App\Services\SystemPolicyService::frontendConfig())' @if($canUseStaffOcr) data-ocr-url="{{ route('employees.ocr_extract') }}" @endif method="POST" action="{{ $isEdit ? route('employees.update', $editEmployee->employee_id) : route('employees.store') }}" enctype="multipart/form-data"
          class="space-y-2.5">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        @if($canUseStaffOcr)
            <div id="ocr-auto-documents-container" class="hidden" data-next-doc-index="100"></div>
        @endif

        <div id="create-form-scroll-body" class="space-y-2.5">
            @if($isEdit)
                <div class="rounded-lg border border-slate-200 bg-slate-50 text-slate-800 px-3.5 py-2 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold">
                        تعديل ملف الكادر: <span class="text-primary">{{ $editEmployee->full_name_ar }}</span>
                    </span>
                    @if(! $canApproveDirect)
                        <span class="text-2xs font-semibold text-amber-800">يُرفع الطلب للاعتماد التسلسلي</span>
                    @endif
                </div>
            @endif
            @include('employees.partials.create._step_personal')
            @include('employees.partials.create._step_employment')
            @include('employees.partials.create._step_specialty')
            @include('employees.partials.create._step_qualifications')
            @include('employees.partials.create._step_documents')
        </div>

        <div id="emp-wizard-footer" class="sticky bottom-0 z-30 bg-white border border-slate-200 rounded-lg shadow-xs px-3 py-2 flex items-center justify-between gap-2 select-none">
            <x-button type="button" id="btn-step-prev" variant="secondary" size="xs" class="px-3 rounded-md disabled:opacity-40 disabled:pointer-events-none shrink-0" icon="fa-solid fa-arrow-right">
                السابق
            </x-button>

            <span id="create-step-progress" class="text-compact font-bold text-slate-500 whitespace-nowrap font-mono">1 / 5</span>

            <div class="flex items-center gap-2 shrink-0">
                <x-button type="button" id="btn-step-next" variant="primary" size="xs" class="px-3.5 rounded-md">
                    <span>التالي</span>
                    <i class="fa-solid fa-arrow-left"></i>
                </x-button>
                <x-button type="submit" id="btn-step-submit" variant="primary" size="xs" class="hidden px-3.5 rounded-md" icon="fa-solid fa-floppy-disk">
                    {{ $isEdit ? 'حفظ التعديلات' : 'حفظ الملف' }}
                </x-button>
            </div>
        </div>
    </form>
</div>

{{-- قوالب التكرار الديناميكية --}}
<template id="tpl-grade-history">
    <div class="repeater-row bg-slate-50/50 border border-slate-200 rounded-md p-2.5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-end">
        <div class="lg:col-span-6">
            <label class="{{ $labelCls }}">الدرجة الوظيفية</label>
            <select name="grade_histories[__INDEX__][job_grade_id]" class="{{ $inputCls }} font-bold">
                <option value="">-- اختر الدرجة --</option>
                @foreach($grades as $grd)
                    <option value="{{ $grd->job_grade_id }}">{{ $grd->grade_name_ar }}</option>
                @endforeach
            </select>
        </div>
        <div class="lg:col-span-5">
            <label class="{{ $labelCls }}">تاريخ الاستحقاق</label>
            <x-iso-date name="grade_histories[__INDEX__][start_date]" :inputClass="$inputCls" class="grade-start-date" onchange="validateFormBusinessRules()" />
        </div>
        <div class="lg:col-span-1 flex items-center justify-end pb-0.5">
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs" title="حذف"><i class="fa-solid fa-trash-can"></i></x-button>
        </div>
    </div>
</template>

<template id="tpl-qualification">
    <div class="repeater-row bg-slate-50/50 border border-slate-200 rounded-md p-3 space-y-2.5">
        <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-1.5">
            <span class="text-compact font-bold text-slate-600">مؤهل علمي</span>
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-2xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
            <div>
                <label class="{{ $labelCls }}">المستوى العلمي</label>
                <select name="qualifications[__INDEX__][qualification_level_id]" class="{{ $inputCls }} font-bold qual-level-select" onchange="toggleBachelorGpaField(this); validateFormBusinessRules()">
                    <option value="">-- اختر المستوى --</option>
                    @php
                        $tplQlMap = $qualLevels->keyBy('qualification_level_id');
                        $tplOrdered = $qualLevels->filter(fn ($ql) => $ql->level_order !== null)->values();
                        $tplUnordered = $qualLevels->filter(fn ($ql) => $ql->level_order === null)->values();
                    @endphp
                    @if($tplOrdered->isNotEmpty())
                        <optgroup label="مؤهلات جامعية وأكاديمية" data-track-group="ordered">
                            @foreach($tplOrdered as $ql)
                                @php $pre = $ql->prerequisite_level_id ? $tplQlMap->get($ql->prerequisite_level_id) : null; @endphp
                                <option value="{{ $ql->qualification_level_id }}"
                                        data-track="{{ $ql->applicable_track }}"
                                        data-level-order="{{ $ql->level_order }}"
                                        data-prereq-id="{{ $ql->prerequisite_level_id ?? '' }}"
                                        data-prereq-order="{{ $pre?->level_order ?? '' }}"
                                        data-prereq-name="{{ $pre?->level_name_ar ?? '' }}">{{ $ql->level_name_ar }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                    @if($tplUnordered->isNotEmpty())
                        <optgroup label="مؤهلات عامة / إدارية" data-track-group="administrative">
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
                <label class="{{ $labelCls }}">التخصص</label>
                <select name="qualifications[__INDEX__][specialization_id]" class="{{ $inputCls }}">
                    <option value="">-- اختر التخصص --</option>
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
                <label class="{{ $labelCls }}">الدولة</label>
                <input type="text" readonly value="—" class="{{ $inputCls }} bg-slate-100 text-slate-600 qual-country-readonly">
            </div>
            <div>
                <label class="{{ $labelCls }}">تاريخ التخرج</label>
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
    </div>
</template>

<template id="tpl-document">
    <div class="repeater-row bg-slate-50/50 border border-slate-200 rounded-md p-3 space-y-2">
        <div class="flex items-center justify-between border-b border-slate-200/80 pb-1.5">
            <span class="text-compact font-bold text-slate-600">وثيقة</span>
            <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-2xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <div>
                <label class="{{ $labelCls }}">النوع</label>
                <select name="documents[__INDEX__][document_type_id]" class="{{ $inputCls }}">
                    <option value="">-- اختر النوع --</option>
                    @foreach($documentTypes as $dt)
                        <option value="{{ $dt->document_type_id }}">{{ $dt->type_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="{{ $labelCls }}">العنوان</label>
                <input type="text" name="documents[__INDEX__][document_title]" maxlength="250" placeholder="عنوان الوثيقة" class="{{ $inputCls }}">
            </div>
            <div>
                <label class="{{ $labelCls }}">الملف (PDF / صورة)</label>
                <input type="file" name="documents[__INDEX__][document_file]" accept=".pdf,image/jpeg,image/png"
                       class="w-full bg-white border border-slate-300 rounded-md px-2 py-1 text-2xs text-slate-700 file:py-0.5 file:px-2.5 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded file:font-bold hover:file:bg-slate-200">
            </div>
        </div>
    </div>
</template>
@endsection
