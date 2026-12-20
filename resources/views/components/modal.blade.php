@props([
    'id',
    'title',
    'titleId' => null,
    'subtitle' => null,
    'maxWidth' => 'max-w-lg',
    'headerClass' => 'uas-modal-head bg-primary text-white',
    'closeBtnClass' => 'text-white/80 hover:text-white hover:bg-white/10',
    'icon' => null,
    'iconClass' => '',
])

<div id="{{ $id }}" {{ $attributes->merge(['class' => 'hidden fixed inset-0 z-[9970] uas-modal-backdrop flex items-center justify-center p-2.5 sm:p-4']) }} data-modal-backdrop="{{ $id }}">
    <div class="uas-modal-panel bg-white rounded-3xl w-full {{ $maxWidth }} max-h-[90dvh] flex flex-col overflow-hidden">
        <div class="{{ $headerClass }} px-4 sm:px-5 py-4 flex items-center justify-between gap-3 shrink-0">
            <div class="min-w-0">
                <h3 class="font-extrabold text-xs sm:text-sm flex items-center gap-2.5">
                    @if($icon)
                        <span class="w-8 h-8 rounded-xl bg-white/15 ring-1 ring-current/15 inline-flex items-center justify-center shrink-0" aria-hidden="true"><i class="{{ $icon }} {{ $iconClass }}"></i></span>
                    @endif
                    <span @if($titleId) id="{{ $titleId }}" @endif class="truncate">{{ $title }}</span>
                </h3>
                @if($subtitle)
                    <p class="text-compact opacity-80 mt-0.5 font-medium">{{ $subtitle }}</p>
                @endif
            </div>
            <div class="flex items-center gap-2 shrink-0">
                {{ $headerActions ?? '' }}
                <x-button type="button" variant="plain" size="none" data-modal-close="{{ $id }}" class="{{ $closeBtnClass }} w-8 h-8 text-base leading-none rounded-xl hover:bg-black/5 shrink-0 transition-colors" aria-label="إغلاق">✕</x-button>
            </div>
        </div>

        {{ $subheader ?? '' }}

        <div class="flex-1 overflow-y-auto overflow-x-hidden no-scrollbar min-h-0">
            {{ $slot }}
        </div>

        {{ $footer ?? '' }}
    </div>
</div>
