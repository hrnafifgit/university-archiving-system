<x-modal id="modal-edit-doc-meta" title="تعديل بيانات وربط الوثيقة" icon="fa-solid fa-pen-to-square" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-md">
        <form id="form-edit-doc-meta" method="POST" action="" data-live-form="employees" data-live-modal="modal-edit-doc-meta" class="p-3.5 sm:p-4 space-y-3 text-xs">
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
            @if($employee->qualifications->count() > 0 || $employee->decisions->count() > 0 || ($employee->hourlyContractor?->contracts?->count() ?? 0) > 0)
            <div class="space-y-2 border border-slate-200 rounded-lg p-2.5 bg-slate-50/60">
                <p class="text-2xs-plus font-bold text-slate-600">تثبت الوثيقة كياناً واحداً فقط على الأكثر:</p>
                @if($employee->qualifications->count() > 0)
                <x-form.select name="qualification_id" id="edit_doc_meta_qual_id" label="مؤهل علمي" placeholder="-- غير مرتبط بمؤهل --" class="doc-meta-exclusive">
                    @foreach($employee->qualifications as $q)
                        <option value="{{ $q->qualification_id }}">{{ $q->level?->level_name_ar ?? 'مؤهل' }} — {{ $q->specialization?->specialization_name_ar ?? ($q->university?->university_name_ar ?? '') }}</option>
                    @endforeach
                </x-form.select>
                @endif
                @if($employee->decisions->count() > 0)
                <x-form.select name="decision_id" id="edit_doc_meta_dec_id" label="قرار إداري" placeholder="-- غير مرتبط بقرار --" class="doc-meta-exclusive">
                    @foreach($employee->decisions as $d)
                        <option value="{{ $d->decision_id }}">{{ $d->decision_number ?: ($d->annual_number.'/'.$d->decision_year) }} — {{ $d->type?->type_name_ar ?? 'قرار' }}</option>
                    @endforeach
                </x-form.select>
                @endif
                @if(($employee->hourlyContractor?->contracts?->count() ?? 0) > 0)
                <x-form.select name="contract_id" id="edit_doc_meta_contract_id" label="عقد متعاقد" placeholder="-- غير مرتبط بعقد --" class="doc-meta-exclusive">
                    @foreach($employee->hourlyContractor->contracts as $c)
                        <option value="{{ $c->contract_id }}">{{ $c->contract_number ?: 'عقد' }} ({{ $c->contract_start_date?->format('Y-m-d') }})</option>
                    @endforeach
                </x-form.select>
                @endif
            </div>
            <script>
                document.querySelectorAll('#modal-edit-doc-meta .doc-meta-exclusive').forEach((sel) => {
                    sel.addEventListener('change', () => {
                        if (!sel.value) return;
                        document.querySelectorAll('#modal-edit-doc-meta .doc-meta-exclusive').forEach((other) => {
                            if (other !== sel) other.value = '';
                        });
                    });
                });
            </script>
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
