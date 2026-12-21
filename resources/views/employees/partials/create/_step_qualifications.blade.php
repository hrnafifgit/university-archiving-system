            {{-- التبويب 4: المؤهلات --}}
            <div data-step-pane="qualifications" class="hidden space-y-3">
            {{-- القسم 4: المؤهلات العلمية (متعدد السجلات) --}}
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-award text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">4. المؤهلات العلمية</h2>
                        <span class="text-xs text-slate-500">(يمكن إدراج أكثر من مؤهل)</span>
                    </div>
                    <x-button type="button" variant="primary-soft" size="sm" class="px-3 rounded-lg border-transparent hover:bg-primary/20 hover:text-primary" onclick="addRepeaterRow('qualifications-list', 'tpl-qualification')" icon="fa-solid fa-plus">
                        إضافة مؤهل آخر
                    </x-button>
                </div>
                <div id="qualifications-list" class="p-3 sm:p-3.5 space-y-2.5" data-next-index="{{ count($oldQuals) }}">
                    @foreach($oldQuals as $qIdx => $qRow)
                        <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3.5 space-y-3">
                            @if(! empty($qRow['qualification_id']))
                                <input type="hidden" name="qualifications[{{ $qIdx }}][qualification_id]" value="{{ $qRow['qualification_id'] }}">
                            @endif
                            <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-2">
                                <span class="text-xs font-bold text-slate-600">يُشتق أعلى مؤهل علمي تلقائياً من أعلى مستوى علمي مسجل</span>
                                <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                                <div>
                                    <label class="{{ $labelCls }}">المؤهل / المستوى العلمي</label>
                                    <select name="qualifications[{{ $qIdx }}][qualification_level_id]" class="{{ $inputCls }} font-bold qual-level-select" onchange="toggleBachelorGpaField(this); validateFormBusinessRules()">
                                        <option value="">-- لم يُحدد --</option>
                                        @php
                                            $qlMap = $qualLevels->keyBy('qualification_level_id');
                                            $sqOrdered = $qualLevels->filter(fn ($ql) => $ql->level_order !== null)->values();
                                            $sqUnordered = $qualLevels->filter(fn ($ql) => $ql->level_order === null)->values();
                                        @endphp
                                        @if($sqOrdered->isNotEmpty())
                                            <optgroup label="مؤهلات جامعية وأكاديمية (متسلسلة)" data-track-group="ordered">
                                                @foreach($sqOrdered as $ql)
                                                    @php $pre = $ql->prerequisite_level_id ? $qlMap->get($ql->prerequisite_level_id) : null; @endphp
                                                    <option value="{{ $ql->qualification_level_id }}"
                                                            data-track="{{ $ql->applicable_track }}"
                                                            data-level-order="{{ $ql->level_order }}"
                                                            data-prereq-id="{{ $ql->prerequisite_level_id ?? '' }}"
                                                            data-prereq-order="{{ $pre?->level_order ?? '' }}"
                                                            data-prereq-name="{{ $pre?->level_name_ar ?? '' }}"
                                                            @selected(($qRow['qualification_level_id'] ?? '') == $ql->qualification_level_id)>{{ $ql->level_name_ar }}@if($pre) (يتطلب: {{ $pre->level_name_ar }})@endif</option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                        @if($sqUnordered->isNotEmpty())
                                            <optgroup label="مؤهلات عامة / إدارية (غير متسلسلة)" data-track-group="administrative">
                                                @foreach($sqUnordered as $ql)
                                                    <option value="{{ $ql->qualification_level_id }}"
                                                            data-track="{{ $ql->applicable_track }}"
                                                            data-level-order=""
                                                            data-prereq-id=""
                                                            data-prereq-order=""
                                                            data-prereq-name=""
                                                            @selected(($qRow['qualification_level_id'] ?? '') == $ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">تخصص المؤهل</label>
                                    <select name="qualifications[{{ $qIdx }}][specialization_id]" class="{{ $inputCls }}">
                                        <option value="">-- مطابق للتخصص الدقيق --</option>
                                        @foreach($specializations as $sp)
                                            <option value="{{ $sp->specialization_id }}" @selected(($qRow['specialization_id'] ?? '') == $sp->specialization_id)>{{ $sp->specialization_name_ar }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">الجامعة</label>
                                    <select name="qualifications[{{ $qIdx }}][university_id]" class="{{ $inputCls }} qual-univ-select" onchange="syncQualRowCountry(this)">
                                        <option value="" data-country="—">-- اختر الجامعة --</option>
                                        @foreach($universities as $univ)
                                            <option value="{{ $univ->university_id }}" data-country="{{ $univ->country?->country_name_ar ?? '—' }}" @selected(($qRow['university_id'] ?? '') == $univ->university_id)>{{ $univ->university_name_ar }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">الدولة (من الجامعة)</label>
                                    <input type="text" readonly value="—" class="{{ $inputCls }} bg-slate-100 text-slate-600 qual-country-readonly">
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">تاريخ التخرج / الحصول <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                                    <x-iso-date name="qualifications[{{ $qIdx }}][graduation_date]" min="1950-01-01" :value="$qRow['graduation_date'] ?? ''" :inputClass="$inputCls" class="qual-grad-date" onchange="validateFormBusinessRules()" />
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">التقدير</label>
                                    <select name="qualifications[{{ $qIdx }}][qualification_grade_id]" @class([$inputCls, 'qual-grade-select', 'border-rose-500 ring-1 ring-rose-500' => $errors->has("qualifications.{$qIdx}.qualification_grade_id")])>
                                        <option value="">-- اختر التقدير --</option>
                                        @foreach($qualificationGrades ?? [] as $qg)
                                            <option value="{{ $qg->qualification_grade_id }}" @selected(($qRow['qualification_grade_id'] ?? '') == $qg->qualification_grade_id)>{{ $qg->grade_name_ar }}</option>
                                        @endforeach
                                    </select>
                                    @error("qualifications.{$qIdx}.qualification_grade_id")
                                        <p class="mt-1 text-2xs font-bold text-rose-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                            @if($canUseStaffOcr ?? false)
                                <div class="pt-2 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2" data-ocr-box="qualification">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="qualification">
                                        <button type="button" data-ocr-trigger="qualification"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/20 transition cursor-pointer">
                                            <i class="fa-solid fa-file-waveform"></i>
                                            <span>إدراج وثيقة المؤهل (AI)</span>
                                        </button>
                                        <x-hint icon="fa-solid fa-wand-magic-sparkles" text="يستخرج بيانات المؤهل ويُدرج الشهادة في الوثائق تلقائياً" />
                                    </div>
                                    <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="qualification"></div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            </div>
