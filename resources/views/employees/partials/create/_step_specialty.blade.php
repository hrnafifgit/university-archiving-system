            {{-- التبويب 3: التخصصية --}}
            <div data-step-pane="specialty" class="hidden space-y-3">
            {{-- القسم 3: التفاصيل التخصصية وسجل الترقيات حسب نوع الكادر --}}
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-sliders text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">3. التفاصيل التخصصية وسجل الرتب / الدرجات حسب نوع الكادر</h2>
                    </div>
                </div>

                <div class="p-3 sm:p-3.5 space-y-3">
                    {{-- المسار الأكاديمي + الرتبة العلمية --}}
                    <div id="panel-academic" class="subtype-panel bg-primary-surface/50 border border-primary/20 rounded-xl p-3.5 space-y-3" data-staff-panel="academic">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-primary-dark font-extrabold text-xs">
                                <i class="fa-solid fa-graduation-cap text-primary-light"></i>
                                <span>بيانات المسار الأكاديمي والرتبة العلمية</span>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 items-end">
                            <div>
                                <label class="{{ $labelCls }}">تاريخ التعيين بالجامعة (أكاديمي) <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                                <x-iso-date id="academic_appointment_date" name="academic_appointment_date" min="1950-01-01" :value="$val('academic_appointment_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('academic_appointment_date')" />
                            </div>
                            <div class="pb-1">
                                <span class="inline-flex items-center gap-1 text-2xs font-bold text-slate-500"><i class="fa-solid fa-user-tie text-slate-400" aria-hidden="true"></i> رئيس القسم <x-hint text="صفة رئيس القسم تُستنتج تلقائياً من المسمى الوظيفي القيادي." /></span>
                            </div>
                        </div>

                        @php $singleRankRow = $oldRanks[0] ?? []; @endphp
                        <div id="rank-histories-list" class="space-y-2.5">
                            <div class="repeater-row bg-white border border-primary/20 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
                                <div>
                                    <label class="{{ $labelCls }}">الرتبة العلمية</label>
                                    <select name="rank_histories[0][academic_rank_id]" class="{{ $inputCls }} font-bold rank-select" onchange="validateFormBusinessRules()">
                                        <option value="">-- اختر الرتبة العلمية --</option>
                                        @foreach($ranks as $rk)
                                            <option value="{{ $rk->academic_rank_id }}"
                                                    data-rank-order="{{ $rk->rank_order }}"
                                                    @selected(($singleRankRow['academic_rank_id'] ?? '') == $rk->academic_rank_id)>{{ $rk->rank_name_ar }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="{{ $labelCls }}">تاريخ الحصول عليها <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                                    <x-iso-date name="rank_histories[0][start_date]" :value="$singleRankRow['start_date'] ?? ''" :inputClass="$inputCls" class="rank-start-date" onchange="validateFormBusinessRules()" />
                                </div>
                            </div>
                        </div>
                        <div class="pt-2 border-t border-primary/20 flex flex-wrap items-center justify-between gap-2" data-ocr-box="employment">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="employment">
                                <button type="button" data-ocr-trigger="employment"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/20 transition cursor-pointer">
                                    <i class="fa-solid fa-award"></i>
                                    <span>إدراج قرار الرتبة / التعيين الأكاديمي (OCR)</span>
                                </button>
                            </div>
                            <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="employment"></div>
                        </div>
                    </div>

                    {{-- المسار الإداري + سجل الدرجات والترقيات --}}
                    <div id="panel-administrative" class="subtype-panel hidden bg-amber-50/50 border border-amber-200/80 rounded-xl p-3.5 space-y-3" data-staff-panel="administrative">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-amber-900 font-extrabold text-xs">
                                <i class="fa-solid fa-briefcase text-amber-600"></i>
                                <span>بيانات المسار الإداري وسجل الدرجات الوظيفية</span>
                            </div>
                            <x-button type="button" variant="warning" size="sm" class="px-3 rounded-lg" onclick="addRepeaterRow('grade-histories-list', 'tpl-grade-history')" icon="fa-solid fa-plus">
                                إضافة درجة / ترقية وظيفية
                            </x-button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="{{ $labelCls }}">تاريخ التعيين بالجامعة (إداري) <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                                <x-iso-date id="admin_appointment_date" name="admin_appointment_date" min="1950-01-01" :value="$val('admin_appointment_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('admin_appointment_date')" />
                            </div>
                        </div>

                        <div id="grade-histories-list" class="space-y-2.5" data-next-index="{{ count($oldGrades) }}">
                            @foreach($oldGrades as $gIdx => $gRow)
                                <div class="repeater-row bg-white border border-amber-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                                    <div class="lg:col-span-6">
                                        <label class="{{ $labelCls }}">الدرجة الوظيفية (المعين فيها / الحالية)</label>
                                        <select name="grade_histories[{{ $gIdx }}][job_grade_id]" class="{{ $inputCls }} font-bold">
                                            <option value="">-- اختر الدرجة الوظيفية --</option>
                                            @foreach($grades as $grd)
                                                <option value="{{ $grd->job_grade_id }}" @selected(($gRow['job_grade_id'] ?? '') == $grd->job_grade_id)>{{ $grd->grade_name_ar }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="lg:col-span-5">
                                        <label class="{{ $labelCls }}">تاريخ الاستحقاق <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                                        <x-iso-date name="grade_histories[{{ $gIdx }}][start_date]" :value="$gRow['start_date'] ?? ''" :inputClass="$inputCls" class="grade-start-date" onchange="validateFormBusinessRules()" />
                                    </div>
                                    <div class="lg:col-span-1 flex items-center justify-end pb-1">
                                        <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs" title="حذف السجل"><i class="fa-solid fa-trash-can"></i></x-button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="pt-2 border-t border-amber-200/80 flex flex-wrap items-center justify-between gap-2" data-ocr-box="employment">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="employment">
                                <button type="button" data-ocr-trigger="employment"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/20 transition cursor-pointer">
                                    <i class="fa-solid fa-briefcase"></i>
                                    <span>إدراج قرار الدرجة / التعيين الإداري (OCR)</span>
                                </button>
                            </div>
                            <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="employment"></div>
                        </div>
                    </div>

                    {{-- بيانات المتعاقد --}}
                    <div id="panel-hourly" class="subtype-panel hidden bg-emerald-50/50 border border-emerald-200/80 rounded-xl p-3.5" data-staff-panel="hourly">
                        <div class="flex items-center gap-2 mb-2.5 text-emerald-900 font-extrabold text-xs">
                            <i class="fa-solid fa-file-signature text-emerald-600"></i>
                            <span>بيانات التعاقد والأجر</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            @if(! empty($val('contract_id')))
                                <input type="hidden" name="contract_id" value="{{ $val('contract_id') }}">
                            @endif
                            <div>
                                <label class="{{ $labelCls }}">تاريخ التعاقد الأول <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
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
                                        <option value="academic" @selected(in_array($defaultJobClass, ['academic', 'أكاديمي'], true))>متعاقد أكاديمي</option>
                                    @endif
                                    @if($canAdminContract)
                                        <option value="administrative" @selected(in_array($defaultJobClass, ['administrative', 'إداري'], true))>متعاقد إداري</option>
                                    @endif
                                </select>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">رقم العقد</label>
                                <input type="text" id="contract_number" name="contract_number" maxlength="60" dir="ltr" value="{{ $val('contract_number') }}" placeholder="تلقائي إن تُرك فارغاً"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_number')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">الساعات الأسبوعية</label>
                                <input type="number" id="weekly_hours" min="1" max="168" name="weekly_hours" dir="ltr" value="{{ $val('weekly_hours') }}" placeholder="مثال: 12"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('weekly_hours')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">تاريخ بدء العقد <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                                <x-iso-date id="contract_start_date" name="contract_start_date" min="1950-01-01" :value="$val('contract_start_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('contract_start_date')" />
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">تاريخ انتهاء العقد <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span> <span class="text-rose-600">*</span></label>
                                <x-iso-date id="contract_end_date" name="contract_end_date" min="1950-01-01" :value="$val('contract_end_date')" :inputClass="$inputCls" :hasError="$errors->has('contract_end_date')" />
                            </div>
                        </div>
                        <div class="mt-3 pt-2 border-t border-emerald-200/80 flex flex-wrap items-center justify-between gap-2" data-ocr-box="employment">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="employment">
                                <button type="button" data-ocr-trigger="employment"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/20 transition cursor-pointer">
                                    <i class="fa-solid fa-file-contract"></i>
                                    <span>إدراج وثيقة العقد (OCR)</span>
                                </button>
                            </div>
                            <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="employment"></div>
                        </div>
                    </div>
                </div>
            </div>
            </div>
