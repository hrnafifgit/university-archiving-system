<!-- نافذة تعديل سجل وظيفي قائم (employment_records) -->
<div id="modal-edit-assignment" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-gold"></i> تعديل بيانات السجل الوظيفي
            </span>
            <button type="button" onclick="closeModal('modal-edit-assignment')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-edit-assignment" method="POST" action="" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الحالة الوظيفية <span class="text-rose-600">*</span></label>
                    <select name="employment_status_id" id="edit_assign_status_id" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        @foreach($statuses as $st)
                            <option value="{{ $st->employment_status_id }}">{{ $st->status_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الموقف الوظيفي (بموقف)</label>
                    <select name="job_position_id" id="edit_assign_position_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="">-- بدون موقف --</option>
                        @foreach($positions as $pos)
                            <option value="{{ $pos->job_position_id }}">{{ $pos->position_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">المسمى الوظيفي</label>
                    <select name="job_title_id" id="edit_assign_job_title_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- بدون مسمى --</option>
                        @foreach($titles as $ttl)
                            <option value="{{ $ttl->job_title_id }}">{{ $ttl->title_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ البدء <span class="text-rose-600">*</span></label>
                    <input type="date" name="start_date" id="edit_assign_start_date" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ الانتهاء (إن انتهت الفترة)</label>
                    <input type="date" name="end_date" id="edit_assign_end_date" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">ملاحظات</label>
                    <textarea name="notes" id="edit_assign_notes" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-xs focus:bg-white focus:border-primary"></textarea>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-edit-assignment')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ تعديل السجل</button>
            </div>
        </form>
    </div>
</div>
