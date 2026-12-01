<?php $__env->startSection('title', 'جامعة إب — الحساب والأمان'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $scopeLabels = [
        'system' => 'نظام شامل',
        'university' => 'الجامعة',
        'faculty' => 'الكلية',
        'department' => 'القسم',
        'self' => 'ملف شخصي',
    ];
    $scopeLabel = $scopeLabels[$user->scope_level] ?? $user->scope_level;
    $permMeta = \App\Support\StaffConstants::PERMISSION_METADATA;
?>
<div class="flex-1 flex flex-col gap-2 lg:min-h-0 lg:overflow-y-auto no-scrollbar pb-3">

    
    <div class="bg-white border border-slate-200 rounded-lg px-4 py-3 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-2 shrink-0">
        <div class="flex items-center gap-3 min-w-0">
            <div class="w-9 h-9 rounded-lg bg-primary/10 text-primary flex items-center justify-center text-sm shrink-0">
                <i class="fa-solid fa-user-shield"></i>
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-extrabold text-slate-900 truncate"><?php echo e($user->display_name); ?></span>
                    <span class="font-mono text-[11px] text-slate-500" dir="ltr"><?php echo e($user->username); ?></span>
                    <span class="px-2 py-0.5 rounded bg-primary/5 border border-primary/20 text-primary text-[11px] font-semibold"><?php echo e($scopeLabel); ?></span>
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-2">
                    <span><?php echo e($user->scopeUnit?->unit_name_ar ?? 'نطاق الجامعة'); ?></span>
                    <span class="text-slate-300">•</span>
                    <span>آخر دخول: <span class="font-mono text-slate-700" dir="ltr"><?php echo e($user->last_login_at ? $user->last_login_at->format('Y-m-d H:i') : 'الحالية'); ?></span></span>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-1.5 shrink-0 text-xs">
            <?php if($user->employee): ?>
                <a href="<?php echo e(route('employees.show', $user->employee->employee_id)); ?>" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1.5 rounded-md inline-flex items-center gap-1.5 transition">
                    <i class="fa-solid fa-id-card text-[11px]"></i>
                    <span>ملفي الشخصي</span>
                </a>
            <?php endif; ?>
        </div>
    </div>

    
    <?php if(session('plain_api_token')): ?>
        <div class="bg-white border border-primary/30 rounded-lg p-3 space-y-2 text-xs shrink-0 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="font-bold text-slate-800 flex items-center gap-1.5">
                    <i class="fa-solid fa-key text-primary"></i>
                    <span>رمز الوصول (<?php echo e(session('plain_api_token_name')); ?>) — انسخه الآن:</span>
                </span>
                <button type="button" onclick="copyNewApiToken(this)" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1 rounded text-[11px] cursor-pointer shrink-0 inline-flex items-center gap-1 transition">
                    <i class="fa-regular fa-copy"></i>
                    <span>نسخ</span>
                </button>
            </div>
            <div id="plain-token-box" class="bg-slate-50 border border-slate-200 rounded px-3 py-2 font-mono text-xs text-slate-900 break-all select-all" dir="ltr">
                <?php echo e(session('plain_api_token')); ?>

            </div>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-2 flex-1 min-h-0">

        
        <div class="lg:col-span-5 flex flex-col gap-2">
            <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden">
                <div class="border-b border-slate-100 px-3.5 py-2.5 flex items-center gap-1.5">
                    <i class="fa-solid fa-lock text-primary text-xs"></i>
                    <span class="text-xs font-extrabold text-slate-800">تحديث كلمة المرور</span>
                </div>
                <form method="POST" action="<?php echo e(route('account.password.update')); ?>" class="p-3.5 space-y-2.5 text-xs">
                    <?php echo csrf_field(); ?>
                    <div>
                        <label for="acc_current_password" class="block font-semibold text-slate-700 mb-1">كلمة المرور الحالية</label>
                        <div class="relative">
                            <input type="password" name="current_password" id="acc_current_password" required
                                   class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 pl-8 font-mono focus:bg-white focus:border-primary focus:outline-none">
                            <button type="button" onclick="togglePasswordVisibility('acc_current_password', 'acc_eye_1')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary cursor-pointer" aria-label="إظهار">
                                <i id="acc_eye_1" class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="acc_new_password" class="block font-semibold text-slate-700 mb-1">كلمة المرور الجديدة</label>
                        <div class="relative">
                            <input type="password" name="password" id="acc_new_password" required minlength="8"
                                   class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 pl-8 font-mono focus:bg-white focus:border-primary focus:outline-none">
                            <button type="button" onclick="togglePasswordVisibility('acc_new_password', 'acc_eye_2')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary cursor-pointer" aria-label="إظهار">
                                <i id="acc_eye_2" class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="acc_confirm_password" class="block font-semibold text-slate-700 mb-1">تأكيد كلمة المرور</label>
                        <div class="relative">
                            <input type="password" name="password_confirmation" id="acc_confirm_password" required minlength="8"
                                   class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 pl-8 font-mono focus:bg-white focus:border-primary focus:outline-none">
                            <button type="button" onclick="togglePasswordVisibility('acc_confirm_password', 'acc_eye_3')" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary cursor-pointer" aria-label="إظهار">
                                <i id="acc_eye_3" class="fa-regular fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="pt-1 flex justify-end">
                        <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded-md text-xs cursor-pointer transition inline-flex items-center gap-1.5">
                            <i class="fa-solid fa-check text-[11px]"></i>
                            <span>حفظ التغيير</span>
                        </button>
                    </div>
                </form>
            </div>

            <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden flex-1 flex flex-col">
                <div class="border-b border-slate-100 px-3.5 py-2.5 flex items-center justify-between">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-user-tag text-primary"></i>
                        <span>الأدوار والصلاحيات</span>
                    </span>
                    <span class="font-mono text-[11px] text-slate-500"><?php echo e(count($effectivePermissions)); ?> صلاحية</span>
                </div>
                <div class="p-3.5 space-y-2.5 text-xs">
                    <div class="flex flex-wrap gap-1.5">
                        <?php $__empty_1 = true; $__currentLoopData = $user->roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $role): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <span class="px-2.5 py-0.5 rounded bg-primary/5 text-primary border border-primary/20 font-semibold text-[11px]">
                                <?php echo e($role->role_name); ?>

                            </span>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <span class="text-slate-400 text-[11px]">بدون دور محدد</span>
                        <?php endif; ?>
                    </div>

                    <?php if(count($effectivePermissions) > 0): ?>
                        <details class="pt-2 border-t border-slate-100">
                            <summary class="text-[11px] font-bold text-primary hover:underline cursor-pointer select-none">
                                عرض قائمة الصلاحيات المعتمدة (<?php echo e(count($effectivePermissions)); ?>)
                            </summary>
                            <div class="flex flex-wrap gap-1.5 mt-2 max-h-40 overflow-y-auto no-scrollbar">
                                <?php $__currentLoopData = $effectivePermissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $permCode): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <?php $meta = $permMeta[$permCode] ?? null; ?>
                                    <span class="px-2 py-0.5 rounded bg-slate-50 border border-slate-200 text-slate-700 text-[10.5px] font-medium" title="<?php echo e($permCode); ?>">
                                        <?php echo e($meta['operation_name'] ?? $permCode); ?>

                                    </span>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>
                        </details>
                    <?php else: ?>
                        <div class="pt-2 border-t border-slate-100 text-slate-400 text-[11px]">عرض الملف الشخصي فقط</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        
        <div class="lg:col-span-7 flex flex-col gap-2">
            <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden">
                <div class="border-b border-slate-100 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-key text-primary"></i>
                        <span>رموز API (<?php echo e($tokens->count()); ?>)</span>
                    </span>
                    <a href="<?php echo e(route('developer.api_docs')); ?>" class="text-[11px] font-bold text-primary hover:underline inline-flex items-center gap-1">
                        <i class="fa-solid fa-terminal text-[10px]"></i> توثيق API
                    </a>
                </div>

                <form method="POST" action="<?php echo e(route('account.tokens.store')); ?>" class="p-3 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-12 gap-2 items-end text-xs">
                    <?php echo csrf_field(); ?>
                    <div class="sm:col-span-5">
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">اسم الرمز</label>
                        <input type="text" name="token_name" required placeholder="اسم التطبيق..."
                               class="w-full bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1.5 focus:bg-white focus:border-primary focus:outline-none">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">الصلاحية</label>
                        <select name="abilities" class="w-full bg-slate-50 border border-slate-300 rounded-md px-2 py-1.5 font-semibold focus:bg-white focus:border-primary focus:outline-none">
                            <option value="read">قراءة فقط</option>
                            <?php if($canIssueWriteToken): ?>
                                <option value="read,write">قراءة وكتابة</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1" title="0 = بلا انتهاء">الأيام</label>
                        <input type="number" name="expires_days" value="90" min="0" max="3650" title="0 = بلا انتهاء"
                               class="w-full bg-slate-50 border border-slate-300 rounded-md px-2 py-1.5 font-mono focus:bg-white focus:border-primary focus:outline-none">
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="w-full bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1.5 rounded-md text-xs cursor-pointer transition">
                            + إنشاء
                        </button>
                    </div>
                </form>

                
                <div class="md:hidden divide-y divide-slate-100">
                    <?php $__empty_1 = true; $__currentLoopData = $tokens; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tok): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <div class="p-3 text-xs flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-slate-900 truncate"><?php echo e($tok->token_name); ?></div>
                                <div class="text-[11px] text-slate-500 font-mono" dir="ltr">
                                    <?php echo e($tok->isExpired() ? 'منتهي' : $tok->abilities); ?> · <?php echo e($tok->expires_at ? $tok->expires_at->format('Y-m-d') : 'بلا انتهاء'); ?>

                                </div>
                            </div>
                            <form method="POST" action="<?php echo e(route('account.tokens.destroy', $tok->token_id)); ?>" onsubmit="return confirm('تأكيد إلغاء هذا الرمز البرمجي؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:bg-rose-50 rounded border border-slate-200 text-xs cursor-pointer" title="إلغاء">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <div class="p-4 text-center text-slate-400 text-xs">لا توجد رموز مسجلة.</div>
                    <?php endif; ?>
                </div>

                
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-50/70 text-slate-600 font-bold border-b border-slate-200 text-[11px]">
                            <tr>
                                <th class="p-2 px-3">الاسم</th>
                                <th class="p-2 px-3">النطاق</th>
                                <th class="p-2 px-3 text-center">آخر استخدام</th>
                                <th class="p-2 px-3 text-center">الانتهاء</th>
                                <th class="p-2 px-3 text-center w-16">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $tokens; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tok): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <tr class="hover:bg-slate-50/70 transition">
                                    <td class="p-2 px-3 font-bold text-slate-900"><?php echo e($tok->token_name); ?></td>
                                    <td class="p-2 px-3 text-[11px] text-slate-700">
                                        <?php echo e($tok->abilities === 'read,write' ? 'قراءة وكتابة' : 'قراءة فقط'); ?>

                                    </td>
                                    <td class="p-2 px-3 text-center font-mono text-[11px] text-slate-500" dir="ltr">
                                        <?php echo e($tok->last_used_at ? $tok->last_used_at->format('Y-m-d H:i') : '—'); ?>

                                    </td>
                                    <td class="p-2 px-3 text-center font-mono text-[11px] <?php echo e($tok->isExpired() ? 'text-rose-600 font-bold' : 'text-slate-600'); ?>" dir="ltr">
                                        <?php echo e($tok->expires_at ? $tok->expires_at->format('Y-m-d') : 'بلا انتهاء'); ?>

                                    </td>
                                    <td class="p-2 px-3 text-center">
                                        <form method="POST" action="<?php echo e(route('account.tokens.destroy', $tok->token_id)); ?>" onsubmit="return confirm('تأكيد إلغاء هذا الرمز البرمجي؟')" class="inline">
                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                            <button type="submit" class="p-1 px-1.5 rounded text-rose-600 hover:text-rose-800 hover:bg-rose-50 border border-slate-200 text-xs cursor-pointer transition" title="إلغاء الرمز">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <tr><td colspan="5" class="p-4 text-center text-slate-400">لا توجد رموز مسجلة.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            
            <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden flex-1 flex flex-col">
                <div class="border-b border-slate-100 px-3.5 py-2.5 flex items-center justify-between shrink-0">
                    <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                        <i class="fa-solid fa-clock-rotate-left text-primary"></i>
                        <span>آخر النشاطات</span>
                    </span>
                    <span class="font-mono text-[11px] text-slate-500"><?php echo e($recentLogs->count()); ?></span>
                </div>
                <div class="divide-y divide-slate-100 flex-1 overflow-y-auto no-scrollbar max-h-60">
                    <?php $__empty_1 = true; $__currentLoopData = $recentLogs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $log): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <div class="px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs hover:bg-slate-50/70">
                            <span class="font-bold <?php echo e($log->actionBadgeClass()); ?>" title="<?php echo e($log->action_code); ?>">
                                <?php echo e($log->actionLabel()); ?>

                            </span>
                            <div class="font-mono text-[11px] text-slate-500 flex items-center gap-1.5 shrink-0" dir="ltr">
                                <span><?php echo e($log->ip_address ?: '127.0.0.1'); ?></span>
                                <span class="text-slate-300">•</span>
                                <span><?php echo e($log->occurred_at ? $log->occurred_at->format('Y-m-d H:i') : '—'); ?></span>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <div class="p-4 text-center text-slate-400 text-xs">لا توجد حركات مسجلة.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
function copyNewApiToken(btn) {
    const tokenEl = document.getElementById('plain-token-box');
    const txt = tokenEl ? tokenEl.textContent.trim() : '';
    if (!navigator.clipboard || !txt) return;
    navigator.clipboard.writeText(txt);
    const label = btn.querySelector('span');
    if (label) label.textContent = 'تم النسخ ✓';
    setTimeout(() => {
        if (label) label.textContent = 'نسخ';
    }, 1800);
}
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\account\show.blade.php ENDPATH**/ ?>