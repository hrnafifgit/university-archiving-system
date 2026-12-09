            {{-- التبويب 5: المالية --}}
            <div data-step-pane="payroll" class="hidden space-y-4">
                {{-- كشف الراتب الأولي --}}
                <div id="panel-payroll" class="{{ $cardCls }}">
                    <div class="{{ $cardHeaderCls }}">
                        <div class="flex items-center gap-2">
                            <i class="fa-solid fa-money-check-dollar text-primary"></i>
                            <h2 class="text-sm font-extrabold text-slate-800">5. بيانات كشف الراتب الأولي</h2>
                        </div>
                        <span class="text-xs text-slate-500">اختياري للكوادر الثابتة</span>
                    </div>
                    <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="{{ $labelCls }}">شهر الكشف</label>
                            <input type="text" id="payroll_month" name="payroll_month" maxlength="20" dir="ltr" value="{{ old('payroll_month') }}" placeholder="{{ date('Y-m') }}"
                                   @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_month')])>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">حالة الراتب</label>
                            <select id="payroll_status_id" name="payroll_status_id" @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_status_id')])>
                                <option value="">-- اختر حالة الراتب --</option>
                                @foreach($payrollStatuses as $ps)
                                    <option value="{{ $ps->payroll_status_id }}" @selected(old('payroll_status_id') == $ps->payroll_status_id)>{{ $ps->status_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">المسمى في كشف الراتب</label>
                            <select id="payroll_job_title_id" name="payroll_job_title_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_job_title_id')])>
                                <option value="">-- مطابق للمسمى الوظيفي --</option>
                                @foreach($jobTitles as $jt)
                                    <option value="{{ $jt->job_title_id }}" @selected(old('payroll_job_title_id') == $jt->job_title_id)>{{ $jt->title_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="{{ $labelCls }}">الدرجة في كشف الراتب</label>
                            <select id="payroll_job_grade_id" name="payroll_job_grade_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_job_grade_id')])>
                                <option value="">-- مطابق للدرجة الوظيفية --</option>
                                @foreach($grades as $grd)
                                    <option value="{{ $grd->job_grade_id }}" @selected(old('payroll_job_grade_id') == $grd->job_grade_id)>{{ $grd->grade_name_ar }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="{{ $labelCls }}">ملاحظات كشف الراتب</label>
                            <input type="text" id="payroll_notes" name="payroll_notes" maxlength="1000" value="{{ old('payroll_notes') }}" placeholder="ملاحظات مالية أو إدارية"
                                   @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_notes')])>
                        </div>
                    </div>
                </div>
            </div>
