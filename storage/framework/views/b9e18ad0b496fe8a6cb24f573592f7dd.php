<!-- نافذة إضافة / تعديل عقد متعاقد مستقل (contractor_contracts 1:N) -->
<div id="modal-contract" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-amber-900 text-white p-3 px-4 flex justify-between items-center border-b border-amber-950 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-file-contract text-amber-300"></i>
                <span id="contract-modal-title">إضافة عقد متعاقد جديد</span>
            </span>
            <button type="button" onclick="closeModal('modal-contract')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-contract" method="POST" action="<?php echo e(route('employees.contracts.store', $employee->employee_id)); ?>" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="_method" id="contract-form-method" value="POST">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم العقد</label>
                    <input type="text" name="contract_number" id="contract_number_field" placeholder="مثال: CNT-2026-02" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">نظام الأجر <span class="text-rose-600">*</span></label>
                    <select name="wage_system" id="contract_wage_system_field" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="hourly">بالساعة</option>
                        <option value="monthly">شهري</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الأجر المعتمد</label>
                    <input type="number" step="0.01" min="0" name="approved_wage" id="contract_approved_wage_field" placeholder="0.00" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الساعات الأسبوعية</label>
                    <input type="number" min="1" max="168" name="weekly_hours" id="contract_weekly_hours_field" placeholder="6" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ بدء العقد <span class="text-rose-600">*</span></label>
                    <input type="date" name="contract_start_date" id="contract_start_date_field" required value="<?php echo e(date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ انتهاء العقد</label>
                    <input type="date" name="contract_end_date" id="contract_end_date_field" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">ملاحظات العقد</label>
                    <textarea name="notes" id="contract_notes_field" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary"></textarea>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-contract')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-amber-800 hover:bg-amber-900 text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ العقد</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\employees\modals\new_contract.blade.php ENDPATH**/ ?>