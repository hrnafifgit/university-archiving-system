<x-modal id="modal-employee-alerts" title="تنبيهات الكادر" icon="fa-regular fa-bell" iconClass="text-slate-600" headerClass="bg-white border-b border-slate-200 text-slate-900" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-lg">
    <div class="px-4 py-3 text-xs space-y-2.5">
        <div id="emp-alerts-list" class="divide-y divide-slate-100 max-h-[55vh] overflow-y-auto">
            <div class="py-6 text-center text-slate-400">جارٍ التحميل...</div>
        </div>
        <div class="pt-2.5 border-t border-slate-100 flex items-start gap-2 text-2xs text-slate-500 leading-relaxed">
            <i class="fa-solid fa-circle-info text-slate-400 mt-0.5 shrink-0"></i>
            <span>تُنتج هذه التنبيهات تلقائياً عبر الفحص الدوري اليومي للنظام، وتُحذف تلقائياً عند معالجة النقص واستكمال البيانات.</span>
        </div>
    </div>
</x-modal>
