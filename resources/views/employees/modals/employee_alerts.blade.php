<x-modal id="modal-employee-alerts" title="تنبيهات الكادر" icon="fa-regular fa-bell" iconClass="text-slate-600" headerClass="bg-white border-b border-slate-200 text-slate-900" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-lg">
    <div class="px-4 py-3 text-xs space-y-2">
        <div class="flex items-center gap-4 border-b border-slate-200" role="tablist">
            <button type="button"
                    data-emp-alert-tab="open"
                    onclick="filterEmployeeAlertsTab('open')"
                    class="pb-2 border-b-2 border-primary text-primary text-xs font-bold cursor-pointer transition">
                <span>النشطة</span>
                <span id="emp-alerts-tab-open-count" class="font-mono text-2xs mr-1 text-slate-500">0</span>
            </button>
            <button type="button"
                    data-emp-alert-tab="resolved"
                    onclick="filterEmployeeAlertsTab('resolved')"
                    class="pb-2 border-b-2 border-transparent text-slate-500 hover:text-slate-800 text-xs font-bold cursor-pointer transition">
                <span>المعالَجة</span>
                <span id="emp-alerts-tab-resolved-count" class="font-mono text-2xs mr-1 text-slate-400">0</span>
            </button>
        </div>

        <div id="emp-alerts-list" class="divide-y divide-slate-100 max-h-[55vh] overflow-y-auto">
            <div class="py-6 text-center text-slate-400">جارٍ التحميل...</div>
        </div>
    </div>
</x-modal>
