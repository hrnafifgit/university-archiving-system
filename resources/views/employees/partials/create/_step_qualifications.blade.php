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
                            <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-2">
                                <span class="text-xs font-bold text-slate-600">يُشتق أعلى مؤهل علمي تلقائياً من أعلى مستوى علمي مسجل</span>
                                <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                                <div>
                                    <label class="{{ $labelCls }}">المستوى العلمي</label>
                                    <select name="qualifications[{{ $qIdx }}][qualification_level_id]" class="{{ $inputCls }} font-bold qual-level-select" onchange="toggleBachelorGpaField(this); validateFormBusinessRules()">
                                        <option value="">-- لم يُحدد --</option>
                                        @foreach($qualLevels as $ql)
                                            <option value="{{ $ql->qualification_level_id }}"
                                                    data-level-code="{{ strtoupper((string) $ql->level_code) }}"
                                                    data-level-order="{{ $ql->level_order }}"
                                                    data-min-grad-age="{{ (int) ($ql->min_graduation_age ?? 16) }}"
                                                    @selected(($qRow['qualification_level_id'] ?? '') == $ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                                        @endforeach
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
                                    <label class="{{ $labelCls }}">الجامعة المانحة</label>
                                    <select name="qualifications[{{ $qIdx }}][university_id]" class="{{ $inputCls }} qual-univ-select" onchange="syncQualRowCountry(this)">
                                        <option value="" data-country="—">-- اختر الجامعة --</option>
                                        @foreach($universities as $univ)
                                            <option value="{{ $univ->university_id }}" data-country="{{ $univ->country?->country_name_ar ?? '—' }}" @selected(($qRow['university_id'] ?? '') == $univ->university_id)>{{ $univ->university_name_ar }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">دولة التخرج (من الجامعة)</label>
                                    <input type="text" readonly value="—" class="{{ $inputCls }} bg-slate-100 text-slate-600 qual-country-readonly">
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">تاريخ التخرج</label>
                                    <input type="date" name="qualifications[{{ $qIdx }}][graduation_date]" min="1950-01-01" value="{{ $qRow['graduation_date'] ?? '' }}" class="{{ $inputCls }} font-mono qual-grad-date" onchange="validateFormBusinessRules()">
                                </div>
                                <div class="qual-gpa-wrap hidden">
                                    <label class="{{ $labelCls }}">التقدير / المعدل (للبكالوريوس فقط)</label>
                                    <input type="text" name="qualifications[{{ $qIdx }}][grade_or_gpa]" maxlength="100" value="{{ $qRow['grade_or_gpa'] ?? '' }}" placeholder="مثال: ممتاز / 3.85" class="{{ $inputCls }} qual-gpa-input">
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            </div>
