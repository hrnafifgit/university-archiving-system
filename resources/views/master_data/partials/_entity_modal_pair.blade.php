@php
    $icon ??= null;
@endphp

@foreach(['add', 'edit'] as $mode)
    @php
        $isEdit = $mode === 'edit';
        $modalId = $isEdit ? "modal-edit-{$key}" : "modal-add-{$key}";
        $formId = "form-{$mode}-{$key}";
        $title = $isEdit ? $editTitle : $addTitle;
        $validationContext = "{$key}.{$mode}";
        $restoreSubmittedForm = $errors->any()
            && old('_modal_validation_context') === $validationContext;
        $recordId = old('_modal_validation_record_id');
        $updateRoute = preg_replace('/\.store$/', '.update', $storeRoute);
        $action = $isEdit
            ? ($restoreSubmittedForm && $recordId ? route($updateRoute, $recordId) : '')
            : route($storeRoute);
    @endphp
    <x-modal :id="$modalId" :title="$title" :icon="$icon" :data-validation-open="$restoreSubmittedForm ? 'true' : null">
        <form id="{{ $formId }}" method="POST" action="{{ $action }}" class="p-4 space-y-3 text-xs" data-validation-form novalidate>
            @csrf
            <input type="hidden" name="_modal_validation_context" value="{{ $validationContext }}">
            @if($isEdit)
                @method('PUT')
                <input type="hidden" name="_modal_validation_record_id" id="validation-record-id-{{ $key }}" value="{{ $restoreSubmittedForm ? $recordId : '' }}">
            @endif

            @if($restoreSubmittedForm && $errors->any())
                <div class="rounded-md border border-rose-200 bg-rose-50 p-3 text-compact text-rose-800" role="alert" aria-live="assertive" data-validation-summary>
                    <p class="font-bold mb-1">تعذر حفظ البيانات. راجع الأخطاء التالية ثم حاول مجددًا:</p>
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach($errors->getMessages() as $fieldName => $messages)
                            @foreach($messages as $message)
                                <li data-validation-error-for="{{ $fieldName }}">{{ $message }}</li>
                            @endforeach
                        @endforeach
                    </ul>
                </div>
            @endif

            @foreach($rows as $row)
                @if(($row['type'] ?? 'fields') === 'checkboxes')
                    <div class="flex flex-wrap items-center gap-4 {{ $row['wrapperClass'] ?? '' }}">
                        @foreach($row['items'] as $cb)
                            <label class="inline-flex items-center gap-2 font-bold cursor-pointer">
                                @if($isEdit || ($cb['hiddenZero'] ?? false))
                                    <input type="hidden" name="{{ $cb['name'] }}" value="0">
                                @endif
                                <input type="checkbox"
                                       name="{{ $cb['name'] }}"
                                       @if($isEdit && !empty($cb['editId'])) id="{{ $cb['editId'] }}" @endif
                                       value="1"
                                       @checked($restoreSubmittedForm ? (bool) old($cb['name'], false) : (!$isEdit && ($cb['defaultChecked'] ?? false)))
                                       aria-invalid="{{ $restoreSubmittedForm && $errors->has($cb['name']) ? 'true' : 'false' }}"
                                       class="rounded text-primary">
                                <span>{{ $cb['label'] }}</span>
                            </label>
                            @if($restoreSubmittedForm)
                                @error($cb['name'])
                                    <p class="w-full text-2xs text-rose-700" data-validation-field-error="{{ $cb['name'] }}">{{ $message }}</p>
                                @enderror
                            @endif
                        @endforeach
                    </div>
                @else
                    @php
                        $cols = count($row['fields']);
                        $gridCls = $cols > 1 ? 'grid grid-cols-1 sm:grid-cols-' . $cols . ' gap-3' : '';
                    @endphp
                    <div class="{{ $gridCls }}">
                        @foreach($row['fields'] as $field)
                            @php
                                $fType = $field['type'] ?? 'text';
                                $fId = $isEdit ? ($field['editId'] ?? null) : null;
                                $fieldId = $fId ?: ($formId . '-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $field['name']));
                                $fieldHasError = $restoreSubmittedForm && $errors->has($field['name']);
                            @endphp
                            <div>
                                <label for="{{ $fieldId }}" class="block font-bold mb-1 {{ $field['labelClass'] ?? 'text-slate-700' }}">{{ $field['label'] }}@if($field['required'] ?? false) *@endif</label>
                                @if($fType === 'select')
                                    @php $opts = ($isEdit && isset($field['optionsEdit'])) ? $field['optionsEdit'] : ($field['options'] ?? []); @endphp
                                    <select name="{{ $field['name'] }}"
                                            id="{{ $fieldId }}"
                                            @if($field['required'] ?? false) required @endif
                                            aria-invalid="{{ $fieldHasError ? 'true' : 'false' }}"
                                            @if($fieldHasError) aria-describedby="{{ $fieldId }}-error" @endif
                                            class="w-full border {{ $fieldHasError ? 'border-rose-500' : 'border-slate-300' }} rounded px-2.5 py-1.5 {{ $field['class'] ?? '' }}">
                                        @if($isEdit && !empty($field['editEmptyLabel']))
                                            <option value="">{{ $field['editEmptyLabel'] }}</option>
                                        @endif
                                        @foreach($opts as $optVal => $optLabel)
                                            @php
                                                $optAttrMap = is_array($optLabel) && is_array($optLabel['attr_map'] ?? null) ? $optLabel['attr_map'] : [];
                                                $optText = is_array($optLabel) ? $optLabel['label'] : $optLabel;
                                                $selectedValue = $restoreSubmittedForm
                                                    ? old($field['name'])
                                                    : (!$isEdit ? ($field['defaultSelected'] ?? null) : null);
                                                $isSelected = (string) $selectedValue === (string) $optVal;
                                            @endphp
                                            <option value="{{ $optVal }}" @if(isset($optAttrMap['data-code'])) data-code="{{ $optAttrMap['data-code'] }}" @endif @if(isset($optAttrMap['title'])) title="{{ $optAttrMap['title'] }}" @endif @selected($isSelected)>{{ $optText }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input type="{{ $fType }}"
                                           name="{{ $field['name'] }}"
                                           id="{{ $fieldId }}"
                                           @if($field['required'] ?? false) required @endif
                                           @if($restoreSubmittedForm) value="{{ old($field['name']) }}" @elseif(!$isEdit && isset($field['defaultValue'])) value="{{ $field['defaultValue'] }}" @endif
                                           @if(isset($field['placeholder'])) placeholder="{{ $field['placeholder'] }}" @endif
                                           @if(isset($field['min'])) min="{{ $field['min'] }}" @endif
                                           @if(isset($field['max'])) max="{{ $field['max'] }}" @endif
                                           @if(isset($field['maxlength'])) maxlength="{{ $field['maxlength'] }}" @endif
                                           aria-invalid="{{ $fieldHasError ? 'true' : 'false' }}"
                                           @if($fieldHasError) aria-describedby="{{ $fieldId }}-error" @endif
                                           class="w-full border {{ $fieldHasError ? 'border-rose-500' : 'border-slate-300' }} rounded px-2.5 py-1.5 {{ $field['class'] ?? '' }}">
                                @endif
                                @if($fieldHasError)
                                    @error($field['name'])
                                        <p id="{{ $fieldId }}-error" class="text-2xs text-rose-700 mt-1" data-validation-field-error="{{ $field['name'] }}">{{ $message }}</p>
                                    @enderror
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            @endforeach

            @if(!empty($checklist))
                <div>
                    <label class="block font-bold mb-1">{{ $checklist['label'] }}</label>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-1.5 border border-slate-200 rounded p-2 max-h-28 overflow-y-auto" @if($isEdit && !empty($checklist['editContainerId'])) id="{{ $checklist['editContainerId'] }}" @endif>
                        @foreach($checklist['items'] as $chkOpt)
                            <label class="inline-flex items-center gap-1.5 text-compact cursor-pointer">
                                <input type="checkbox" name="{{ $checklist['name'] }}" value="{{ $chkOpt['value'] }}"
                                       @checked($restoreSubmittedForm && in_array((string) $chkOpt['value'], array_map('strval', (array) old($checklist['name'], [])), true))
                                       aria-invalid="{{ $restoreSubmittedForm && $errors->has($checklist['name']) ? 'true' : 'false' }}"
                                       class="rounded text-primary {{ $isEdit ? ($checklist['editCheckboxClass'] ?? '') : '' }}">
                                <span>{{ $chkOpt['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if($restoreSubmittedForm)
                        @error($checklist['name'])
                            <p class="text-2xs text-rose-700 mt-1" data-validation-field-error="{{ $checklist['name'] }}">{{ $message }}</p>
                        @enderror
                    @endif
                </div>
            @endif

            <x-modal-footer :closeId="$modalId" :submitLabel="$isEdit ? ($editSubmitLabel ?? 'تحديث') : ($addSubmitLabel ?? 'حفظ')" submitIcon="" />
        </form>
    </x-modal>
@endforeach
