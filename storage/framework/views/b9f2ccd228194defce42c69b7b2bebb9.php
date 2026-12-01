<?php $__env->startSection('title', 'جامعة إب - إضافة كادر جديد'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $selectedType = old('staff_type', 'academic');
    if (!in_array($selectedType, ['academic', 'administrative', 'dual', 'hourly'], true)) {
        $selectedType = 'academic';
    }

    $canApproveDirect = (bool) (session('logged_is_super_admin')
        ?? (in_array('SUPER_ADMIN', session('logged_role_codes', []), true) || session('logged_role_code') === 'SUPER_ADMIN'));
    $defaultApproval = $canApproveDirect ? 'approved' : 'pending';

    $inputCls = 'w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm text-slate-800 focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none transition';
    $labelCls = 'block text-xs font-bold text-slate-700 mb-1';
    $cardCls = 'bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden';
    $cardHeaderCls = 'bg-slate-50/90 border-b border-slate-200 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2';

    $oldRanks = old('rank_histories', [[]]);
    if (!is_array($oldRanks) || empty($oldRanks)) { $oldRanks = [[]]; }

    $oldGrades = old('grade_histories', [[]]);
    if (!is_array($oldGrades) || empty($oldGrades)) { $oldGrades = [[]]; }

    $oldQuals = old('qualifications', [[]]);
    if (!is_array($oldQuals) || empty($oldQuals)) { $oldQuals = [[]]; }

    $oldDocs = old('documents', [[]]);
    if (!is_array($oldDocs) || empty($oldDocs)) { $oldDocs = [[]]; }
?>

<div class="w-full max-w-[1440px] mx-auto flex-1 flex flex-col min-h-0">
    <form id="main-staff-form" method="POST" action="<?php echo e(route('employees.store')); ?>" enctype="multipart/form-data"
          class="bg-slate-50/50 border border-slate-200 rounded-xl shadow-xs flex-1 flex flex-col min-h-0 overflow-hidden">
        <?php echo csrf_field(); ?>

        
        <?php
            $createStepTabs = [
                'personal' => ['label' => 'الشخصية', 'icon' => 'fa-user'],
                'employment' => ['label' => 'الوظيفية', 'icon' => 'fa-building'],
                'specialty' => ['label' => 'التخصصية', 'icon' => 'fa-award'],
                'qualifications' => ['label' => 'المؤهلات', 'icon' => 'fa-graduation-cap'],
                'payroll' => ['label' => 'المالية', 'icon' => 'fa-money-check-dollar'],
                'documents' => ['label' => 'الوثائق', 'icon' => 'fa-folder-open'],
            ];
        ?>
        <div class="bg-white border-b border-slate-200 px-3 sm:px-4 py-2 flex flex-wrap items-center justify-between gap-2 shrink-0 select-none">
            <div id="create-step-tabs" class="flex flex-wrap items-center gap-1.5" role="tablist">
                <?php $__currentLoopData = $createStepTabs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tabKey => $tabMeta): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <button type="button"
                            data-step-tab="<?php echo e($tabKey); ?>"
                            onclick="switchCreateTab('<?php echo e($tabKey); ?>')"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 cursor-pointer <?php echo e($loop->first ? 'bg-primary text-white shadow-2xs' : 'bg-slate-100/80 text-slate-600 hover:bg-slate-200/70'); ?>">
                        <i class="fa-solid <?php echo e($tabMeta['icon']); ?> text-[11px]"></i>
                        <span><?php echo e($tabMeta['label']); ?></span>
                    </button>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <div class="inline-flex flex-wrap items-center gap-1 bg-slate-50 border border-slate-200 rounded-lg p-1" role="radiogroup" aria-label="نوع الكادر">
                    <?php $__currentLoopData = ['academic' => 'أكاديمي', 'administrative' => 'إداري', 'dual' => 'مزدوج', 'hourly' => 'متعاقد']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $typeKey => $typeLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php $isTypeSelected = ($selectedType === $typeKey); ?>
                        <label data-type-card="<?php echo e($typeKey); ?>"
                               class="cursor-pointer rounded-md border px-2 py-1 text-xs font-bold flex items-center gap-1.5 transition select-none <?php echo e($isTypeSelected ? 'bg-white text-primary border-primary/40 shadow-2xs' : 'text-slate-600 border-transparent hover:text-slate-900'); ?>">
                            <input type="radio"
                                   name="staff_type"
                                   value="<?php echo e($typeKey); ?>"
                                   <?php if($isTypeSelected): echo 'checked'; endif; ?>
                                   onchange="handleStaffTypeChange(this.value)"
                                   class="w-3.5 h-3.5 accent-[#0a6168] cursor-pointer">
                            <span><?php echo e($typeLabel); ?></span>
                        </label>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>

                <button type="submit" id="btn-save-staff"
                        title="حفظ ملف الكادر"
                        aria-label="حفظ ملف الكادر"
                        class="w-9 h-9 bg-primary hover:bg-primary-dark text-white rounded-lg transition flex items-center justify-center shadow-2xs cursor-pointer shrink-0">
                    <i class="fa-solid fa-floppy-disk text-sm"></i>
                </button>
            </div>
        </div>

        <div id="create-form-scroll-body" class="flex-1 overflow-y-auto p-3.5 sm:p-4 space-y-4">
            
            <div id="global-validation-alert" class="<?php if(!$errors->any()): ?> hidden <?php endif; ?> bg-rose-50 border border-rose-300 text-rose-900 rounded-xl px-4 py-3 text-xs space-y-1.5 shadow-xs transition-all">
                <div class="font-extrabold flex items-center justify-between text-sm text-rose-800 border-b border-rose-200/80 pb-2">
                    <span class="flex items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation text-rose-600"></i>
                        <span>تنبيه: يرجى مراجعة وتصحيح الحقول المحددة باللون الأحمر أدناه قبل الحفظ</span>
                    </span>
                    <span class="text-2xs bg-rose-200/80 text-rose-900 px-2 py-0.5 rounded-full font-bold">الحفظ متوقف</span>
                </div>
                <ul id="global-validation-errors-list" class="list-disc list-inside space-y-1 pr-1 font-medium text-slate-800">
                    <?php if($errors->any()): ?>
                        <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $err): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li><?php echo e($err); ?></li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    <?php endif; ?>
                </ul>
            </div>

            
            <div data-step-pane="personal" class="space-y-4">
            
            <div class="<?php echo e($cardCls); ?>">
                <div class="<?php echo e($cardHeaderCls); ?>">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-user text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">1. البيانات الشخصية والأساسية</h2>
                    </div>
                    <span class="text-xs text-slate-500">الحقول المشتركة لجميع أنواع الكوادر</span>
                </div>
                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <div class="sm:col-span-2">
                        <label class="<?php echo e($labelCls); ?>">الاسم الكامل <span class="text-rose-600">*</span></label>
                        <input type="text" id="full_name_ar" name="full_name_ar" required maxlength="250" autocomplete="name" value="<?php echo e(old('full_name_ar')); ?>" placeholder="الاسم الرباعي واللقب"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('full_name_ar')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">الجنس <span class="text-rose-600">*</span></label>
                        <select id="gender" name="gender" required class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('gender')]); ?>">
                            <option value="male" <?php if(old('gender', 'male') === 'male'): echo 'selected'; endif; ?>>ذكر</option>
                            <option value="female" <?php if(old('gender') === 'female'): echo 'selected'; endif; ?>>أنثى</option>
                        </select>
                    </div>

                    <div id="employee-number-field-wrapper">
                        <label class="<?php echo e($labelCls); ?>">الرقم الوظيفي</label>
                        <input type="text" id="employee_number_input" name="employee_number" maxlength="50" dir="ltr" value="<?php echo e(old('employee_number')); ?>" placeholder="يُولّد تلقائياً إن تُرك فارغاً"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employee_number')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">الرقم الوطني</label>
                        <input type="text" id="national_id" name="national_id" maxlength="50" inputmode="numeric" dir="ltr" value="<?php echo e(old('national_id')); ?>" placeholder="رقم البطاقة الشخصية"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('national_id')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">تاريخ الميلاد</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e(old('date_of_birth')); ?>"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('date_of_birth')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">محل الميلاد</label>
                        <input type="text" id="place_of_birth" name="place_of_birth" maxlength="180" value="<?php echo e(old('place_of_birth')); ?>" placeholder="المحافظة / المدينة"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('place_of_birth')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">رقم الهاتف</label>
                        <input type="tel" id="phone_number" name="phone_number" maxlength="40" inputmode="tel" dir="ltr" autocomplete="tel" value="<?php echo e(old('phone_number')); ?>" placeholder="77xxxxxxx"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('phone_number')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">البريد الإلكتروني</label>
                        <input type="email" id="email" name="email" maxlength="180" dir="ltr" autocomplete="email" value="<?php echo e(old('email')); ?>" placeholder="name@ibbuniv.edu.ye"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('email')]); ?>">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="<?php echo e($labelCls); ?>">العنوان</label>
                        <input type="text" id="address" name="address" maxlength="255" value="<?php echo e(old('address')); ?>" placeholder="عنوان السكن الحالي"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('address')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">تاريخ التعيين الأول</label>
                        <input type="date" id="first_appointment_date" name="first_appointment_date" value="<?php echo e(old('first_appointment_date')); ?>"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('first_appointment_date')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">جهة التعيين الأولى</label>
                        <input type="text" id="initial_appointing_entity" name="initial_appointing_entity" maxlength="220" value="<?php echo e(old('initial_appointing_entity')); ?>" placeholder="مثال: جامعة إب / وزارة التعليم العالي"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('initial_appointing_entity')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">التخصص الدقيق</label>
                        <select id="exact_specialization_id" name="exact_specialization_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('exact_specialization_id')]); ?>">
                            <option value="">-- اختر التخصص الدقيق --</option>
                            <?php $__currentLoopData = $specializations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($sp->specialization_id); ?>" <?php if(old('exact_specialization_id') == $sp->specialization_id): echo 'selected'; endif; ?>><?php echo e($sp->specialization_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">المؤهل عند التعيين</label>
                        <select id="appointment_qual_level_id" name="appointment_qual_level_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('appointment_qual_level_id')]); ?>">
                            <option value="">-- اختر المؤهل عند التعيين --</option>
                            <?php $__currentLoopData = $qualLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ql): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($ql->qualification_level_id); ?>"
                                        data-level-code="<?php echo e($ql->level_code); ?>"
                                        data-level-order="<?php echo e($ql->level_order); ?>"
                                        <?php if(old('appointment_qual_level_id') == $ql->qualification_level_id): echo 'selected'; endif; ?>><?php echo e($ql->level_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">حالة الاعتماد</label>
                        <select id="approval_status" name="approval_status" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('approval_status')]); ?>">
                            <?php $__currentLoopData = \App\Support\StaffConstants::APPROVAL_STATUSES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $stKey => $stLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($stKey); ?>" <?php if(old('approval_status', $defaultApproval) === $stKey): echo 'selected'; endif; ?>><?php echo e($stLabel); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">الصورة الشخصية</label>
                        <input type="file" id="photo_file" name="photo_file" accept="image/jpeg,image/png,image/webp"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses(['w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('photo_file')]); ?>">
                    </div>

                    <div class="sm:col-span-2 lg:col-span-3">
                        <label class="<?php echo e($labelCls); ?>">ملاحظات عامة</label>
                        <input type="text" id="notes" name="notes" maxlength="2000" value="<?php echo e(old('notes')); ?>" placeholder="أي ملاحظات إضافية حول الملف"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('notes')]); ?>">
                    </div>
                </div>
            </div>
            </div>

            
            <div data-step-pane="employment" class="hidden space-y-4">
            
            <div class="<?php echo e($cardCls); ?>">
                <div class="<?php echo e($cardHeaderCls); ?>">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-sitemap text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">2. الجهة المعين فيها والوضع الوظيفي</h2>
                    </div>
                    <span class="text-xs text-slate-500">ربط الكادر بالكلية أو الوحدة الإدارية وحالته الوظيفية</span>
                </div>
                <div class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <div>
                        <label class="<?php echo e($labelCls); ?>">الجهة / الكلية / المركز</label>
                        <select id="create_faculty_select" onchange="filterCreateDeptSelect();"
                                class="<?php echo e($inputCls); ?> font-bold">
                            <option value="">-- جميع الجهات العليا --</option>
                            <?php $__currentLoopData = $colleges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($col->organizational_unit_id); ?>"><?php echo e($col->unit_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">القسم / الوحدة التنظيمية</label>
                        <select id="create_dept_select" name="organizational_unit_id"
                                class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('organizational_unit_id')]); ?>">
                            <option value="">-- اختر الوحدة التنظيمية --</option>
                            <?php $__currentLoopData = $colleges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($col->organizational_unit_id); ?>"
                                        data-parent="<?php echo e($col->organizational_unit_id); ?>"
                                        <?php if(old('organizational_unit_id') == $col->organizational_unit_id): echo 'selected'; endif; ?>>
                                    <?php echo e($col->unit_name_ar); ?> (عام)
                                </option>
                                <?php $__currentLoopData = $col->children; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dept): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($dept->organizational_unit_id); ?>"
                                            data-parent="<?php echo e($col->organizational_unit_id); ?>"
                                            <?php if(old('organizational_unit_id') == $dept->organizational_unit_id): echo 'selected'; endif; ?>>
                                        <?php echo e($col->unit_name_ar); ?> — <?php echo e($dept->unit_name_ar); ?>

                                    </option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">تاريخ التسكين بالوحدة</label>
                        <input type="date" id="unit_start_date" name="unit_start_date" value="<?php echo e(old('unit_start_date')); ?>"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('unit_start_date')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">الحالة الوظيفية</label>
                        <select id="employment_status_id" name="employment_status_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employment_status_id')]); ?>">
                            <option value="">-- اختر الحالة الوظيفية --</option>
                            <?php $__currentLoopData = $employmentStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $st): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($st->employment_status_id); ?>" <?php if(old('employment_status_id') == $st->employment_status_id): echo 'selected'; endif; ?>><?php echo e($st->status_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">المسمى الوظيفي</label>
                        <select id="job_title_id" name="job_title_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('job_title_id')]); ?>">
                            <option value="">-- اختر المسمى الوظيفي --</option>
                            <?php $__currentLoopData = $jobTitles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($jt->job_title_id); ?>" <?php if(old('job_title_id') == $jt->job_title_id): echo 'selected'; endif; ?>><?php echo e($jt->title_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">المنصب الإداري / القيادي</label>
                        <select id="job_position_id" name="job_position_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('job_position_id')]); ?>">
                            <option value="">-- بدون منصب إداري --</option>
                            <?php $__currentLoopData = $jobPositions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($jp->job_position_id); ?>" <?php if(old('job_position_id') == $jp->job_position_id): echo 'selected'; endif; ?>><?php echo e($jp->position_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">تاريخ المباشرة / التعيين</label>
                        <input type="date" id="start_date" name="start_date" value="<?php echo e(old('start_date')); ?>"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('start_date')]); ?>">
                    </div>

                    <div>
                        <label class="<?php echo e($labelCls); ?>">رقم قرار التعيين</label>
                        <input type="text" id="decision_number" name="decision_number" maxlength="100" dir="ltr" value="<?php echo e(old('decision_number')); ?>" placeholder="مثال: 2026/145"
                               class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('decision_number')]); ?>">
                    </div>
                </div>
            </div>
            </div>

            
            <div data-step-pane="specialty" class="hidden space-y-4">
            
            <div class="<?php echo e($cardCls); ?>">
                <div class="<?php echo e($cardHeaderCls); ?>">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-sliders text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">3. التفاصيل التخصصية وسجل الرتب / الدرجات حسب نوع الكادر</h2>
                    </div>
                </div>

                <div class="p-4 space-y-4">
                    
                    <div id="panel-academic" class="subtype-panel bg-sky-50/50 border border-sky-200/80 rounded-xl p-4 space-y-4" data-staff-panel="academic">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-sky-900 font-extrabold text-xs">
                                <i class="fa-solid fa-graduation-cap text-sky-600"></i>
                                <span>بيانات المسار الأكاديمي وسجل الرتب العلمية</span>
                            </div>
                            <button type="button" onclick="addRepeaterRow('rank-histories-list', 'tpl-rank-history')"
                                    class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold transition flex items-center gap-1.5 cursor-pointer">
                                <i class="fa-solid fa-plus"></i>
                                <span>إضافة رتبة / ترقية علمية</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 items-end">
                            <div>
                                <label class="<?php echo e($labelCls); ?>">تاريخ التعيين الأكاديمي</label>
                                <input type="date" id="academic_appointment_date" name="academic_appointment_date" value="<?php echo e(old('academic_appointment_date')); ?>"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('academic_appointment_date')]); ?>">
                            </div>
                            <div class="pb-0.5">
                                <label class="inline-flex items-center gap-2.5 text-sm font-bold text-slate-700 cursor-pointer bg-white border border-slate-300 rounded-lg px-3.5 py-2 w-full">
                                    <input type="checkbox" name="is_department_head" value="1" <?php if(old('is_department_head')): echo 'checked'; endif; ?> class="rounded text-primary w-4 h-4">
                                    <span>رئيس قسم علمي</span>
                                </label>
                            </div>
                        </div>

                        <div id="rank-histories-list" class="space-y-2.5" data-next-index="<?php echo e(count($oldRanks)); ?>">
                            <?php $__currentLoopData = $oldRanks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rIdx => $rRow): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="repeater-row bg-white border border-sky-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                                    <div class="lg:col-span-4">
                                        <label class="<?php echo e($labelCls); ?>">الرتبة العلمية</label>
                                        <select name="rank_histories[<?php echo e($rIdx); ?>][academic_rank_id]" class="<?php echo e($inputCls); ?> font-bold rank-select" onchange="validateFormBusinessRules()">
                                            <option value="">-- اختر الرتبة العلمية --</option>
                                            <?php $__currentLoopData = $ranks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rk): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <option value="<?php echo e($rk->academic_rank_id); ?>"
                                                        data-rank-code="<?php echo e($rk->rank_code); ?>"
                                                        data-rank-order="<?php echo e($rk->rank_order); ?>"
                                                        <?php if(($rRow['academic_rank_id'] ?? '') == $rk->academic_rank_id): echo 'selected'; endif; ?>><?php echo e($rk->rank_name_ar); ?></option>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </select>
                                    </div>
                                    <div class="lg:col-span-3">
                                        <label class="<?php echo e($labelCls); ?>">تاريخ الحصول / المباشرة</label>
                                        <input type="date" name="rank_histories[<?php echo e($rIdx); ?>][start_date]" value="<?php echo e($rRow['start_date'] ?? ''); ?>" class="<?php echo e($inputCls); ?> font-mono rank-start-date" onchange="validateFormBusinessRules()">
                                    </div>
                                    <div class="lg:col-span-3">
                                        <label class="<?php echo e($labelCls); ?>">تاريخ الانتهاء (إن وُجد)</label>
                                        <input type="date" name="rank_histories[<?php echo e($rIdx); ?>][end_date]" value="<?php echo e($rRow['end_date'] ?? ''); ?>" class="<?php echo e($inputCls); ?> font-mono rank-end-date" onchange="validateFormBusinessRules()">
                                    </div>
                                    <div class="lg:col-span-2 flex items-center justify-between gap-2 pb-1">
                                        <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                                            <input type="checkbox" name="rank_histories[<?php echo e($rIdx); ?>][is_current]" value="1" <?php if(!empty($rRow['is_current']) || count($oldRanks) === 1): echo 'checked'; endif; ?> class="rounded text-primary">
                                            <span>حالية</span>
                                        </label>
                                        <button type="button" onclick="removeRepeaterRow(this)" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 py-1 rounded hover:bg-rose-50 cursor-pointer" title="حذف السجل">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>

                    
                    <div id="panel-administrative" class="subtype-panel hidden bg-amber-50/50 border border-amber-200/80 rounded-xl p-4 space-y-4" data-staff-panel="administrative">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-amber-900 font-extrabold text-xs">
                                <i class="fa-solid fa-briefcase text-amber-600"></i>
                                <span>بيانات المسار الإداري وسجل الدرجات الوظيفية</span>
                            </div>
                            <button type="button" onclick="addRepeaterRow('grade-histories-list', 'tpl-grade-history')"
                                    class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition flex items-center gap-1.5 cursor-pointer">
                                <i class="fa-solid fa-plus"></i>
                                <span>إضافة درجة / ترقية وظيفية</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="<?php echo e($labelCls); ?>">تاريخ التعيين الإداري</label>
                                <input type="date" id="admin_appointment_date" name="admin_appointment_date" value="<?php echo e(old('admin_appointment_date')); ?>"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('admin_appointment_date')]); ?>">
                            </div>
                            <div>
                                <label class="<?php echo e($labelCls); ?>">نوع التعيين / العقد</label>
                                <select id="contract_type" name="contract_type" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_type')]); ?>">
                                    <option value="">-- اختر نوع التعيين --</option>
                                    <option value="تعيين ثابت" <?php if(old('contract_type') === 'تعيين ثابت'): echo 'selected'; endif; ?>>تعيين ثابت</option>
                                    <option value="دائم" <?php if(old('contract_type') === 'دائم'): echo 'selected'; endif; ?>>دائم</option>
                                    <option value="مؤقت" <?php if(old('contract_type') === 'مؤقت'): echo 'selected'; endif; ?>>مؤقت</option>
                                    <option value="انتداب" <?php if(old('contract_type') === 'انتداب'): echo 'selected'; endif; ?>>انتداب</option>
                                </select>
                            </div>
                        </div>

                        <div id="grade-histories-list" class="space-y-2.5" data-next-index="<?php echo e(count($oldGrades)); ?>">
                            <?php $__currentLoopData = $oldGrades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $gIdx => $gRow): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="repeater-row bg-white border border-amber-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                                    <div class="lg:col-span-4">
                                        <label class="<?php echo e($labelCls); ?>">الدرجة الوظيفية</label>
                                        <select name="grade_histories[<?php echo e($gIdx); ?>][job_grade_id]" class="<?php echo e($inputCls); ?> font-bold">
                                            <option value="">-- اختر الدرجة الوظيفية --</option>
                                            <?php $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $grd): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <option value="<?php echo e($grd->job_grade_id); ?>" <?php if(($gRow['job_grade_id'] ?? '') == $grd->job_grade_id): echo 'selected'; endif; ?>><?php echo e($grd->grade_name_ar); ?></option>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </select>
                                    </div>
                                    <div class="lg:col-span-3">
                                        <label class="<?php echo e($labelCls); ?>">تاريخ الاستحقاق</label>
                                        <input type="date" name="grade_histories[<?php echo e($gIdx); ?>][start_date]" value="<?php echo e($gRow['start_date'] ?? ''); ?>" class="<?php echo e($inputCls); ?> font-mono">
                                    </div>
                                    <div class="lg:col-span-3">
                                        <label class="<?php echo e($labelCls); ?>">تاريخ الانتهاء (إن وُجد)</label>
                                        <input type="date" name="grade_histories[<?php echo e($gIdx); ?>][end_date]" value="<?php echo e($gRow['end_date'] ?? ''); ?>" class="<?php echo e($inputCls); ?> font-mono">
                                    </div>
                                    <div class="lg:col-span-2 flex items-center justify-between gap-2 pb-1">
                                        <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                                            <input type="checkbox" name="grade_histories[<?php echo e($gIdx); ?>][is_current]" value="1" <?php if(!empty($gRow['is_current']) || count($oldGrades) === 1): echo 'checked'; endif; ?> class="rounded text-primary">
                                            <span>حالية</span>
                                        </label>
                                        <button type="button" onclick="removeRepeaterRow(this)" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 py-1 rounded hover:bg-rose-50 cursor-pointer" title="حذف السجل">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>

                    
                    <div id="panel-hourly" class="subtype-panel hidden bg-emerald-50/50 border border-emerald-200/80 rounded-xl p-4" data-staff-panel="hourly">
                        <div class="flex items-center gap-2 mb-3 text-emerald-900 font-extrabold text-xs">
                            <i class="fa-solid fa-file-signature text-emerald-600"></i>
                            <span>بيانات التعاقد والأجر</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <div>
                                <label class="<?php echo e($labelCls); ?>">تاريخ التعاقد الأول</label>
                                <input type="date" id="first_contract_date" name="first_contract_date" value="<?php echo e(old('first_contract_date')); ?>"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('first_contract_date')]); ?>">
                            </div>
                            <div>
                                <label class="<?php echo e($labelCls); ?>">تصنيف الوظيفة</label>
                                <select id="job_classification" name="job_classification" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('job_classification')]); ?>">
                                    <option value="">-- اختر التصنيف --</option>
                                    <option value="أكاديمي" <?php if(old('job_classification') === 'أكاديمي'): echo 'selected'; endif; ?>>أكاديمي</option>
                                    <option value="إداري" <?php if(old('job_classification') === 'إداري'): echo 'selected'; endif; ?>>إداري</option>
                                    <option value="فني" <?php if(old('job_classification') === 'فني'): echo 'selected'; endif; ?>>فني</option>
                                </select>
                            </div>
                            <div>
                                <label class="<?php echo e($labelCls); ?>">رقم العقد</label>
                                <input type="text" id="contract_number" name="contract_number" maxlength="60" dir="ltr" value="<?php echo e(old('contract_number')); ?>" placeholder="تلقائي إن تُرك فارغاً"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_number')]); ?>">
                            </div>
                            <div>
                                <label class="<?php echo e($labelCls); ?>">نظام الأجر</label>
                                <select id="wage_system" name="wage_system" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('wage_system')]); ?>">
                                    <option value="hourly" <?php if(old('wage_system', 'hourly') === 'hourly'): echo 'selected'; endif; ?>>بالساعة</option>
                                    <option value="monthly" <?php if(old('wage_system') === 'monthly'): echo 'selected'; endif; ?>>شهري</option>
                                </select>
                            </div>
                            <div>
                                <label class="<?php echo e($labelCls); ?>">الأجر المعتمد</label>
                                <input type="number" id="approved_wage" step="0.01" min="0" name="approved_wage" dir="ltr" value="<?php echo e(old('approved_wage')); ?>" placeholder="0.00"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('approved_wage')]); ?>">
                            </div>
                            <div>
                                <label class="<?php echo e($labelCls); ?>">الساعات الأسبوعية</label>
                                <input type="number" id="weekly_hours" min="1" max="168" name="weekly_hours" dir="ltr" value="<?php echo e(old('weekly_hours')); ?>" placeholder="مثال: 12"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('weekly_hours')]); ?>">
                            </div>
                            <div>
                                <label class="<?php echo e($labelCls); ?>">تاريخ بدء العقد</label>
                                <input type="date" id="contract_start_date" name="contract_start_date" value="<?php echo e(old('contract_start_date')); ?>"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_start_date')]); ?>">
                            </div>
                            <div>
                                <label class="<?php echo e($labelCls); ?>">تاريخ انتهاء العقد</label>
                                <input type="date" id="contract_end_date" name="contract_end_date" value="<?php echo e(old('contract_end_date')); ?>"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_end_date')]); ?>">
                            </div>
                            <div class="sm:col-span-2 lg:col-span-4">
                                <label class="<?php echo e($labelCls); ?>">ملاحظات العقد</label>
                                <input type="text" id="contract_notes" name="contract_notes" maxlength="1000" value="<?php echo e(old('contract_notes')); ?>" placeholder="تفاصيل إضافية حول العقد"
                                       class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('contract_notes')]); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </div>

            
            <div data-step-pane="qualifications" class="hidden space-y-4">
            
            <div class="<?php echo e($cardCls); ?>">
                <div class="<?php echo e($cardHeaderCls); ?>">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-award text-primary"></i>
                        <h2 class="text-sm font-extrabold text-slate-800">4. المؤهلات العلمية</h2>
                        <span class="text-xs text-slate-500">(يمكن إدراج أكثر من مؤهل)</span>
                    </div>
                    <button type="button" onclick="addRepeaterRow('qualifications-list', 'tpl-qualification')"
                            class="px-3 py-1.5 rounded-lg bg-primary/10 hover:bg-primary/20 text-primary text-xs font-bold transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-plus"></i>
                        <span>إضافة مؤهل آخر</span>
                    </button>
                </div>
                <div id="qualifications-list" class="p-4 space-y-3" data-next-index="<?php echo e(count($oldQuals)); ?>">
                    <?php $__currentLoopData = $oldQuals; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $qIdx => $qRow): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3.5 space-y-3">
                            <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-2">
                                <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                                    <input type="checkbox" name="qualifications[<?php echo e($qIdx); ?>][is_highest_qualification]" value="1"
                                           <?php if(!empty($qRow['is_highest_qualification']) || count($oldQuals) === 1): echo 'checked'; endif; ?> class="rounded text-primary">
                                    <span>أعلى مؤهل علمي</span>
                                </label>
                                <button type="button" onclick="removeRepeaterRow(this)" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 py-0.5 rounded hover:bg-rose-50 cursor-pointer">
                                    <i class="fa-solid fa-trash-can ml-1"></i>حذف
                                </button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">المستوى العلمي</label>
                                    <select name="qualifications[<?php echo e($qIdx); ?>][qualification_level_id]" class="<?php echo e($inputCls); ?> font-bold qual-level-select" onchange="validateFormBusinessRules()">
                                        <option value="">-- لم يُحدد --</option>
                                        <?php $__currentLoopData = $qualLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ql): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option value="<?php echo e($ql->qualification_level_id); ?>"
                                                    data-level-code="<?php echo e($ql->level_code); ?>"
                                                    data-level-order="<?php echo e($ql->level_order); ?>"
                                                    <?php if(($qRow['qualification_level_id'] ?? '') == $ql->qualification_level_id): echo 'selected'; endif; ?>><?php echo e($ql->level_name_ar); ?></option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">تخصص المؤهل</label>
                                    <select name="qualifications[<?php echo e($qIdx); ?>][specialization_id]" class="<?php echo e($inputCls); ?>">
                                        <option value="">-- مطابق للتخصص الدقيق --</option>
                                        <?php $__currentLoopData = $specializations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option value="<?php echo e($sp->specialization_id); ?>" <?php if(($qRow['specialization_id'] ?? '') == $sp->specialization_id): echo 'selected'; endif; ?>><?php echo e($sp->specialization_name_ar); ?></option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="<?php echo e($labelCls); ?>">مسمى الدرجة العلمية</label>
                                    <input type="text" name="qualifications[<?php echo e($qIdx); ?>][degree_title]" maxlength="200" value="<?php echo e($qRow['degree_title'] ?? ''); ?>" placeholder="مثال: دكتوراه في علوم الحاسوب" class="<?php echo e($inputCls); ?>">
                                </div>
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">الجامعة المانحة</label>
                                    <select name="qualifications[<?php echo e($qIdx); ?>][university_id]" class="<?php echo e($inputCls); ?>">
                                        <option value="">-- اختر الجامعة --</option>
                                        <?php $__currentLoopData = $universities; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $univ): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option value="<?php echo e($univ->university_id); ?>" <?php if(($qRow['university_id'] ?? '') == $univ->university_id): echo 'selected'; endif; ?>><?php echo e($univ->university_name_ar); ?></option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">دولة التخرج</label>
                                    <select name="qualifications[<?php echo e($qIdx); ?>][country_id]" class="<?php echo e($inputCls); ?>">
                                        <option value="">-- تلقائي حسب الجامعة --</option>
                                        <?php $__currentLoopData = $countries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ct): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                            <option value="<?php echo e($ct->country_id); ?>" <?php if(($qRow['country_id'] ?? '') == $ct->country_id): echo 'selected'; endif; ?>><?php echo e($ct->country_name_ar); ?></option>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    </select>
                                </div>
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">تاريخ التخرج</label>
                                    <input type="date" name="qualifications[<?php echo e($qIdx); ?>][graduation_date]" value="<?php echo e($qRow['graduation_date'] ?? ''); ?>" class="<?php echo e($inputCls); ?> font-mono qual-grad-date" onchange="validateFormBusinessRules()">
                                </div>
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">تاريخ المنح / المعادلة</label>
                                    <input type="date" name="qualifications[<?php echo e($qIdx); ?>][award_date]" value="<?php echo e($qRow['award_date'] ?? ''); ?>" class="<?php echo e($inputCls); ?> font-mono qual-award-date" onchange="validateFormBusinessRules()">
                                </div>
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">التقدير / المعدل</label>
                                    <input type="text" name="qualifications[<?php echo e($qIdx); ?>][grade_or_gpa]" maxlength="100" value="<?php echo e($qRow['grade_or_gpa'] ?? ''); ?>" placeholder="مثال: ممتاز / 3.85" class="<?php echo e($inputCls); ?>">
                                </div>
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">نظام الدراسة</label>
                                    <select name="qualifications[<?php echo e($qIdx); ?>][study_mode]" class="<?php echo e($inputCls); ?>">
                                        <option value="">-- غير محدد --</option>
                                        <option value="internal" <?php if(($qRow['study_mode'] ?? '') === 'internal'): echo 'selected'; endif; ?>>انتظام (داخلي)</option>
                                        <option value="external" <?php if(($qRow['study_mode'] ?? '') === 'external'): echo 'selected'; endif; ?>>انتساب / خارجي</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="<?php echo e($labelCls); ?>">حالة التحقق</label>
                                    <select name="qualifications[<?php echo e($qIdx); ?>][verification_status]" class="<?php echo e($inputCls); ?>">
                                        <option value="verified" <?php if(($qRow['verification_status'] ?? 'verified') === 'verified'): echo 'selected'; endif; ?>>موثق</option>
                                        <option value="pending" <?php if(($qRow['verification_status'] ?? '') === 'pending'): echo 'selected'; endif; ?>>قيد المراجعة</option>
                                        <option value="unknown" <?php if(($qRow['verification_status'] ?? '') === 'unknown'): echo 'selected'; endif; ?>>غير معروف</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
            </div>

            
            <div data-step-pane="payroll" class="hidden space-y-4">
                
                <div id="panel-payroll" class="<?php echo e($cardCls); ?>">
                    <div class="<?php echo e($cardHeaderCls); ?>">
                        <div class="flex items-center gap-2">
                            <i class="fa-solid fa-money-check-dollar text-primary"></i>
                            <h2 class="text-sm font-extrabold text-slate-800">5. بيانات كشف الراتب الأولي</h2>
                        </div>
                        <span class="text-xs text-slate-500">اختياري للكوادر الثابتة</span>
                    </div>
                    <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="<?php echo e($labelCls); ?>">شهر الكشف</label>
                            <input type="text" id="payroll_month" name="payroll_month" maxlength="20" dir="ltr" value="<?php echo e(old('payroll_month')); ?>" placeholder="<?php echo e(date('Y-m')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_month')]); ?>">
                        </div>

                        <div>
                            <label class="<?php echo e($labelCls); ?>">حالة الراتب</label>
                            <select id="payroll_status_id" name="payroll_status_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_status_id')]); ?>">
                                <option value="">-- اختر حالة الراتب --</option>
                                <?php $__currentLoopData = $payrollStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ps): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($ps->payroll_status_id); ?>" <?php if(old('payroll_status_id') == $ps->payroll_status_id): echo 'selected'; endif; ?>><?php echo e($ps->status_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>

                        <div>
                            <label class="<?php echo e($labelCls); ?>">المسمى في كشف الراتب</label>
                            <select id="payroll_job_title_id" name="payroll_job_title_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_job_title_id')]); ?>">
                                <option value="">-- مطابق للمسمى الوظيفي --</option>
                                <?php $__currentLoopData = $jobTitles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $jt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($jt->job_title_id); ?>" <?php if(old('payroll_job_title_id') == $jt->job_title_id): echo 'selected'; endif; ?>><?php echo e($jt->title_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>

                        <div>
                            <label class="<?php echo e($labelCls); ?>">الدرجة في كشف الراتب</label>
                            <select id="payroll_job_grade_id" name="payroll_job_grade_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_job_grade_id')]); ?>">
                                <option value="">-- مطابق للدرجة الوظيفية --</option>
                                <?php $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $grd): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($grd->job_grade_id); ?>" <?php if(old('payroll_job_grade_id') == $grd->job_grade_id): echo 'selected'; endif; ?>><?php echo e($grd->grade_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="<?php echo e($labelCls); ?>">ملاحظات كشف الراتب</label>
                            <input type="text" id="payroll_notes" name="payroll_notes" maxlength="1000" value="<?php echo e(old('payroll_notes')); ?>" placeholder="ملاحظات مالية أو إدارية"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('payroll_notes')]); ?>">
                        </div>
                    </div>
                </div>
            </div>

            
            <div data-step-pane="documents" class="hidden space-y-4">
                
                <div class="<?php echo e($cardCls); ?>">
                    <div class="<?php echo e($cardHeaderCls); ?>">
                        <div class="flex items-center gap-2">
                            <i class="fa-solid fa-folder-open text-primary"></i>
                            <h2 class="text-sm font-extrabold text-slate-800">6. الأرشيف والوثائق المرفقة</h2>
                        </div>
                        <button type="button" onclick="addRepeaterRow('documents-list', 'tpl-document')"
                                class="px-3 py-1.5 rounded-lg bg-primary/10 hover:bg-primary/20 text-primary text-xs font-bold transition flex items-center gap-1.5 cursor-pointer">
                            <i class="fa-solid fa-plus"></i>
                            <span>إضافة وثيقة أخرى</span>
                        </button>
                    </div>
                    <div id="documents-list" class="p-4 space-y-3" data-next-index="<?php echo e(count($oldDocs)); ?>">
                        <?php $__currentLoopData = $oldDocs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dIdx => $dRow): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-slate-600">وثيقة مرفقة</span>
                                    <button type="button" onclick="removeRepeaterRow(this)" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 py-0.5 rounded hover:bg-rose-50 cursor-pointer">
                                        <i class="fa-solid fa-trash-can ml-1"></i>حذف
                                    </button>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="<?php echo e($labelCls); ?>">نوع الوثيقة</label>
                                        <select name="documents[<?php echo e($dIdx); ?>][document_type_id]" class="<?php echo e($inputCls); ?>">
                                            <option value="">-- اختر نوع الوثيقة --</option>
                                            <?php $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <option value="<?php echo e($dt->document_type_id); ?>" <?php if(($dRow['document_type_id'] ?? '') == $dt->document_type_id): echo 'selected'; endif; ?>><?php echo e($dt->type_name_ar); ?></option>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="<?php echo e($labelCls); ?>">عنوان الوثيقة</label>
                                        <input type="text" name="documents[<?php echo e($dIdx); ?>][document_title]" maxlength="250" value="<?php echo e($dRow['document_title'] ?? ''); ?>" placeholder="مثال: قرار التعيين / الشهادة" class="<?php echo e($inputCls); ?>">
                                    </div>
                                    <div>
                                        <label class="<?php echo e($labelCls); ?>">رقم المرجع / الربط</label>
                                        <input type="text" name="documents[<?php echo e($dIdx); ?>][auto_link_number]" maxlength="100" dir="ltr" value="<?php echo e($dRow['auto_link_number'] ?? ''); ?>" placeholder="رقم القرار أو العقد" class="<?php echo e($inputCls); ?> font-mono">
                                    </div>
                                    <div>
                                        <label class="<?php echo e($labelCls); ?>">ملف الوثيقة (PDF / صورة)</label>
                                        <input type="file" name="documents[<?php echo e($dIdx); ?>][document_file]" accept=".pdf,image/jpeg,image/png"
                                               class="w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200">
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>
            </div>
        </div>

        
        <div class="bg-white border-t border-slate-200 px-4 py-2.5 flex items-center justify-between gap-3 shrink-0 select-none">
            <button type="button" id="btn-step-prev" onclick="prevCreateTab()"
                    class="px-4 py-1.5 rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 text-xs font-bold transition flex items-center gap-1.5 cursor-pointer disabled:opacity-40 disabled:pointer-events-none">
                <i class="fa-solid fa-arrow-right"></i>
                <span>السابق</span>
            </button>

            <span id="create-step-progress" class="text-xs font-bold text-slate-500">الخطوة 1 من 6</span>

            <button type="button" id="btn-step-next" onclick="nextCreateTab()"
                    class="px-4 py-1.5 rounded-lg bg-primary hover:bg-primary-dark text-white text-xs font-bold transition flex items-center gap-1.5 shadow-2xs cursor-pointer">
                <span>التالي</span>
                <i class="fa-solid fa-arrow-left"></i>
            </button>
        </div>
    </form>
</div>


<template id="tpl-rank-history">
    <div class="repeater-row bg-white border border-sky-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
        <div class="lg:col-span-4">
            <label class="<?php echo e($labelCls); ?>">الرتبة العلمية</label>
            <select name="rank_histories[__INDEX__][academic_rank_id]" class="<?php echo e($inputCls); ?> font-bold rank-select" onchange="validateFormBusinessRules()">
                <option value="">-- اختر الرتبة العلمية --</option>
                <?php $__currentLoopData = $ranks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rk): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($rk->academic_rank_id); ?>"
                            data-rank-code="<?php echo e($rk->rank_code); ?>"
                            data-rank-order="<?php echo e($rk->rank_order); ?>"><?php echo e($rk->rank_name_ar); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>
        <div class="lg:col-span-3">
            <label class="<?php echo e($labelCls); ?>">تاريخ الحصول / المباشرة</label>
            <input type="date" name="rank_histories[__INDEX__][start_date]" class="<?php echo e($inputCls); ?> font-mono rank-start-date" onchange="validateFormBusinessRules()">
        </div>
        <div class="lg:col-span-3">
            <label class="<?php echo e($labelCls); ?>">تاريخ الانتهاء (إن وُجد)</label>
            <input type="date" name="rank_histories[__INDEX__][end_date]" class="<?php echo e($inputCls); ?> font-mono rank-end-date" onchange="validateFormBusinessRules()">
        </div>
        <div class="lg:col-span-2 flex items-center justify-between gap-2 pb-1">
            <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="rank_histories[__INDEX__][is_current]" value="1" class="rounded text-primary">
                <span>حالية</span>
            </label>
            <button type="button" onclick="removeRepeaterRow(this)" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 py-1 rounded hover:bg-rose-50 cursor-pointer" title="حذف السجل">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </div>
    </div>
</template>

<template id="tpl-grade-history">
    <div class="repeater-row bg-white border border-amber-200 rounded-lg p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
        <div class="lg:col-span-4">
            <label class="<?php echo e($labelCls); ?>">الدرجة الوظيفية</label>
            <select name="grade_histories[__INDEX__][job_grade_id]" class="<?php echo e($inputCls); ?> font-bold">
                <option value="">-- اختر الدرجة الوظيفية --</option>
                <?php $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $grd): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($grd->job_grade_id); ?>"><?php echo e($grd->grade_name_ar); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>
        </div>
        <div class="lg:col-span-3">
            <label class="<?php echo e($labelCls); ?>">تاريخ الاستحقاق</label>
            <input type="date" name="grade_histories[__INDEX__][start_date]" class="<?php echo e($inputCls); ?> font-mono grade-start-date" onchange="validateFormBusinessRules()">
        </div>
        <div class="lg:col-span-3">
            <label class="<?php echo e($labelCls); ?>">تاريخ الانتهاء (إن وُجد)</label>
            <input type="date" name="grade_histories[__INDEX__][end_date]" class="<?php echo e($inputCls); ?> font-mono grade-end-date" onchange="validateFormBusinessRules()">
        </div>
        <div class="lg:col-span-2 flex items-center justify-between gap-2 pb-1">
            <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="grade_histories[__INDEX__][is_current]" value="1" class="rounded text-primary">
                <span>حالية</span>
            </label>
            <button type="button" onclick="removeRepeaterRow(this)" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 py-1 rounded hover:bg-rose-50 cursor-pointer" title="حذف السجل">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </div>
    </div>
</template>

<template id="tpl-qualification">
    <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3.5 space-y-3">
        <div class="flex items-center justify-between gap-2 border-b border-slate-200/80 pb-2">
            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="qualifications[__INDEX__][is_highest_qualification]" value="1" class="rounded text-primary">
                <span>أعلى مؤهل علمي</span>
            </label>
            <button type="button" onclick="removeRepeaterRow(this)" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 py-0.5 rounded hover:bg-rose-50 cursor-pointer">
                <i class="fa-solid fa-trash-can ml-1"></i>حذف
            </button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            <div>
                <label class="<?php echo e($labelCls); ?>">المستوى العلمي</label>
                <select name="qualifications[__INDEX__][qualification_level_id]" class="<?php echo e($inputCls); ?> font-bold qual-level-select" onchange="validateFormBusinessRules()">
                    <option value="">-- لم يُحدد --</option>
                    <?php $__currentLoopData = $qualLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ql): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($ql->qualification_level_id); ?>"
                                data-level-code="<?php echo e($ql->level_code); ?>"
                                data-level-order="<?php echo e($ql->level_order); ?>"><?php echo e($ql->level_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">تخصص المؤهل</label>
                <select name="qualifications[__INDEX__][specialization_id]" class="<?php echo e($inputCls); ?>">
                    <option value="">-- مطابق للتخصص الدقيق --</option>
                    <?php $__currentLoopData = $specializations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($sp->specialization_id); ?>"><?php echo e($sp->specialization_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="<?php echo e($labelCls); ?>">مسمى الدرجة العلمية</label>
                <input type="text" name="qualifications[__INDEX__][degree_title]" maxlength="200" placeholder="مثال: دكتوراه في علوم الحاسوب" class="<?php echo e($inputCls); ?>">
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">الجامعة المانحة</label>
                <select name="qualifications[__INDEX__][university_id]" class="<?php echo e($inputCls); ?>">
                    <option value="">-- اختر الجامعة --</option>
                    <?php $__currentLoopData = $universities; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $univ): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($univ->university_id); ?>"><?php echo e($univ->university_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">دولة التخرج</label>
                <select name="qualifications[__INDEX__][country_id]" class="<?php echo e($inputCls); ?>">
                    <option value="">-- تلقائي حسب الجامعة --</option>
                    <?php $__currentLoopData = $countries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ct): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($ct->country_id); ?>"><?php echo e($ct->country_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">تاريخ التخرج</label>
                <input type="date" name="qualifications[__INDEX__][graduation_date]" class="<?php echo e($inputCls); ?> font-mono qual-grad-date" onchange="validateFormBusinessRules()">
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">تاريخ المنح / المعادلة</label>
                <input type="date" name="qualifications[__INDEX__][award_date]" class="<?php echo e($inputCls); ?> font-mono qual-award-date" onchange="validateFormBusinessRules()">
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">التقدير / المعدل</label>
                <input type="text" name="qualifications[__INDEX__][grade_or_gpa]" maxlength="100" placeholder="مثال: ممتاز / 3.85" class="<?php echo e($inputCls); ?>">
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">نظام الدراسة</label>
                <select name="qualifications[__INDEX__][study_mode]" class="<?php echo e($inputCls); ?>">
                    <option value="">-- غير محدد --</option>
                    <option value="internal">انتظام (داخلي)</option>
                    <option value="external">انتساب / خارجي</option>
                </select>
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">حالة التحقق</label>
                <select name="qualifications[__INDEX__][verification_status]" class="<?php echo e($inputCls); ?>">
                    <option value="verified" selected>موثق</option>
                    <option value="pending">قيد المراجعة</option>
                    <option value="unknown">غير معروف</option>
                </select>
            </div>
        </div>
    </div>
</template>

<template id="tpl-document">
    <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3 space-y-2.5">
        <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-600">وثيقة مرفقة</span>
            <button type="button" onclick="removeRepeaterRow(this)" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 py-0.5 rounded hover:bg-rose-50 cursor-pointer">
                <i class="fa-solid fa-trash-can ml-1"></i>حذف
            </button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="<?php echo e($labelCls); ?>">نوع الوثيقة</label>
                <select name="documents[__INDEX__][document_type_id]" class="<?php echo e($inputCls); ?>">
                    <option value="">-- اختر نوع الوثيقة --</option>
                    <?php $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($dt->document_type_id); ?>"><?php echo e($dt->type_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">عنوان الوثيقة</label>
                <input type="text" name="documents[__INDEX__][document_title]" maxlength="250" placeholder="مثال: قرار التعيين / الشهادة" class="<?php echo e($inputCls); ?>">
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">رقم المرجع / الربط</label>
                <input type="text" name="documents[__INDEX__][auto_link_number]" maxlength="100" dir="ltr" placeholder="رقم القرار أو العقد" class="<?php echo e($inputCls); ?> font-mono">
            </div>
            <div>
                <label class="<?php echo e($labelCls); ?>">ملف الوثيقة (PDF / صورة)</label>
                <input type="file" name="documents[__INDEX__][document_file]" accept=".pdf,image/jpeg,image/png"
                       class="w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200">
            </div>
        </div>
    </div>
</template>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
(function () {
    window.addRepeaterRow = function (containerId, templateId) {
        const container = document.getElementById(containerId);
        const tpl = document.getElementById(templateId);
        if (!container || !tpl) return;

        const nextIdx = parseInt(container.getAttribute('data-next-index') || '1', 10);
        const html = tpl.innerHTML.replace(/__INDEX__/g, String(nextIdx));
        container.setAttribute('data-next-index', String(nextIdx + 1));

        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        if (wrapper.firstElementChild) {
            container.appendChild(wrapper.firstElementChild);
        }
    };

    window.removeRepeaterRow = function (btn) {
        const row = btn.closest('.repeater-row');
        const container = row ? row.parentElement : null;
        if (!row || !container) return;

        const rows = container.querySelectorAll('.repeater-row');
        if (rows.length <= 1) {
            row.querySelectorAll('input, select, textarea').forEach(function (el) {
                if (el.type === 'checkbox' || el.type === 'radio') {
                    el.checked = false;
                } else {
                    el.value = '';
                }
            });
            return;
        }
        row.remove();
    };

    window.filterCreateDeptSelect = function () {
        const facultySel = document.getElementById('create_faculty_select');
        const deptSel = document.getElementById('create_dept_select');
        if (!facultySel || !deptSel) return;

        const selectedFaculty = facultySel.value;
        Array.from(deptSel.options).forEach(function (opt) {
            if (!opt.value) {
                opt.hidden = false;
                opt.disabled = false;
                return;
            }
            const parentId = opt.getAttribute('data-parent') || '';
            const visible = !selectedFaculty || parentId === selectedFaculty;
            opt.hidden = !visible;
            opt.disabled = !visible;
        });

        const currentOpt = deptSel.options[deptSel.selectedIndex];
        if (currentOpt && currentOpt.disabled) {
            deptSel.value = '';
        }
    };

    window.handleStaffTypeChange = function (type) {
        document.querySelectorAll('[data-type-card]').forEach(function (card) {
            const active = card.getAttribute('data-type-card') === type;
            card.classList.toggle('bg-white', active);
            card.classList.toggle('text-primary', active);
            card.classList.toggle('border-primary/40', active);
            card.classList.toggle('shadow-2xs', active);
            card.classList.toggle('text-slate-600', !active);
            card.classList.toggle('border-transparent', !active);
            card.classList.toggle('hover:text-slate-900', !active);
        });

        const showEmpNum = (type !== 'hourly');
        const empNumWrap = document.getElementById('employee-number-field-wrapper');
        const empNumInput = document.getElementById('employee_number_input');
        if (empNumWrap) empNumWrap.classList.toggle('hidden', !showEmpNum);
        if (empNumInput) {
            empNumInput.disabled = !showEmpNum;
            if (!showEmpNum) empNumInput.value = '';
        }

        const payrollPanel = document.getElementById('panel-payroll');
        const payrollTabBtn = document.querySelector('[data-step-tab="payroll"]');
        const showPayroll = (type !== 'hourly');
        if (payrollPanel) {
            payrollPanel.classList.toggle('hidden', !showPayroll);
            payrollPanel.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                ctrl.disabled = !showPayroll;
            });
        }
        if (payrollTabBtn) {
            payrollTabBtn.classList.toggle('hidden', !showPayroll);
            if (!showPayroll && window.__activeCreateTabKey === 'payroll') {
                window.switchCreateTab('documents');
            } else {
                window.updateCreateStepControls();
            }
        }

        const activePanels = {
            academic: ['academic'],
            administrative: ['administrative'],
            dual: ['academic', 'administrative'],
            hourly: ['hourly'],
        }[type] || ['academic'];

        document.querySelectorAll('.subtype-panel').forEach(function (panel) {
            const panelKey = panel.getAttribute('data-staff-panel');
            const isActive = activePanels.includes(panelKey);
            panel.classList.toggle('hidden', !isActive);
            panel.querySelectorAll('input, select, textarea').forEach(function (ctrl) {
                ctrl.disabled = !isActive;
            });
        });

        if (typeof window.validateFormBusinessRules === 'function') {
            window.validateFormBusinessRules();
        }
    };

    window.validateFormBusinessRules = function () {
        const errors = [];
        const dobInput = document.getElementById('date_of_birth');
        const dobVal = dobInput ? dobInput.value : '';

        // 1. فحص التواريخ مقابل تاريخ الميلاد
        if (dobVal) {
            const dob = new Date(dobVal);
            const today = new Date();
            today.setHours(0, 0, 0, 0);

            if (dob >= today) {
                errors.push('تاريخ الميلاد لا يمكن أن يكون في المستقبل أو مساوياً لليوم.');
                dobInput.classList.add('border-rose-500');
            } else {
                dobInput.classList.remove('border-rose-500');
            }

            const dateFields = [
                { id: 'first_appointment_date', label: 'تاريخ التعيين الأول' },
                { id: 'start_date', label: 'تاريخ المباشرة / التعيين' },
                { id: 'academic_appointment_date', label: 'تاريخ التعيين الأكاديمي' },
                { id: 'admin_appointment_date', label: 'تاريخ التعيين الإداري' },
                { id: 'contract_start_date', label: 'تاريخ بدء العقد' },
            ];

            dateFields.forEach(function (f) {
                const el = document.getElementById(f.id);
                if (el && el.value && !el.disabled) {
                    const dt = new Date(el.value);
                    if (dt <= dob) {
                        errors.push(f.label + ' (' + el.value + ') لا يمكن أن يسبق أو يساوي تاريخ الميلاد (' + dobVal + ').');
                        el.classList.add('border-rose-500');
                    } else {
                        const ageYears = (dt - dob) / (1000 * 60 * 60 * 24 * 365.25);
                        if (ageYears < 18) {
                            errors.push('العمر عند ' + f.label + ' غير منطقي (أقل من 18 عاماً)؛ يرجى مراجعة التواريخ.');
                            el.classList.add('border-rose-500');
                        } else {
                            el.classList.remove('border-rose-500');
                        }
                    }
                }
            });

            // تواريخ التخرج للمؤهلات مقابل تاريخ الميلاد
            document.querySelectorAll('.qual-grad-date').forEach(function (el) {
                if (el.value) {
                    const dt = new Date(el.value);
                    if (dt <= dob) {
                        errors.push('تاريخ التخرج لا يمكن أن يسبق أو يساوي تاريخ الميلاد.');
                        el.classList.add('border-rose-500');
                    } else {
                        const ageAtGrad = (dt - dob) / (1000 * 60 * 60 * 24 * 365.25);
                        if (ageAtGrad < 16) {
                            errors.push('العمر عند التخرج غير منطقي (أقل من 16 عاماً).');
                            el.classList.add('border-rose-500');
                        } else {
                            el.classList.remove('border-rose-500');
                        }
                    }
                }
            });
        }

        // 2. فحص تواريخ البداية والنهاية (يجب أن يكون تاريخ الانتهاء بعد تاريخ البدء)
        document.querySelectorAll('#rank-histories-list .repeater-row').forEach(function (row) {
            const startEl = row.querySelector('.rank-start-date');
            const endEl = row.querySelector('.rank-end-date');
            if (startEl && endEl && startEl.value && endEl.value && !startEl.disabled) {
                if (new Date(endEl.value) < new Date(startEl.value)) {
                    errors.push('تاريخ انتهاء الرتبة العلمية لا يمكن أن يكون قبل تاريخ الحصول عليها.');
                    endEl.classList.add('border-rose-500');
                } else {
                    endEl.classList.remove('border-rose-500');
                }
            }
        });

        document.querySelectorAll('#grade-histories-list .repeater-row').forEach(function (row) {
            const startEl = row.querySelector('.grade-start-date');
            const endEl = row.querySelector('.grade-end-date');
            if (startEl && endEl && startEl.value && endEl.value && !startEl.disabled) {
                if (new Date(endEl.value) < new Date(startEl.value)) {
                    errors.push('تاريخ انتهاء الدرجة الوظيفية لا يمكن أن يكون قبل تاريخ استحقاقها.');
                    endEl.classList.add('border-rose-500');
                } else {
                    endEl.classList.remove('border-rose-500');
                }
            }
        });

        const cStartEl = document.getElementById('contract_start_date');
        const cEndEl = document.getElementById('contract_end_date');
        if (cStartEl && cEndEl && cStartEl.value && cEndEl.value && !cStartEl.disabled) {
            if (new Date(cEndEl.value) < new Date(cStartEl.value)) {
                errors.push('تاريخ انتهاء العقد لا يمكن أن يكون قبل تاريخ بدء العقد.');
                cEndEl.classList.add('border-rose-500');
            } else {
                cEndEl.classList.remove('border-rose-500');
            }
        }

        document.querySelectorAll('#qualifications-list .repeater-row').forEach(function (row) {
            const gradEl = row.querySelector('.qual-grad-date');
            const awardEl = row.querySelector('.qual-award-date');
            if (gradEl && awardEl && gradEl.value && awardEl.value) {
                if (new Date(awardEl.value) < new Date(gradEl.value)) {
                    errors.push('تاريخ المنح أو المعادلة للمؤهل لا يمكن أن يسبق تاريخ التخرج.');
                    awardEl.classList.add('border-rose-500');
                } else {
                    awardEl.classList.remove('border-rose-500');
                }
            }
        });

        // 3. فحص التوافق بين الرتبة العلمية والمؤهل العلمي (منع إدخال دكتور كمعيد أو بكالوريوس كأستاذ)
        const staffTypeRadio = document.querySelector('input[name="staff_type"]:checked');
        const staffType = staffTypeRadio ? staffTypeRadio.value : 'academic';

        if (staffType === 'academic' || staffType === 'dual') {
            let qualCode = '';
            let qualOrder = 0;
            let qualName = '';

            const appQualSel = document.getElementById('appointment_qual_level_id');
            if (appQualSel && appQualSel.selectedIndex > 0) {
                const opt = appQualSel.options[appQualSel.selectedIndex];
                qualCode = (opt.getAttribute('data-level-code') || '').toUpperCase();
                qualOrder = parseInt(opt.getAttribute('data-level-order') || '0', 10);
                qualName = opt.text.trim();
            }

            document.querySelectorAll('#qualifications-list .repeater-row').forEach(function (row) {
                const isHighest = row.querySelector('input[name*="[is_highest_qualification]"]')?.checked;
                const qSel = row.querySelector('.qual-level-select');
                if (qSel && qSel.selectedIndex > 0) {
                    const opt = qSel.options[qSel.selectedIndex];
                    const oOrder = parseInt(opt.getAttribute('data-level-order') || '0', 10);
                    if (isHighest || oOrder > qualOrder) {
                        qualCode = (opt.getAttribute('data-level-code') || '').toUpperCase();
                        qualOrder = oOrder;
                        qualName = opt.text.trim();
                    }
                }
            });

            let rankCode = '';
            let rankName = '';
            document.querySelectorAll('#rank-histories-list .rank-select').forEach(function (rSel) {
                if (!rankCode && rSel.selectedIndex > 0) {
                    const opt = rSel.options[rSel.selectedIndex];
                    rankCode = (opt.getAttribute('data-rank-code') || '').toUpperCase();
                    rankName = opt.text.trim();
                }
            });

            let compatError = null;
            if (qualOrder > 0 && qualOrder < 6) {
                compatError = 'لا يمكن تسجيل كادر في المسار الأكاديمي بمؤهل أقل من البكالوريوس (المؤهل الحالي: ' + qualName + ').';
            } else if (qualCode && rankCode) {
                const isDoctorate = ['DOCTORATE', 'PROF_DOCTORATE', 'BOARD', 'PHD'].includes(qualCode) || qualOrder >= 9;
                const isMaster = qualCode === 'MASTER' || qualOrder === 8;
                const isBachelor = qualCode === 'BACHELOR' || qualOrder === 6;

                if (isDoctorate) {
                    if (rankCode === 'TEACHING_ASST') {
                        compatError = 'تضارب غير منطقي: لا يمكن تعيين حامل مؤهل (' + qualName + ') برتبة (معيد)؛ رتبة معيد مخصصة لحملة البكالوريوس، والرتبة المستحقة لحملة الدكتوراه هي (أستاذ مساعد) فما فوق.';
                    } else if (rankCode === 'LECTURER') {
                        compatError = 'تضارب في المؤهل والرتبة: حامل مؤهل (' + qualName + ') يستحق رتبة (أستاذ مساعد) فما فوق وليس (مدرس).';
                    }
                } else if (isBachelor) {
                    if (['PROF', 'ASSOC_PROF', 'ASST_PROF'].includes(rankCode)) {
                        compatError = 'تضارب في المؤهل والرتبة: لا يمكن منح رتبة (' + rankName + ') لحامل مؤهل البكالوريوس؛ هذه الرتب تشترط الحصول على درجة الدكتوراه والتدرج العلمي.';
                    } else if (rankCode === 'LECTURER') {
                        compatError = 'تضارب في المؤهل والرتبة: رتبة (مدرس) تشترط الحصول على درجة الماجستير على الأقل.';
                    }
                } else if (isMaster) {
                    if (['PROF', 'ASSOC_PROF', 'ASST_PROF'].includes(rankCode)) {
                        compatError = 'تضارب في المؤهل والرتبة: لا يمكن منح رتبة (' + rankName + ') لحامل مؤهل الماجستير؛ رتب أعضاء هيئة التدريس تشترط الحصول على درجة الدكتوراه.';
                    }
                }
            }

            if (compatError) {
                errors.push(compatError);
                if (appQualSel) appQualSel.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
                document.querySelectorAll('#rank-histories-list .rank-select').forEach(function (el) {
                    el.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
                });
            } else {
                if (appQualSel) appQualSel.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
                document.querySelectorAll('#rank-histories-list .rank-select').forEach(function (el) {
                    el.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
                });
            }
        }

        const alertBox = document.getElementById('global-validation-alert');
        const listEl = document.getElementById('global-validation-errors-list');

        if (alertBox && listEl) {
            if (errors.length > 0) {
                listEl.innerHTML = errors.map(function (e) { return '<li>' + e + '</li>'; }).join('');
                alertBox.classList.remove('hidden');
            } else {
                listEl.innerHTML = '';
                alertBox.classList.add('hidden');
            }
        }

        return errors;
    };

    window.__activeCreateTabKey = 'personal';

    function getVisibleCreateTabKeys() {
        return Array.from(document.querySelectorAll('#create-step-tabs [data-step-tab]'))
            .filter(function (btn) { return !btn.classList.contains('hidden'); })
            .map(function (btn) { return btn.getAttribute('data-step-tab'); });
    }

    window.updateCreateStepControls = function () {
        const keys = getVisibleCreateTabKeys();
        const idx = Math.max(0, keys.indexOf(window.__activeCreateTabKey));
        const prevBtn = document.getElementById('btn-step-prev');
        const nextBtn = document.getElementById('btn-step-next');
        const progressEl = document.getElementById('create-step-progress');

        if (prevBtn) prevBtn.disabled = (idx <= 0);
        if (nextBtn) nextBtn.classList.toggle('hidden', idx >= keys.length - 1);
        if (progressEl && keys.length > 0) {
            progressEl.textContent = 'الخطوة ' + (idx + 1) + ' من ' + keys.length;
        }
    };

    window.switchCreateTab = function (tabKey) {
        const keys = getVisibleCreateTabKeys();
        if (!keys.includes(tabKey)) {
            tabKey = keys[0] || 'personal';
        }
        window.__activeCreateTabKey = tabKey;

        document.querySelectorAll('#create-step-tabs [data-step-tab]').forEach(function (btn) {
            const active = btn.getAttribute('data-step-tab') === tabKey;
            btn.classList.toggle('bg-primary', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('shadow-2xs', active);
            btn.classList.toggle('bg-slate-100/80', !active);
            btn.classList.toggle('text-slate-600', !active);
            btn.classList.toggle('hover:bg-slate-200/70', !active);
        });

        document.querySelectorAll('[data-step-pane]').forEach(function (pane) {
            pane.classList.toggle('hidden', pane.getAttribute('data-step-pane') !== tabKey);
        });

        const scrollBody = document.getElementById('create-form-scroll-body');
        if (scrollBody) scrollBody.scrollTop = 0;

        window.updateCreateStepControls();
    };

    window.nextCreateTab = function () {
        const currentPane = document.querySelector('[data-step-pane="' + window.__activeCreateTabKey + '"]');
        if (currentPane) {
            const invalidCtrl = Array.from(currentPane.querySelectorAll('input:not(:disabled), select:not(:disabled), textarea:not(:disabled)'))
                .find(function (ctrl) { return !ctrl.checkValidity(); });
            if (invalidCtrl) {
                invalidCtrl.reportValidity();
                return;
            }
        }
        const keys = getVisibleCreateTabKeys();
        const idx = keys.indexOf(window.__activeCreateTabKey);
        if (idx >= 0 && idx < keys.length - 1) {
            window.switchCreateTab(keys[idx + 1]);
        }
    };

    window.prevCreateTab = function () {
        const keys = getVisibleCreateTabKeys();
        const idx = keys.indexOf(window.__activeCreateTabKey);
        if (idx > 0) {
            window.switchCreateTab(keys[idx - 1]);
        }
    };

    function scrollToFirstInvalidField() {
        const firstInvalid = document.querySelector('.border-rose-500:not(#main-staff-form):not(#global-validation-alert)');
        if (firstInvalid) {
            const pane = firstInvalid.closest('[data-step-pane]');
            if (pane) {
                window.switchCreateTab(pane.getAttribute('data-step-pane'));
            }
            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            try { firstInvalid.focus(); } catch (_) {}
            return true;
        }
        const alertBox = document.getElementById('global-validation-alert');
        if (alertBox && !alertBox.classList.contains('hidden')) {
            alertBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return false;
    }

    function initCreateEmployeePage() {
        window.switchCreateTab('personal');
        const checked = document.querySelector('input[name="staff_type"]:checked');
        window.handleStaffTypeChange(checked ? checked.value : 'academic');

        const facultySel = document.getElementById('create_faculty_select');
        const deptSel = document.getElementById('create_dept_select');
        if (facultySel && deptSel && deptSel.value) {
            const currentOpt = deptSel.options[deptSel.selectedIndex];
            const parentId = currentOpt ? currentOpt.getAttribute('data-parent') : '';
            if (parentId) {
                facultySel.value = parentId;
                window.filterCreateDeptSelect();
            }
        }

        const watchIds = [
            'date_of_birth',
            'first_appointment_date',
            'start_date',
            'academic_appointment_date',
            'admin_appointment_date',
            'contract_start_date',
            'contract_end_date',
            'appointment_qual_level_id'
        ];
        watchIds.forEach(function (id) {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('change', window.validateFormBusinessRules);
                el.addEventListener('input', window.validateFormBusinessRules);
            }
        });

        const mainForm = document.getElementById('main-staff-form');
        if (mainForm) {
            mainForm.addEventListener('invalid', function (e) {
                const pane = e.target.closest('[data-step-pane]');
                if (pane && pane.classList.contains('hidden')) {
                    window.switchCreateTab(pane.getAttribute('data-step-pane'));
                }
            }, true);

            mainForm.addEventListener('submit', function (e) {
                const errors = window.validateFormBusinessRules();
                if (errors.length > 0) {
                    e.preventDefault();
                    scrollToFirstInvalidField();
                    return false;
                }
            });
        }

        <?php if($errors->any()): ?>
            setTimeout(function () {
                scrollToFirstInvalidField();
            }, 150);
        <?php endif; ?>
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCreateEmployeePage);
    } else {
        initCreateEmployeePage();
    }
})();
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/create.blade.php ENDPATH**/ ?>