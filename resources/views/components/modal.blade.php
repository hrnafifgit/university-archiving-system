@props([
    'id',
    'title',
    'titleId' => null,
    'subtitle' => null,
    'maxWidth' => 'max-w-lg',
    'headerClass' => 'bg-primary text-white',
    'closeBtnClass' => 'text-white/80 hover:text-white',
    'icon' => null,
    'iconClass' => '',
    'staticBackdrop' => false,
])

<div id="{{ $id }}" {{ $attributes->merge(['class' => 'hidden fixed inset-0 z-[9970] bg-slate-900/60 flex items-center justify-center p-2.5 sm:p-4']) }} data-modal-backdrop="{{ $id }}" @if($staticBackdrop) data-static-backdrop="1" @endif>
    <div class="bg-white rounded-xl w-full {{ $maxWidth }} max-h-[90dvh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden">
        <div class="{{ $headerClass }} px-4 sm:px-5 py-3 flex items-center justify-between gap-2 shrink-0">
            <div class="min-w-0">
                <h3 class="font-bold text-xs sm:text-sm flex items-center gap-2">
                    @if($icon)
                        <i class="{{ $icon }} {{ $iconClass }} shrink-0"></i>
                    @endif
                    <span @if($titleId) id="{{ $titleId }}" @endif class="truncate">{{ $title }}</span>
                </h3>
                @if($subtitle)
                    <p class="text-compact opacity-85 mt-0.5">{{ $subtitle }}</p>
                @endif
            </div>
            <div class="flex items-center gap-2 shrink-0">
                {{ $headerActions ?? '' }}
                <x-button type="button" variant="plain" size="none" data-modal-close="{{ $id }}" class="{{ $closeBtnClass }} text-lg leading-none px-1.5 py-0.5 rounded shrink-0" aria-label="إغلاق">✕</x-button>
            </div>
        </div>

        {{ $subheader ?? '' }}

        <div class="flex-1 overflow-y-auto overflow-x-hidden no-scrollbar min-h-0" data-modal-scroll-body>
            {{ $slot }}
        </div>

        <div data-modal-footer-slot class="shrink-0">
            {{ $footer ?? '' }}
        </div>
    </div>
</div>
