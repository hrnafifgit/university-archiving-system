<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <meta name="robots" content="noindex, nofollow">
    <title>إنشاء حساب — جامعة إب</title>

    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html { font-size: 15px; }
        body { font-family: 'Cairo', 'Dubai', 'Segoe UI', Tahoma, sans-serif; }
    </style>
</head>
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-xl bg-white border border-slate-200 border-t-2 border-t-gold rounded-xl shadow-xs overflow-hidden">

        
        <div class="px-6 py-4 bg-white border-b border-slate-100 flex items-center justify-between gap-3 select-none">
            <div class="flex items-center gap-3">
                <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'h-11 w-auto max-w-[140px] shrink-0','imgClass' => 'h-full w-auto object-contain','fallbackSize' => 'text-xl text-primary']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'h-11 w-auto max-w-[140px] shrink-0','imgClass' => 'h-full w-auto object-contain','fallbackSize' => 'text-xl text-primary']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $attributes = $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff)): ?>
<?php $component = $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff; ?>
<?php unset($__componentOriginal0870a056579b9eb4a7bbf5bf248354ff); ?>
<?php endif; ?>
                <div>
                    <h1 class="text-sm font-black text-slate-900">جامعة إب</h1>
                    <p class="text-xs font-semibold text-slate-500">إنشاء حساب جديد</p>
                </div>
            </div>
            <a href="<?php echo e(route('login')); ?>" class="text-xs font-bold text-slate-600 hover:text-primary transition inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 shrink-0">
                <i class="fa-solid fa-right-to-bracket text-gold text-xs"></i>
                <span>تسجيل الدخول</span>
            </a>
        </div>

        <?php if (isset($component)) { $__componentOriginal5b09c79149dfb771c232996af5f9dae4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal5b09c79149dfb771c232996af5f9dae4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.flash-messages','data' => ['top' => 'top-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('flash-messages'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['top' => 'top-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal5b09c79149dfb771c232996af5f9dae4)): ?>
<?php $attributes = $__attributesOriginal5b09c79149dfb771c232996af5f9dae4; ?>
<?php unset($__attributesOriginal5b09c79149dfb771c232996af5f9dae4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal5b09c79149dfb771c232996af5f9dae4)): ?>
<?php $component = $__componentOriginal5b09c79149dfb771c232996af5f9dae4; ?>
<?php unset($__componentOriginal5b09c79149dfb771c232996af5f9dae4); ?>
<?php endif; ?>

        <form id="register-form" method="POST" action="<?php echo e(route('register.post')); ?>" class="p-6 space-y-4">
            <?php echo csrf_field(); ?>

            <?php
                $inputCls = 'w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition';
                $labelCls = 'block text-xs font-bold text-slate-700 mb-1';
            ?>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div class="sm:col-span-2">
                    <label for="full_name_ar" class="<?php echo e($labelCls); ?>">الاسم الكامل <span class="text-rose-600">*</span></label>
                    <input type="text" id="full_name_ar" name="full_name_ar" required maxlength="200" autocomplete="name" value="<?php echo e(old('full_name_ar')); ?>" placeholder="الاسم الرباعي واللقب"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('full_name_ar')]); ?>">
                    <?php $__errorArgs = ['full_name_ar'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[11px] text-rose-600 mt-1 font-bold"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label for="staff_type" class="<?php echo e($labelCls); ?>">نوع الكادر <span class="text-rose-600">*</span></label>
                    <select id="staff_type" name="staff_type" required class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('staff_type')]); ?>">
                        <option value="academic" <?php if(old('staff_type', 'academic') === 'academic'): echo 'selected'; endif; ?>>أكاديمي</option>
                        <option value="administrative" <?php if(old('staff_type') === 'administrative'): echo 'selected'; endif; ?>>إداري</option>
                        <option value="dual" <?php if(old('staff_type') === 'dual'): echo 'selected'; endif; ?>>مزدوج</option>
                        <option value="hourly" <?php if(old('staff_type') === 'hourly'): echo 'selected'; endif; ?>>متعاقد</option>
                    </select>
                </div>

                <div>
                    <label for="gender" class="<?php echo e($labelCls); ?>">الجنس <span class="text-rose-600">*</span></label>
                    <select id="gender" name="gender" required class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('gender')]); ?>">
                        <option value="male" <?php if(old('gender', 'male') === 'male'): echo 'selected'; endif; ?>>ذكر</option>
                        <option value="female" <?php if(old('gender') === 'female'): echo 'selected'; endif; ?>>أنثى</option>
                    </select>
                </div>

                <div>
                    <label for="employee_number" class="<?php echo e($labelCls); ?>">الرقم الوظيفي</label>
                    <input type="text" id="employee_number" name="employee_number" maxlength="50" dir="ltr" value="<?php echo e(old('employee_number')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('employee_number')]); ?>">
                </div>

                <div>
                    <label for="national_id" class="<?php echo e($labelCls); ?>">الرقم الوطني</label>
                    <input type="text" id="national_id" name="national_id" maxlength="50" dir="ltr" value="<?php echo e(old('national_id')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('national_id')]); ?>">
                </div>

                <div>
                    <label for="phone_number" class="<?php echo e($labelCls); ?>">رقم الهاتف</label>
                    <input type="text" id="phone_number" name="phone_number" maxlength="40" dir="ltr" autocomplete="tel" value="<?php echo e(old('phone_number')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('phone_number')]); ?>">
                </div>

                <div>
                    <label for="organizational_unit_id" class="<?php echo e($labelCls); ?>">الوحدة التنظيمية</label>
                    <select id="organizational_unit_id" name="organizational_unit_id" class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('organizational_unit_id')]); ?>">
                        <option value="">-- اختر الوحدة --</option>
                        <?php $__currentLoopData = $units ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($u->organizational_unit_id); ?>" <?php if(old('organizational_unit_id') === $u->organizational_unit_id): echo 'selected'; endif; ?>>
                                <?php echo e($u->unit_name_ar); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                <div>
                    <label for="username" class="<?php echo e($labelCls); ?>">اسم المستخدم <span class="text-rose-600">*</span></label>
                    <input type="text" id="username" name="username" required minlength="3" maxlength="50" dir="ltr" autocomplete="username" spellcheck="false" value="<?php echo e(old('username')); ?>"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')]); ?>">
                    <?php $__errorArgs = ['username'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[11px] text-rose-600 mt-1 font-bold"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label for="password" class="<?php echo e($labelCls); ?>">كلمة المرور <span class="text-rose-600">*</span></label>
                    <input type="password" id="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses([$inputCls, 'font-mono', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('password')]); ?>">
                    <?php $__errorArgs = ['password'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[11px] text-rose-600 mt-1 font-bold"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
                </div>

                <div>
                    <label for="password_confirmation" class="<?php echo e($labelCls); ?>">تأكيد كلمة المرور <span class="text-rose-600">*</span></label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" maxlength="128" autocomplete="new-password"
                           class="<?php echo e($inputCls); ?> font-mono">
                </div>
            </div>

            <div class="pt-2 flex justify-end">
                <button type="submit"
                        id="register-submit-btn"
                        class="w-full sm:w-auto bg-primary hover:bg-primary-dark text-white font-bold px-6 py-2.5 rounded-lg text-sm cursor-pointer transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-user-plus text-gold text-xs"></i>
                    <span>إنشاء الحساب</span>
                </button>
            </div>
        </form>
    </div>

    <script>
        document.getElementById('register-form')?.addEventListener('submit', function () {
            const btn = document.getElementById('register-submit-btn');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-70', 'pointer-events-none');
            }
        });
    </script>
</body>
</html>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/auth/register.blade.php ENDPATH**/ ?>