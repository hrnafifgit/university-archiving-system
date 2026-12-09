<x-modal id="modal-new-qual" title="إضافة مؤهل أكاديمي معتمد" icon="fa-solid fa-graduation-cap" iconClass="text-slate-300" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-lg">
        <form method="POST" action="{{ route('employees.qualifications.store', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="qualification_level_id" id="new_qual_level_select" label="المستوى العلمي" required class="font-bold">
                    @if(\App\Models\AppUser::canCurrent('master_data.create'))
                    <x-slot:labelActions>
                        <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة مستوى جديد" onclick="openQuickAdd('qual_level', 'new_qual_level_select', 'اسم المستوى التعليمي الجديد:', 'إضافة مستوى')">إضافة</x-button>
                    </x-slot:labelActions>
                    @endif
                    @foreach($qualLevels as $ql)
                        <option value="{{ $ql->qualification_level_id }}">{{ $ql->level_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.input name="degree_title" label="عنوان الدرجة العلمية" required placeholder="مثال: دكتوراه في علوم الحاسوب" class="font-bold" />
            </div>

            <x-form.select name="specialization_id" id="new_qual_specialization_select" label="التخصص العلمي الدقيق" placeholder="-- اختر التخصص (إن وجد) --">
                @if(\App\Models\AppUser::canCurrent('master_data.create'))
                <x-slot:labelActions>
                    <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة تخصص جديد" onclick="openQuickAdd('specialization', 'new_qual_specialization_select', 'اسم التخصص العلمي الجديد:', 'إضافة تخصص')">إضافة</x-button>
                </x-slot:labelActions>
                @endif
                @foreach($specializations as $sp)
                    <option value="{{ $sp->specialization_id }}">{{ $sp->specialization_name_ar }}</option>
                @endforeach
            </x-form.select>

            <x-form.select name="university_id" id="new_qual_university_select" label="الجامعة المانحة للمؤهل" placeholder="-- اختر الجامعة أو أضف جديدة --">
                @if(\App\Models\AppUser::canCurrent('master_data.create'))
                <x-slot:labelActions>
                    <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة جامعة جديدة" onclick="openQuickAdd('university', 'new_qual_university_select', 'اسم الجامعة الجديدة:', 'إضافة جامعة')">إضافة</x-button>
                </x-slot:labelActions>
                @endif
                @foreach($universities as $un)
                    <option value="{{ $un->university_id }}">{{ $un->university_name_ar }}</option>
                @endforeach
            </x-form.select>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="country_id" id="new_qual_country_select" label="بلد التخرج / المانح" placeholder="-- اختر الدولة --">
                    @foreach($countries as $co)
                        <option value="{{ $co->country_id }}">{{ $co->country_name_ar }}</option>
                    @endforeach
                </x-form.select>
                <x-form.input name="grade_or_gpa" label="التقدير / المعدل" placeholder="امتياز مع مرتبة الشرف" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.input type="date" name="graduation_date" label="تاريخ التخرج" :value="date('Y-m-d')" class="font-mono" />
                <x-form.input type="date" name="award_date" label="تاريخ منح المؤهل / المعادلة" class="font-mono" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="study_mode" label="نمط الدراسة" placeholder="-- غير محدد --">
                    <option value="internal">داخلي</option>
                    <option value="external">خارجي (إيفاد)</option>
                </x-form.select>
                <x-form.select name="dispatch_decision_id" label="قرار الإيفاد (إن وجد)" placeholder="-- بدون قرار إيفاد --">
                    @foreach($employee->decisions as $d)
                        <option value="{{ $d->decision_id }}">{{ $d->decision_number }} — {{ $d->type?->type_name_ar ?? 'قرار' }}</option>
                    @endforeach
                </x-form.select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center pt-1">
                <x-form.select name="verification_status" label="حالة التحقق والمصادقة" class="font-bold">
                    <option value="verified" selected>موثق ومطابق</option>
                    <option value="pending">قيد المراجعة / المعادلة</option>
                    <option value="unknown">غير محدد</option>
                    <option value="rejected">مرفوض / غير معتمد</option>
                </x-form.select>
                <div class="flex items-center gap-2 pt-3">
                    <input type="checkbox" id="is_highest" name="is_highest" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary cursor-pointer">
                    <label for="is_highest" class="text-compact font-bold text-slate-800 cursor-pointer">اعتماد كأعلى مؤهل علمي</label>
                </div>
            </div>

            <x-modal-footer closeId="modal-new-qual" submitLabel="إضافة المؤهل" submitIcon="" />
        </form>
</x-modal>
