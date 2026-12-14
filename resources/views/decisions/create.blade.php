@extends('layouts.app')

@section('title', 'جامعة إب - إصدار قرار إداري رسمي')

@section('subnav_actions')
    <div class="flex items-center gap-1.5">
        <x-button :href="route('decisions.index')"
                  variant="secondary"
                  size="xs"
                  class="px-2.5 rounded-md"
                  icon="fa-solid fa-xmark text-compact">
            إلغاء
        </x-button>
        <x-button type="submit"
                  form="form-new-decision"
                  variant="primary"
                  size="xs"
                  class="px-3 rounded-md shadow-2xs"
                  icon="fa-solid fa-floppy-disk text-compact">
            حفظ القرار
        </x-button>
    </div>
@endsection

@section('content')
<div class="w-full flex-1 flex flex-col">
    <form id="form-new-decision" method="POST" action="{{ route('decisions.store') }}" enctype="multipart/form-data" onsubmit="return validateNewDecisionEmployees()"
          class="bg-white border border-slate-200 rounded-xl shadow-xs flex-1 flex flex-col overflow-visible">
        @csrf

        <div class="p-2.5 sm:p-4 pb-4 md:pb-5 space-y-2.5 sm:space-y-3 text-xs">
            @if($errors->any())
                <div class="bg-rose-50 border border-rose-300 text-rose-900 rounded-xl px-4 py-2.5 space-y-1">
                    <ul class="list-disc list-inside space-y-0.5 pr-1 font-medium">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="hidden sm:flex border-b border-slate-200 pb-3 items-start justify-between gap-3">
                <div>
                    <h1 class="text-base sm:text-lg font-black text-slate-900">إضافة قرار إداري</h1>
                    <p class="text-2xs-plus text-slate-500 mt-1">أدخل بيانات القرار وحدد الكوادر المعنية والمرفق الرسمي.</p>
                </div>
                <i class="fa-solid fa-gavel w-9 h-9 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0"></i>
            </div>

            {{-- الكوادر المعنية --}}
            <section id="decision-emp-picker" class="border border-slate-200 rounded-xl overflow-visible">
                <header class="px-3.5 py-2.5 border-b border-slate-200 bg-slate-50/80 flex items-center justify-between gap-2 rounded-t-xl">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-md bg-primary text-white flex items-center justify-center text-2xs font-black">1</span>
                        <h2 class="font-extrabold text-slate-800">الكوادر المعنية <span class="text-rose-600">*</span></h2>
                    </div>
                    <span id="decision-emp-count" class="text-compact font-mono text-slate-500">0 محدد</span>
                </header>
                <div class="p-3.5 space-y-2.5">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                        <input type="search"
                               id="decision-emp-search-input"
                               value=""
                               data-search-url="{{ route('employees.search') }}"
                               autocomplete="off"
                               placeholder="ابحث بالاسم أو الرقم الوظيفي..."
                               oninput="debouncedDecisionEmpSearch(this)"
                               onfocus="if(this.value.trim()!=='') debouncedDecisionEmpSearch(this)"
                               class="w-full bg-white border border-slate-300 pr-9 pl-3 py-2.5 text-xs focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary/20 font-medium rounded-lg">
                        <div id="decision-emp-search-results"
                             class="hidden absolute right-0 left-0 top-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg max-h-56 overflow-y-auto z-50 divide-y divide-slate-100">
                        </div>
                    </div>

                    <div id="decision-selected-employees" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-1.5 empty:hidden"></div>
                    <p id="decision-emp-error" class="hidden text-compact text-rose-600 font-semibold">يرجى اختيار كادر واحد على الأقل.</p>
                </div>
            </section>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                {{-- بيانات القرار --}}
                <section class="border border-slate-200 rounded-xl overflow-hidden">
                    <header class="px-3.5 py-2.5 border-b border-slate-200 bg-slate-50/80 flex items-center gap-2">
                        <span class="w-6 h-6 rounded-md bg-primary text-white flex items-center justify-center text-2xs font-black">2</span>
                        <h2 class="font-extrabold text-slate-800">بيانات القرار</h2>
                    </header>
                    <div class="p-3 grid grid-cols-2 gap-2.5">
                        <div class="col-span-2">
                            <div class="flex items-center justify-between mb-1">
                                <label class="font-bold text-slate-700">نوع القرار <span class="text-rose-600">*</span></label>
                                @if(\App\Models\AppUser::canCurrent('master_data.create'))
                                <x-button type="button" variant="subtle" size="2xs" class="border-transparent text-slate-600 hover:text-primary" onclick="openQuickAdd('decision_type', 'new_dec_type_select', 'اسم نوع القرار:', 'إضافة نوع قرار')" title="إضافة نوع قرار">
                                    <i class="fa-solid fa-plus text-micro"></i> إضافة نوع
                                </x-button>
                                @endif
                            </div>
                            <select name="decision_type_id" id="new_dec_type_select" required class="w-full bg-white border border-slate-300 px-2.5 py-2.5 text-xs focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary/20 font-medium rounded-lg">
                                @foreach($decisionTypes as $dt)
                                    <option value="{{ $dt->decision_type_id }}" @selected(old('decision_type_id') == $dt->decision_type_id)>{{ $dt->type_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold mb-1 text-slate-700">رقم القرار</label>
                            <input type="text" value="{{ $suggestedAnnualNumber ?? '' }}" readonly class="w-full bg-slate-100 border border-slate-300 px-2.5 py-2.5 text-xs text-slate-600 font-mono font-medium rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold mb-1 text-slate-700">السنة</label>
                            <input type="text" value="{{ date('Y') }}" readonly class="w-full bg-slate-100 border border-slate-300 px-2.5 py-2.5 text-xs text-slate-600 font-mono rounded-lg">
                        </div>
                    </div>
                </section>

                {{-- السريان --}}
                <section class="border border-slate-200 rounded-xl overflow-hidden">
                    <header class="px-3.5 py-2.5 border-b border-slate-200 bg-slate-50/80 flex items-center gap-2">
                        <span class="w-6 h-6 rounded-md bg-primary text-white flex items-center justify-center text-2xs font-black">3</span>
                        <h2 class="font-extrabold text-slate-800">تواريخ السريان</h2>
                    </header>
                    <div class="p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold mb-1 text-slate-700">تاريخ الإصدار <span class="text-rose-600">*</span></label>
                            <input type="date" name="issue_date" required value="{{ old('issue_date', date('Y-m-d')) }}" class="w-full bg-white border border-slate-300 px-2.5 py-2.5 text-xs focus:outline-none focus:border-primary font-mono rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold mb-1 text-slate-700">تاريخ النفاذ <span class="text-rose-600">*</span></label>
                            <input type="date" name="effective_start_date" required value="{{ old('effective_start_date', date('Y-m-d')) }}" class="w-full bg-white border border-slate-300 px-2.5 py-2.5 text-xs focus:outline-none focus:border-primary font-mono rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold mb-1 text-slate-700">تاريخ الانتهاء</label>
                            <input type="date" name="effective_end_date" value="{{ old('effective_end_date') }}" class="w-full bg-white border border-slate-300 px-2.5 py-2.5 text-xs focus:outline-none focus:border-primary font-mono rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold mb-1 text-slate-700">حالة السريان <span class="text-rose-600">*</span></label>
                            <select name="is_valid" required class="w-full bg-white border border-slate-300 px-2.5 py-2.5 text-xs focus:outline-none focus:border-primary font-medium rounded-lg">
                                <option value="1" @selected(old('is_valid', '1') === '1')>سارٍ</option>
                                <option value="0" @selected(old('is_valid') === '0')>غير سارٍ</option>
                            </select>
                        </div>
                    </div>
                </section>
            </div>

            {{-- البيان والمرفق --}}
            <section class="border border-slate-200 rounded-xl overflow-hidden">
                <header class="px-3.5 py-2.5 border-b border-slate-200 bg-slate-50/80 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-md bg-primary text-white flex items-center justify-center text-2xs font-black">4</span>
                    <h2 class="font-extrabold text-slate-800">بيان القرار والمرفق</h2>
                </header>
                <div class="p-3.5 grid grid-cols-1 lg:grid-cols-[1fr_1fr_280px] gap-3">
                    <div>
                        <label class="block font-bold mb-1 text-slate-700">بيان القرار</label>
                        <textarea name="statement" rows="4" class="w-full bg-white border border-slate-300 px-3 py-2.5 text-xs focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary/20 rounded-lg" placeholder="اكتب نص قرار موجزًا وواضحًا">{{ old('statement') }}</textarea>
                    </div>
                    <div>
                        <label class="block font-bold mb-1 text-slate-700">الملاحظات</label>
                        <textarea name="notes" rows="4" class="w-full bg-white border border-slate-300 px-3 py-2.5 text-xs focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary/20 rounded-lg" placeholder="ملاحظات إضافية اختيارية">{{ old('notes') }}</textarea>
                    </div>
                    <div>
                        <label class="block font-bold mb-1 text-slate-700">وثيقة القرار الموقعة <span class="text-rose-600">*</span></label>
                        <div class="border border-dashed border-slate-300 rounded-lg p-2 bg-slate-50/60">
                            <i class="fa-solid fa-file-arrow-up text-primary text-lg block mb-2"></i>
                            <input type="file" name="decision_file" required accept="application/pdf,image/*" class="w-full text-2xs file:py-1.5 file:px-2.5 file:ml-2 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-2xs rounded-lg">
                            <p class="text-2xs-plus text-slate-500 mt-1.5">إلزامي: نسخة PDF أو صورة موقعة</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </form>
</div>
@endsection
