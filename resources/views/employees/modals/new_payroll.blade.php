<x-modal id="modal-payroll-record" title="إضافة كشف راتب شهري" titleId="payroll_modal_title" icon="fa-solid fa-money-check-dollar" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-md">
        <form id="form-payroll-record" method="POST" action="{{ route('employees.payrolls.store', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="_method" id="payroll_form_method" value="POST">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.input name="payroll_month" id="payroll_modal_month" label="شهر الكشف" required :value="now()->format('Y-m')" placeholder="2026-01" class="font-mono font-bold" />

                <x-form.select name="payroll_status_id" id="payroll_modal_status_id" label="الحالة بكشف الراتب (بحالة صرف)" placeholder="-- غير محدد --" class="font-bold">
                    @foreach($payrollStatuses as $ps)
                        <option value="{{ $ps->payroll_status_id }}">{{ $ps->status_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.select name="job_title_id" id="payroll_modal_title_id" label="الوظيفة بكشف الراتب" placeholder="-- غير محدد --">
                    @foreach($titles as $ttl)
                        <option value="{{ $ttl->job_title_id }}">{{ $ttl->title_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.select name="job_grade_id" id="payroll_modal_grade_id" label="الدرجة بكشف الراتب" placeholder="-- غير محدد --">
                    @foreach($grades as $grd)
                        <option value="{{ $grd->job_grade_id }}">{{ $grd->grade_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.textarea name="notes" id="payroll_modal_notes" label="ملاحظات كشف الراتب" rows="2" wrapperClass="sm:col-span-2" />
            </div>

            <x-modal-footer closeId="modal-payroll-record" submitLabel="حفظ الكشف" submitIcon="" />
        </form>
</x-modal>
