<x-modal id="modal-edit-hourly" :title="$employee->isHourly() ? 'تعديل بيانات المتعاقد والعقد' : 'تفعيل صفة المتعاقد'" icon="fa-solid fa-file-signature" iconClass="text-amber-300" headerClass="bg-amber-800 text-white border-b border-amber-900" maxWidth="max-w-lg">
        @php
            $latestC = $employee->hourlyContractor?->latestContract;
        @endphp
        <form method="POST" action="{{ route('employees.update.hourly', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.input type="date" name="first_contract_date" label="تاريخ التعاقد الأول" :value="$employee->hourlyContractor?->first_contract_date ? \Carbon\Carbon::parse($employee->hourlyContractor->first_contract_date)->format('Y-m-d') : ''" class="font-mono" />

                @php
                    $currentClass = $employee->hourlyContractor?->normalizedClassification() ?? 'administrative';
                @endphp
                <x-form.select name="job_classification" label="تصنيف المتعاقد" class="font-bold">
                    @foreach(\App\Support\StaffConstants::HOURLY_CLASSIFICATIONS as $clsKey => $clsLabel)
                        <option value="{{ $clsKey }}" {{ $currentClass === $clsKey ? 'selected' : '' }}>{{ $clsLabel }}</option>
                    @endforeach
                </x-form.select>

                <x-form.input name="contract_number" label="رقم العقد" :value="$latestC?->contract_number ?? ''" placeholder="مثال: CNT-2026-01" class="font-mono" />

                <x-form.select name="wage_system" label="نظام الأجر" class="font-bold">
                    <option value="hourly" {{ ($latestC?->wage_system ?? 'hourly') === 'hourly' ? 'selected' : '' }}>بالساعة</option>
                    <option value="monthly" {{ ($latestC?->wage_system ?? '') === 'monthly' ? 'selected' : '' }}>شهري</option>
                </x-form.select>

                <x-form.input type="number" step="0.01" min="0" name="approved_wage" label="الأجر المعتمد (بالساعة أو الشهري)" :value="$latestC?->approved_wage ?? ''" placeholder="0.00" class="font-mono" />

                <x-form.input type="number" min="1" max="168" name="weekly_hours" label="الساعات الأسبوعية" :value="$latestC?->weekly_hours ?? $employee->hourlyContractor?->weekly_hours ?? 6" class="font-mono font-bold" />

                <x-form.input type="date" name="contract_start_date" label="تاريخ بدء العقد" required :value="($latestC?->contract_start_date ?? $employee->hourlyContractor?->contract_start_date) ? \Carbon\Carbon::parse($latestC?->contract_start_date ?? $employee->hourlyContractor->contract_start_date)->format('Y-m-d') : date('Y-m-d')" class="font-mono" />

                <x-form.input type="date" name="contract_end_date" label="تاريخ انتهاء العقد" :value="($latestC?->contract_end_date ?? $employee->hourlyContractor?->contract_end_date) ? \Carbon\Carbon::parse($latestC?->contract_end_date ?? $employee->hourlyContractor->contract_end_date)->format('Y-m-d') : ''" class="font-mono" />

                <x-form.textarea name="notes" label="ملاحظات العقد" :value="$latestC?->notes ?? ''" rows="2" wrapperClass="sm:col-span-2" class="px-2.5 py-1.5" />
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-200">
                <div class="flex gap-2">
                    <x-button variant="subtle" size="sm" class="px-4 rounded" onclick="closeModal('modal-edit-hourly')">إلغاء</x-button>
                    <x-button type="submit" variant="primary" size="sm" class="bg-amber-800 hover:bg-amber-900 px-5 rounded shadow-xs">حفظ بيانات المتعاقد</x-button>
                </div>
            </div>
        </form>
</x-modal>
