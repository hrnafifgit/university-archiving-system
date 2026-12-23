            {{-- التبويب 3: التخصصية --}}
            <div data-step-pane="specialty" class="hidden space-y-2.5">
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-award text-slate-500 text-2xs"></i>
                        <span>البيانات التخصصية</span>
                    </h2>
                </div>

                <div class="p-3 space-y-3">
                    {{-- المسار الأكاديمي --}}
                    <div id="panel-academic" class="subtype-panel space-y-2.5" data-staff-panel="academic">
                        @php
                            $singleRankRow = $oldRanks[0] ?? [];
                            $qualLevelOrderMap = $qualLevels->keyBy('qualification_level_id');
                        @endphp
                        <div id="rank-histories-list">
                            <div class="repeater-row grid grid-cols-1 sm:grid-cols-3 gap-2.5 items-end">
                                <div>
                                    <label class="{{ $labelCls }}">تاريخ التعيين الأكاديمي</label>
                                    <x-iso-date id="academic_appointment_date" name="academic_appointment_date" min="1950-01-01" :value="$val('academic_appointment_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('academic_appointment_date')" />
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">الرتبة العلمية</label>
                                    <select name="rank_histories[0][academic_rank_id]" class="{{ $inputCls }} font-bold rank-select" onchange="validateFormBusinessRules()">
                                        <option value="">-- اختر الرتبة --</option>
                                        @foreach($ranks as $rk)
                                            @php
                                                $minQl = $rk->min_qualification_level_id ? $qualLevelOrderMap->get((int) $rk->min_qualification_level_id) : null;
                                                $maxQl = $rk->max_qualification_level_id ? $qualLevelOrderMap->get((int) $rk->max_qualification_level_id) : null;
                                            @endphp
                                            <option value="{{ $rk->academic_rank_id }}"
                                                    data-rank-order="{{ $rk->rank_order }}"
                                                    data-min-qual-order="{{ $minQl?->level_order ?? '' }}"
                                                    data-min-qual-name="{{ $minQl?->level_name_ar ?? '' }}"
                                                    data-max-qual-order="{{ $maxQl?->level_order ?? '' }}"
                                                    data-max-qual-name="{{ $maxQl?->level_name_ar ?? '' }}"
                                                    @selected(($singleRankRow['academic_rank_id'] ?? '') == $rk->academic_rank_id)>{{ $rk->rank_name_ar }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">تاريخ الحصول عليها</label>
                                    <x-iso-date name="rank_histories[0][start_date]" :value="$singleRankRow['start_date'] ?? ''" :inputClass="$inputCls" class="rank-start-date" onchange="validateFormBusinessRules()" />
                                </div>
                            </div>
                        </div>
                        @if($canUseStaffOcr ?? false)
                            <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2" data-ocr-box="employment">
                                <div class="flex items-center gap-2">
                                    <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="employment">
                                    <button type="button" data-ocr-trigger="employment"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-compact font-bold bg-white text-primary hover:bg-slate-100 border border-slate-300 transition cursor-pointer">
                                        <i class="fa-solid fa-award text-2xs"></i>
                                        <span>تعبئة من قرار الرتبة</span>
                                    </button>
                                </div>
                                <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="employment"></div>
                            </div>
                        @endif
                    </div>

                    {{-- المسار الإداري --}}
                    <div id="panel-administrative" class="subtype-panel hidden space-y-2.5" data-staff-panel="administrative">
                        <div class="flex flex-wrap items-end justify-between gap-2.5">
                            <div class="w-full sm:w-64">
                                <label class="{{ $labelCls }}">تاريخ التعيين الإداري</label>
                                <x-iso-date id="admin_appointment_date" name="admin_appointment_date" min="1950-01-01" :value="$val('admin_appointment_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('admin_appointment_date')" />
                            </div>
                            <x-button type="button" variant="secondary" size="xs" class="px-2.5 py-1.5 rounded-md text-primary border-slate-200 hover:border-primary/40" onclick="addRepeaterRow('grade-histories-list', 'tpl-grade-history')" icon="fa-solid fa-plus text-2xs">
                                إضافة درجة
                            </x-button>
                        </div>

                        <div id="grade-histories-list" class="space-y-2" data-next-index="{{ count($oldGrades) }}">
                            @foreach($oldGrades as $gIdx => $gRow)
                                <div class="repeater-row bg-slate-50/50 border border-slate-200 rounded-md p-2.5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-end">
                                    <div class="lg:col-span-6">
                                        <label class="{{ $labelCls }}">الدرجة الوظيفية</label>
                                        <select name="grade_histories[{{ $gIdx }}][job_grade_id]" class="{{ $inputCls }} font-bold">
                                            <option value="">-- اختر الدرجة --</option>
                                            @foreach($grades as $grd)
                                                <option value="{{ $grd->job_grade_id }}" @selected(($gRow['job_grade_id'] ?? '') == $grd->job_grade_id)>{{ $grd->grade_name_ar }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="lg:col-span-5">
                                        <label class="{{ $labelCls }}">تاريخ الاستحقاق</label>
                                        <x-iso-date name="grade_histories[{{ $gIdx }}][start_date]" :value="$gRow['start_date'] ?? ''" :inputClass="$inputCls" class="grade-start-date" onchange="validateFormBusinessRules()" />
                                    </div>
                                    <div class="lg:col-span-1 flex items-center justify-end pb-0.5">
                                        <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs" title="حذف"><i class="fa-solid fa-trash-can"></i></x-button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- بيانات المتعاقد --}}
                    <div id="panel-hourly" class="subtype-panel hidden" data-staff-panel="hourly">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                            @if(! empty($val('contract_id')))
                                <input type="hidden" name="contract_id" value="{{ $val('contract_id') }}">
                            @endif
                            <div>
                                <label class="{{ $labelCls }}">تاريخ التعاقد الأول</label>
                                <x-iso-date id="first_contract_date" name="first_contract_date" min="1950-01-01" :value="$val('first_contract_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('first_contract_date')" />
                            </div>
                            <div>
                                @php
                                    $stepSpecUser = \App\Models\AppUser::current();
                                    $canAcadContract = $stepSpecUser?->canAccessStaffType('academic') ?? true;
                                    $canAdminContract = $stepSpecUser?->canAccessStaffType('administrative') ?? true;
                                    $defaultJobClass = $val('job_classification', $canAcadContract ? 'academic' : 'administrative');
                                @endphp
                                <label class="{{ $labelCls }}">تصنيف المتعاقد</label>
                                <select id="job_classification" name="job_classification" @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('job_classification')])>
                                    @if($canAcadContract)
                                        <option value="academic" @selected(in_array($defaultJobClass, ['academic', 'أكاديمي'], true))>أكاديمي</option>
                                    @endif
                                    @if($canAdminContract)
                                        <option value="administrative" @selected(in_array($defaultJobClass, ['administrative', 'إداري'], true))>إداري</option>
                                    @endif
                                </select>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">رقم العقد</label>
                                <input type="text" id="contract_number" name="contract_number" maxlength="60" dir="ltr" value="{{ $val('contract_number') }}" placeholder="تلقائي"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_number')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">الساعات الأسبوعية</label>
                                <input type="number" id="weekly_hours" min="1" max="168" name="weekly_hours" dir="ltr" value="{{ $val('weekly_hours') }}" placeholder="12"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('weekly_hours')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">تاريخ بدء العقد</label>
                                <x-iso-date id="contract_start_date" name="contract_start_date" min="1950-01-01" :value="$val('contract_start_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('contract_start_date')" />
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">تاريخ انتهاء العقد <span class="text-rose-600">*</span></label>
                                <x-iso-date id="contract_end_date" name="contract_end_date" min="1950-01-01" :value="$val('contract_end_date')" :inputClass="$inputCls" :hasError="$errors->has('contract_end_date')" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </div>
