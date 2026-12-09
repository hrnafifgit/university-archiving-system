<x-modal id="modal-edit-qual" title="تعديل المؤهل الأكاديمي" icon="fa-solid fa-graduation-cap" iconClass="text-slate-300" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-lg">
        <form id="form-edit-qual" method="POST" action="" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="qualification_level_id" id="edit_qual_level_id" label="المستوى العلمي" required class="font-bold">
                    @foreach($qualLevels as $ql)
                        <option value="{{ $ql->qualification_level_id }}">{{ $ql->level_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.input name="degree_title" id="edit_qual_degree_title" label="عنوان الدرجة العلمية" required class="font-bold" />
            </div>

            <x-form.select name="specialization_id" id="edit_qual_specialization_id" label="التخصص العلمي الدقيق" placeholder="-- اختر التخصص (إن وجد) --">
                @if(\App\Models\AppUser::canCurrent('master_data.create'))
                <x-slot:labelActions>
                    <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة تخصص جديد" onclick="openQuickAdd('specialization', 'edit_qual_specialization_id', 'اسم التخصص العلمي الجديد:', 'إضافة تخصص')">إضافة</x-button>
                </x-slot:labelActions>
                @endif
                @foreach($specializations as $sp)
                    <option value="{{ $sp->specialization_id }}">{{ $sp->specialization_name_ar }}</option>
                @endforeach
            </x-form.select>

            <x-form.select name="university_id" id="edit_qual_university_id" label="الجامعة المانحة للمؤهل" placeholder="-- اختر الجامعة --">
                @if(\App\Models\AppUser::canCurrent('master_data.create'))
                <x-slot:labelActions>
                    <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة جامعة جديدة" onclick="openQuickAdd('university', 'edit_qual_university_id', 'اسم الجامعة الجديدة:', 'إضافة جامعة')">إضافة</x-button>
                </x-slot:labelActions>
                @endif
                @foreach($universities as $un)
                    <option value="{{ $un->university_id }}">{{ $un->university_name_ar }}</option>
                @endforeach
            </x-form.select>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="country_id" id="edit_qual_country_id" label="بلد التخرج / المانح" placeholder="-- اختر الدولة --">
                    @foreach($countries as $co)
                        <option value="{{ $co->country_id }}">{{ $co->country_name_ar }}</option>
                    @endforeach
                </x-form.select>
                <x-form.input name="grade_or_gpa" id="edit_qual_grade_or_gpa" label="التقدير / المعدل" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.input type="date" name="graduation_date" id="edit_qual_graduation_date" label="تاريخ التخرج" class="font-mono" />
                <x-form.input type="date" name="award_date" id="edit_qual_award_date" label="تاريخ منح المؤهل / المعادلة" class="font-mono" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="study_mode" id="edit_qual_study_mode" label="نمط الدراسة" placeholder="-- غير محدد --">
                    <option value="internal">داخلي</option>
                    <option value="external">خارجي (إيفاد)</option>
                </x-form.select>
                <x-form.select name="dispatch_decision_id" id="edit_qual_dispatch_decision_id" label="قرار الإيفاد (إن وجد)" placeholder="-- بدون قرار إيفاد --">
                    @foreach($employee->decisions as $d)
                        <option value="{{ $d->decision_id }}">{{ $d->decision_number }} — {{ $d->type?->type_name_ar ?? 'قرار' }}</option>
                    @endforeach
                </x-form.select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center pt-1">
                <x-form.select name="verification_status" id="edit_qual_verification_status" label="حالة التحقق والمصادقة" class="font-bold">
                    <option value="verified">موثق ومطابق</option>
                    <option value="pending">قيد المراجعة / المعادلة</option>
                    <option value="unknown">غير محدد</option>
                    <option value="rejected">مرفوض / غير معتمد</option>
                </x-form.select>
                <div class="flex items-center gap-2 pt-3">
                    <input type="checkbox" id="edit_is_highest" name="is_highest" value="1" class="rounded border-slate-300 text-primary focus:ring-primary cursor-pointer">
                    <label for="edit_is_highest" class="text-compact font-bold text-slate-800 cursor-pointer">اعتماد كأعلى مؤهل علمي</label>
                </div>
            </div>

            <x-modal-footer closeId="modal-edit-qual" submitLabel="حفظ التعديلات" submitIcon="" />
        </form>
</x-modal>
