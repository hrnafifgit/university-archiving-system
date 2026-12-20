@props([
    'tag' => null,
    'href' => null,
    'icon' => '',
    'label' => '',
    'variant' => 'secondary',
    'disabled' => false,
    'hideOnMobileWhenDisabled' => false,
    'badge' => null,
])

@php
    $resolvedTag = $tag ?? ($href !== null ? 'a' : 'button');
    $variantClass = match ($variant) {
        'primary' => 'bg-primary hover:bg-primary-dark text-white border-primary-dark/40',
        'primary-soft' => 'bg-primary-surface hover:bg-primary/15 text-primary border-primary/25',
        'danger' => 'bg-white hover:bg-rose-50 text-rose-600 border-rose-200 hover:border-rose-300',
        'active' => 'bg-primary text-white border-primary-dark/40',
        default => 'bg-white hover:bg-white text-slate-700 hover:text-primary border-slate-200 hover:border-primary/30',
    };
    $displayClass = $disabled
        ? ($hideOnMobileWhenDisabled ? 'hidden md:inline-flex opacity-40 pointer-events-none' : 'inline-flex opacity-40 pointer-events-none')
        : 'inline-flex cursor-pointer';
    $hasBadge = $badge !== null && (string) $badge !== '' && (int) $badge > 0;
    $hasSlot = trim((string) $slot) !== '';
    $isIconOnly = $icon !== '';
    $sizeClass = $isIconOnly && !$hasBadge && !$hasSlot
        ? 'w-7 md:w-8 px-0'
        : 'px-2 md:px-2.5 gap-1 md:gap-1.5';
    $variantKey = in_array($variant, ['primary', 'primary-soft', 'danger', 'active'], true) ? $variant : 'secondary';
    $baseClass = "uas-action uas-action--{$variantKey} relative h-7 md:h-8 {$sizeClass} rounded-lg md:rounded-xl font-bold flex-row items-center justify-center border shrink-0 whitespace-nowrap {$displayClass} {$variantClass}";
@endphp

@if($resolvedTag === 'a')
    <a href="{{ $href }}"
       @if($disabled) aria-disabled="true" tabindex="-1" @endif
       @if(!$attributes->has('title') && $label !== '') title="{{ $label }}" @endif
       @if(!$attributes->has('aria-label') && $label !== '') aria-label="{{ $label }}" @endif
       {{ $attributes->merge(['class' => $baseClass]) }}>
        @if($icon)
            <i class="{{ $icon }} text-xs md:text-sm" aria-hidden="true"></i>
        @endif
        @if($label !== '')
            @if($isIconOnly)
                <span class="sr-only">{{ $label }}</span>
            @else
                <span class="text-[11px] md:text-xs leading-none">{{ $label }}</span>
            @endif
        @endif
        @if($hasBadge)
            <span class="px-1 min-w-[16px] h-4 rounded-full bg-gold text-white font-mono text-[10px] leading-4 text-center shadow-xs">{{ $badge }}</span>
        @endif
        {{ $slot }}
    </a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => $baseClass]) }}
            @if($disabled) disabled @endif
            @if(!$attributes->has('title') && $label !== '') title="{{ $label }}" @endif
            @if(!$attributes->has('aria-label') && $label !== '') aria-label="{{ $label }}" @endif>
        @if($icon)
            <i class="{{ $icon }} text-xs md:text-sm" aria-hidden="true"></i>
        @endif
        @if($label !== '')
            @if($isIconOnly)
                <span class="sr-only">{{ $label }}</span>
            @else
                <span class="text-[11px] md:text-xs leading-none">{{ $label }}</span>
            @endif
        @endif
        @if($hasBadge)
            <span class="px-1 min-w-[16px] h-4 rounded-full bg-gold text-white font-mono text-[10px] leading-4 text-center shadow-xs">{{ $badge }}</span>
        @endif
        {{ $slot }}
    </button>
@endif
