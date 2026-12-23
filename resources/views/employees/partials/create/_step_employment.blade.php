            {{-- التبويب 2: الوظيفية --}}
            <div data-step-pane="employment" class="hidden space-y-2.5">
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-sitemap text-slate-500 text-2xs"></i>
                        <span>البيانات الوظيفية</span>
                    </h2>
                </div>
                <div class="p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                    <div class="sm:col-span-2">
                        <label class="{{ $labelCls }}">الوحدة التنظيمية</label>
                        <x-unit-tree-dropdown
                            id="create_unit_tree"
                            name="organizational_unit_id"
                            :value="$val('organizational_unit_id')"
                            :options="$unitHierarchyOptions ?? []"
                            :hasError="$errors->has('organizational_unit_id')"
                            :inputClass="$inputCls"
                            placeholder="-- اختر الوحدة --" />
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">تاريخ التسكين</label>
                        <x-iso-date id="unit_start_date" name="unit_start_date" min="1950-01-01" :value="$val('unit_start_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('unit_start_date')" />
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">رقم قرار التعيين</label>
                        <input type="text" id="decision_number" name="decision_number" maxlength="100" dir="ltr" value="{{ $val('decision_number') }}" placeholder="2026/145"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('decision_number')])>
                    </div>

                    <div id="employment-record-fields-wrap" class="contents">
                        <div>
                            <label class="{{ $labelCls }}">الوضع الحالي</label>
                            <select id="employment_status_id" name="employment_status_id" @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employment_status_id')])>
                                <option value="">-- اختر الحالة --</option>
                                @foreach($employmentStatuses as $st)
                                    <option value="{{ $st->employment_status_id }}" @selected((string) $val('employment_status_id') === (string) $st->employment_status_id)>{{ $st->status_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">المسمى الوظيفي</label>
                            <select id="job_title_id" name="job_title_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('job_title_id')])>
                                <option value="">-- اختر المسمى --</option>
                                @foreach($jobTitles as $jt)
                                    <option value="{{ $jt->job_title_id }}" @selected((string) $val('job_title_id') === (string) $jt->job_title_id)>{{ $jt->title_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">الموقف الوظيفي</label>
                            <select id="job_position_id" name="job_position_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('job_position_id')])>
                                <option value="">-- بدون منصب --</option>
                                @foreach($jobPositions as $jp)
                                    <option value="{{ $jp->job_position_id }}" @selected((string) $val('job_position_id') === (string) $jp->job_position_id)>{{ $jp->position_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">تاريخ المباشرة</label>
                            <x-iso-date id="start_date" name="start_date" min="1950-01-01" :value="$val('start_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('start_date')" />
                        </div>
                    </div>

                    <div id="hourly-no-employment-record-notice" class="hidden sm:col-span-2 lg:col-span-4 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-compact text-slate-600 flex items-center gap-2">
                        <i class="fa-solid fa-circle-info text-slate-400 shrink-0"></i>
                        <span>تُستكمل بيانات العقد للمتعاقد بالساعات في تبويب «التخصصية».</span>
                    </div>
                </div>
                @if($canUseStaffOcr ?? false)
                    <div class="bg-slate-50 border-t border-slate-200 px-3.5 py-2 flex flex-wrap items-center justify-between gap-2" data-ocr-box="employment">
                        <div class="flex items-center gap-2">
                            <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="employment">
                            <button type="button" data-ocr-trigger="employment"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-compact font-bold bg-white text-primary hover:bg-slate-100 border border-slate-300 transition cursor-pointer">
                                <i class="fa-solid fa-file-signature text-2xs"></i>
                                <span>تعبئة من قرار التعيين</span>
                            </button>
                            <span class="text-2xs text-slate-400">قراءة تلقائية</span>
                        </div>
                        <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="employment"></div>
                    </div>
                @endif
            </div>
            </div>
