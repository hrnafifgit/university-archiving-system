@props([
    'name' => null,
    'id' => null,
    'label' => null,
    'required' => false,
    'wrapperClass' => '',
    'labelClass' => 'block text-compact font-bold text-slate-700 mb-1',
    'placeholder' => null,
    'options' => null,
    'selected' => null,
    'hint' => null,
])

@php
    $selectId = $id ?? $name;
    $resolvedSelected = $name ? old($name, $selected) : $selected;
    $hasError = $name && isset($errors) && $errors->has($name);
    $errorId = $selectId ? $selectId . '-error' : null;
    $baseSelectCls = 'uas-control w-full bg-slate-50 border '.($hasError ? 'border-rose-500 bg-rose-50' : 'border-slate-300').' rounded px-2.5 py-1.5 text-xs text-slate-800 focus:outline-none focus:bg-white focus:border-primary transition-colors';
@endphp

<div @if($wrapperClass) class="{{ $wrapperClass }}" @endif>
    @if($label || isset($labelActions))
        <div class="flex items-center justify-between gap-1 mb-1">
            @if($label)
                <label @if($selectId) for="{{ $selectId }}" @endif class="{{ str_replace('mb-1', '', $labelClass) }}">
                    {{ $label }}
                    @if($required)
                        <span class="text-rose-600">*</span>
                    @endif
                </label>
            @endif
            {{ $labelActions ?? '' }}
        </div>
    @endif

    <select
        @if($name) name="{{ $name }}" @endif
        @if($selectId) id="{{ $selectId }}" @endif
        @if($required) required @endif
        aria-invalid="{{ $hasError ? 'true' : 'false' }}"
        @if($hasError && $errorId) aria-describedby="{{ $errorId }}" @endif
        {{ $attributes->merge(['class' => $baseSelectCls]) }}>
        @if($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @if(is_array($options))
            @foreach($options as $optValue => $optLabel)
                <option value="{{ $optValue }}" @selected((string) $resolvedSelected === (string) $optValue)>{{ $optLabel }}</option>
            @endforeach
        @else
            {{ $slot }}
        @endif
    </select>

    @if($hint)
        <p class="text-2xs text-slate-400 mt-0.5">{{ $hint }}</p>
    @endif

    @if($hasError)
        @error($name)
            <p id="{{ $errorId }}" class="text-2xs text-rose-700 mt-0.5" role="alert">{{ $message }}</p>
        @enderror
    @endif
</div>
