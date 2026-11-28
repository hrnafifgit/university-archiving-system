<!-- نافذة تعديل بيانات المتعاقد الأساسية والعقد الحالي (hourly_contractors + contractor_contracts) -->
<div id="modal-edit-hourly" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-amber-800 text-white p-3 px-4 flex justify-between items-center border-b border-amber-900 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-file-signature text-amber-300"></i> {{ $employee->isHourly() ? 'تعديل بيانات المتعاقد والعقد' : 'تفعيل صفة المتعاقد' }}
            </span>
            <button type="button" onclick="closeModal('modal-edit-hourly')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        @php
            $latestC = $employee->hourlyContractor?->latestContract;
        @endphp
        <form method="POST" action="{{ route('employees.update.hourly', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ التعاقد الأول</label>
                    <input type="date" name="first_contract_date" value="{{ $employee->hourlyContractor?->first_contract_date ? \Carbon\Carbon::parse($employee->hourlyContractor->first_contract_date)->format('Y-m-d') : '' }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تصنيف الوظيفة</label>
                    <select name="job_classification" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="">-- اختر التصنيف --</option>
                        @foreach(['أكاديمي', 'إداري', 'فني'] as $cls)
                            <option value="{{ $cls }}" {{ $employee->hourlyContractor?->job_classification === $cls ? 'selected' : '' }}>{{ $cls }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم العقد</label>
                    <input type="text" name="contract_number" value="{{ $latestC?->contract_number ?? '' }}" placeholder="مثال: CNT-2026-01" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">نظام الأجر</label>
                    <select name="wage_system" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="hourly" {{ ($latestC?->wage_system ?? 'hourly') === 'hourly' ? 'selected' : '' }}>بالساعة</option>
                        <option value="monthly" {{ ($latestC?->wage_system ?? '') === 'monthly' ? 'selected' : '' }}>شهري</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الأجر المعتمد (بالساعة أو الشهري)</label>
                    <input type="number" step="0.01" min="0" name="approved_wage" value="{{ $latestC?->approved_wage ?? '' }}" placeholder="0.00" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الساعات الأسبوعية</label>
                    <input type="number" min="1" max="168" name="weekly_hours" value="{{ $latestC?->weekly_hours ?? $employee->hourlyContractor?->weekly_hours ?? 6 }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ بدء العقد <span class="text-rose-600">*</span></label>
                    <input type="date" name="contract_start_date" required value="{{ ($latestC?->contract_start_date ?? $employee->hourlyContractor?->contract_start_date) ? \Carbon\Carbon::parse($latestC?->contract_start_date ?? $employee->hourlyContractor->contract_start_date)->format('Y-m-d') : date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ انتهاء العقد</label>
                    <input type="date" name="contract_end_date" value="{{ ($latestC?->contract_end_date ?? $employee->hourlyContractor?->contract_end_date) ? \Carbon\Carbon::parse($latestC?->contract_end_date ?? $employee->hourlyContractor->contract_end_date)->format('Y-m-d') : '' }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">ملاحظات العقد</label>
                    <textarea name="notes" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">{{ $latestC?->notes ?? '' }}</textarea>
                </div>
            </div>

            <div class="flex items-center justify-between gap-2 pt-3 border-t border-slate-200">
                @if($employee->isHourly() && ($employee->isAcademic() || $employee->isAdministrative()))
                    <button type="submit" name="remove_subtype" value="1" onclick="return confirm('تأكيد إزالة صفة التعاقد؟')" class="text-rose-600 hover:underline font-bold text-[11px] cursor-pointer">
                        إزالة صفة التعاقد
                    </button>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <button type="button" onclick="closeModal('modal-edit-hourly')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                    <button type="submit" class="bg-amber-800 hover:bg-amber-900 text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ بيانات المتعاقد</button>
                </div>
            </div>
        </form>
    </div>
</div>
