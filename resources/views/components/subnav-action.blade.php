@props([
    'tag' => null,
    'href' => null,
    'icon' => '',
    'label' => '',
    'variant' => 'secondary',
    'disabled' => false,
    'badge' => null,
])

@php
    $resolvedTag = $tag ?? ($href !== null ? 'a' : 'button');
    $variantClass = match ($variant) {
        'primary' => 'bg-primary hover:bg-primary-dark text-white border-primary shadow-2xs',
        'primary-soft' => 'bg-primary/10 hover:bg-primary/15 text-primary border-primary/30',
        'danger' => 'bg-rose-50 hover:bg-rose-100 text-rose-600 border-rose-200',
        'active' => 'bg-primary text-white border-primary shadow-2xs',
        default => 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200',
    };
    $displayClass = $disabled ? 'hidden md:inline-flex opacity-40 pointer-events-none' : 'inline-flex cursor-pointer';
    $baseClass = "relative h-7 md:h-8 px-2 md:px-2.5 rounded-md font-bold transition flex-row items-center justify-center gap-1 md:gap-1.5 border shrink-0 whitespace-nowrap {$displayClass} {$variantClass}";
@endphp

@if($resolvedTag === 'a')
    <a href="{{ $href }}"
       @if($disabled) aria-disabled="true" tabindex="-1" @endif
       {{ $attributes->merge(['class' => $baseClass]) }}>
        @if($icon)
            <i class="{{ $icon }} text-[11px] md:text-xs"></i>
        @endif
        @if($label !== '')
            <span class="text-[11px] md:text-xs leading-none">{{ $label }}</span>
        @endif
        @if($badge !== null && (string) $badge !== '' && (int) $badge > 0)
            <span class="px-1 min-w-[16px] h-4 rounded-full bg-primary text-white font-mono text-[10px] leading-4 text-center">{{ $badge }}</span>
        @endif
        {{ $slot }}
    </a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => $baseClass]) }} @if($disabled) disabled @endif>
        @if($icon)
            <i class="{{ $icon }} text-[11px] md:text-xs"></i>
        @endif
        @if($label !== '')
            <span class="text-[11px] md:text-xs leading-none">{{ $label }}</span>
        @endif
        @if($badge !== null && (string) $badge !== '' && (int) $badge > 0)
            <span class="px-1 min-w-[16px] h-4 rounded-full bg-primary text-white font-mono text-[10px] leading-4 text-center">{{ $badge }}</span>
        @endif
        {{ $slot }}
    </button>
@endif
