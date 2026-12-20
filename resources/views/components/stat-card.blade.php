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
    $iconCls = $icon ? (preg_match('/\bfa-(solid|regular|brands|light|duotone)\b/', (string) $icon) ? $icon : 'fa-solid ' . $icon) : null;
    $baseCls = match (true) {
        $variant === 'detailed' => 'uas-stat bg-white rounded-2xl border border-slate-200 px-4 py-4 block' . ($href ? ' hover:border-primary/40' : ''),
        $compact => 'uas-stat bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 flex flex-col justify-between gap-1 min-w-0' . ($href ? ' hover:border-primary/40' : ''),
        default => 'uas-stat bg-white border border-slate-200 rounded-2xl px-4 py-3.5 flex flex-col justify-between gap-1.5 min-w-0' . ($href ? ' hover:border-primary/40' : ''),
    };
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => $baseCls]) }}>
    @if($variant === 'detailed')
        <div class="flex items-start justify-between gap-2">
            <div class="text-xs text-slate-500 font-bold truncate">{{ $label }}</div>
            @if($iconCls)
                <span class="uas-stat-icon w-9 h-9 rounded-xl inline-flex items-center justify-center shrink-0" aria-hidden="true"><i class="{{ $iconCls }} text-sm"></i></span>
            @endif
        </div>
        <div class="mt-1 text-2xl font-black font-mono tracking-tight text-slate-900" data-stat-value>{{ $value }}</div>
        @if($subtitle)
            <div class="mt-0.5 text-2xs font-semibold text-slate-400 truncate">{{ $subtitle }}</div>
        @endif
        @if($progress !== null)
            <div class="uas-meter mt-3 h-1.5 w-full rounded-full overflow-hidden">
                <div class="h-full bg-gradient-to-l from-primary-light to-primary rounded-full" style="width: {{ min(100, max(0, (int) $progress)) }}%"></div>
            </div>
        @endif
    @else
        <div class="flex items-center justify-between gap-2 min-w-0">
            <div class="text-[11px] font-bold text-slate-500 truncate" title="{{ $label }}">{{ $label }}</div>
            @if($iconCls && ! $compact)
                <span class="uas-stat-icon w-8 h-8 rounded-xl inline-flex items-center justify-center shrink-0" aria-hidden="true"><i class="{{ $iconCls }} text-[13px]"></i></span>
            @endif
        </div>
        <div class="{{ $compact ? 'text-lg' : 'text-[1.7rem]' }} font-black font-mono tracking-tight leading-tight text-slate-900 truncate" data-stat-value>{{ $value }}</div>
    @endif
</{{ $tag }}>
