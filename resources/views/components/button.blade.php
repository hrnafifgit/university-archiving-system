@props([
    'variant' => 'primary',
    'size' => 'sm',
    'type' => 'button',
    'href' => null,
    'icon' => null,
    'iconClass' => '',
    'label' => null,
])

@php
    $variants = [
        'primary' => 'bg-primary hover:bg-primary-dark text-white border border-transparent',
        'primary-soft' => 'bg-primary-surface hover:bg-primary text-primary hover:text-white border border-primary/15',
        'secondary' => 'bg-white hover:bg-slate-50 text-slate-700 hover:text-slate-900 border border-slate-200 hover:border-slate-300',
        'subtle' => 'bg-slate-100 hover:bg-slate-200/80 text-slate-700 hover:text-slate-900 border border-slate-200/80',
        'muted-soft' => 'bg-slate-50 hover:bg-slate-100 text-slate-600 hover:text-primary border border-slate-200',
        'success' => 'bg-emerald-700 hover:bg-emerald-800 text-white border border-transparent',
        'success-soft' => 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200',
        'warning' => 'bg-amber-600 hover:bg-amber-700 text-white border border-transparent',
        'warning-dark' => 'bg-amber-700 hover:bg-amber-800 text-white border border-transparent',
        'danger' => 'bg-rose-600 hover:bg-rose-700 text-white border border-transparent',
        'danger-soft' => 'bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200',
        'danger-outline' => 'bg-white hover:bg-rose-50 text-rose-700 border border-rose-200',
        'info-soft' => 'bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200',
        'info' => 'bg-sky-600 hover:bg-sky-700 text-white border border-transparent',
        'ghost' => 'bg-transparent hover:bg-slate-100 text-slate-600 hover:text-slate-900 border border-transparent',
        'ghost-danger' => 'bg-transparent hover:bg-rose-50 text-rose-600 hover:text-rose-800 border border-transparent',
        'bordered-icon' => 'bg-white hover:bg-slate-100 text-slate-600 hover:text-primary border border-slate-200',
        'link-primary' => 'bg-transparent text-primary hover:underline border border-transparent',
        'link-muted' => 'bg-transparent text-slate-700 hover:text-primary border border-transparent',
        'icon-ghost' => 'bg-transparent text-slate-500 hover:text-primary border border-transparent',
        'icon-danger' => 'bg-transparent text-slate-400 hover:text-rose-600 border border-transparent',
        'dark' => 'bg-slate-800 hover:bg-slate-700 text-white border border-transparent',
        'plain' => '',
    ];

    $sizes = [
        'none' => '',
        'inline' => 'p-0 text-xs gap-1 rounded',
        '2xs' => 'px-1.5 py-0.5 text-2xs rounded gap-1',
        'xs' => 'px-2 py-1 text-compact rounded gap-1',
        'sm' => 'px-3 py-1.5 text-xs rounded-lg gap-1.5',
        'md' => 'px-4 py-2 text-xs sm:text-sm rounded-xl gap-1.5',
        'lg' => 'px-5 py-2.5 text-sm rounded-2xl gap-2',
        'icon-xs' => 'p-1 px-1.5 text-xs rounded gap-0',
        'icon-sm' => 'w-7 h-7 text-xs rounded-lg gap-0',
        'icon-md' => 'w-8 h-8 text-xs rounded-xl gap-0',
    ];

    $variantCls = $variants[$variant] ?? $variants['primary'];
    $sizeCls = $sizes[$size] ?? $sizes['sm'];
    $variantKey = array_key_exists($variant, $variants) ? $variant : 'primary';
    $baseCls = "uas-btn uas-btn--{$variantKey} inline-flex items-center justify-center font-bold cursor-pointer whitespace-nowrap select-none disabled:opacity-60 disabled:cursor-not-allowed {$variantCls} {$sizeCls}";
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $baseCls]) }}>
        @if($icon)
            <i class="{{ $icon }} {{ $iconClass }}"></i>
        @endif
        @if($label !== null)
            <span>{{ $label }}</span>
        @else
            {{ $slot }}
        @endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $baseCls]) }}>
        @if($icon)
            <i class="{{ $icon }} {{ $iconClass }}"></i>
        @endif
        @if($label !== null)
            <span>{{ $label }}</span>
        @else
            {{ $slot }}
        @endif
    </button>
@endif
