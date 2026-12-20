@extends('layouts.app')

@section('title', ($isEdit ?? false) ? 'جامعة إب - تعديل القرار الإداري' : 'جامعة إب - إصدار قرار إداري رسمي')

@section('content')
@php
    $isEdit = (bool) ($isEdit ?? false);
    $defaults = is_array($editDefaults ?? null) ? $editDefaults : [];
    $val = static fn (string $key, mixed $fallback = '') => old($key, array_key_exists($key, $defaults) ? $defaults[$key] : $fallback);

    $canUseDecisionOcr = ! $isEdit && \App\Models\AppUser::canCurrent('decisions.create');
    $preselectedEmployees = is_array($preselectedEmployees ?? null) ? $preselectedEmployees : [];
    $existingDocuments = $existingDocuments ?? collect();

    $inputCls = 'w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800 focus:bg-white focus:outline-none';
    $labelCls = 'block text-xs font-bold text-slate-700 mb-1';
    $cardCls = 'bg-white border border-slate-200 rounded-2xl overflow-hidden';
    $cardHeaderCls = 'uas-card-head border-b border-slate-200 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2';

    $primaryMemberId = $preselectedEmployees[0]['employee_id'] ?? null;
    $backUrl = (! empty($redirectTo) && $redirectTo === 'employee' && $primaryMemberId)
        ? route('employees.show', ['id' => $primaryMemberId, 'tab' => 'decisions'])
        : route('decisions.index');
@endphp

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-end gap-1.5 sm:gap-2 flex-auto min-w-0 max-w-full text-xs select-none">
        <div class="inline-flex items-center gap-1.5 shrink-0">
            <x-subnav-action :href="$backUrl"
                             variant="secondary"
                             icon="fa-solid fa-arrow-right"
                             :title="$isEdit ? 'العودة دون حفظ التعديلات' : 'العودة إلى سجل القرارات'">
                <span class="text-[11px] md:text-xs leading-none">رجوع</span>
            </x-subnav-action>
            <x-subnav-action type="submit"
                             id="btn-save-decision"
                             form="form-new-decision"
                             variant="primary"
                             icon="fa-solid fa-floppy-disk"
                             :label="$isEdit ? 'حفظ تعديلات القرار' : 'حفظ القرار'"
                             :title="$isEdit ? 'حفظ تعديلات القرار الإداري' : 'حفظ وإصدار القرار الإداري'" />
        </div>
    </div>
@endsection

<div class="w-full max-w-[1440px] mx-auto pb-2">
    <form id="form-new-decision"
          data-is-edit="{{ $isEdit ? '1' : '0' }}"
          data-has-validation-errors="{{ $errors->any() ? '1' : '0' }}"
          data-server-errors='@json($errors->all())'
          @if($canUseDecisionOcr) data-ocr-url="{{ route('decisions.ocr_extract') }}" @endif
          method="POST"
          action="{{ $isEdit ? route('decisions.update', $editDecision->decision_id) : route('decisions.store') }}"
          enctype="multipart/form-data"
          class="bg-slate-50/50 border border-slate-200 rounded-xl shadow-xs overflow-hidden">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif
        @if(! empty($redirectTo))
            <input type="hidden" name="redirect_to" value="{{ $redirectTo }}">
        @endif

        <script type="application/json" id="decision-initial-employees">@json($preselectedEmployees)</script>

        <div id="decision-form-scroll-body" class="p-3 sm:p-3.5 space-y-3">
            @if($errors->any())
                <div class="bg-rose-50 border border-rose-300 text-rose-900 rounded-xl px-4 py-2.5 text-xs space-y-1">
                    <ul class="list-disc list-inside space-y-0.5 pr-1 font-medium">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($isEdit)
                <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 text-emerald-900 px-3.5 py-2 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold flex items-center gap-2">
                        <i class="fa-solid fa-pen-to-square text-emerald-600"></i>
                        <span>
                            تعديل القرار الإداري رقم: <strong class="font-mono" dir="ltr">{{ $editDecision->decision_number ?: '—' }}</strong>
                            @if($editDecision->type)
                                — {{ $editDecision->type->type_name_ar }}
                            @endif
                        </span>
                    </span>
                    <span class="text-2xs font-semibold text-emerald-800">
                        الحالة الحالية: {{ $editDecision->effective_status_label }}
                    </span>
                </div>
            @else
                <div class="rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="uas-page-icon w-9 h-9 rounded-xl flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-gavel"></i>
                        </span>
                        <div>
                            <h1 class="text-sm font-black text-slate-900 leading-tight flex items-center gap-1.5">إصدار قرار إداري رسمي <x-hint text="أدخل بيانات القرار وحدد الكوادر المعنية وأرفق الوثيقة الرسمية في نموذج واحد متكامل." /></h1>
                            <div class="mt-1 flex flex-wrap gap-1.5 text-2xs">
                                <span class="uas-meta"><i class="fa-solid fa-users"></i> الكوادر</span>
                                <span class="uas-meta"><i class="fa-solid fa-file-lines"></i> البيانات</span>
                                <span class="uas-meta"><i class="fa-solid fa-paperclip"></i> المرفق</span>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            @include('decisions.partials.create._step_members')
            @include('decisions.partials.create._step_details')
            @include('decisions.partials.create._step_attachment')
        </div>

        {{-- شريط الإجراء السفلي الموحد (رجوع / حفظ) --}}
        <div class="bg-white border-t border-slate-200 px-3.5 py-2.5 flex items-center justify-between gap-2 select-none">
            <x-button :href="$backUrl" variant="secondary" size="sm" class="px-3.5 rounded-lg hover:bg-slate-100" icon="fa-solid fa-arrow-right">
                رجوع
            </x-button>

            <x-button type="submit" id="btn-decision-submit" variant="primary" size="sm" class="px-4 rounded-lg shadow-2xs" icon="fa-solid fa-floppy-disk">
                {{ $isEdit ? 'حفظ تعديلات القرار' : 'حفظ القرار' }}
            </x-button>
        </div>
    </form>
</div>
@endsection
