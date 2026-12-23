            {{-- التبويب 1: الشخصية --}}
            <div data-step-pane="personal" class="space-y-3">
            {{-- القسم 1: البيانات الشخصية والأساسية --}}
            <div class="{{ $cardCls }}">
                <div class="{{ $cardHeaderCls }}">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-user text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">1. البيانات الشخصية والأساسية</h2>
                    </div>
                    <span class="text-xs text-slate-500">الحقول المشتركة لجميع أنواع الكوادر</span>
                </div>
                <div class="p-3 sm:p-3.5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="sm:col-span-2 relative" id="full_name_field_wrapper">
                        <label for="full_name_ar" class="{{ $labelCls }}">الاسم <span class="text-rose-600">*</span></label>
                        <input type="text" id="full_name_ar" name="full_name_ar" required maxlength="250" autocomplete="off"
                               data-name-search-url="{{ route('employees.search') }}"
                               data-exclude-employee-id="{{ $isEdit ? $editEmployee->employee_id : '' }}"
                               value="{{ $val('full_name_ar') }}" placeholder="الاسم الرباعي واللقب (اضغط Enter للتحقق)"
                               @class([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('full_name_ar')])>
                        <div id="full_name_suggestions"
                             class="hidden absolute top-full right-0 left-0 mt-1 z-30 bg-white border border-slate-200 rounded-lg shadow-md max-h-56 overflow-y-auto divide-y divide-slate-100 text-xs"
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
                        <input type="text" id="employee_number_input" name="employee_number" maxlength="50" dir="ltr" value="{{ $val('employee_number') }}" placeholder="أدخل الرقم الوظيفي الرسمي"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employee_number')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">الرقم الوطني</label>
                        <input type="text" id="national_id" name="national_id" maxlength="50" inputmode="numeric" dir="ltr" value="{{ $val('national_id') }}" placeholder="رقم البطاقة الشخصية"
                               @class([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('national_id')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">تاريخ الميلاد <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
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
                        <label class="{{ $labelCls }}">محل الميلاد <span class="text-2xs font-normal text-slate-400">(المديرية / المدينة / دولة أخرى)</span></label>
                        <input type="text" id="place_of_birth" name="place_of_birth" maxlength="120" value="{{ $val('place_of_birth') }}" placeholder="تفصيل اختياري"
                               @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('place_of_birth')])>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">رقم التليفون</label>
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
                        <label class="{{ $labelCls }}">تاريخ التعيين بالوظيفة لأول مرة <span class="text-2xs font-normal text-slate-400">(سنة-شهر-يوم)</span></label>
                        <x-iso-date id="first_appointment_date" name="first_appointment_date" min="1950-01-01" :value="$val('first_appointment_date', $isEdit ? '' : date('Y-m-d'))" :inputClass="$inputCls" :hasError="$errors->has('first_appointment_date')" />
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-1 mb-1">
                            <label for="appointing_authority_id" class="{{ $labelCls }} mb-0">الجهة المعين بها</label>
                            @if(\App\Models\AppUser::canCurrent('master_data.create'))
                                <button type="button"
                                        onclick="openQuickAdd('appointing_authority', 'appointing_authority_id', 'اسم جهة التعيين الجديدة:', 'إضافة جهة تعيين')"
                                        class="text-2xs font-bold text-primary hover:underline cursor-pointer">+ إضافة</button>
                            @endif
                        </div>
                        <select id="appointing_authority_id" name="appointing_authority_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('appointing_authority_id')])>
                            <option value="">-- اختر الجهة المعين بها --</option>
                            @foreach($appointingAuthorities ?? [] as $auth)
                                <option value="{{ $auth->appointing_authority_id }}" @selected((string) $val('appointing_authority_id') === (string) $auth->appointing_authority_id)>{{ $auth->name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">التخصص الدقيق</label>
                        <select id="exact_specialization_id" name="exact_specialization_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('exact_specialization_id')])>
                            <option value="">-- اختر التخصص الدقيق --</option>
                            @foreach($specializations as $sp)
                                <option value="{{ $sp->specialization_id }}" @selected((string) $val('exact_specialization_id') === (string) $sp->specialization_id)>{{ $sp->specialization_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="{{ $labelCls }}">المؤهل عند التعيين بالجامعة</label>
                        <select id="appointment_qual_level_id" name="appointment_qual_level_id" @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('appointment_qual_level_id')])>
                            <option value="">-- اختر المؤهل عند التعيين --</option>
                            @php
                                $spOrdered = $qualLevels->filter(fn ($ql) => $ql->level_order !== null)->values();
                                $spUnordered = $qualLevels->filter(fn ($ql) => $ql->level_order === null)->values();
                            @endphp
                            @if($spOrdered->isNotEmpty())
                                <optgroup label="مؤهلات جامعية وأكاديمية (متسلسلة)" data-track-group="ordered">
                                    @foreach($spOrdered as $ql)
                                        <option value="{{ $ql->qualification_level_id }}"
                                                data-track="{{ $ql->applicable_track }}"
                                                data-level-order="{{ $ql->level_order }}"
                                                @selected((string) $val('appointment_qual_level_id') === (string) $ql->qualification_level_id)>{{ $ql->level_name_ar }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                            @if($spUnordered->isNotEmpty())
                                <optgroup label="مؤهلات عامة / إدارية (غير متسلسلة)" data-track-group="administrative">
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

                    <div>
                        <label class="{{ $labelCls }}">الصورة الشخصية</label>
                        <input type="file" id="photo_file" name="photo_file" accept="image/jpeg,image/png,image/webp"
                               @class(['w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('photo_file')])>
                    </div>
                </div>
                @if($canUseStaffOcr ?? false)
                    <div class="bg-slate-50/80 border-t border-slate-200 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2" data-ocr-box="personal">
                        <div class="flex flex-wrap items-center gap-2">
                            <input type="file" accept=".pdf,image/*" class="hidden" data-ocr-file-input="personal">
                            <button type="button" data-ocr-trigger="personal"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/20 transition cursor-pointer">
                                <i class="fa-solid fa-id-card"></i>
                                <span>إدراج وثيقة الهوية / البطاقة الشخصية (AI)</span>
                            </button>
                            <x-hint icon="fa-solid fa-wand-magic-sparkles" text="يقرأ الوثيقة عبر خدمة الذكاء الاصطناعي ويملأ البيانات الشخصية ويُدرجها في ملف الكادر" />
                        </div>
                        <div class="hidden items-center gap-2 text-2xs font-bold" data-ocr-status="personal"></div>
                    </div>
                @endif
            </div>
            </div>
