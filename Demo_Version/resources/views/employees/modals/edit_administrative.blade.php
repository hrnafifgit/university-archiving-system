<!-- نافذة تعديل بيانات الكادر الإداري (administrative_staff) -->
<div id="modal-edit-administrative" class="fixed inset-0 bg-slate-900/40 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-50 text-slate-900 px-4 py-3 flex justify-between items-center border-b border-slate-200 shrink-0">
            <span class="font-bold text-sm flex items-center gap-2">
                <i class="fa-solid fa-briefcase text-primary"></i> {{ $employee->isAdministrative() ? 'تعديل بيانات الكادر الإداري' : 'تفعيل التصنيف الإداري' }}
            </span>
            <button type="button" onclick="closeModal('modal-edit-administrative')" aria-label="إغلاق" class="text-slate-400 hover:text-slate-700 text-lg leading-none cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('employees.update.administrative', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">طبيعة العقد / التعيين</label>
                    <select name="contract_type" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="تعيين ثابت" {{ ($employee->administrativeStaff?->contract_type === 'تعيين ثابت' || $employee->administrativeStaff?->contract_type === 'دائم' || is_null($employee->administrativeStaff?->contract_type)) ? 'selected' : '' }}>تعيين ثابت / دائم</option>
                        <option value="مؤقت" {{ ($employee->administrativeStaff?->contract_type === 'مؤقت') ? 'selected' : '' }}>تعاقد مؤقت</option>
                        <option value="انتداب" {{ ($employee->administrativeStaff?->contract_type === 'انتداب') ? 'selected' : '' }}>انتداب / تكليف إداري</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">تاريخ التعيين الإداري</label>
                    <input type="date" name="admin_appointment_date" value="{{ $employee->administrativeStaff?->admin_appointment_date ? \Carbon\Carbon::parse($employee->administrativeStaff->admin_appointment_date)->format('Y-m-d') : '' }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">الدرجة الوظيفية الحالية (ينال_درجة)</label>
                    <select name="job_grade_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="">-- بدون تغيير / غير محدد --</option>
                        @foreach($grades as $grd)
                            <option value="{{ $grd->job_grade_id }}" {{ ($employee->current_job_grade?->job_grade_id === $grd->job_grade_id) ? 'selected' : '' }}>
                                {{ $grd->grade_name_ar }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">تاريخ بدء الدرجة</label>
                    <input type="date" name="grade_start_date" value="{{ $employee->administrativeStaff?->currentGradeAssignment?->start_date?->format('Y-m-d') ?? date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>

            <div class="modal-footer flex items-center justify-between gap-2 pt-3 border-t border-slate-200">
                @if($employee->isAdministrative() && ($employee->isAcademic() || $employee->isHourly()))
                    <button type="submit" name="remove_subtype" value="1" onclick="return confirm('تأكيد إزالة التصنيف الإداري؟')" class="text-rose-600 hover:underline font-bold text-xs cursor-pointer">
                        إزالة التصنيف الإداري
                    </button>
                @else
                    <span></span>
                @endif
                <div class="flex gap-2">
                    <button type="button" onclick="closeModal('modal-edit-administrative')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                    <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ بيانات الإداري</button>
                </div>
            </div>
        </form>
    </div>
</div>
