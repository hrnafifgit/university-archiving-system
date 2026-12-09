            {{-- التبويب 4: المؤهلات --}}
            <div data-step-pane="qualifications" class="hidden space-y-4">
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
                <div id="qualifications-list" class="p-4 space-y-3" data-next-index="{{ count($oldQuals) }}">
                    @foreach($oldQuals as $qIdx => $qRow)
                        <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3.5 space-y-3">
                            <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-2">
                                <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                                    <input type="checkbox" name="qualifications[{{ $qIdx }}][is_highest_qualification]" value="1"
                                           @checked(!empty($qRow['is_highest_qualification']) || count($oldQuals) === 1) class="rounded text-primary">
                                    <span>أعلى مؤهل علمي</span>
                                </label>
                                <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                <div>
                                    <label class="{{ $labelCls }}">المستوى العلمي</label>
                                    <select name="qualifications[{{ $qIdx }}][qualification_level_id]" class="{{ $inputCls }} font-bold qual-level-select" onchange="validateFormBusinessRules()">
                                        <option value="">-- لم يُحدد --</option>
                                        @foreach($qualLevels as $ql)
                                            <option value="{{ $ql->qualification_level_id }}"
                                                    data-level-code="{{ $ql->level_code }}"
                                                    data-level-order="{{ $ql->level_order }}"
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
                                <div class="sm:col-span-2">
                                    <label class="{{ $labelCls }}">مسمى الدرجة العلمية</label>
                                    <input type="text" name="qualifications[{{ $qIdx }}][degree_title]" maxlength="200" value="{{ $qRow['degree_title'] ?? '' }}" placeholder="مثال: دكتوراه في علوم الحاسوب" class="{{ $inputCls }}">
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">الجامعة المانحة</label>
                                    <select name="qualifications[{{ $qIdx }}][university_id]" class="{{ $inputCls }}">
                                        <option value="">-- اختر الجامعة --</option>
                                        @foreach($universities as $univ)
                                            <option value="{{ $univ->university_id }}" @selected(($qRow['university_id'] ?? '') == $univ->university_id)>{{ $univ->university_name_ar }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">دولة التخرج</label>
                                    <select name="qualifications[{{ $qIdx }}][country_id]" class="{{ $inputCls }}">
                                        <option value="">-- تلقائي حسب الجامعة --</option>
                                        @foreach($countries as $ct)
                                            <option value="{{ $ct->country_id }}" @selected(($qRow['country_id'] ?? '') == $ct->country_id)>{{ $ct->country_name_ar }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">تاريخ التخرج</label>
                                    <input type="date" name="qualifications[{{ $qIdx }}][graduation_date]" value="{{ $qRow['graduation_date'] ?? '' }}" class="{{ $inputCls }} font-mono qual-grad-date" onchange="validateFormBusinessRules()">
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">تاريخ المنح / المعادلة</label>
                                    <input type="date" name="qualifications[{{ $qIdx }}][award_date]" value="{{ $qRow['award_date'] ?? '' }}" class="{{ $inputCls }} font-mono qual-award-date" onchange="validateFormBusinessRules()">
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">التقدير / المعدل</label>
                                    <input type="text" name="qualifications[{{ $qIdx }}][grade_or_gpa]" maxlength="100" value="{{ $qRow['grade_or_gpa'] ?? '' }}" placeholder="مثال: ممتاز / 3.85" class="{{ $inputCls }}">
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">نظام الدراسة</label>
                                    <select name="qualifications[{{ $qIdx }}][study_mode]" class="{{ $inputCls }}">
                                        <option value="">-- غير محدد --</option>
                                        <option value="internal" @selected(($qRow['study_mode'] ?? '') === 'internal')>انتظام (داخلي)</option>
                                        <option value="external" @selected(($qRow['study_mode'] ?? '') === 'external')>انتساب / خارجي</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">حالة التحقق</label>
                                    <select name="qualifications[{{ $qIdx }}][verification_status]" class="{{ $inputCls }}">
                                        <option value="verified" @selected(($qRow['verification_status'] ?? 'verified') === 'verified')>موثق</option>
                                        <option value="pending" @selected(($qRow['verification_status'] ?? '') === 'pending')>قيد المراجعة</option>
                                        <option value="unknown" @selected(($qRow['verification_status'] ?? '') === 'unknown')>غير معروف</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            </div>
