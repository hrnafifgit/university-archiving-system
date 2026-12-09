@props([
    'label',
    'tone' => 'neutral',
])

@php
    $classes = match ($tone) {
        'success' => 'bg-primary/5 text-primary border-primary/20',
        'warning' => 'bg-white text-slate-700 border-slate-200',
        'danger'  => 'bg-white text-rose-700 border-rose-200',
        'info'    => 'bg-white text-slate-700 border-slate-200',
        default   => 'bg-white text-slate-700 border-slate-200',
    };
    $dot = match ($tone) {
        'success' => 'bg-primary',
        'warning' => 'bg-amber-500',
        'danger'  => 'bg-rose-500',
        'info'    => 'bg-primary',
        default   => 'bg-slate-400',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-compact font-medium border {$classes}"]) }}>
    <span class="w-1.5 h-1.5 rounded-full {{ $dot }}"></span>
    {{ $label }}
</span>
