{{-- 1. الكوادر المعنية بالقرار --}}
<div id="decision-emp-picker" class="{{ $cardCls }}">
    <div class="{{ $cardHeaderCls }}">
        <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-users text-slate-500 text-2xs"></i>
            <span>المشمولون بالقرار</span>
            <span class="text-rose-600">*</span>
        </h2>
        <span id="decision-emp-count" class="inline-flex items-center px-2 py-0.5 rounded bg-slate-200/70 text-slate-700 text-2xs font-bold font-mono">0 محدد</span>
    </div>

    <div class="p-3 space-y-2.5">
        <div class="relative">
            <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
            <input type="search"
                   id="decision-emp-search-input"
                   value=""
                   data-search-url="{{ route('employees.search') }}"
                   autocomplete="off"
                   placeholder="بحث بالاسم أو الرقم الوظيفي (Enter للإضافة)"
                   class="{{ $inputCls }} pr-8 pl-8">
            <button type="button"
                    id="decision-emp-search-clear"
                    title="مسح البحث"
                    aria-label="مسح البحث"
                    class="hidden absolute left-2 top-1/2 -translate-y-1/2 w-5 h-5 rounded items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                <i class="fa-solid fa-xmark text-xs"></i>
            </button>
        </div>
        <div id="decision-emp-search-results"
             role="listbox"
             aria-label="نتائج البحث عن الكوادر"
             class="hidden border border-slate-200 rounded-md bg-white overflow-hidden max-h-52 overflow-y-auto divide-y divide-slate-100 shadow-xs"></div>

        <div id="decision-selected-employees" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-1.5 min-h-[36px] p-2 rounded-md border border-slate-200 bg-slate-50/50 empty:hidden"></div>
        <div id="decision-emp-empty-hint" class="py-2 px-3 rounded-md border border-dashed border-slate-200 text-center text-compact text-slate-400">
            لم يُحدَّد أي كادر بعد
        </div>
        <p id="decision-emp-error" class="hidden text-compact text-rose-600 font-bold">يرجى اختيار كادر واحد على الأقل.</p>
    </div>
</div>
