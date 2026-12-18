@props([
    'id' => null,
    'name',
    'value' => '',
    'min' => '1950-01-01',
    'max' => null,
    'required' => false,
    'onchange' => null,
    'inputClass' => '',
    'hasError' => false,
    'placeholder' => 'اختر التاريخ',
])
@php
    $resolvedValue = (string) ($value ?? '');
    if ($resolvedValue !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $resolvedValue, $m)) {
        $resolvedValue = $m[0];
    }
@endphp
<div class="relative flex items-center" data-iso-date-wrap>
    <input type="text"
           @if($id) id="{{ $id }}" @endif
           name="{{ $name }}"
           value="{{ $resolvedValue }}"
           dir="ltr"
           readonly
           placeholder="{{ $placeholder }}"
           autocomplete="off"
           data-min-date="{{ $min }}"
           @if($max) data-max-date="{{ $max }}" @endif
           data-required="{{ $required ? '1' : '0' }}"
           data-iso-date-input
           @if($required) required @endif
           @if($onchange) onchange="{{ $onchange }}" @endif
           {{ $attributes->class([$inputClass, 'font-mono text-right pl-9 cursor-pointer select-none bg-white', 'border-rose-500 ring-1 ring-rose-500' => $hasError]) }}>
    <button type="button"
            data-iso-date-btn
            tabindex="-1"
            title="اختر التاريخ (السنة ثم الشهر ثم اليوم)"
            aria-label="اختيار التاريخ"
            class="absolute left-1.5 w-7 h-7 rounded-md text-slate-500 hover:text-primary hover:bg-primary/10 inline-flex items-center justify-center cursor-pointer transition">
        <i class="fa-regular fa-calendar text-xs"></i>
    </button>
</div>
