            {{-- التبويب 3: التخصصية --}}
            <div data-step-pane="specialty" class="hidden space-y-4">
            {{-- القسم 3: التفاصيل التخصصية وسجل الترقيات حسب نوع الكادر --}}
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-sliders text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">3. التفاصيل التخصصية وسجل الرتب / الدرجات حسب نوع الكادر</h2>
                    </div>
                </div>

                <div class="p-4 space-y-4">
                    {{-- المسار الأكاديمي + سجل الرتب والترقيات --}}
                    <div id="panel-academic" class="subtype-panel bg-sky-50/50 border border-sky-200/80 rounded-xl p-4 space-y-4" data-staff-panel="academic">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-sky-900 font-extrabold text-xs">
                                <i class="fa-solid fa-graduation-cap text-sky-600"></i>
                                <span>بيانات المسار الأكاديمي وسجل الرتب العلمية</span>
                            </div>
                            <x-button type="button" variant="info" size="sm" class="px-3 rounded-lg" onclick="addRepeaterRow('rank-histories-list', 'tpl-rank-history')" icon="fa-solid fa-plus">
                                إضافة رتبة / ترقية علمية
                            </x-button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 items-end">
                            <div>
                                <label class="{{ $labelCls }}">تاريخ التعيين الأكاديمي</label>
                                <input type="date" id="academic_appointment_date" name="academic_appointment_date" value="{{ old('academic_appointment_date') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('academic_appointment_date')])>
                            </div>
                            <div class="pb-0.5">
                                <label class="inline-flex items-center gap-2.5 text-sm font-bold text-slate-700 cursor-pointer bg-white border border-slate-300 rounded-lg px-3.5 py-2 w-full">
                                    <input type="checkbox" name="is_department_head" value="1" @checked(old('is_department_head')) class="rounded text-primary w-4 h-4">
                                    <span>رئيس قسم علمي</span>
                                </label>
                            </div>
                        </div>

                        <div id="rank-histories-list" class="space-y-2.5" data-next-index="{{ count($oldRanks) }}">
                            @foreach($oldRanks as $rIdx => $rRow)
                                <div class="repeater-row bg-white border border-sky-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                                    <div class="lg:col-span-4">
                                        <label class="{{ $labelCls }}">الرتبة العلمية</label>
                                        <select name="rank_histories[{{ $rIdx }}][academic_rank_id]" class="{{ $inputCls }} font-bold rank-select" onchange="validateFormBusinessRules()">
                                            <option value="">-- اختر الرتبة العلمية --</option>
                                            @foreach($ranks as $rk)
                                                <option value="{{ $rk->academic_rank_id }}"
                                                        data-rank-code="{{ $rk->rank_code }}"
                                                        data-rank-order="{{ $rk->rank_order }}"
                                                        @selected(($rRow['academic_rank_id'] ?? '') == $rk->academic_rank_id)>{{ $rk->rank_name_ar }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="lg:col-span-3">
                                        <label class="{{ $labelCls }}">تاريخ الحصول / المباشرة</label>
                                        <input type="date" name="rank_histories[{{ $rIdx }}][start_date]" value="{{ $rRow['start_date'] ?? '' }}" class="{{ $inputCls }} font-mono rank-start-date" onchange="validateFormBusinessRules()">
                                    </div>
                                    <div class="lg:col-span-3">
                                        <label class="{{ $labelCls }}">تاريخ الانتهاء (إن وُجد)</label>
                                        <input type="date" name="rank_histories[{{ $rIdx }}][end_date]" value="{{ $rRow['end_date'] ?? '' }}" class="{{ $inputCls }} font-mono rank-end-date" onchange="validateFormBusinessRules()">
                                    </div>
                                    <div class="lg:col-span-2 flex items-center justify-between gap-2 pb-1">
                                        <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                                            <input type="checkbox" name="rank_histories[{{ $rIdx }}][is_current]" value="1" @checked(!empty($rRow['is_current']) || count($oldRanks) === 1) class="rounded text-primary">
                                            <span>حالية</span>
                                        </label>
                                        <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs" title="حذف السجل"><i class="fa-solid fa-trash-can"></i></x-button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- المسار الإداري + سجل الدرجات والترقيات --}}
                    <div id="panel-administrative" class="subtype-panel hidden bg-amber-50/50 border border-amber-200/80 rounded-xl p-4 space-y-4" data-staff-panel="administrative">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-amber-900 font-extrabold text-xs">
                                <i class="fa-solid fa-briefcase text-amber-600"></i>
                                <span>بيانات المسار الإداري وسجل الدرجات الوظيفية</span>
                            </div>
                            <x-button type="button" variant="warning" size="sm" class="px-3 rounded-lg" onclick="addRepeaterRow('grade-histories-list', 'tpl-grade-history')" icon="fa-solid fa-plus">
                                إضافة درجة / ترقية وظيفية
                            </x-button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="{{ $labelCls }}">تاريخ التعيين الإداري</label>
                                <input type="date" id="admin_appointment_date" name="admin_appointment_date" value="{{ old('admin_appointment_date') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('admin_appointment_date')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">نوع التعيين / العقد</label>
                                <select id="contract_type" name="contract_type" @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_type')])>
                                    <option value="">-- اختر نوع التعيين --</option>
                                    <option value="تعيين ثابت" @selected(old('contract_type') === 'تعيين ثابت')>تعيين ثابت</option>
                                    <option value="دائم" @selected(old('contract_type') === 'دائم')>دائم</option>
                                    <option value="مؤقت" @selected(old('contract_type') === 'مؤقت')>مؤقت</option>
                                    <option value="انتداب" @selected(old('contract_type') === 'انتداب')>انتداب</option>
                                </select>
                            </div>
                        </div>

                        <div id="grade-histories-list" class="space-y-2.5" data-next-index="{{ count($oldGrades) }}">
                            @foreach($oldGrades as $gIdx => $gRow)
                                <div class="repeater-row bg-white border border-amber-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                                    <div class="lg:col-span-4">
                                        <label class="{{ $labelCls }}">الدرجة الوظيفية</label>
                                        <select name="grade_histories[{{ $gIdx }}][job_grade_id]" class="{{ $inputCls }} font-bold">
                                            <option value="">-- اختر الدرجة الوظيفية --</option>
                                            @foreach($grades as $grd)
                                                <option value="{{ $grd->job_grade_id }}" @selected(($gRow['job_grade_id'] ?? '') == $grd->job_grade_id)>{{ $grd->grade_name_ar }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="lg:col-span-3">
                                        <label class="{{ $labelCls }}">تاريخ الاستحقاق</label>
                                        <input type="date" name="grade_histories[{{ $gIdx }}][start_date]" value="{{ $gRow['start_date'] ?? '' }}" class="{{ $inputCls }} font-mono">
                                    </div>
                                    <div class="lg:col-span-3">
                                        <label class="{{ $labelCls }}">تاريخ الانتهاء (إن وُجد)</label>
                                        <input type="date" name="grade_histories[{{ $gIdx }}][end_date]" value="{{ $gRow['end_date'] ?? '' }}" class="{{ $inputCls }} font-mono">
                                    </div>
                                    <div class="lg:col-span-2 flex items-center justify-between gap-2 pb-1">
                                        <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                                            <input type="checkbox" name="grade_histories[{{ $gIdx }}][is_current]" value="1" @checked(!empty($gRow['is_current']) || count($oldGrades) === 1) class="rounded text-primary">
                                            <span>حالية</span>
                                        </label>
                                        <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs" title="حذف السجل"><i class="fa-solid fa-trash-can"></i></x-button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- بيانات المتعاقد --}}
                    <div id="panel-hourly" class="subtype-panel hidden bg-emerald-50/50 border border-emerald-200/80 rounded-xl p-4" data-staff-panel="hourly">
                        <div class="flex items-center gap-2 mb-3 text-emerald-900 font-extrabold text-xs">
                            <i class="fa-solid fa-file-signature text-emerald-600"></i>
                            <span>بيانات التعاقد والأجر</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <div>
                                <label class="{{ $labelCls }}">تاريخ التعاقد الأول</label>
                                <input type="date" id="first_contract_date" name="first_contract_date" value="{{ old('first_contract_date') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('first_contract_date')])>
                            </div>
                            <div>
                                @php
                                    $stepSpecUser = \App\Models\AppUser::current();
                                    $canAcadContract = $stepSpecUser?->canAccessStaffType('academic') ?? true;
                                    $canAdminContract = $stepSpecUser?->canAccessStaffType('administrative') ?? true;
                                    $defaultJobClass = old('job_classification', $canAcadContract ? 'academic' : 'administrative');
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
                                <input type="text" id="contract_number" name="contract_number" maxlength="60" dir="ltr" value="{{ old('contract_number') }}" placeholder="تلقائي إن تُرك فارغاً"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_number')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">نظام الأجر</label>
                                <select id="wage_system" name="wage_system" @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('wage_system')])>
                                    <option value="hourly" @selected(old('wage_system', 'hourly') === 'hourly')>بالساعة</option>
                                    <option value="monthly" @selected(old('wage_system') === 'monthly')>شهري</option>
                                </select>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">الأجر المعتمد</label>
                                <input type="number" id="approved_wage" step="0.01" min="0" name="approved_wage" dir="ltr" value="{{ old('approved_wage') }}" placeholder="0.00"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('approved_wage')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">الساعات الأسبوعية</label>
                                <input type="number" id="weekly_hours" min="1" max="168" name="weekly_hours" dir="ltr" value="{{ old('weekly_hours') }}" placeholder="مثال: 12"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('weekly_hours')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">تاريخ بدء العقد</label>
                                <input type="date" id="contract_start_date" name="contract_start_date" value="{{ old('contract_start_date') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_start_date')])>
                            </div>
                            <div>
                                <label class="{{ $labelCls }}">تاريخ انتهاء العقد</label>
                                <input type="date" id="contract_end_date" name="contract_end_date" value="{{ old('contract_end_date') }}"
                                       @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_end_date')])>
                            </div>
                            <div class="sm:col-span-2 lg:col-span-4">
                                <label class="{{ $labelCls }}">ملاحظات العقد</label>
                                <input type="text" id="contract_notes" name="contract_notes" maxlength="1000" value="{{ old('contract_notes') }}" placeholder="تفاصيل إضافية حول العقد"
                                       @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_notes')])>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </div>
