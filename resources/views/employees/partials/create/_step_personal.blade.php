            {{-- التبويب 1: الشخصية --}}
            <div data-step-pane="personal" class="space-y-4">
            {{-- القسم 1: البيانات الشخصية والأساسية --}}
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-user text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">1. البيانات الشخصية والأساسية</h2>
                    </div>
                    <span class="text-xs text-slate-500">الحقول المشتركة لجميع أنواع الكوادر</span>
                </div>
                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <div class="sm:col-span-2">
                        <label class="{{ $labelCls }}">الاسم الكامل <span class="text-rose-600">*</span></label>
                        <input type="text" id="full_name_ar" name="full_name_ar" required maxlength="250" autocomplete="name" value="{{ old('full_name_ar') }}" placeholder="الاسم الرباعي واللقب"
                               @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('full_name_ar')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">الجنس <span class="text-rose-600">*</span></label>
                        <select id="gender" name="gender" required @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('gender')])>
                            <option value="male" @selected(old('gender', 'male') === 'male')>ذكر</option>
                            <option value="female" @selected(old('gender') === 'female')>أنثى</option>
                        </select>
                    </div>

                    <div id="employee-number-field-wrapper">
                        <label class="{{ $labelCls }}">الرقم الوظيفي</label>
                        <input type="text" id="employee_number_input" name="employee_number" maxlength="50" dir="ltr" value="{{ old('employee_number') }}" placeholder="يُولّد تلقائياً إن تُرك فارغاً"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employee_number')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">الرقم الوطني</label>
                        <input type="text" id="national_id" name="national_id" maxlength="50" inputmode="numeric" dir="ltr" value="{{ old('national_id') }}" placeholder="رقم البطاقة الشخصية"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('national_id')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">تاريخ الميلاد</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" max="{{ date('Y-m-d') }}" value="{{ old('date_of_birth') }}"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('date_of_birth')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">محل الميلاد</label>
                        <input type="text" id="place_of_birth" name="place_of_birth" maxlength="180" value="{{ old('place_of_birth') }}" placeholder="المحافظة / المدينة"
                               @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('place_of_birth')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">رقم الهاتف</label>
                        <input type="tel" id="phone_number" name="phone_number" maxlength="40" inputmode="tel" dir="ltr" autocomplete="tel" value="{{ old('phone_number') }}" placeholder="77xxxxxxx"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('phone_number')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">البريد الإلكتروني</label>
                        <input type="email" id="email" name="email" maxlength="180" dir="ltr" autocomplete="email" value="{{ old('email') }}" placeholder="name@ibbuniv.edu.ye"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('email')])>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="{{ $labelCls }}">العنوان</label>
                        <input type="text" id="address" name="address" maxlength="255" value="{{ old('address') }}" placeholder="عنوان السكن الحالي"
                               @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('address')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">تاريخ التعيين الأول</label>
                        <input type="date" id="first_appointment_date" name="first_appointment_date" value="{{ old('first_appointment_date') }}"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('first_appointment_date')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">جهة التعيين الأولى</label>
                        <input type="text" id="initial_appointing_entity" name="initial_appointing_entity" maxlength="220" value="{{ old('initial_appointing_entity') }}" placeholder="مثال: جامعة إب / وزارة التعليم العالي"
                               @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('initial_appointing_entity')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">التخصص الدقيق</label>
                        <select id="exact_specialization_id" name="exact_specialization_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('exact_specialization_id')])>
                            <option value="">-- اختر التخصص الدقيق --</option>
                            @foreach($specializations as $sp)
                                <option value="{{ $sp->specialization_id }}" @selected(old('exact_specialization_id') == $sp->specialization_id)>{{ $sp->specialization_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">المؤهل عند التعيين</label>
                        <select id="appointment_qual_level_id" name="appointment_qual_level_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('appointment_qual_level_id')])>
                            <option value="">-- اختر المؤهل عند التعيين --</option>
                            @foreach($qualLevels as $ql)
                                <option value="{{ $ql->qualification_level_id }}"
                                        data-level-code="{{ $ql->level_code }}"
                                        data-level-order="{{ $ql->level_order }}"
                                        @selected(old('appointment_qual_level_id') == $ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">حالة الاعتماد</label>
                        <select id="approval_status" name="approval_status" @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('approval_status')])>
                            @foreach(\App\Support\StaffConstants::APPROVAL_STATUSES as $stKey => $stLabel)
                                <option value="{{ $stKey }}" @selected(old('approval_status', $defaultApproval) === $stKey)>{{ $stLabel }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">الصورة الشخصية</label>
                        <input type="file" id="photo_file" name="photo_file" accept="image/jpeg,image/png,image/webp"
                               @class(['w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('photo_file')])>
                    </div>

                    <div class="sm:col-span-2 lg:col-span-3">
                        <label class="{{ $labelCls }}">ملاحظات عامة</label>
                        <input type="text" id="notes" name="notes" maxlength="2000" value="{{ old('notes') }}" placeholder="أي ملاحظات إضافية حول الملف"
                               @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('notes')])>
                    </div>
                </div>
            </div>
            </div>
