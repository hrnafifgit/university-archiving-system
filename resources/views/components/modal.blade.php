@props([
    'id',
    'title',
    'subtitle' => null,
    'maxWidth' => 'max-w-lg',
    'headerClass' => 'bg-primary text-white',
    'icon' => null,
])

<div id="{{ $id }}" {{ $attributes->merge(['class' => 'hidden fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto']) }} data-modal-backdrop="{{ $id }}">
    <div class="bg-white rounded-xl w-full {{ $maxWidth }} shadow-2xl border border-slate-200 overflow-hidden my-auto">
        <div class="{{ $headerClass }} px-5 py-3.5 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-sm flex items-center gap-2">
                    @if($icon)
                        <i class="{{ $icon }}"></i>
                    @endif
                    <span>{{ $title }}</span>
                </h3>
                @if($subtitle)
                    <p class="text-[11px] opacity-85 mt-0.5">{{ $subtitle }}</p>
                @endif
            </div>
            <button type="button" onclick="closeModal('{{ $id }}')" class="text-white/80 hover:text-white text-lg leading-none px-1.5 py-0.5 rounded transition cursor-pointer" aria-label="إغلاق">✕</button>
        </div>

        <div class="max-h-[85vh] overflow-y-auto">
            {{ $slot }}
        </div>
    </div>
</div>
