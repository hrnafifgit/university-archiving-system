<!DOCTYPE html>
<html lang="ar" dir="rtl" class="min-h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <meta name="robots" content="noindex, nofollow">
    <title>تسجيل الدخول — جامعة إب</title>

    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html { font-size: 15px; }
        body { font-family: 'Cairo', 'Dubai', 'Segoe UI', Tahoma, sans-serif; }
    </style>
</head>
<body class="bg-slate-50 min-h-screen flex items-center justify-center p-3">

    <div class="w-full max-w-[380px] sm:max-w-[420px] bg-white border border-slate-200 border-t-2 border-t-gold rounded-lg shadow-sm overflow-hidden">

        
        <div class="pt-5 pb-4 px-5 text-center bg-white border-b border-slate-100 select-none">
            <?php if (isset($component)) { $__componentOriginal0870a056579b9eb4a7bbf5bf248354ff = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal0870a056579b9eb4a7bbf5bf248354ff = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.university-logo','data' => ['class' => 'h-14 w-auto max-w-[200px] mx-auto mb-2','imgClass' => 'h-full w-auto object-contain','fallbackSize' => 'text-2xl text-primary']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('university-logo'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => 'h-14 w-auto max-w-[200px] mx-auto mb-2','imgClass' => 'h-full w-auto object-contain','fallbackSize' => 'text-2xl text-primary']); ?>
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
            <h1 class="text-base font-black text-primary">جامعة إب</h1>
            <p class="text-xs font-semibold text-slate-500 mt-0.5">نظام إدارة وأرشفة الكادر</p>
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

        <form id="login-form" method="POST" action="<?php echo e(route('login.post')); ?>" class="p-5 sm:p-6 space-y-3.5">
            <?php echo csrf_field(); ?>

            <div>
                <label for="username" class="block text-xs font-bold text-slate-700 mb-1.5">اسم المستخدم أو الرقم الوظيفي</label>
                <div class="relative">
                    <input type="text"
                           id="username"
                           name="username"
                           value="<?php echo e(old('username')); ?>"
                           required
                           autofocus
                           maxlength="120"
                           autocomplete="username"
                           spellcheck="false"
                           placeholder="أدخل اسم المستخدم أو الرقم الوظيفي"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses(['w-full bg-white border border-slate-300 rounded-lg pr-9 pl-3 py-2 text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('username')]); ?>">
                    <i class="fa-solid fa-user absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                </div>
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
                <label for="password" class="block text-xs font-bold text-slate-700 mb-1.5">كلمة المرور</label>
                <div class="relative">
                    <input type="password"
                           id="password"
                           name="password"
                           required
                           maxlength="128"
                           autocomplete="current-password"
                           placeholder="أدخل كلمة المرور"
                           class="<?php echo \Illuminate\Support\Arr::toCssClasses(['w-full bg-white border border-slate-300 rounded-lg pr-9 pl-9 py-2 text-sm font-mono font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-primary focus:ring-2 focus:ring-primary/15 transition', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('password')]); ?>">
                    <i class="fa-solid fa-lock absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                    <button type="button"
                            onclick="togglePasswordVisibility()"
                            class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs cursor-pointer p-1"
                            title="إظهار / إخفاء كلمة المرور"
                            aria-label="إظهار / إخفاء كلمة المرور">
                        <i id="toggle-icon" class="fa-regular fa-eye"></i>
                    </button>
                </div>
                <?php $__errorArgs = ['password'];
$__bag = $errors->getBag($__errorArgs[1] ?? 'default');
if ($__bag->has($__errorArgs[0])) :
if (isset($message)) { $__messageOriginal = $message; }
$message = $__bag->first($__errorArgs[0]); ?><p class="text-[11px] text-rose-600 mt-1 font-bold"><?php echo e($message); ?></p><?php unset($message);
if (isset($__messageOriginal)) { $message = $__messageOriginal; }
endif;
unset($__errorArgs, $__bag); ?>
            </div>

            <button type="submit"
                    id="login-submit-btn"
                    class="w-full bg-primary hover:bg-primary-dark text-white font-bold py-2.5 px-4 rounded-lg text-sm transition flex items-center justify-center gap-2 cursor-pointer">
                <i class="fa-solid fa-arrow-right-to-bracket text-gold text-xs"></i>
                <span>تسجيل الدخول</span>
            </button>

            <div class="pt-3 text-center border-t border-slate-100 flex items-center justify-center">
                <a href="<?php echo e(route('register')); ?>" class="text-xs font-bold text-slate-600 hover:text-primary transition inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-user-plus text-gold text-xs"></i>
                    <span>إنشاء حساب جديد</span>
                </a>
            </div>
        </form>

        <?php if(!app()->isProduction() && !empty($quickLoginOptions)): ?>
            <div class="px-5 pb-5 pt-3 bg-amber-50/70 border-t border-amber-200">
                <form method="POST" action="<?php echo e(route('login.quick_role')); ?>" class="space-y-2">
                    <?php echo csrf_field(); ?>
                    <div class="flex items-center justify-between text-[11px] font-extrabold text-amber-900">
                        <span class="flex items-center gap-1.5">
                            <i class="fa-solid fa-bolt text-amber-600"></i>
                            دخول سريع للتجربة (مؤقت)
                        </span>
                        <span class="text-[10px] font-mono bg-amber-100 px-1.5 py-0.5 rounded border border-amber-300">DEV</span>
                    </div>
                    <select name="target" required class="w-full bg-white border border-amber-300 rounded px-2.5 py-1.5 text-[11px] font-bold text-slate-800 focus:outline-none focus:border-primary">
                        <?php $__currentLoopData = $quickLoginOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $opt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($opt['value']); ?>"><?php echo e($opt['label']); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <button type="submit" class="w-full bg-amber-700 hover:bg-amber-800 text-white font-bold py-1.5 px-3 rounded text-xs transition flex items-center justify-center gap-1.5 shadow-xs cursor-pointer">
                        <i class="fa-solid fa-user-shield text-amber-200 text-xs"></i>
                        <span>دخول سريع بالدور المختار</span>
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function togglePasswordVisibility() {
            const input = document.getElementById('password');
            const icon = document.getElementById('toggle-icon');
            if (!input || !icon) return;
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            icon.classList.toggle('fa-eye', !isHidden);
            icon.classList.toggle('fa-eye-slash', isHidden);
        }

        document.getElementById('login-form')?.addEventListener('submit', function () {
            const pwd = document.getElementById('password');
            if (pwd && pwd.type === 'text') {
                pwd.type = 'password';
            }
            const btn = document.getElementById('login-submit-btn');
            if (btn) {
                btn.disabled = true;
                btn.classList.add('opacity-70', 'pointer-events-none');
            }
        });
    </script>
</body>
</html>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/auth/login.blade.php ENDPATH**/ ?>