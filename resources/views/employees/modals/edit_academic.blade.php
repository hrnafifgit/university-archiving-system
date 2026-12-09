<x-modal id="modal-edit-academic" :title="$employee->isAcademic() ? 'تعديل بيانات الكادر الأكاديمي' : 'تفعيل التصنيف الأكاديمي'" icon="fa-solid fa-graduation-cap" iconClass="text-gold" headerClass="bg-primary text-white border-b border-primary-dark" maxWidth="max-w-lg">
        <form method="POST" action="{{ route('employees.update.academic', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @php
                    $rankMeta = app(\App\Services\CareerProgressionService::class)->rankSelectionMetaFor($employee);
                    $currentRankId = (string) ($employee->current_academic_rank?->academic_rank_id ?? '');
                @endphp
                <x-form.select name="academic_rank_id" label="الرتبة العلمية الحالية (يتدرج_برتبة)" placeholder="-- بدون تحديد الآن --" class="font-bold">
                    @foreach($ranks as $rnk)
                        @php
                            $rid = (string) $rnk->academic_rank_id;
                            $isCurrentOpt = $currentRankId !== '' && $currentRankId === $rid;
                            $isAllowed = $isCurrentOpt || in_array($rid, $rankMeta['allowed_ids'], true);
                            $isHeld = in_array($rid, $rankMeta['held_ids'], true) && ! $isCurrentOpt;
                            $suffix = $isCurrentOpt ? ' (الحالية)' : ($isHeld ? ' (محصلة مسبقاً)' : (! $isAllowed ? ' (يتطلب التدرج أولاً)' : ''));
                        @endphp
                        <option value="{{ $rnk->academic_rank_id }}" {{ $isCurrentOpt ? 'selected' : '' }} {{ ! $isAllowed ? 'disabled' : '' }}>
                            {{ $rnk->rank_name_ar }}{{ $suffix }}
                        </option>
                    @endforeach
                </x-form.select>

                <x-form.input type="date" name="rank_start_date" label="تاريخ بدء الرتبة الحالية" :value="$employee->academicStaff?->currentRankAssignment?->start_date?->format('Y-m-d') ?? date('Y-m-d')" class="font-mono" />

                <x-form.input type="date" name="academic_appointment_date" label="تاريخ التعيين الأكاديمي" :value="$employee->academicStaff?->academic_appointment_date ? \Carbon\Carbon::parse($employee->academicStaff->academic_appointment_date)->format('Y-m-d') : ''" class="font-mono" />

                <div class="flex items-end pb-1">
                    <label for="acad_is_dept_head" class="inline-flex items-center gap-2 text-xs font-bold text-slate-800 cursor-pointer">
                        <input type="checkbox" name="is_department_head" value="1" id="acad_is_dept_head" {{ $employee->academicStaff?->is_department_head ? 'checked' : '' }} class="rounded border-slate-300 text-primary focus:ring-primary">
                        <span>يشغل حالياً منصب رئيس قسم علمي</span>
                    </label>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200">
                <div class="flex gap-2">
                    <x-button variant="subtle" size="sm" class="px-4 rounded" onclick="closeModal('modal-edit-academic')">إلغاء</x-button>
                    <x-button type="submit" variant="primary" size="sm" class="px-5 rounded shadow-xs">حفظ بيانات الأكاديمي</x-button>
                </div>
            </div>
        </form>
</x-modal>
