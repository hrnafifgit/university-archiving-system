<!-- نافذة حركة وسجل وظيفي جديد (employment_records + حركة نقل وحدة اختيارية) -->
<div id="modal-new-assignment" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white p-3 px-4 flex justify-between items-center border-b border-slate-800 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-arrow-right-arrow-left text-gold"></i> إضافة حركة / سجل وظيفي جديد
            </span>
            <button type="button" onclick="closeModal('modal-new-assignment')" class="text-slate-400 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('employees.assignments.store', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الحالة الوظيفية <span class="text-rose-600">*</span></label>
                    <select name="employment_status_id" id="assignment_status_select" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        @foreach($statuses as $st)
                            <option value="{{ $st->employment_status_id }}" {{ $st->is_active_status ? 'selected' : '' }}>{{ $st->status_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">الموقف الوظيفي (بموقف)</label>
                    <select name="job_position_id" id="assignment_position_select" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                        <option value="">-- الإبقاء على الحالي / غير محدد --</option>
                        @foreach($positions as $pos)
                            <option value="{{ $pos->job_position_id }}" {{ ($curr?->job_position_id == $pos->job_position_id) ? 'selected' : '' }}>{{ $pos->position_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">المسمى الوظيفي (بمسمى)</label>
                    <select name="job_title_id" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- بدون تحديد / الإبقاء --</option>
                        @foreach($titles as $ttl)
                            <option value="{{ $ttl->job_title_id }}" {{ ($curr?->job_title_id == $ttl->job_title_id) ? 'selected' : '' }}>{{ $ttl->title_name_ar }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">تاريخ البدء <span class="text-rose-600">*</span></label>
                    <input type="date" name="start_date" required value="{{ date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:bg-white focus:border-primary">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">رقم القرار الإداري المصاحب (اختياري)</label>
                    <input type="text" name="decision_number" placeholder="مثال: (204) لسنة 2026م" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">نقل/تسكين وحدة تنظيمية بالتزامن (اختياري — علاقة يعمل_في)</label>
                    <select name="organizational_unit_id" id="assignment_unit_select" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 focus:bg-white focus:border-primary">
                        <option value="">-- الإبقاء على الوحدة التنظيمية الحالية دون نقل --</option>
                        @foreach($colleges as $col)
                            <optgroup label="{{ $col->unit_name_ar }}">
                                <option value="{{ $col->organizational_unit_id }}">{{ $col->unit_name_ar }} (مباشرة بالكلية / الإدارة)</option>
                                @foreach($col->children as $dept)
                                    <option value="{{ $dept->organizational_unit_id }}">قسم: {{ $dept->unit_name_ar }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">ملاحظات السجل الوظيفي</label>
                    <textarea name="notes" rows="2" placeholder="أي تفاصيل توثيقية إضافية..." class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-xs focus:bg-white focus:border-primary"></textarea>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-new-assignment')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">تثبيت السجل الوظيفي</button>
            </div>
        </form>
    </div>
</div>
