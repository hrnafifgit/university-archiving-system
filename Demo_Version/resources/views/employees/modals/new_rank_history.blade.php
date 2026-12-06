<!-- نافذة تسجيل أو تعديل الرتبة العلمية (علاقة يتدرج_برتبة N:M) -->
<div id="modal-rank-history" class="fixed inset-0 bg-slate-900/40 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-50 text-slate-900 px-4 py-3 flex justify-between items-center border-b border-slate-200 shrink-0">
            <span class="font-bold text-sm flex items-center gap-2">
                <i class="fa-solid fa-award text-primary"></i>
                <span id="rank_modal_title">إضافة رتبة علمية جديدة (يتدرج_برتبة)</span>
            </span>
            <button type="button" onclick="closeModal('modal-rank-history')" aria-label="إغلاق" class="text-slate-400 hover:text-slate-700 text-lg leading-none cursor-pointer">✕</button>
        </div>
        <form id="form-rank-history" method="POST" action="{{ route('employees.ranks.store', $employee->employee_id) }}" class="p-3.5 sm:p-4 space-y-3 text-xs overflow-y-auto flex-1">
            @csrf
            <input type="hidden" name="_method" id="rank_form_method" value="POST">

            @php
                $rankMeta = app(\App\Services\CareerProgressionService::class)->rankSelectionMetaFor($employee);
            @endphp
            @if($rankMeta['current_rank'])
                <div class="bg-slate-50 border border-slate-200 rounded p-2.5 text-xs text-slate-700 flex flex-wrap items-center justify-between gap-2">
                    <span>الرتبة الحالية: <strong class="text-primary">{{ $rankMeta['current_rank']->rank_name_ar }}</strong></span>
                    @if($rankMeta['next_rank'])
                        <span>الترقية المتاحة: <strong class="text-emerald-700">{{ $rankMeta['next_rank']->rank_name_ar }}</strong></span>
                    @else
                        <span class="text-amber-700 font-bold">وصل لأعلى رتبة علمية مسجلة</span>
                    @endif
                </div>
            @endif

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">الرتبة العلمية <span class="text-rose-600">*</span></label>
                <select name="academic_rank_id" id="rank_modal_rank_id" required class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:bg-white focus:border-primary">
                    @foreach($ranks as $rnk)
                        @php
                            $rid = (string) $rnk->academic_rank_id;
                            $isAllowed = in_array($rid, $rankMeta['allowed_ids'], true);
                            $isHeld = in_array($rid, $rankMeta['held_ids'], true);
                            $suffix = $isHeld ? ' (محصلة مسبقاً)' : (! $isAllowed ? ' (يتطلب التدرج أولاً)' : '');
                        @endphp
                        <option value="{{ $rnk->academic_rank_id }}" data-allowed="{{ $isAllowed ? '1' : '0' }}" {{ ! $isAllowed ? 'disabled' : '' }} {{ $rankMeta['next_rank'] && (string) $rankMeta['next_rank']->academic_rank_id === $rid ? 'selected' : '' }}>
                            {{ $rnk->rank_name_ar }}{{ $suffix }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">تاريخ بدء الرتبة <span class="text-rose-600">*</span></label>
                    <input type="date" name="start_date" id="rank_modal_start_date" required value="{{ date('Y-m-d') }}" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">تاريخ الانتهاء</label>
                    <input type="date" name="end_date" id="rank_modal_end_date" class="w-full bg-slate-50 border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:bg-white focus:border-primary">
                </div>
            </div>

            <label class="inline-flex items-center gap-2 font-bold text-slate-800 cursor-pointer">
                <input type="checkbox" name="is_current" id="rank_modal_is_current" value="1" checked class="rounded text-primary">
                <span>اعتماد كالرتبة العلمية الحالية للكادر</span>
            </label>

            <div class="modal-footer flex justify-end gap-2 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-rank-history')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-4 py-1.5 rounded text-xs font-medium cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs shadow-xs cursor-pointer">حفظ الرتبة</button>
            </div>
        </form>
    </div>
</div>
