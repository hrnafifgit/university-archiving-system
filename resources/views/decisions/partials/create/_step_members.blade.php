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
                       placeholder="ابحث بالاسم الرباعي أو الرقم الوظيفي أو تصفح القائمة أدناه..."
                       class="{{ $inputCls }} pr-9 pl-9 font-medium">
                <button type="button"
                        id="decision-emp-search-clear"
                        title="مسح البحث"
                        aria-label="مسح البحث"
                        class="hidden absolute left-2.5 top-1/2 -translate-y-1/2 w-5 h-5 rounded items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer">
                    <i class="fa-solid fa-xmark text-xs"></i>
                </button>
            </div>
        </div>

        {{-- قائمة الكوادر القابلة للتصفح والتحديد (تمرير متدرج ضمن النطاق والصلاحيات) --}}
        <div id="decision-emp-browser" class="border border-slate-200 rounded-lg bg-white overflow-hidden">
            <div class="bg-slate-50/90 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="font-bold text-slate-700 inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-list-ul text-slate-400 text-2xs-plus"></i>
                    <span>دليل الكوادر المتاحة ضمن نطاقك</span>
                </span>
                <span id="decision-emp-browser-count" class="text-2xs-plus font-semibold text-slate-500 font-mono">جاري التحميل...</span>
            </div>

            <div id="decision-emp-scroll-container"
                 role="listbox"
                 aria-multiselectable="true"
                 aria-label="قائمة الكوادر المتاحة"
                 class="max-h-60 overflow-y-auto overscroll-contain divide-y divide-slate-100 bg-white">
                <div id="decision-emp-browser-list" class="divide-y divide-slate-100"></div>

                <div id="decision-emp-browser-empty" class="hidden px-4 py-6 text-center text-xs text-slate-500">
                    <i class="fa-solid fa-user-slash text-slate-300 text-lg mb-1.5 block"></i>
                    <span id="decision-emp-browser-empty-text">لا توجد كوادر مطابقة ضمن نطاقك المصرح به.</span>
                </div>

                <div id="decision-emp-browser-error" class="hidden px-4 py-5 text-center text-xs text-rose-600 space-y-2">
                    <div>تعذر تحميل قائمة الكوادر حالياً.</div>
                    <button type="button"
                            id="decision-emp-browser-retry"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-2xs-plus font-bold cursor-pointer transition">
                        <i class="fa-solid fa-rotate-right text-2xs"></i>
                        <span>إعادة المحاولة</span>
                    </button>
                </div>

                <div id="decision-emp-scroll-spinner" class="hidden py-2.5 text-center text-2xs-plus text-slate-500 bg-slate-50/60">
                    <i class="fa-solid fa-circle-notch fa-spin text-primary ml-1.5"></i>
                    <span>جاري تحميل المزيد من الكوادر...</span>
                </div>

                <div id="decision-emp-cap-banner" class="hidden px-3 py-2 text-center text-2xs-plus font-semibold text-amber-800 bg-amber-50/80 border-t border-amber-200"></div>
            </div>

            <div id="decision-emp-scroll-hint" class="hidden border-t border-slate-100 bg-slate-50/60 px-3 py-1 text-center text-2xs text-slate-500">
                <i class="fa-solid fa-angles-down text-primary/70 ml-1"></i>
                مرر للأسفل لعرض المزيد من الكوادر
            </div>
        </div>

        {{-- الكوادر المدرجة فعلياً بالقرار --}}
        <div class="space-y-1.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-bold text-slate-700">قائمة الكوادر المدرجة بالقرار</span>
                <span class="text-2xs text-slate-500">الكادر الأول يُعتمد كطرف رئيسي في القرارات الجماعية</span>
            </div>
            <div id="decision-selected-employees" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 min-h-[42px] p-2.5 rounded-lg border border-slate-200 bg-slate-50/70 empty:hidden"></div>
            <div id="decision-emp-empty-hint" class="p-2.5 rounded-lg border border-dashed border-slate-300 bg-slate-50/50 text-center text-xs text-slate-500">
                لم يتم تحديد أي كادر بعد — اختر من القائمة أعلاه أو ابحث بالاسم أو الرقم الوظيفي.
            </div>
            <p id="decision-emp-error" class="hidden text-xs text-rose-600 font-bold">يرجى اختيار كادر واحد على الأقل.</p>
        </div>
    </div>
</div>
