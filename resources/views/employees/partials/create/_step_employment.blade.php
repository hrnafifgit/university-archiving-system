            {{-- التبويب 2: الوظيفية --}}
            <div data-step-pane="employment" class="hidden space-y-3">
            {{-- القسم 2: الجهة المعين فيها والوضع الوظيفي --}}
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-sitemap text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">2. الجهة المعين فيها والوضع الوظيفي</h2>
                        <x-hint text="ربط الكادر بالكلية أو الوحدة الإدارية وحالته الوظيفية" />
                    </div>
                </div>
                <div class="p-3 sm:p-3.5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div>
                        <label class="{{ $labelCls }}">الجهة</label>
                        <select id="create_faculty_select" onchange="filterCreateDeptSelect();"
                                class="{{ $inputCls }} font-bold">
                            <option value="">-- جميع الجهات (الكلية / المركز) --</option>
                            @foreach($colleges as $col)
                                <option value="{{ $col->organizational_unit_id }}">{{ $col->unit_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">الإدارة / القسم</label>
                        <select id="create_dept_select" name="organizational_unit_id"
                                @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('organizational_unit_id')])>
                            <option value="">-- اختر الإدارة / القسم --</option>
                            @foreach($unitHierarchyOptions ?? [] as $opt)
                                <option value="{{ $opt['id'] }}"
                                        data-parent="{{ $opt['root_branch_id'] }}"
                                        title="{{ $opt['full_path'] }}"
                                        @selected((string) $val('organizational_unit_id') === (string) $opt['id'])>
                                    {{ $opt['depth'] <= 2 ? $opt['name'].' (عام)' : $opt['indented_label'] }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">تاريخ التسكين بالإدارة / القسم <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                        <x-iso-date id="unit_start_date" name="unit_start_date" min="1950-01-01" :value="$val('unit_start_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('unit_start_date')" />
                    </div>

                    <div id="employment-record-fields-wrap" class="contents">
                        <div>
                            <label class="{{ $labelCls }}">الوضع الحالي</label>
                            <select id="employment_status_id" name="employment_status_id" @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employment_status_id')])>
                                <option value="">-- اختر الوضع الحالي --</option>
                                @foreach($employmentStatuses as $st)
                                    <option value="{{ $st->employment_status_id }}" @selected((string) $val('employment_status_id') === (string) $st->employment_status_id)>{{ $st->status_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">المسمى الوظيفي</label>
                            <select id="job_title_id" name="job_title_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('job_title_id')])>
                                <option value="">-- اختر المسمى الوظيفي --</option>
                                @foreach($jobTitles as $jt)
                                    <option value="{{ $jt->job_title_id }}" @selected((string) $val('job_title_id') === (string) $jt->job_title_id)>{{ $jt->title_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">الموقف الوظيفي (المنصب)</label>
                            <select id="job_position_id" name="job_position_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('job_position_id')])>
                                <option value="">-- بدون منصب إداري --</option>
                                @foreach($jobPositions as $jp)
                                    <option value="{{ $jp->job_position_id }}" @selected((string) $val('job_position_id') === (string) $jp->job_position_id)>{{ $jp->position_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">تاريخ المباشرة / التعيين <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                            <x-iso-date id="start_date" name="start_date" min="1950-01-01" :value="$val('start_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('start_date')" />
                        </div>
                    </div>

                    <div id="hourly-no-employment-record-notice" class="hidden sm:col-span-2 lg:col-span-3 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 text-xs text-emerald-900 flex items-center gap-2.5">
                        <i class="fa-solid fa-circle-info text-emerald-600 shrink-0"></i>
                        <span>المتعاقد بالساعات لا يملك سجلاً وظيفياً دائماً؛ يتم ربطه هنا بالوحدة التنظيمية وتُستكمل بيانات العقد في تبويب المسار الوظيفي.</span>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">رقم قرار التعيين</label>
                        <input type="text" id="decision_number" name="decision_number" maxlength="100" dir="ltr" value="{{ $val('decision_number') }}" placeholder="مثال: 2026/145"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('decision_number')])>
                    </div>
                </div>
                @if($canUseStaffOcr ?? false)
                    <div class="bg-slate-50/80 border-t border-slate-200 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2" data-ocr-box="employment">
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="employment">
                            <button type="button" data-ocr-trigger="employment"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/20 transition cursor-pointer">
                                <i class="fa-solid fa-file-signature"></i>
                                <span>إدراج وثيقة قرار التعيين / المباشرة (AI)</span>
                            </button>
                            <x-hint icon="fa-solid fa-wand-magic-sparkles" text="يقرأ القرار ويملأ بيانات التعيين والجهة ويُدرجه تلقائياً" />
                        </div>
                        <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="employment"></div>
                    </div>
                @endif
            </div>
            </div>
