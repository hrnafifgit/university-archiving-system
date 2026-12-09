<x-modal id="modal-edit-doc-meta" title="تعديل بيانات وربط الوثيقة" icon="fa-solid fa-pen-to-square" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-md">
        <form id="form-edit-doc-meta" method="POST" action="" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <input type="hidden" name="redirect_to" value="employee">

            <x-form.select name="document_type_id" id="edit_doc_meta_type_id" label="تصنيف الوثيقة" required class="font-bold">
                @foreach($docTypes as $dtp)
                    <option value="{{ $dtp->document_type_id }}">{{ $dtp->type_name_ar }}</option>
                @endforeach
            </x-form.select>
            <x-form.input name="document_title" id="edit_doc_meta_title" label="عنوان الوثيقة" required class="font-bold" />
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <x-form.input name="auto_link_number" id="edit_doc_meta_link_num" label="رقم الربط الآلي / القيد" class="font-mono" />
                <x-form.input type="date" name="document_date" id="edit_doc_meta_date" label="تاريخ الوثيقة" class="font-mono" />
            </div>
            @if($employee->qualifications->count() > 0)
            <x-form.select name="qualification_id" id="edit_doc_meta_qual_id" label="تثبت مؤهلاً علمياً (اختياري)" placeholder="-- غير مرتبط بمؤهل --">
                @foreach($employee->qualifications as $q)
                    <option value="{{ $q->qualification_id }}">{{ $q->level?->level_name_ar ?? 'مؤهل' }} — {{ $q->degree_title }}</option>
                @endforeach
            </x-form.select>
            @endif
            @if($employee->decisions->count() > 0)
            <x-form.select name="decision_id" id="edit_doc_meta_dec_id" label="تثبت قراراً إدارياً (اختياري)" placeholder="-- غير مرتبط بقرار --">
                @foreach($employee->decisions as $d)
                    <option value="{{ $d->decision_id }}">{{ $d->decision_number }} — {{ $d->type?->type_name_ar ?? 'قرار' }}</option>
                @endforeach
            </x-form.select>
            @endif
            @if(\App\Models\AppUser::current()?->canViewConfidentialDocuments())
            <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="is_confidential" id="edit_doc_meta_confidential" value="1" class="rounded text-primary">
                <span>وثيقة سرية / محمية</span>
            </label>
            @endif
            <x-modal-footer closeId="modal-edit-doc-meta" submitLabel="حفظ التعديلات" submitIcon="" />
        </form>
</x-modal>
