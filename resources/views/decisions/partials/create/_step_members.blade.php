{{-- القسم 1: الكوادر المعنية بالقرار --}}
<div id="decision-emp-picker" class="{{ $cardCls }}">
    <div class="{{ $cardHeaderCls }}">
        <div class="flex items-center gap-2">
            <i class="fa-solid fa-users text-primary"></i>
            <h2 class="text-sm font-extrabold text-slate-800">1. الكوادر المعنية بالقرار <span class="text-rose-600">*</span></h2>
        </div>
        <span id="decision-emp-count" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md bg-primary/10 border border-primary/20 text-primary text-xs font-bold font-mono">0 محدد</span>
    </div>

    <div class="p-3 sm:p-3.5 space-y-3">
        {{-- حقل البحث --}}
        <div>
            <label for="decision-emp-search-input" class="{{ $labelCls }}">البحث عن كادر وإدراجه في القرار (فردي أو جماعي)</label>
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                <input type="search"
                       id="decision-emp-search-input"
                       value=""
                       data-search-url="{{ route('employees.search') }}"
                       autocomplete="off"
                       placeholder="ابحث بالاسم الرباعي أو الرقم الوظيفي ثم اضغط Enter..."
                       class="{{ $inputCls }} pr-9 pl-9 font-medium">
                <button type="button"
                        id="decision-emp-search-clear"
                        title="مسح البحث"
                        aria-label="مسح البحث"
                        class="hidden absolute left-2.5 top-1/2 -translate-y-1/2 w-5 h-5 rounded items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>
            <div id="decision-emp-search-results"
                 role="listbox"
                 aria-label="نتائج البحث عن الكوادر"
                 class="hidden mt-1.5 border border-slate-200 rounded-lg bg-white overflow-hidden max-h-56 overflow-y-auto divide-y divide-slate-100 shadow-sm"></div>
        </div>

        {{-- الكوادر المدرجة فعلياً بالقرار --}}
        <div class="space-y-1.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-700">قائمة الكوادر المدرجة بالقرار</span>
                <span class="text-2xs text-slate-500">الكادر الأول يُعتمد كطرف رئيسي في القرارات الجماعية</span>
            </div>
            <div id="decision-selected-employees" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 min-h-[42px] p-2.5 rounded-lg border border-slate-200 bg-slate-50/70 empty:hidden"></div>
            <div id="decision-emp-empty-hint" class="p-2.5 rounded-lg border border-dashed border-slate-300 bg-slate-50/50 text-center text-xs text-slate-500">
                لم يتم تحديد أي كادر بعد — ابحث بالاسم أو الرقم الوظيفي ثم اضغط Enter لإضافته.
            </div>
            <p id="decision-emp-error" class="hidden text-xs text-rose-600 font-bold">يرجى اختيار كادر واحد على الأقل.</p>
        </div>
    </div>
</div>
