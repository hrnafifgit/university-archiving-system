<x-modal id="modal-new-qual" title="إضافة مؤهل أكاديمي معتمد" icon="fa-solid fa-graduation-cap" iconClass="text-slate-300" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-lg">
        <form method="POST" action="{{ route('employees.qualifications.store', $employee->employee_id) }}" data-live-form="employees" data-live-modal="modal-new-qual" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="qualification_level_id" id="new_qual_level_select" label="المستوى العلمي" required class="font-bold">
                    @if(\App\Models\AppUser::canCurrent('master_data.create'))
                    <x-slot:labelActions>
                        <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة مستوى جديد" onclick="openQuickAdd('qual_level', 'new_qual_level_select', 'اسم المستوى التعليمي الجديد:', 'إضافة مستوى')">إضافة</x-button>
                    </x-slot:labelActions>
                    @endif
                    @foreach($qualLevels as $ql)
                        <option value="{{ $ql->qualification_level_id }}" data-level-code="{{ strtoupper((string) ($ql->level_code ?? '')) }}">{{ $ql->level_name_ar }}</option>
                    @endforeach
                </x-form.select>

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
            </div>

            <x-form.select name="university_id" id="new_qual_university_select" label="الجامعة المانحة للمؤهل" placeholder="-- اختر الجامعة أو أضف جديدة --">
                @if(\App\Models\AppUser::canCurrent('master_data.create'))
                <x-slot:labelActions>
                    <x-button variant="subtle" size="xs" class="px-1.5 py-0.5 border-0 text-2xs font-medium text-slate-600 hover:text-primary" icon="fa-solid fa-plus text-micro" title="إضافة جامعة جديدة" onclick="openQuickAdd('university', 'new_qual_university_select', 'اسم الجامعة الجديدة:', 'إضافة جامعة')">إضافة</x-button>
                </x-slot:labelActions>
                @endif
                @foreach($universities as $un)
                    <option value="{{ $un->university_id }}" data-country="{{ $un->country?->country_name_ar ?? '—' }}">{{ $un->university_name_ar }}</option>
                @endforeach
            </x-form.select>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold mb-1 text-slate-700">دولة التخرج (تُشتق من الجامعة)</label>
                    <input type="text" id="new_qual_country_display" readonly value="—" class="w-full bg-slate-100 border border-slate-200 rounded-lg px-2.5 py-2 text-xs text-slate-600 font-medium">
                </div>
                <div id="new_qual_gpa_wrap" class="hidden">
                    <x-form.input name="grade_or_gpa" id="new_qual_grade_or_gpa" label="التقدير / المعدل (للبكالوريوس فقط)" placeholder="امتياز / جيد جداً" />
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.input type="date" name="graduation_date" label="تاريخ التخرج" :value="date('Y-m-d')" class="font-mono" />
                <x-form.select name="dispatch_decision_id" label="قرار الإيفاد (إن وجد)" placeholder="-- بدون قرار إيفاد --">
                    @foreach($employee->decisions as $d)
                        <option value="{{ $d->decision_id }}">{{ $d->decision_number ?: ($d->annual_number.'/'.$d->decision_year) }} — {{ $d->type?->type_name_ar ?? 'قرار' }}</option>
                    @endforeach
                </x-form.select>
            </div>

            <script>
                (function () {
                    const lvl = document.getElementById('new_qual_level_select');
                    const gpaWrap = document.getElementById('new_qual_gpa_wrap');
                    const gpaInp = document.getElementById('new_qual_grade_or_gpa');
                    const uni = document.getElementById('new_qual_university_select');
                    const countryDisp = document.getElementById('new_qual_country_display');
                    const syncGpa = () => {
                        if (!lvl || !gpaWrap) return;
                        const opt = lvl.options[lvl.selectedIndex];
                        const isBach = opt && (opt.dataset.levelCode === 'BACHELOR' || (opt.text || '').includes('بكالوريوس'));
                        gpaWrap.classList.toggle('hidden', !isBach);
                        if (!isBach && gpaInp) gpaInp.value = '';
                    };
                    const syncCountry = () => {
                        if (!uni || !countryDisp) return;
                        const opt = uni.options[uni.selectedIndex];
                        countryDisp.value = (opt && opt.dataset.country) ? opt.dataset.country : '—';
                    };
                    lvl?.addEventListener('change', syncGpa);
                    uni?.addEventListener('change', syncCountry);
                    syncGpa();
                    syncCountry();
                })();
            </script>

            <x-modal-footer closeId="modal-new-qual" submitLabel="إضافة المؤهل" submitIcon="" />
        </form>
</x-modal>
