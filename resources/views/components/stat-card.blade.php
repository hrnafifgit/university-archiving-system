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
        $variant === 'detailed' => 'bg-white rounded-lg border border-slate-200 p-3 shadow-2xs block' . ($href ? ' hover:border-primary/40 transition' : ''),
        $compact => 'bg-white border border-slate-200 rounded-xl px-2.5 py-2 shadow-2xs flex flex-col justify-between gap-1 min-w-0' . ($href ? ' hover:border-primary/40 transition' : ''),
        default => 'bg-white border border-slate-200 rounded-2xl p-4 shadow-2xs flex items-center justify-between gap-3 min-w-0' . ($href ? ' hover:border-primary/40 transition' : ''),
    };
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => $baseCls]) }}>
    @if($variant === 'detailed')
        <div class="text-xs text-slate-500 font-medium">{{ $label }}</div>
        <div class="mt-1 flex items-baseline justify-between gap-2">
            <span class="text-xl font-extrabold font-mono {{ $valueClass }}">{{ $value }}</span>
            @if($subtitle)
                <span class="text-compact text-slate-500 font-mono">{{ $subtitle }}</span>
            @elseif($icon)
                <i class="{{ $icon }} text-slate-300 text-base"></i>
            @endif
        </div>
        @if($progress !== null)
            <div class="mt-2 h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full bg-primary rounded-full" style="width: {{ min(100, max(0, (int) $progress)) }}%"></div>
            </div>
        @endif
    @elseif($compact)
        <div class="flex items-start justify-between gap-1.5 min-w-0">
            <div class="text-[10.5px] font-bold text-slate-500 truncate pt-0.5" title="{{ $label }}">{{ $label }}</div>
            @if($icon)
                <span class="w-6 h-6 rounded-md flex items-center justify-center shrink-0 {{ $iconBg }}">
                    <i class="{{ $icon }} text-[10px]"></i>
                </span>
            @endif
        </div>
        <div class="flex items-end justify-between gap-1.5 min-w-0">
            <div class="text-lg font-black font-mono leading-none {{ $valueClass }} truncate">{{ $value }}</div>
            @if($secondaryValue !== null)
                <div class="shrink-0 border-r border-slate-200 pr-1.5 text-center leading-tight">
                    <div class="text-[9px] font-semibold text-slate-500 whitespace-nowrap">{{ $secondaryLabel }}</div>
                    <div class="text-[11px] font-black font-mono text-primary">{{ $secondaryValue }}</div>
                </div>
            @elseif($subtitle)
                <div class="text-[9.5px] text-slate-500 font-mono truncate">{{ $subtitle }}</div>
            @endif
        </div>
    @else
        <div class="min-w-0">
            <div class="text-xs font-bold text-slate-500 truncate">{{ $label }}</div>
            <div class="text-2xl font-black font-mono leading-tight mt-1 {{ $valueClass }}">{{ $value }}</div>
            @if($subtitle)
                <div class="text-2xs text-slate-500 mt-0.5 {{ str_contains($subtitle, '·') || preg_match('/\d/', $subtitle) ? 'font-mono' : '' }}">{{ $subtitle }}</div>
            @endif
        </div>
        @if($secondaryValue !== null)
            <div class="shrink-0 border-r border-slate-200 pr-3 text-center leading-tight">
                <div class="text-2xs font-semibold text-slate-500 whitespace-nowrap">{{ $secondaryLabel }}</div>
                <div class="text-base font-black font-mono text-violet-700">{{ $secondaryValue }}</div>
            </div>
        @endif
        @if($icon)
            <span class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 {{ $iconBg }}">
                <i class="{{ $icon }} text-base"></i>
            </span>
        @endif
    @endif
</{{ $tag }}>
