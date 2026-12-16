<x-modal id="modal-new-assignment" title="إضافة حركة / سجل وظيفي جديد" icon="fa-solid fa-arrow-right-arrow-left" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-xl">
        <form method="POST" action="{{ route('employees.assignments.store', $employee->employee_id) }}" data-live-form="employees" data-live-modal="modal-new-assignment" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="employment_status_id" id="assignment_status_select" label="الحالة الوظيفية" required class="font-bold">
                    @foreach($statuses as $st)
                        <option value="{{ $st->employment_status_id }}" {{ $st->is_active_status ? 'selected' : '' }}>{{ $st->status_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.select name="job_position_id" id="assignment_position_select" label="الموقف الوظيفي (بموقف)" placeholder="-- الإبقاء على الحالي / غير محدد --" class="font-bold">
                    @foreach($positions as $pos)
                        <option value="{{ $pos->job_position_id }}" {{ ($curr?->job_position_id == $pos->job_position_id) ? 'selected' : '' }}>{{ $pos->position_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.select name="job_title_id" label="المسمى الوظيفي (بمسمى)" placeholder="-- بدون تحديد / الإبقاء --" wrapperClass="sm:col-span-2">
                    @foreach($titles as $ttl)
                        <option value="{{ $ttl->job_title_id }}" {{ ($curr?->job_title_id == $ttl->job_title_id) ? 'selected' : '' }}>{{ $ttl->title_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.input type="date" name="start_date" label="تاريخ البدء" required :value="date('Y-m-d')" class="font-mono font-bold" />

                <x-form.input name="decision_number" label="رقم القرار الإداري المصاحب (اختياري)" placeholder="مثال: (204) لسنة 2026م" class="font-mono" />

                <x-form.select name="organizational_unit_id" id="assignment_unit_select" label="نقل/تسكين وحدة تنظيمية بالتزامن (اختياري — علاقة يعمل_في)" placeholder="-- الإبقاء على الوحدة التنظيمية الحالية دون نقل --" wrapperClass="sm:col-span-2">
                    @foreach($unitHierarchyOptions ?? [] as $opt)
                        <option value="{{ $opt['id'] }}" title="{{ $opt['full_path'] }}">
                            {{ $opt['depth'] <= 2 ? $opt['name'].' (مباشرة بالكلية / الإدارة)' : $opt['indented_label'] }}
                        </option>
                    @endforeach
                </x-form.select>

                <x-form.textarea name="notes" label="ملاحظات السجل الوظيفي" rows="2" placeholder="أي تفاصيل توثيقية إضافية..." wrapperClass="sm:col-span-2" />
            </div>

            <x-modal-footer closeId="modal-new-assignment" submitLabel="تثبيت السجل الوظيفي" submitIcon="" />
        </form>
</x-modal>
