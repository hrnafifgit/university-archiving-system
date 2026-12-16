<x-modal id="modal-edit-basic" title="تعديل البيانات الأساسية للكادر" icon="fa-solid fa-pen-to-square" iconClass="text-slate-300" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-xl">
        <form method="POST" action="{{ route('employees.update.basic', $employee->employee_id) }}" enctype="multipart/form-data" data-live-form="employees" data-live-modal="modal-edit-basic" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <x-form.input name="full_name_ar" label="الاسم الكامل" :value="$employee->full_name_ar" required maxlength="150" wrapperClass="sm:col-span-2" class="font-bold" />
                <x-form.select name="gender" label="الجنس" required class="font-bold">
                    <option value="male" @selected(\App\Support\StaffConstants::isMale(old('gender', $employee->gender)))>ذكر</option>
                    <option value="female" @selected(\App\Support\StaffConstants::isFemale(old('gender', $employee->gender)))>أنثى</option>
                </x-form.select>
                @if($employee->isHourly())
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-slate-700">الرقم الوظيفي</label>
                        <input type="text" disabled value="لا ينطبق على المتعاقد بالساعات" class="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-100 text-slate-400 text-xs font-bold cursor-not-allowed">
                    </div>
                @else
                    <x-form.input name="employee_number" label="الرقم الوظيفي" :value="$employee->employee_number" required maxlength="50" dir="ltr" class="font-mono font-bold" />
                @endif
                <x-form.input name="national_id" label="الرقم الوطني" :value="$employee->national_id" maxlength="30" inputmode="numeric" dir="ltr" class="font-mono font-bold" />
                <x-form.input type="tel" name="phone_number" label="رقم الهاتف" :value="$employee->phone_number" maxlength="25" inputmode="tel" dir="ltr" class="font-mono" />
                <x-form.input type="email" name="email" label="البريد الإلكتروني" :value="$employee->email" maxlength="120" dir="ltr" class="font-mono" />
                <x-form.input name="address" label="العنوان" :value="$employee->address" maxlength="200" />
                <x-form.input type="date" name="date_of_birth" label="تاريخ الميلاد" :value="$employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : ''" min="1925-01-01" max="{{ date('Y-m-d') }}" class="font-mono" />
                <x-form.input name="place_of_birth" label="محل الميلاد" :value="$employee->place_of_birth" maxlength="100" />
                <x-form.input type="date" name="first_appointment_date" label="التعيين الأول" :value="$employee->first_appointment_date ? $employee->first_appointment_date->format('Y-m-d') : ''" min="1950-01-01" class="font-mono" />
                <x-form.select name="appointing_authority_id" id="edit_basic_appointing_authority_id" label="جهة التعيين الأولى" placeholder="-- اختر جهة التعيين --">
                    @if(\App\Models\AppUser::canCurrent('master_data.create'))
                        <x-slot:labelActions>
                            <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" onclick="openQuickAdd('appointing_authority', 'edit_basic_appointing_authority_id', 'اسم جهة التعيين الجديدة:', 'إضافة جهة تعيين')">إضافة</x-button>
                        </x-slot:labelActions>
                    @endif
                    @foreach($appointingAuthorities ?? [] as $auth)
                        <option value="{{ $auth->appointing_authority_id }}" @selected((int) $employee->appointing_authority_id === (int) $auth->appointing_authority_id)>
                            {{ $auth->name_ar }}
                        </option>
                    @endforeach
                </x-form.select>
                <x-form.select name="exact_specialization_id" label="التخصص الدقيق" placeholder="--">
                    @foreach($specializations as $sp)
                        <option value="{{ $sp->specialization_id }}" @selected($employee->exact_specialization_id === $sp->specialization_id)>
                            {{ $sp->specialization_name_ar }}
                        </option>
                    @endforeach
                </x-form.select>
                <x-form.select name="appointment_qual_level_id" label="المؤهل عند التعيين" placeholder="--">
                    @foreach($qualLevels as $ql)
                        <option value="{{ $ql->qualification_level_id }}" @selected((int)$employee->appointment_qual_level_id === (int)$ql->qualification_level_id)>
                            {{ $ql->level_name_ar }}
                        </option>
                    @endforeach
                </x-form.select>
                <x-form.textarea name="notes" label="ملاحظات" :value="$employee->notes" rows="2" maxlength="500" wrapperClass="sm:col-span-2" />
                <x-form.input type="file" name="photo_file" label="الصورة الشخصية (JPG/PNG)" accept="image/jpeg,image/png" wrapperClass="sm:col-span-2" class="file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded file:text-xs" />
            </div>
            <x-modal-footer closeId="modal-edit-basic" submitLabel="حفظ التعديلات" submitIcon="" />
        </form>
</x-modal>
