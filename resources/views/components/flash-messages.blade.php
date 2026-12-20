@props(['top' => 'top-14'])

@if(session('success') || session('error') || (isset($errors) && $errors->any()))
<div id="uas-toast-container"
     class="fixed {{ $top }} left-3 sm:left-4 z-[9995] flex flex-col gap-2 w-[calc(100vw-1.5rem)] max-w-sm pointer-events-none print:hidden"
     data-validation-errors="{{ isset($errors) && $errors->any() ? 'true' : 'false' }}"
     role="status"
     aria-live="polite">

    @if(session('success'))
        <div data-toast data-auto-dismiss="1125"
             class="uas-toast pointer-events-auto bg-white/95 border border-emerald-200/80 border-r-4 border-r-emerald-600 text-slate-800 rounded-2xl px-3.5 py-3 text-xs flex items-start justify-between gap-2.5 transition-[opacity,transform] duration-75">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-7 h-7 rounded-xl bg-emerald-50 text-emerald-600 inline-flex items-center justify-center shrink-0 -my-0.5"><i class="fa-solid fa-circle-check text-sm"></i></span>
                <span class="font-bold leading-snug break-words">{{ session('success') }}</span>
            </div>
            <x-button type="button" variant="ghost" size="none" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-xs w-6 h-6 rounded-lg shrink-0" aria-label="إغلاق">✕</x-button>
        </div>
    @endif

    @if(session('error'))
        <div data-toast
             class="uas-toast pointer-events-auto bg-white/95 border border-rose-200/80 border-r-4 border-r-rose-600 text-slate-800 rounded-2xl px-3.5 py-3 text-xs flex items-start justify-between gap-2.5 transition-[opacity,transform] duration-75">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-7 h-7 rounded-xl bg-rose-50 text-rose-600 inline-flex items-center justify-center shrink-0 -my-0.5"><i class="fa-solid fa-triangle-exclamation text-sm"></i></span>
                <span class="font-bold leading-snug break-words">{{ session('error') }}</span>
            </div>
            <x-button type="button" variant="ghost" size="none" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-xs w-6 h-6 rounded-lg shrink-0" aria-label="إغلاق">✕</x-button>
        </div>
    @endif

    @if(isset($errors) && $errors->any() && !old('_modal_validation_context'))
        <div data-toast
             class="uas-toast pointer-events-auto bg-white/95 border border-rose-200/80 border-r-4 border-r-rose-600 text-slate-800 rounded-2xl px-3.5 py-3 text-xs transition-[opacity,transform] duration-75">
            <div class="flex items-start justify-between gap-2 mb-1">
                <div class="flex items-center gap-2 font-bold text-rose-800">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 text-sm shrink-0"></i>
                    <span>يرجى مراجعة الحقول التالية</span>
                </div>
                <x-button type="button" variant="ghost" size="none" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-xs w-6 h-6 rounded-lg shrink-0" aria-label="إغلاق">✕</x-button>
            </div>
            <ul class="list-disc list-inside space-y-0.5 text-compact text-slate-700 pr-4 max-h-32 overflow-y-auto">
                @foreach(array_unique($errors->all()) as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
@endif
