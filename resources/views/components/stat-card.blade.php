@props([
    'label',
    'value' => 0,
    'subtitle' => null,
    'secondaryLabel' => null,
    'secondaryValue' => null,
    'icon' => null,
    'iconBg' => 'bg-primary/10 text-primary',
    'valueClass' => 'text-slate-900',
    'href' => null,
    'progress' => null,
    'variant' => 'compact',
    'compact' => false,
])

@php
    $tag = $href ? 'a' : 'div';
    $baseCls = match (true) {
        $variant === 'detailed' => 'bg-white rounded-xl border border-slate-200 px-3.5 py-2.5 block' . ($href ? ' hover:border-primary/40 transition' : ''),
        $compact => 'bg-white border border-slate-200 rounded-xl px-3 py-2 flex flex-col justify-between gap-1 min-w-0' . ($href ? ' hover:border-primary/40 transition' : ''),
        default => 'bg-white border border-slate-200 rounded-xl px-4 py-3 flex flex-col justify-between gap-1 min-w-0' . ($href ? ' hover:border-primary/40 transition' : ''),
    };
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => $baseCls]) }}>
    @if($variant === 'detailed')
        <div class="text-xs text-slate-500 font-semibold truncate">{{ $label }}</div>
        <div class="mt-1 text-xl font-extrabold font-mono text-slate-900" data-stat-value>{{ $value }}</div>
        @if($progress !== null)
            <div class="mt-2 h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full bg-primary rounded-full" style="width: {{ min(100, max(0, (int) $progress)) }}%"></div>
            </div>
        @endif
    @else
        <div class="text-[11px] font-semibold text-slate-500 truncate" title="{{ $label }}">{{ $label }}</div>
        <div class="{{ $compact ? 'text-lg' : 'text-2xl' }} font-extrabold font-mono leading-tight text-slate-900 truncate" data-stat-value>{{ $value }}</div>
    @endif
</{{ $tag }}>
