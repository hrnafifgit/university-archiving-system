<x-modal id="modal-edit-assignment" title="تعديل بيانات السجل الوظيفي" icon="fa-solid fa-pen-to-square" iconClass="text-gold" headerClass="bg-slate-900 text-white border-b border-slate-800" maxWidth="max-w-xl">
        <form id="form-edit-assignment" method="POST" action="" data-live-form="employees" data-live-modal="modal-edit-assignment" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-form.select name="employment_status_id" id="edit_assign_status_id" label="الحالة الوظيفية" required class="font-bold">
                    @foreach($statuses as $st)
                        <option value="{{ $st->employment_status_id }}">{{ $st->status_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.select name="job_position_id" id="edit_assign_position_id" label="الموقف الوظيفي (بموقف)" placeholder="-- بدون موقف --" class="font-bold">
                    @foreach($positions as $pos)
                        <option value="{{ $pos->job_position_id }}">{{ $pos->position_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.select name="job_title_id" id="edit_assign_job_title_id" label="المسمى الوظيفي" placeholder="-- بدون مسمى --" wrapperClass="sm:col-span-2">
                    @foreach($titles as $ttl)
                        <option value="{{ $ttl->job_title_id }}">{{ $ttl->title_name_ar }}</option>
                    @endforeach
                </x-form.select>

                <x-form.input type="date" name="start_date" id="edit_assign_start_date" label="تاريخ البدء" required class="font-mono font-bold" />

                <x-form.input type="date" name="end_date" id="edit_assign_end_date" label="تاريخ الانتهاء (إن انتهت الفترة)" class="font-mono" />

                <x-form.textarea name="notes" id="edit_assign_notes" label="ملاحظات" rows="2" wrapperClass="sm:col-span-2" />
            </div>

            <x-modal-footer closeId="modal-edit-assignment" submitLabel="حفظ تعديل السجل" submitIcon="" />
        </form>
</x-modal>
