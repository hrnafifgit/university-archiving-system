<x-modal id="modal-contract" title="إضافة عقد متعاقد جديد" titleId="contract-modal-title" icon="fa-solid fa-file-contract" iconClass="text-amber-300" headerClass="bg-amber-900 text-white border-b border-amber-950" maxWidth="max-w-lg">
        <form id="form-contract" method="POST" action="{{ route('employees.contracts.store', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="_method" id="contract-form-method" value="POST">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.input name="contract_number" id="contract_number_field" label="رقم العقد" placeholder="مثال: CNT-2026-02" class="font-mono" />
                <x-form.select name="wage_system" id="contract_wage_system_field" label="نظام الأجر" required class="font-bold">
                    <option value="hourly">بالساعة</option>
                    <option value="monthly">شهري</option>
                </x-form.select>
                <x-form.input type="number" step="0.01" min="0" name="approved_wage" id="contract_approved_wage_field" label="الأجر المعتمد" placeholder="0.00" class="font-mono" />
                <x-form.input type="number" min="1" max="168" name="weekly_hours" id="contract_weekly_hours_field" label="الساعات الأسبوعية" placeholder="6" class="font-mono" />
                <x-form.input type="date" name="contract_start_date" id="contract_start_date_field" label="تاريخ بدء العقد" required :value="date('Y-m-d')" class="font-mono" />
                <x-form.input type="date" name="contract_end_date" id="contract_end_date_field" label="تاريخ انتهاء العقد" class="font-mono" />
                <x-form.textarea name="notes" id="contract_notes_field" label="ملاحظات العقد" rows="2" wrapperClass="sm:col-span-2" class="px-2.5 py-1.5" />
            </div>

            <x-modal-footer closeId="modal-contract" submitLabel="حفظ العقد" submitClass="bg-amber-800 hover:bg-amber-900 text-white" submitIcon="" />
        </form>
</x-modal>
