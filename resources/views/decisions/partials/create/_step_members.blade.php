{{-- القسم 1: الكوادر المعنية بالقرار --}}
<div id="decision-emp-picker" class="{{ $cardCls }} overflow-visible">
    <div class="{{ $cardHeaderCls }}">
        <div class="flex items-center gap-2">
            <i class="fa-solid fa-users text-primary"></i>
            <h2 class="text-sm font-extrabold text-slate-800">1. الكوادر المعنية بالقرار <span class="text-rose-600">*</span></h2>
        </div>
        <span id="decision-emp-count" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-primary/10 border border-primary/20 text-primary text-xs font-bold font-mono">0 محدد</span>
    </div>

    <div class="p-3 sm:p-3.5 space-y-3">
        <div class="relative">
            <label for="decision-emp-search-input" class="{{ $labelCls }}">البحث عن كادر وإدراجه في القرار (فردي أو جماعي)</label>
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input type="search"
                       id="decision-emp-search-input"
                       value=""
                       data-search-url="{{ route('employees.search') }}"
                       autocomplete="off"
                       placeholder="ابحث بالاسم الرباعي أو الرقم الوظيفي..."
                       class="{{ $inputCls }} pr-9 pl-3 font-medium">
            </div>
            <div id="decision-emp-search-results"
                 class="hidden absolute right-0 left-0 top-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg max-h-56 overflow-y-auto z-50 divide-y divide-slate-100">
            </div>
        </div>

        <div class="space-y-1.5">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-700">قائمة الكوادر المدرجة بالقرار</span>
                <span class="text-2xs text-slate-500">الكادر الأول يُعتمد كطرف رئيسي في القرارات الجماعية</span>
            </div>
            <div id="decision-selected-employees" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 min-h-[42px] p-2.5 rounded-lg border border-slate-200 bg-slate-50/70 empty:hidden"></div>
            <div id="decision-emp-empty-hint" class="p-2.5 rounded-lg border border-dashed border-slate-300 bg-slate-50/50 text-center text-xs text-slate-500">
                لم يتم تحديد أي كادر بعد — استخدم مربع البحث أعلاه لإضافة الكوادر المعنية بالقرار.
            </div>
            <p id="decision-emp-error" class="hidden text-xs text-rose-600 font-bold">يرجى اختيار كادر واحد على الأقل.</p>
        </div>
    </div>
</div>
