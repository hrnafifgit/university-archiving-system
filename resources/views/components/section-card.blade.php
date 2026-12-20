@props([
    'title',
    'icon' => null,
    'iconColor' => 'text-primary',
    'moreUrl' => null,
    'moreLabel' => 'عرض الكل',
])

<div {{ $attributes->merge(['class' => 'uas-card bg-white rounded-2xl border border-slate-200 overflow-hidden']) }}>
    <div class="uas-card-head px-4 py-3.5 border-b border-slate-200/80 flex items-center justify-between gap-2">
        <h3 class="text-xs font-extrabold text-slate-900 flex items-center gap-2.5">
            @if($icon)
                <span class="uas-icon-chip w-8 h-8 rounded-xl inline-flex items-center justify-center shrink-0"><i class="{{ $icon }} {{ $iconColor }} text-[12px]"></i></span>
            @endif
            <span>{{ $title }}</span>
        </h3>
        @if($moreUrl)
            <a href="{{ $moreUrl }}" class="group/more text-compact font-bold text-primary hover:text-primary-dark inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg hover:bg-primary-surface transition-colors">{{ $moreLabel }} <i class="fa-solid fa-arrow-left text-[10px] transition-transform group-hover/more:-translate-x-0.5"></i></a>
        @endif
    </div>
    <div class="divide-y divide-slate-100">
        {{ $slot }}
    </div>
</div>
