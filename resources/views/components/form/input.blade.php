@props([
    'name' => null,
    'id' => null,
    'label' => null,
    'type' => 'text',
    'value' => null,
    'required' => false,
    'wrapperClass' => '',
    'labelClass' => 'block text-compact font-bold text-slate-700 mb-1',
    'hint' => null,
])

@php
    $inputId = $id ?? $name;
    $resolvedValue = $name ? old($name, $value) : $value;
    $hasError = $name && isset($errors) && $errors->has($name);
    $errorId = $inputId ? $inputId . '-error' : null;
    $baseInputCls = 'uas-control w-full bg-slate-50 border '.($hasError ? 'border-rose-500 bg-rose-50' : 'border-slate-300').' rounded px-2.5 py-1.5 text-xs text-slate-800 focus:outline-none focus:bg-white focus:border-primary transition-colors';
@endphp

<div @if($wrapperClass) class="{{ $wrapperClass }}" @endif>
    @if($label)
        <label @if($inputId) for="{{ $inputId }}" @endif class="{{ $labelClass }}">
            {{ $label }}
            @if($required)
                <span class="text-rose-600">*</span>
            @endif
        </label>
    @endif

    <input
        type="{{ $type }}"
        @if($name) name="{{ $name }}" @endif
        @if($inputId) id="{{ $inputId }}" @endif
        @if($type !== 'file' && $resolvedValue !== null) value="{{ $resolvedValue }}" @endif
        @if($required) required @endif
        aria-invalid="{{ $hasError ? 'true' : 'false' }}"
        @if($hasError && $errorId) aria-describedby="{{ $errorId }}" @endif
        {{ $attributes->merge(['class' => $baseInputCls]) }}>

    @if($hint)
        <p class="text-2xs text-slate-400 mt-0.5">{{ $hint }}</p>
    @endif

    @if($hasError)
        @error($name)
            <p id="{{ $errorId }}" class="text-2xs text-rose-700 mt-0.5" role="alert">{{ $message }}</p>
        @enderror
    @endif
</div>
