<x-modal id="modal-new-doc" title="أرشفة وثيقة رقمية" icon="fa-solid fa-file-pdf" iconClass="text-slate-300" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-md">
        <form method="POST" action="{{ route('employees.documents.store', $employee->employee_id) }}" enctype="multipart/form-data" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            <x-form.select name="document_type_id" id="doc_type_modal_select" label="نوع الوثيقة" required class="font-bold">
                @if(\App\Models\AppUser::canCurrent('master_data.create'))
                <x-slot:labelActions>
                    <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة نوع وثيقة جديد" onclick="openQuickAdd('doc_type', 'doc_type_modal_select', 'اسم تصنيف الوثيقة الجديد:', 'إضافة نوع وثيقة')">إضافة</x-button>
                </x-slot:labelActions>
                @endif
                @foreach($docTypes as $dtp)
                    <option value="{{ $dtp->document_type_id }}">{{ $dtp->type_name_ar }}</option>
                @endforeach
            </x-form.select>
            <x-form.input name="document_title" label="عنوان الوثيقة" required placeholder="مثال: قرار ترقية علمية" class="font-bold" />
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <x-form.input name="auto_link_number" label="رقم الربط الآلي / المرجع" placeholder="رقم القيد أو القرار" class="font-mono" />
                <x-form.input type="date" name="document_date" label="تاريخ الوثيقة" :value="date('Y-m-d')" class="font-mono" />
            </div>
            @if($employee->qualifications->count() > 0)
            <x-form.select name="qualification_id" label="تثبت مؤهلاً علمياً (اختياري)" placeholder="-- غير مرتبط بمؤهل --">
                @foreach($employee->qualifications as $q)
                    <option value="{{ $q->qualification_id }}">{{ $q->level?->level_name_ar ?? 'مؤهل' }} — {{ $q->degree_title }}</option>
                @endforeach
            </x-form.select>
            @endif
            @if($employee->decisions->count() > 0)
            <x-form.select name="decision_id" label="تثبت قراراً إدارياً (اختياري)" placeholder="-- غير مرتبط بقرار --">
                @foreach($employee->decisions as $d)
                    <option value="{{ $d->decision_id }}">{{ $d->decision_number }} — {{ $d->type?->type_name_ar ?? 'قرار' }}</option>
                @endforeach
            </x-form.select>
            @endif
            @if(($employee->hourlyContractor?->contracts?->count() ?? 0) > 0)
            <x-form.select name="contract_id" label="تثبت عقد متعاقد (اختياري)" placeholder="-- غير مرتبط بعقد --">
                @foreach($employee->hourlyContractor->contracts as $c)
                    <option value="{{ $c->contract_id }}">{{ $c->contract_number ?: 'عقد' }} ({{ $c->contract_start_date?->format('Y-m-d') }})</option>
                @endforeach
            </x-form.select>
            @endif
            @if(\App\Models\AppUser::current()?->canViewConfidentialDocuments())
            <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="is_confidential" value="1" class="rounded text-primary">
                <span>وثيقة سرية</span>
            </label>
            @endif
            <x-form.input type="file" name="document_file" label="ملف الوثيقة (PDF أو صورة حتى 50MB)" required accept="application/pdf,image/*" class="file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded file:text-xs" />
            <x-modal-footer closeId="modal-new-doc" submitLabel="رفع وأرشفة" submitIcon="" />
        </form>
</x-modal>
