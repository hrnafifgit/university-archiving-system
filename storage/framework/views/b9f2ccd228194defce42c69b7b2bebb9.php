<?php $__env->startSection('title', 'جامعة إب - إضافة كادر'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $selectedType = old('staff_type', 'academic');
    if (!in_array($selectedType, ['academic', 'administrative', 'dual', 'hourly'], true)) {
        $selectedType = 'academic';
    }

    $canApproveDirect = session('logged_scope_level') === 'system'
        || session('logged_role_code') === 'SUPER_ADMIN'
        || in_array('change_requests.approve', session('logged_permissions', []));
    $defaultApproval = $canApproveDirect ? 'approved' : 'pending';
    $inputCls = 'w-full bg-white border border-slate-300 rounded px-2 py-1 text-xs text-slate-800 focus:border-primary focus:outline-none';
    $labelCls = 'block text-[11px] font-bold text-slate-600 mb-0.5 truncate';
?>

<div class="w-full flex-1 flex flex-col min-h-0">
    <form id="main-staff-form" method="POST" action="<?php echo e(route('employees.store')); ?>" enctype="multipart/form-data" class="bg-white border border-slate-200 rounded-lg shadow-2xs flex-1 flex flex-col min-h-0 overflow-hidden">
        <?php echo csrf_field(); ?>

        
        <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2 shrink-0 select-none">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-extrabold text-slate-800">إضافة كادر</span>

                <div class="inline-flex flex-wrap items-center gap-0.5 bg-slate-200/70 p-0.5 rounded border border-slate-200">
                    <?php $__currentLoopData = ['academic' => 'أكاديمي', 'administrative' => 'إداري', 'dual' => 'مزدوج', 'hourly' => 'متعاقد']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $typeKey => $typeLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <label class="staff-type-pill cursor-pointer px-2.5 py-0.5 rounded text-[11px] font-bold transition <?php echo e($selectedType === $typeKey ? 'bg-primary text-white' : 'text-slate-700 hover:bg-white/80'); ?>" data-type-card="<?php echo e($typeKey); ?>">
                            <input type="radio" name="staff_type" value="<?php echo e($typeKey); ?>" <?php if($selectedType === $typeKey): echo 'checked'; endif; ?> onchange="handleStaffTypeChange(this.value)" class="sr-only">
                            <span><?php echo e($typeLabel); ?></span>
                        </label>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <a href="<?php echo e(route('employees.index')); ?>" class="px-2.5 py-1 rounded bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 text-xs font-bold transition">
                    رجوع
                </a>
                <button type="submit" id="btn-save-staff" class="bg-primary hover:bg-primary-dark text-white font-bold px-3.5 py-1 rounded text-xs transition flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-floppy-disk text-[11px]"></i>
                    <span>حفظ</span>
                </button>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto p-2.5 sm:p-3 space-y-2.5">
            
            <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs">
                <div class="sm:col-span-2">
                    <label class="<?php echo e($labelCls); ?>">الاسم الكامل <span class="text-rose-600">*</span></label>
                    <input type="text" name="full_name_ar" required maxlength="150" autocomplete="name" value="<?php echo e(old('full_name_ar')); ?>" placeholder="الاسم الرباعي"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('full_name_ar')]); ?>">
                    <?php $__errorArgs = ['full_name_ar'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">الجنس <span class="text-rose-600">*</span></label>
                    <select name="gender" required class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('gender')]); ?>">
                        <option value="male" <?php if(old('gender', 'male') === 'male'): echo 'selected'; endif; ?>>ذكر</option>
                        <option value="female" <?php if(old('gender') === 'female'): echo 'selected'; endif; ?>>أنثى</option>
                    </select>
                    <?php $__errorArgs = ['gender'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div id="employee-number-field-wrapper">
                    <label class="<?php echo e($labelCls); ?>">الرقم الوظيفي</label>
                    <input type="text" id="employee_number_input" name="employee_number" maxlength="50" dir="ltr" value="<?php echo e(old('employee_number')); ?>" placeholder="تلقائي"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('employee_number')]); ?>">
                    <?php $__errorArgs = ['employee_number'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">الرقم الوطني</label>
                    <input type="text" name="national_id" maxlength="30" inputmode="numeric" dir="ltr" value="<?php echo e(old('national_id')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('national_id')]); ?>">
                    <?php $__errorArgs = ['national_id'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">الهاتف</label>
                    <input type="tel" name="phone_number" maxlength="25" inputmode="tel" dir="ltr" autocomplete="tel" value="<?php echo e(old('phone_number')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('phone_number')]); ?>">
                    <?php $__errorArgs = ['phone_number'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">البريد الإلكتروني</label>
                    <input type="email" name="email" maxlength="120" dir="ltr" autocomplete="email" value="<?php echo e(old('email')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('email')]); ?>">
                    <?php $__errorArgs = ['email'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">العنوان</label>
                    <input type="text" name="address" maxlength="200" value="<?php echo e(old('address')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500' => $errors->has('address')]); ?>">
                    <?php $__errorArgs = ['address'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">تاريخ الميلاد</label>
                    <input type="date" name="date_of_birth" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e(old('date_of_birth')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('date_of_birth')]); ?>">
                    <?php $__errorArgs = ['date_of_birth'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">محل الميلاد</label>
                    <input type="text" name="place_of_birth" maxlength="100" value="<?php echo e(old('place_of_birth')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500' => $errors->has('place_of_birth')]); ?>">
                    <?php $__errorArgs = ['place_of_birth'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">التعيين الأول</label>
                    <input type="date" name="first_appointment_date" value="<?php echo e(old('first_appointment_date')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('first_appointment_date')]); ?>">
                    <?php $__errorArgs = ['first_appointment_date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">جهة التعيين الأولى</label>
                    <input type="text" name="initial_appointing_entity" maxlength="150" value="<?php echo e(old('initial_appointing_entity')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500' => $errors->has('initial_appointing_entity')]); ?>">
                    <?php $__errorArgs = ['initial_appointing_entity'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">التخصص الدقيق</label>
                    <select name="exact_specialization_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500' => $errors->has('exact_specialization_id')]); ?>">
                        <option value="">--</option>
                        <?php $__currentLoopData = $specializations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($sp->specialization_id); ?>" <?php if(old('exact_specialization_id') == $sp->specialization_id): echo 'selected'; endif; ?>><?php echo e($sp->specialization_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <?php $__errorArgs = ['exact_specialization_id'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">المؤهل عند التعيين</label>
                    <select name="appointment_qual_level_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500' => $errors->has('appointment_qual_level_id')]); ?>">
                        <option value="">--</option>
                        <?php $__currentLoopData = $qualLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ql): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($ql->qualification_level_id); ?>" <?php if(old('appointment_qual_level_id') == $ql->qualification_level_id): echo 'selected'; endif; ?>><?php echo e($ql->level_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <?php $__errorArgs = ['appointment_qual_level_id'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">الاعتماد</label>
                    <select name="approval_status" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('approval_status')]); ?>">
                        <?php $__currentLoopData = \App\Support\StaffConstants::APPROVAL_STATUSES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $stKey => $stLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($stKey); ?>" <?php if(old('approval_status', $defaultApproval) === $stKey): echo 'selected'; endif; ?>><?php echo e($stLabel); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <?php $__errorArgs = ['approval_status'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div class="sm:col-span-2">
                    <label class="<?php echo e($labelCls); ?>">ملاحظات</label>
                    <input type="text" name="notes" maxlength="500" value="<?php echo e(old('notes')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500' => $errors->has('notes')]); ?>">
                    <?php $__errorArgs = ['notes'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label class="<?php echo e($labelCls); ?>">الصورة الشخصية</label>
                    <input type="file" name="photo_file" accept="image/jpeg,image/png,image/webp"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses(['w-full bg-white border border-slate-300 rounded px-1.5 py-0.5 text-[11px] text-slate-700 file:py-0.5 file:px-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded file:font-bold', 'border-rose-500' => $errors->has('photo_file')]); ?>">
                    <?php $__errorArgs = ['photo_file'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>
            </div>

            
            <div class="pt-2 border-t border-slate-200 space-y-2">
                
                <div id="panel-academic" class="subtype-panel" data-staff-panel="academic">
                    <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs items-end">
                        <div class="lg:col-span-2">
                            <label class="<?php echo e($labelCls); ?>">تاريخ التعيين الأكاديمي</label>
                            <input type="date" name="academic_appointment_date" value="<?php echo e(old('academic_appointment_date')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('academic_appointment_date')]); ?>">
                            <?php $__errorArgs = ['academic_appointment_date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div class="lg:col-span-2">
                            <label class="<?php echo e($labelCls); ?>">الرتبة العلمية</label>
                            <select name="academic_rank_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('academic_rank_id')]); ?>">
                                <option value="">--</option>
                                <?php $__currentLoopData = $ranks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rk): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($rk->academic_rank_id); ?>" <?php if(old('academic_rank_id') == $rk->academic_rank_id): echo 'selected'; endif; ?>><?php echo e($rk->rank_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <?php $__errorArgs = ['academic_rank_id'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div class="lg:col-span-2 pb-1">
                            <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                                <input type="checkbox" name="is_department_head" value="1" <?php if(old('is_department_head')): echo 'checked'; endif; ?> class="rounded text-primary">
                                <span>رئيس قسم علمي</span>
                            </label>
                        </div>
                    </div>
                </div>

                
                <div id="panel-administrative" class="subtype-panel hidden" data-staff-panel="administrative">
                    <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs">
                        <div class="lg:col-span-2">
                            <label class="<?php echo e($labelCls); ?>">تاريخ التعيين الإداري</label>
                            <input type="date" name="admin_appointment_date" value="<?php echo e(old('admin_appointment_date')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('admin_appointment_date')]); ?>">
                            <?php $__errorArgs = ['admin_appointment_date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div class="lg:col-span-2">
                            <label class="<?php echo e($labelCls); ?>">نوع العقد</label>
                            <select name="contract_type" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('contract_type')]); ?>">
                                <option value="">--</option>
                                <option value="تعيين ثابت" <?php if(old('contract_type') === 'تعيين ثابت'): echo 'selected'; endif; ?>>تعيين ثابت</option>
                                <option value="دائم" <?php if(old('contract_type') === 'دائم'): echo 'selected'; endif; ?>>دائم</option>
                                <option value="مؤقت" <?php if(old('contract_type') === 'مؤقت'): echo 'selected'; endif; ?>>مؤقت</option>
                                <option value="انتداب" <?php if(old('contract_type') === 'انتداب'): echo 'selected'; endif; ?>>انتداب</option>
                            </select>
                            <?php $__errorArgs = ['contract_type'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div class="lg:col-span-2">
                            <label class="<?php echo e($labelCls); ?>">الدرجة الوظيفية</label>
                            <select name="job_grade_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('job_grade_id')]); ?>">
                                <option value="">--</option>
                                <?php $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $grd): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($grd->job_grade_id); ?>" <?php if(old('job_grade_id') == $grd->job_grade_id): echo 'selected'; endif; ?>><?php echo e($grd->grade_name_ar); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <?php $__errorArgs = ['job_grade_id'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                    </div>
                </div>

                
                <div id="panel-hourly" class="subtype-panel hidden" data-staff-panel="hourly">
                    <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-2 text-xs">
                        <div>
                            <label class="<?php echo e($labelCls); ?>">تاريخ التعاقد الأول</label>
                            <input type="date" name="first_contract_date" value="<?php echo e(old('first_contract_date')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('first_contract_date')]); ?>">
                            <?php $__errorArgs = ['first_contract_date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div>
                            <label class="<?php echo e($labelCls); ?>">تصنيف الوظيفة</label>
                            <select name="job_classification" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('job_classification')]); ?>">
                                <option value="">--</option>
                                <option value="أكاديمي" <?php if(old('job_classification') === 'أكاديمي'): echo 'selected'; endif; ?>>أكاديمي</option>
                                <option value="إداري" <?php if(old('job_classification') === 'إداري'): echo 'selected'; endif; ?>>إداري</option>
                                <option value="فني" <?php if(old('job_classification') === 'فني'): echo 'selected'; endif; ?>>فني</option>
                            </select>
                            <?php $__errorArgs = ['job_classification'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div>
                            <label class="<?php echo e($labelCls); ?>">رقم العقد</label>
                            <input type="text" name="contract_number" maxlength="50" dir="ltr" value="<?php echo e(old('contract_number')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('contract_number')]); ?>">
                            <?php $__errorArgs = ['contract_number'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div>
                            <label class="<?php echo e($labelCls); ?>">نظام الأجر</label>
                            <select name="wage_system" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-bold', 'border-rose-500' => $errors->has('wage_system')]); ?>">
                                <option value="hourly" <?php if(old('wage_system', 'hourly') === 'hourly'): echo 'selected'; endif; ?>>بالساعة</option>
                                <option value="monthly" <?php if(old('wage_system') === 'monthly'): echo 'selected'; endif; ?>>شهري</option>
                            </select>
                            <?php $__errorArgs = ['wage_system'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div>
                            <label class="<?php echo e($labelCls); ?>">الأجر المعتمد</label>
                            <input type="number" step="0.01" min="0" name="approved_wage" dir="ltr" value="<?php echo e(old('approved_wage')); ?>" placeholder="0.00"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('approved_wage')]); ?>">
                            <?php $__errorArgs = ['approved_wage'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div>
                            <label class="<?php echo e($labelCls); ?>">الساعات الأسبوعية</label>
                            <input type="number" min="1" max="168" name="weekly_hours" dir="ltr" value="<?php echo e(old('weekly_hours')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('weekly_hours')]); ?>">
                            <?php $__errorArgs = ['weekly_hours'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div>
                            <label class="<?php echo e($labelCls); ?>">بدء العقد</label>
                            <input type="date" name="contract_start_date" value="<?php echo e(old('contract_start_date')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('contract_start_date')]); ?>">
                            <?php $__errorArgs = ['contract_start_date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div>
                            <label class="<?php echo e($labelCls); ?>">انتهاء العقد</label>
                            <input type="date" name="contract_end_date" value="<?php echo e(old('contract_end_date')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500' => $errors->has('contract_end_date')]); ?>">
                            <?php $__errorArgs = ['contract_end_date'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                        <div class="sm:col-span-3 lg:col-span-4">
                            <label class="<?php echo e($labelCls); ?>">ملاحظات العقد</label>
                            <input type="text" name="contract_notes" maxlength="500" value="<?php echo e(old('contract_notes')); ?>"
                                   class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500' => $errors->has('contract_notes')]); ?>">
                            <?php $__errorArgs = ['contract_notes'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[10px] text-rose-600 mt-0.5"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
(function () {
    window.handleStaffTypeChange = function (type) {
        document.querySelectorAll('[data-type-card]').forEach(function (card) {
            const active = card.getAttribute('data-type-card') === type;
            card.classList.toggle('bg-primary', active);
            card.classList.toggle('text-white', active);
            card.classList.toggle('text-slate-700', !active);
            card.classList.toggle('hover:bg-white/80', !active);
        });

        const showEmpNum = (type !== 'hourly');
        const empNumWrap = document.getElementById('employee-number-field-wrapper');
        const empNumInput = document.getElementById('employee_number_input');
        if (empNumWrap) empNumWrap.classList.toggle('hidden', !showEmpNum);
        if (empNumInput) {
            empNumInput.disabled = !showEmpNum;
            if (!showEmpNum) empNumInput.value = '';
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
    };

    function initCreateEmployeePage() {
        const checked = document.querySelector('input[name="staff_type"]:checked');
        window.handleStaffTypeChange(checked ? checked.value : 'academic');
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