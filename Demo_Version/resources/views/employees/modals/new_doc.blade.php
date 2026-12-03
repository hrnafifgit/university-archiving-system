<!-- 4. نافذة أرشفة وثيقة (documents) -->
<div id="modal-new-doc" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-file-pdf text-slate-300"></i> أرشفة وثيقة رقمية
            </span>
            <button type="button" onclick="closeModal('modal-new-doc')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('employees.documents.store', $employee->employee_id) }}" enctype="multipart/form-data" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="text-[11px] font-bold text-slate-700">نوع الوثيقة <span class="text-rose-600">*</span></label>
                    <button type="button" onclick="openQuickAdd('doc_type', 'doc_type_modal_select', 'اسم تصنيف الوثيقة الجديد:', 'إضافة نوع وثيقة')" class="text-slate-600 hover:text-primary px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium flex items-center gap-0.5 transition cursor-pointer" title="إضافة نوع وثيقة جديد">
                        <i class="fa-solid fa-plus text-[9px]"></i> إضافة
                    </button>
                </div>
                <select name="document_type_id" id="doc_type_modal_select" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                    @foreach($docTypes as $dtp)
                        <option value="{{ $dtp->document_type_id }}">{{ $dtp->type_name_ar }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">عنوان الوثيقة <span class="text-rose-600">*</span></label>
                <input type="text" name="document_title" required placeholder="مثال: قرار ترقية علمية" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم الربط الآلي / المرجع</label>
                    <input type="text" name="auto_link_number" placeholder="رقم القيد أو القرار" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ الوثيقة</label>
                    <input type="date" name="document_date" value="{{ date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>
            @if($employee->qualifications->count() > 0)
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تثبت مؤهلاً علمياً (اختياري)</label>
                <select name="qualification_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                    <option value="">-- غير مرتبط بمؤهل --</option>
                    @foreach($employee->qualifications as $q)
                        <option value="{{ $q->qualification_id }}">{{ $q->level?->level_name_ar ?? 'مؤهل' }} — {{ $q->degree_title }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            @if($employee->decisions->count() > 0)
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تثبت قراراً إدارياً (اختياري)</label>
                <select name="decision_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                    <option value="">-- غير مرتبط بقرار --</option>
                    @foreach($employee->decisions as $d)
                        <option value="{{ $d->decision_id }}">{{ $d->decision_number }} — {{ $d->type?->type_name_ar ?? 'قرار' }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            @if(($employee->hourlyContractor?->contracts?->count() ?? 0) > 0)
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">تثبت عقد متعاقد (اختياري)</label>
                <select name="contract_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                    <option value="">-- غير مرتبط بعقد --</option>
                    @foreach($employee->hourlyContractor->contracts as $c)
                        <option value="{{ $c->contract_id }}">{{ $c->contract_number ?: 'عقد' }} ({{ $c->contract_start_date?->format('Y-m-d') }})</option>
                    @endforeach
                </select>
            </div>
            @endif
            <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="is_confidential" value="1" class="rounded text-primary">
                <span>وثيقة سرية</span>
            </label>
            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">ملف الوثيقة (PDF أو صورة حتى 50MB) <span class="text-rose-600">*</span></label>
                <input type="file" name="document_file" required accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded file:text-xs text-xs">
            </div>
            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-new-doc')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">رفع وأرشفة</button>
            </div>
        </form>
    </div>
</div>
