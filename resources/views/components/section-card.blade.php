@props([
    'title',
    'icon' => null,
    'iconColor' => 'text-primary',
    'moreUrl' => null,
    'moreLabel' => 'عرض الكل',
])

<div {{ $attributes->merge(['class' => 'bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden']) }}>
    <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
        <h3 class="text-xs font-bold text-slate-800 flex items-center gap-2">
            @if($icon)
                <i class="{{ $icon }} {{ $iconColor }}"></i>
            @endif
            <span>{{ $title }}</span>
        </h3>
        @if($moreUrl)
            <a href="{{ $moreUrl }}" class="text-compact font-bold text-primary hover:underline">{{ $moreLabel }}</a>
        @endif
    </div>
    <div class="divide-y divide-slate-100">
        {{ $slot }}
    </div>
</div>
