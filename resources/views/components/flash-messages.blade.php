@props(['top' => 'top-14'])

@if(session('success') || session('error') || (isset($errors) && $errors->any()))
<div id="uas-toast-container"
     class="fixed {{ $top }} left-3 sm:left-4 z-[9995] flex flex-col gap-2 w-[calc(100vw-1.5rem)] max-w-sm pointer-events-none print:hidden"
     role="status"
     aria-live="polite">

    @if(session('success'))
        <div data-toast data-auto-dismiss="4500"
             class="pointer-events-auto bg-white border border-emerald-200 border-r-4 border-r-emerald-600 text-slate-800 rounded-lg shadow-lg px-3 py-2.5 text-xs flex items-start justify-between gap-2.5 transition-[opacity,transform] duration-300">
            <div class="flex items-start gap-2 min-w-0">
                <i class="fa-solid fa-circle-check text-emerald-600 text-sm mt-0.5 shrink-0"></i>
                <span class="font-bold leading-snug break-words">{{ session('success') }}</span>
            </div>
            <button type="button" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 font-bold text-xs px-1 cursor-pointer shrink-0" aria-label="إغلاق">✕</button>
        </div>
    @endif

    @if(session('error'))
        <div data-toast data-auto-dismiss="6000"
             class="pointer-events-auto bg-white border border-rose-200 border-r-4 border-r-rose-600 text-slate-800 rounded-lg shadow-lg px-3 py-2.5 text-xs flex items-start justify-between gap-2.5 transition-[opacity,transform] duration-300">
            <div class="flex items-start gap-2 min-w-0">
                <i class="fa-solid fa-triangle-exclamation text-rose-600 text-sm mt-0.5 shrink-0"></i>
                <span class="font-bold leading-snug break-words">{{ session('error') }}</span>
            </div>
            <button type="button" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 font-bold text-xs px-1 cursor-pointer shrink-0" aria-label="إغلاق">✕</button>
        </div>
    @endif

    @if(isset($errors) && $errors->any())
        <div data-toast data-auto-dismiss="8000"
             class="pointer-events-auto bg-white border border-rose-200 border-r-4 border-r-rose-600 text-slate-800 rounded-lg shadow-lg px-3 py-2.5 text-xs transition-[opacity,transform] duration-300">
            <div class="flex items-start justify-between gap-2 mb-1">
                <div class="flex items-center gap-2 font-bold text-rose-800">
                    <i class="fa-solid fa-circle-exclamation text-rose-600 text-sm shrink-0"></i>
                    <span>يرجى مراجعة الحقول التالية</span>
                </div>
                <button type="button" onclick="dismissToast(this.closest('[data-toast]'))" class="text-slate-400 hover:text-slate-700 font-bold text-xs px-1 cursor-pointer shrink-0" aria-label="إغلاق">✕</button>
            </div>
            <ul class="list-disc list-inside space-y-0.5 text-[11px] text-slate-700 pr-4 max-h-32 overflow-y-auto">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>

@once
<script nonce="{{ $cspNonce ?? '' }}">
    window.dismissToast = function (el) {
        if (!el || el.dataset.dismissing) return;
        el.dataset.dismissing = '1';
        el.style.opacity = '0';
        el.style.transform = 'translateY(-6px)';
        setTimeout(() => {
            el.remove();
            const c = document.getElementById('uas-toast-container');
            if (c && c.children.length === 0) c.remove();
        }, 280);
    };

    function initFlashToasts() {
        document.querySelectorAll('#uas-toast-container [data-auto-dismiss]:not([data-toast-bound])').forEach(function (toast) {
            toast.dataset.toastBound = '1';
            const delay = parseInt(toast.getAttribute('data-auto-dismiss'), 10) || 4500;
            setTimeout(() => window.dismissToast(toast), delay);
        });
    }

    if (!window.__uasToastListenerBound) {
        window.__uasToastListenerBound = true;
        document.addEventListener('DOMContentLoaded', initFlashToasts);
        document.addEventListener('uas:page-load', initFlashToasts);
    }
    initFlashToasts();
</script>
@endonce
@endif
