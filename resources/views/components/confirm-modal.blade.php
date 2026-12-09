<div id="systemConfirmModal"
     class="hidden fixed inset-0 z-[9998] bg-slate-900/60 flex items-center justify-center p-3 select-none print:hidden"
     role="alertdialog"
     aria-modal="true"
     aria-labelledby="systemConfirmTitle"
     aria-describedby="systemConfirmMessage">
    <div class="bg-white border border-slate-200 w-full max-w-sm rounded-xl shadow-2xl overflow-hidden animate-modal-pop">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex items-center justify-between gap-2">
            <h3 id="systemConfirmTitle" class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation text-amber-400"></i>
                <span>تأكيد الإجراء</span>
            </h3>
            <x-button type="button" data-confirm-cancel variant="plain" size="none" class="text-white/75 hover:text-white text-base leading-none px-1" aria-label="إغلاق">✕</x-button>
        </div>
        <div class="p-4 text-xs sm:text-sm text-slate-700 font-semibold leading-relaxed" id="systemConfirmMessage">
            هل أنت متأكد من تنفيذ هذا الإجراء؟
        </div>
        <div class="px-4 py-2.5 bg-slate-50 border-t border-slate-200 flex items-center justify-end gap-2">
            <x-button type="button" data-confirm-cancel variant="secondary" size="sm">
                إلغاء
            </x-button>
            <x-button type="button" id="systemConfirmAcceptBtn" variant="danger" size="sm" icon="fa-solid fa-check text-compact">
                تأكيد
            </x-button>
        </div>
    </div>
</div>
