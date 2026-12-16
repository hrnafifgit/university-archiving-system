<x-modal id="modal-employee-decision" title="إصدار قرار إداري للكادر" titleId="emp_dec_modal_title" icon="fa-solid fa-gavel" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-lg">
        <form id="form-employee-decision" method="POST" action="{{ route('decisions.store') }}" enctype="multipart/form-data" data-live-form="employees" data-live-modal="modal-employee-decision" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="_method" id="emp_dec_method" value="POST">
            <input type="hidden" name="employee_id" value="{{ $employee->employee_id }}">
            <input type="hidden" name="redirect_to" value="employee">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="decision_type_id" id="emp_dec_type_id" label="نوع القرار" required class="font-bold">
                    @if(\App\Models\AppUser::canCurrent('master_data.create'))
                    <x-slot:labelActions>
                        <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة نوع قرار جديد" onclick="openQuickAdd('decision_type', 'emp_dec_type_id', 'اسم نوع القرار الجديد:', 'إضافة نوع قرار')">إضافة</x-button>
                    </x-slot:labelActions>
                    @endif
                    @foreach($decisionTypes as $dt)
                        <option value="{{ $dt->decision_type_id }}">{{ $dt->type_name_ar }}</option>
                    @endforeach
                </x-form.select>
                <x-form.input name="decision_number" id="emp_dec_number" label="رقم القرار الرسمي" required placeholder="مثال: ق/ر/{{ date('Y') }}/105" class="font-mono font-bold" />
                <x-form.input name="annual_number" id="emp_dec_annual_number" label="الرقم السنوي" placeholder="مثال: 105" class="font-mono" />
                <x-form.input type="number" name="decision_year" id="emp_dec_year" label="السنة" min="1950" max="2100" :value="date('Y')" class="font-mono" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <x-form.input type="date" name="issue_date" id="emp_dec_issue_date" label="تاريخ الإصدار" required :value="date('Y-m-d')" class="font-mono" />
                <x-form.input type="date" name="effective_start_date" id="emp_dec_start_date" label="تاريخ النفاذ" required :value="date('Y-m-d')" class="font-mono" />
                <x-form.input type="date" name="effective_end_date" id="emp_dec_end_date" label="تاريخ الانتهاء" class="font-mono" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="is_valid" id="emp_dec_is_valid" label="حالة السريان" required class="font-bold">
                    <option value="1">سارٍ ونافذ</option>
                    <option value="0">غير سارٍ / منتهٍ</option>
                </x-form.select>
                <x-form.select name="existing_document_id" id="emp_dec_existing_doc_id" label="أو ربط بوثيقة غير مرتبطة بكيان آخر" placeholder="-- بدون ربط بوثيقة قائمة --">
                    @foreach($employee->documents->filter(fn ($d) => $d->qualification_id === null && $d->contract_id === null && $d->decision_id === null) as $empDoc)
                        <option value="{{ $empDoc->document_id }}">{{ $empDoc->document_title }} ({{ $empDoc->auto_link_number ?: 'بدون قيد' }})</option>
                    @endforeach
                </x-form.select>
            </div>

            <x-form.textarea name="statement" id="emp_dec_statement" label="بيان القرار الرسمي" rows="2" placeholder="البيان الرسمي المختصر..." />

            <x-form.textarea name="notes" id="emp_dec_notes" label="ملاحظات ومضمون القرار" rows="2" placeholder="تفاصيل ومضمون القرار الإداري..." />

            <x-form.input type="file" name="decision_file" id="emp_dec_file" label="ملف القرار الموقّع (PDF/صورة — إلزامي ما لم تختر وثيقة أعلاه)" accept="application/pdf,image/*" class="file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded file:text-xs" />

            <x-modal-footer closeId="modal-employee-decision" submitLabel="حفظ القرار" submitIcon="" />
        </form>
</x-modal>
