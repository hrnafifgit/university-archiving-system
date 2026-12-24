@extends('layouts.app')

@section('title', ($isEdit ?? false) ? 'جامعة إب - تعديل القرار الإداري' : 'جامعة إب - إصدار قرار إداري')

@section('content')
@php
    $isEdit = (bool) ($isEdit ?? false);
    $defaults = is_array($editDefaults ?? null) ? $editDefaults : [];
    $val = static fn (string $key, mixed $fallback = '') => old($key, array_key_exists($key, $defaults) ? $defaults[$key] : $fallback);

    $canUseDecisionOcr = ! $isEdit
        && (bool) config('services.ai_system.enabled', true)
        && \App\Models\AppUser::canCurrent('decisions.create');
    $preselectedEmployees = is_array($preselectedEmployees ?? null) ? $preselectedEmployees : [];
    $existingDocuments = $existingDocuments ?? collect();

    $inputCls = 'w-full bg-white border border-slate-300 rounded-md px-2.5 py-1.5 text-xs text-slate-800 placeholder-slate-400 focus:border-primary focus:ring-1 focus:ring-primary/20 focus:outline-none transition';
    $labelCls = 'block text-compact font-bold text-slate-700 mb-1';
    $cardCls = 'bg-white border border-slate-200 rounded-lg overflow-hidden';
    $cardHeaderCls = 'bg-slate-50 border-b border-slate-200 px-3.5 py-2 flex items-center justify-between gap-2';

    $primaryMemberId = $preselectedEmployees[0]['employee_id'] ?? null;
    $backUrl = (! empty($redirectTo) && $redirectTo === 'employee' && $primaryMemberId)
        ? route('employees.show', ['id' => $primaryMemberId, 'tab' => 'decisions'])
        : route('decisions.index');
@endphp

@section('subnav_actions')
    <x-subnav-toolbar :crud="false">
        <x-slot:actions>
            <x-subnav-action :href="$backUrl"
                             variant="secondary"
                             icon="fa-solid fa-arrow-right"
                             label="رجوع"
                             :title="$isEdit ? 'العودة دون حفظ' : 'العودة إلى سجل القرارات'" />
            <x-subnav-action type="submit"
                             id="btn-save-decision"
                             form="form-new-decision"
                             variant="primary"
                             icon="fa-solid fa-floppy-disk"
                             :label="$isEdit ? 'حفظ التعديلات' : 'حفظ القرار'"
                             :title="$isEdit ? 'حفظ تعديلات القرار' : 'حفظ القرار'" />
        </x-slot:actions>
    </x-subnav-toolbar>
@endsection

<div class="w-full max-w-[1440px] mx-auto pb-3">
    <form id="form-new-decision"
          data-is-edit="{{ $isEdit ? '1' : '0' }}"
          data-has-validation-errors="{{ $errors->any() ? '1' : '0' }}"
          data-server-errors='@json($errors->all())'
          @if($canUseDecisionOcr) data-ocr-url="{{ route('decisions.ocr_extract') }}" @endif
          method="POST"
          action="{{ $isEdit ? route('decisions.update', $editDecision->decision_id) : route('decisions.store') }}"
          enctype="multipart/form-data"
          class="space-y-2.5">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif
        @if(! empty($redirectTo))
            <input type="hidden" name="redirect_to" value="{{ $redirectTo }}">
        @endif

        <script type="application/json" id="decision-initial-employees">@json($preselectedEmployees)</script>

        <div id="decision-form-scroll-body" class="space-y-2.5">
            @if($errors->any())
                <div class="bg-rose-50 border border-rose-200 border-r-4 border-r-rose-600 text-rose-900 rounded-lg px-3.5 py-2 text-xs">
                    <ul class="list-disc list-inside space-y-0.5 font-medium">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($isEdit)
                <div class="rounded-lg border border-slate-200 bg-slate-50 text-slate-800 px-3.5 py-2 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="font-bold">
                        تعديل قرار رقم: <span class="font-mono text-primary" dir="ltr">{{ $editDecision->decision_number ?: '—' }}</span>
                        @if($editDecision->type)
                            — {{ $editDecision->type->type_name_ar }}
                        @endif
                    </span>
                    <span class="text-2xs font-semibold text-slate-600">{{ $editDecision->effective_status_label }}</span>
                </div>
            @endif

            @include('decisions.partials.create._step_members')
            @include('decisions.partials.create._step_details')
            @include('decisions.partials.create._step_attachment')
        </div>

        <div class="bg-white border border-slate-200 rounded-lg px-3.5 py-2 flex items-center justify-between gap-2 select-none">
            <x-button :href="$backUrl" variant="secondary" size="xs" class="px-3 rounded-md" icon="fa-solid fa-arrow-right">
                رجوع
            </x-button>

            <x-button type="submit" id="btn-decision-submit" variant="primary" size="xs" class="px-4 rounded-md" icon="fa-solid fa-floppy-disk">
                {{ $isEdit ? 'حفظ التعديلات' : 'حفظ القرار' }}
            </x-button>
        </div>
    </form>
</div>
@endsection
