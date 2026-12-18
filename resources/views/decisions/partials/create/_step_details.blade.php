{{-- القسمان 2 و 3: البيانات التعريفية وتواريخ السريان --}}
<div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
    <div class="{{ $cardCls }}">
        <div class="{{ $cardHeaderCls }}">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-gavel text-primary"></i>
                <h2 class="text-sm font-extrabold text-slate-800">2. البيانات التعريفية للقرار الإداري</h2>
            </div>
            <span class="text-xs text-slate-500">{{ $isEdit ? 'الرقم ثابت بعد الإصدار' : 'ترقيم تلقائي عند الحفظ' }}</span>
        </div>

        <div class="p-3 sm:p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="sm:col-span-2">
                <div class="flex items-center justify-between gap-1 mb-1">
                    <label for="new_dec_type_select" class="{{ $labelCls }} mb-0">نوع القرار <span class="text-rose-600">*</span></label>
                    @if(\App\Models\AppUser::canCurrent('master_data.create'))
                        <button type="button"
                                onclick="openQuickAdd('decision_type', 'new_dec_type_select', 'اسم نوع القرار الجديد:', 'إضافة نوع قرار')"
                                class="text-2xs font-bold text-primary hover:underline cursor-pointer">+ إضافة</button>
                    @endif
                </div>
                <select name="decision_type_id" id="new_dec_type_select" required
                        @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('decision_type_id')])>
                    <option value="">-- اختر نوع القرار --</option>
                    @foreach($decisionTypes as $dt)
                        <option value="{{ $dt->decision_type_id }}"
                                data-requires-end-date="{{ $dt->requires_end_date ? '1' : '0' }}"
                                @selected((string) $val('decision_type_id') === (string) $dt->decision_type_id)>{{ $dt->type_name_ar }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                @php
                    $manualDecisionNumber = ! $isEdit && ($errors->has('decision_number') || trim((string) old('decision_number', '')) !== '');
                @endphp
                <div class="flex items-center justify-between gap-2 mb-1">
                    <label for="decision_number_input" class="{{ $labelCls }} mb-0">رقم القرار الرسمي</label>
                    @if(! $isEdit)
                        <label for="decision_number_manual_toggle" class="inline-flex items-center gap-1 text-2xs font-bold text-primary cursor-pointer select-none">
                            <input type="checkbox" id="decision_number_manual_toggle" class="rounded border-slate-300 text-primary focus:ring-primary/20" @checked($manualDecisionNumber)>
                            <span>إدخال رقم يدوي</span>
                        </label>
                    @endif
                </div>
                <input type="text"
                       id="decision_number_input"
                       @if(! $isEdit) name="decision_number" @endif
                       data-auto-value="{{ $suggestedAnnualNumber ?? '' }}"
                       value="{{ $isEdit ? ($editDefaults['decision_number'] ?? '') : ($manualDecisionNumber ? old('decision_number', '') : ($suggestedAnnualNumber ?? '')) }}"
                       @if($isEdit || ! $manualDecisionNumber) disabled @endif
                       maxlength="100"
                       dir="ltr"
                       placeholder="تلقائي عند الحفظ"
                       @class([$inputCls, 'font-mono font-bold', 'bg-slate-100 text-slate-600 cursor-not-allowed' => $isEdit || ! $manualDecisionNumber, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('decision_number')])>
            </div>
        </div>
    </div>

    <div class="{{ $cardCls }}">
        <div class="{{ $cardHeaderCls }}">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-calendar-check text-primary"></i>
                <h2 class="text-sm font-extrabold text-slate-800">3. تواريخ النفاذ وحالة السريان</h2>
            </div>
            <span class="text-xs text-slate-500">تحديد فترة السريان القانوني</span>
        </div>

        <div class="p-3 sm:p-3.5 grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label for="dec_issue_date" class="{{ $labelCls }}">تاريخ الإصدار <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span> <span class="text-rose-600">*</span></label>
                <x-iso-date id="dec_issue_date" name="issue_date" required min="1950-01-01" :value="$val('issue_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('issue_date')" />
                <p class="mt-1 text-2xs font-bold text-rose-600 {{ $errors->has('issue_date') ? '' : 'hidden' }}" data-decision-field-error="issue_date">{{ $errors->first('issue_date') }}</p>
            </div>

            <div>
                <label for="dec_effective_start_date" class="{{ $labelCls }}">تاريخ النفاذ <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span> <span class="text-rose-600">*</span></label>
                <x-iso-date id="dec_effective_start_date" name="effective_start_date" required min="1950-01-01" :value="$val('effective_start_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('effective_start_date')" />
                <p class="mt-1 text-2xs font-bold text-rose-600 {{ $errors->has('effective_start_date') ? '' : 'hidden' }}" data-decision-field-error="effective_start_date">{{ $errors->first('effective_start_date') }}</p>
            </div>

            <div>
                <label for="dec_effective_end_date" class="{{ $labelCls }}">
                    تاريخ الانتهاء <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span>
                    <span id="dec-end-date-required-mark" class="hidden text-rose-600">*</span>
                </label>
                <x-iso-date id="dec_effective_end_date" name="effective_end_date" min="1950-01-01" :value="$val('effective_end_date')" :inputClass="$inputCls" :hasError="$errors->has('effective_end_date')" />
                <p class="mt-1 text-2xs font-bold text-rose-600 {{ $errors->has('effective_end_date') ? '' : 'hidden' }}" data-decision-field-error="effective_end_date">{{ $errors->first('effective_end_date') }}</p>
            </div>

            <div>
                <label for="dec_is_valid" class="{{ $labelCls }}">حالة السريان <span class="text-rose-600">*</span></label>
                <select id="dec_is_valid" name="is_valid" required
                        @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('is_valid')])>
                    <option value="1" @selected((string) $val('is_valid', '1') === '1')>سارٍ ونافذ</option>
                    <option value="0" @selected((string) $val('is_valid', '1') === '0')>غير سارٍ / منتهٍ</option>
                </select>
            </div>
        </div>
    </div>
</div>
