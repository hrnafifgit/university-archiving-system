<x-modal id="modal-edit-administrative" :title="$employee->isAdministrative() ? 'تعديل بيانات الكادر الإداري' : 'تفعيل التصنيف الإداري'" icon="fa-solid fa-briefcase" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-md">
        <form method="POST" action="{{ route('employees.update.administrative', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 gap-3">
                <x-form.select name="contract_type" label="طبيعة العقد / التعيين" class="font-bold">
                    <option value="تعيين ثابت" {{ ($employee->administrativeStaff?->contract_type === 'تعيين ثابت' || $employee->administrativeStaff?->contract_type === 'دائم' || is_null($employee->administrativeStaff?->contract_type)) ? 'selected' : '' }}>تعيين ثابت / دائم</option>
                    <option value="مؤقت" {{ ($employee->administrativeStaff?->contract_type === 'مؤقت') ? 'selected' : '' }}>تعاقد مؤقت</option>
                    <option value="انتداب" {{ ($employee->administrativeStaff?->contract_type === 'انتداب') ? 'selected' : '' }}>انتداب / تكليف إداري</option>
                </x-form.select>

                <x-form.input type="date" name="admin_appointment_date" label="تاريخ التعيين الإداري" :value="$employee->administrativeStaff?->admin_appointment_date ? \Carbon\Carbon::parse($employee->administrativeStaff->admin_appointment_date)->format('Y-m-d') : ''" class="font-mono" />

                <x-form.select name="job_grade_id" label="الدرجة الوظيفية الحالية (ينال_درجة)" placeholder="-- بدون تغيير / غير محدد --" class="font-bold">
                    @foreach($grades as $grd)
                        <option value="{{ $grd->job_grade_id }}" {{ ($employee->current_job_grade?->job_grade_id === $grd->job_grade_id) ? 'selected' : '' }}>
                            {{ $grd->grade_name_ar }}
                        </option>
                    @endforeach
                </x-form.select>

                <x-form.input type="date" name="grade_start_date" label="تاريخ بدء الدرجة" :value="$employee->administrativeStaff?->currentGradeAssignment?->start_date?->format('Y-m-d') ?? date('Y-m-d')" class="font-mono" />
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200">
                <div class="flex gap-2">
                    <x-button variant="subtle" size="sm" class="px-4 rounded" onclick="closeModal('modal-edit-administrative')">إلغاء</x-button>
                    <x-button type="submit" variant="primary" size="sm" class="px-5 rounded shadow-xs">حفظ بيانات الإداري</x-button>
                </div>
            </div>
        </form>
</x-modal>
