<x-modal id="modal-edit-qual" title="تعديل المؤهل الأكاديمي" icon="fa-solid fa-graduation-cap" iconClass="text-slate-300" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-lg" :staticBackdrop="true">
        <form id="form-edit-qual" method="POST" action="" data-live-form="employees" data-live-modal="modal-edit-qual" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="qualification_level_id" id="edit_qual_level_id" label="المستوى العلمي" required class="font-bold">
                    @php
                        $eqOrdered = $qualLevels->filter(fn ($ql) => $ql->level_order !== null)->values();
                        $eqUnordered = $qualLevels->filter(fn ($ql) => $ql->level_order === null)->values();
                    @endphp
                    @if($eqOrdered->isNotEmpty())
                        <optgroup label="مؤهلات جامعية وأكاديمية (متسلسلة)">
                            @foreach($eqOrdered as $ql)
                                <option value="{{ $ql->qualification_level_id }}"
                                        data-track="{{ $ql->applicable_track }}"
                                        data-level-order="{{ $ql->level_order }}"
                                        data-prereq-id="{{ $ql->prerequisite_level_id ?? '' }}">
                                    {{ $ql->level_name_ar }}@if($ql->prerequisiteLevel) (يتطلب: {{ $ql->prerequisiteLevel->level_name_ar }})@endif
                                </option>
                            @endforeach
                        </optgroup>
                    @endif
                    @if($eqUnordered->isNotEmpty())
                        <optgroup label="مؤهلات عامة / إدارية (غير متسلسلة)">
                            @foreach($eqUnordered as $ql)
                                <option value="{{ $ql->qualification_level_id }}"
                                        data-track="{{ $ql->applicable_track }}"
                                        data-level-order="">
                                    {{ $ql->level_name_ar }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endif
                </x-form.select>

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
            </div>

            <x-form.select name="university_id" id="edit_qual_university_id" label="الجامعة المانحة للمؤهل" placeholder="-- اختر الجامعة --">
                @if(\App\Models\AppUser::canCurrent('master_data.create'))
                <x-slot:labelActions>
                    <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة جامعة جديدة" onclick="openQuickAdd('university', 'edit_qual_university_id', 'اسم الجامعة الجديدة:', 'إضافة جامعة')">إضافة</x-button>
                </x-slot:labelActions>
                @endif
                @foreach($universities as $un)
                    <option value="{{ $un->university_id }}" data-country="{{ $un->country?->country_name_ar ?? '—' }}">{{ $un->university_name_ar }}</option>
                @endforeach
            </x-form.select>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold mb-1 text-slate-700">دولة التخرج (تُشتق من الجامعة)</label>
                    <input type="text" id="edit_qual_country_display" readonly value="—" class="w-full bg-slate-100 border border-slate-200 rounded-lg px-2.5 py-2 text-xs text-slate-600 font-medium">
                </div>
                <div>
                    <x-form.select name="qualification_grade_id" id="edit_qual_grade_id" label="التقدير" placeholder="-- اختر التقدير --">
                        @foreach($qualificationGrades ?? [] as $qg)
                            <option value="{{ $qg->qualification_grade_id }}">{{ $qg->grade_name_ar }}</option>
                        @endforeach
                    </x-form.select>
                </div>
            </div>

            <x-form.input type="date" name="graduation_date" id="edit_qual_graduation_date" label="تاريخ التخرج" class="font-mono" />

            <x-modal-footer closeId="modal-edit-qual" submitLabel="حفظ التعديلات" submitIcon="" />
        </form>
</x-modal>
