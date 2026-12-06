<!-- نافذة إضافة أو تعديل كشف راتب (كشف راتب — كيان ضعيف تابع للكادر) -->
<div id="modal-payroll-record" class="fixed inset-0 bg-slate-900/40 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-50 text-slate-900 px-4 py-3 flex justify-between items-center border-b border-slate-200 shrink-0">
            <span class="font-bold text-sm flex items-center gap-2">
                <i class="fa-solid fa-money-check-dollar text-primary"></i>
                <span id="payroll_modal_title">إضافة كشف راتب شهري</span>
            </span>
            <button type="button" onclick="closeModal('modal-payroll-record')" aria-label="إغلاق" class="text-slate-400 hover:text-slate-700 text-lg leading-none cursor-pointer">✕</button>
        </div>
        <form id="form-payroll-record" method="POST" action="{{ route('employees.payrolls.store', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            <input type="hidden" name="_method" id="payroll_form_method" value="POST">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">شهر الكشف <span class="text-rose-600">*</span></label>
                    <input type="text" name="payroll_month" id="payroll_modal_month" required value="{{ now()->format('Y-m') }}" placeholder="2026-01" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">الحالة بكشف الراتب (بحالة صرف)</label>
                    <select name="payroll_status_id" id="payroll_modal_status_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="">-- غير محدد --</option>
                        @foreach($payrollStatuses as $ps)
                            <option value="{{ $ps->payroll_status_id }}">{{ $ps->status_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">الوظيفة بكشف الراتب</label>
                    <select name="job_title_id" id="payroll_modal_title_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- غير محدد --</option>
                        @foreach($titles as $ttl)
                            <option value="{{ $ttl->job_title_id }}">{{ $ttl->title_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">الدرجة بكشف الراتب</label>
                    <select name="job_grade_id" id="payroll_modal_grade_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- غير محدد --</option>
                        @foreach($grades as $grd)
                            <option value="{{ $grd->job_grade_id }}">{{ $grd->grade_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-700 mb-1">ملاحظات كشف الراتب</label>
                    <textarea name="notes" id="payroll_modal_notes" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-xs focus:bg-white focus:border-primary"></textarea>
                </div>
            </div>

            <div class="modal-footer flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-payroll-record')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ الكشف</button>
            </div>
        </form>
    </div>
</div>
