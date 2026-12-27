            {{-- التبويب 1: الشخصية --}}
            <div data-step-pane="personal" class="space-y-2.5">
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-user text-slate-500 text-2xs"></i>
                        <span>البيانات الشخصية والأساسية</span>
                    </h2>
                </div>
                <div class="p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                    <div class="sm:col-span-2 relative" id="full_name_field_wrapper">
                        <label for="full_name_ar" class="{{ $labelCls }}">الاسم الرباعي واللقب <span class="text-rose-600">*</span></label>
                        <input type="text" id="full_name_ar" name="full_name_ar" required maxlength="250" autocomplete="off"
                               data-name-search-url="{{ route('employees.search') }}"
                               data-duplicate-check-url="{{ route('employees.check_duplicate') }}"
                               data-exclude-employee-id="{{ $isEdit ? $editEmployee->employee_id : '' }}"
                               value="{{ $val('full_name_ar') }}" placeholder="الاسم الكامل"
                               @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('full_name_ar')])>
                        <p id="full_name_duplicate_warning" data-duplicate-warning="1" class="hidden mt-1 text-2xs font-bold text-amber-700 items-center gap-1" role="alert">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span>هذا الاسم مسجل مسبقاً في قاعدة البيانات.</span>
                        </p>
                        <div id="full_name_suggestions"
                             class="hidden absolute top-full right-0 left-0 mt-1 z-30 bg-white border border-slate-200 rounded-md shadow-md max-h-56 overflow-y-auto divide-y divide-slate-100 text-xs"
                             role="listbox"
                             aria-label="الأسماء المسجلة في النظام"></div>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">الجنس <span class="text-rose-600">*</span></label>
                        <select id="gender" name="gender" required @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('gender')])>
                            <option value="male" @selected($val('gender', 'male') === 'male')>ذكر</option>
                            <option value="female" @selected($val('gender') === 'female')>أنثى</option>
                        </select>
                    </div>

                    <div id="employee-number-field-wrapper">
                        <label class="{{ $labelCls }}">الرقم الوظيفي <span class="text-rose-600">*</span></label>
                        <input type="text" id="employee_number_input" name="employee_number" maxlength="50" dir="ltr" value="{{ $val('employee_number') }}" placeholder="الرقم الوظيفي"
                               data-duplicate-check-url="{{ route('employees.check_duplicate') }}"
                               data-exclude-employee-id="{{ $isEdit ? $editEmployee->employee_id : '' }}"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employee_number')])>
                        <p id="employee_number_duplicate_warning" data-duplicate-warning="1" class="hidden mt-1 text-2xs font-bold text-amber-700 items-center gap-1" role="alert">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span>هذا الرقم الوظيفي مسجل مسبقاً في قاعدة البيانات.</span>
                        </p>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">الرقم الوطني</label>
                        <input type="text" id="national_id" name="national_id" maxlength="50" inputmode="numeric" dir="ltr" value="{{ $val('national_id') }}" placeholder="رقم البطاقة الشخصية"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('national_id')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">تاريخ الميلاد</label>
                        <x-iso-date id="date_of_birth" name="date_of_birth" min="1925-01-01" :max="date('Y-m-d')" :value="$val('date_of_birth')" :inputClass="$inputCls" :hasError="$errors->has('date_of_birth')" />
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-1 mb-1">
                            <label for="birth_governorate_id" class="{{ $labelCls }} mb-0">محافظة الميلاد</label>
                            @if(\App\Models\AppUser::canCurrent('master_data.create'))
                                <button type="button"
                                        onclick="openQuickAdd('governorate', 'birth_governorate_id', 'اسم المحافظة الجديدة:', 'إضافة محافظة')"
                                        class="text-2xs font-bold text-primary hover:underline cursor-pointer">+ إضافة</button>
                            @endif
                        </div>
                        <select id="birth_governorate_id" name="birth_governorate_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('birth_governorate_id')])>
                            <option value="">-- اختر المحافظة --</option>
                            @foreach($governorates ?? [] as $gov)
                                <option value="{{ $gov->governorate_id }}" @selected((string) $val('birth_governorate_id') === (string) $gov->governorate_id)>{{ $gov->name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">محل الميلاد (تفصيل)</label>
                        <input type="text" id="place_of_birth" name="place_of_birth" maxlength="120" value="{{ $val('place_of_birth') }}" placeholder="المديرية / المدينة / دولة أخرى"
                               @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('place_of_birth')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">رقم الهاتف</label>
                        <input type="tel" id="phone_number" name="phone_number" maxlength="40" inputmode="tel" dir="ltr" autocomplete="tel" value="{{ $val('phone_number') }}" placeholder="77xxxxxxx"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('phone_number')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">البريد الإلكتروني</label>
                        <input type="email" id="email" name="email" maxlength="180" dir="ltr" autocomplete="email" value="{{ $val('email') }}" placeholder="name@ibbuniv.edu.ye"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('email')])>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="{{ $labelCls }}">العنوان</label>
                        <input type="text" id="address" name="address" maxlength="255" value="{{ $val('address') }}" placeholder="عنوان السكن الحالي"
                               @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('address')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">تاريخ التعيين أول مرة</label>
                        <x-iso-date id="first_appointment_date" name="first_appointment_date" min="1950-01-01" :value="$val('first_appointment_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('first_appointment_date')" />
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-1 mb-1">
                            <label for="appointing_authority_id" class="{{ $labelCls }} mb-0">جهة التعيين</label>
                            @if(\App\Models\AppUser::canCurrent('master_data.create'))
                                <button type="button"
                                        onclick="openQuickAdd('appointing_authority', 'appointing_authority_id', 'اسم جهة التعيين الجديدة:', 'إضافة جهة تعيين')"
                                        class="text-2xs font-bold text-primary hover:underline cursor-pointer">+ إضافة</button>
                            @endif
                        </div>
                        <select id="appointing_authority_id" name="appointing_authority_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('appointing_authority_id')])>
                            <option value="">-- اختر الجهة --</option>
                            @foreach($appointingAuthorities ?? [] as $auth)
                                <option value="{{ $auth->appointing_authority_id }}" @selected((string) $val('appointing_authority_id') === (string) $auth->appointing_authority_id)>{{ $auth->name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">التخصص الدقيق</label>
                        <select id="exact_specialization_id" name="exact_specialization_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('exact_specialization_id')])>
                            <option value="">-- اختر التخصص --</option>
                            @foreach($specializations as $sp)
                                <option value="{{ $sp->specialization_id }}" @selected((string) $val('exact_specialization_id') === (string) $sp->specialization_id)>{{ $sp->specialization_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">المؤهل عند التعيين</label>
                        <select id="appointment_qual_level_id" name="appointment_qual_level_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('appointment_qual_level_id')])>
                            <option value="">-- اختر المؤهل --</option>
                            @php
                                $spOrdered = $qualLevels->filter(fn ($ql) => $ql->level_order !== null)->values();
                                $spUnordered = $qualLevels->filter(fn ($ql) => $ql->level_order === null)->values();
                            @endphp
                            @if($spOrdered->isNotEmpty())
                                <optgroup label="مؤهلات جامعية وأكاديمية" data-track-group="ordered">
                                    @foreach($spOrdered as $ql)
                                        <option value="{{ $ql->qualification_level_id }}"
                                                data-track="{{ $ql->applicable_track }}"
                                                data-level-order="{{ $ql->level_order }}"
                                                @selected((string) $val('appointment_qual_level_id') === (string) $ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if($spUnordered->isNotEmpty())
                                <optgroup label="مؤهلات عامة / إدارية" data-track-group="administrative">
                                    @foreach($spUnordered as $ql)
                                        <option value="{{ $ql->qualification_level_id }}"
                                                data-track="{{ $ql->applicable_track }}"
                                                data-level-order=""
                                                @selected((string) $val('appointment_qual_level_id') === (string) $ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="{{ $labelCls }}">الصورة الشخصية <span class="text-slate-400 font-normal">(JPG / PNG حتى 10MB)</span></label>
                        <div class="flex items-center gap-2.5">
                            <div id="photo-preview-box" class="w-10 h-10 rounded-md border border-slate-200 bg-slate-50 overflow-hidden shrink-0 flex items-center justify-center">
                                @if(!empty($editEmployee?->photoDocument?->currentVersion))
                                    <img id="photo-preview-img" src="{{ route('archive.preview', $editEmployee->photoDocument->currentVersion->document_version_id) }}" class="w-full h-full object-cover" alt="">
                                @else
                                    <img id="photo-preview-img" src="" class="w-full h-full object-cover hidden" alt="">
                                    <i id="photo-preview-icon" class="fa-solid fa-user text-slate-300 text-sm"></i>
                                @endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <input type="file" id="photo_file" name="photo_file" accept="image/jpeg,image/png"
                                       onchange="const f=this.files&&this.files[0];const img=document.getElementById('photo-preview-img');const ic=document.getElementById('photo-preview-icon');const st=document.getElementById('photo-selected-status');if(f){const r=new FileReader();r.onload=e=>{if(img){img.src=e.target.result;img.classList.remove('hidden');}if(ic){ic.classList.add('hidden');}};r.readAsDataURL(f);if(st){st.textContent='تم اختيار الصورة: '+f.name+' — اضغط حفظ لتطبيقها';st.classList.remove('hidden');}}else if(st){st.classList.add('hidden');}"
                                       @class(['w-full bg-white border border-slate-300 rounded-md px-2 py-1 text-2xs text-slate-700 file:py-0.5 file:px-2.5 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded file:font-bold hover:file:bg-slate-200', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('photo_file')])>
                                <p id="photo-selected-status" class="hidden mt-1 text-2xs font-bold text-emerald-700 truncate"></p>
                                @error('photo_file')
                                    <p class="mt-1 text-2xs font-bold text-rose-600">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>
                @if($canUseStaffOcr ?? false)
                    <div class="bg-slate-50 border-t border-slate-200 px-3.5 py-2 flex flex-wrap items-center justify-between gap-2" data-ocr-box="personal">
                        <div class="flex items-center gap-2">
                            <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="personal">
                            <button type="button" data-ocr-trigger="personal"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-compact font-bold bg-white text-primary hover:bg-slate-100 border border-slate-300 transition cursor-pointer">
                                <i class="fa-solid fa-id-card text-2xs"></i>
                                <span>تعبئة من الهوية</span>
                            </button>
                            <span class="text-2xs text-slate-400">قراءة تلقائية</span>
                        </div>
                        <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="personal"></div>
                    </div>
                @endif
            </div>
            </div>
