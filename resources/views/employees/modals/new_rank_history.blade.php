<x-modal id="modal-rank-history" title="إضافة رتبة علمية جديدة (يتدرج_برتبة)" titleId="rank_modal_title" icon="fa-solid fa-award" iconClass="text-gold" headerClass="bg-primary text-white border-b border-primary-dark" maxWidth="max-w-md">
        <form id="form-rank-history" method="POST" action="{{ route('employees.ranks.store', $employee->employee_id) }}" data-live-form="employees" data-live-modal="modal-rank-history" class="p-3.5 sm:p-4 space-y-3 text-xs">
            @csrf
            <input type="hidden" name="_method" id="rank_form_method" value="POST">

            @php
                $rankMeta = app(\App\Services\CareerProgressionService::class)->rankSelectionMetaFor($employee);
            @endphp
            @if($rankMeta['current_rank'])
                <div class="bg-slate-50 border border-slate-200 rounded p-2.5 text-compact text-slate-700 flex flex-wrap items-center justify-between gap-2">
                    <span>الرتبة الحالية: <strong class="text-primary">{{ $rankMeta['current_rank']->rank_name_ar }}</strong></span>
                    @if($rankMeta['next_rank'])
                        <span>الترقية المتاحة: <strong class="text-emerald-700">{{ $rankMeta['next_rank']->rank_name_ar }}</strong></span>
                    @else
                        <span class="text-amber-700 font-bold">وصل لأعلى رتبة علمية مسجلة</span>
                    @endif
                </div>
            @endif

            <x-form.select name="academic_rank_id" id="rank_modal_rank_id" label="الرتبة العلمية" required class="font-bold">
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
            </x-form.select>

            <x-form.select name="decision_id" id="rank_modal_decision_id" label="قرار الترقية / التعيين (اختياري)" placeholder="-- بدون ربط بقرار --">
                @foreach($employee->decisions as $d)
                    <option value="{{ $d->decision_id }}">{{ $d->decision_number ?: 'بدون رقم' }} — {{ $d->type?->type_name_ar ?? 'قرار' }}</option>
                @endforeach
            </x-form.select>

            <x-form.input type="date" name="start_date" id="rank_modal_start_date" label="تاريخ بدء الرتبة" required :value="date('Y-m-d')" class="font-mono" />

            <p class="inline-flex items-center gap-1.5 text-2xs font-bold text-slate-500">
                <i class="fa-solid fa-clock-rotate-left text-slate-400" aria-hidden="true"></i> الرتبة الحالية تلقائياً
                <x-hint text="تُعتمد الرتبة العلمية الحالية تلقائياً بحسب أحدث تاريخ بدء مسجّل." />
            </p>

            <x-modal-footer closeId="modal-rank-history" submitLabel="حفظ الرتبة" submitIcon="" />
        </form>
</x-modal>
