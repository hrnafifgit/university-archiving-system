<?php $__env->startSection('title', 'جامعة إب - إدارة المستخدمين والصلاحيات الهرمية'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $activeRole = $roles->firstWhere('role_id', $selectedRoleId) ?? $roles->first();
    $activeMatrixUser = $allUsersForMatrix->firstWhere('user_id', $selectedUserId) ?? $allUsersForMatrix->first();
?>
<div id="users-workspace" class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    <!-- شريط واحد موحد: التبويبات + أدوات التبويب النشط -->
    <div class="bg-white border border-slate-200 p-2 px-3 flex flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none">

        <div class="flex flex-wrap items-center gap-2 flex-1 min-w-0 text-xs">
            <!-- التبويبات الرئيسية (تبديل فوري للجزء المحدد دون إعادة تحميل الصفحة) -->
            <div class="inline-flex items-center bg-slate-100 p-0.5 rounded-md border border-slate-200 shrink-0">
                <button type="button" id="tab-btn-users" onclick="switchUsersTab('users')"
                        class="px-2.5 py-1 rounded text-xs font-bold transition flex items-center gap-1.5 cursor-pointer <?php echo e($activeTab === 'users' ? 'bg-primary text-white shadow-xs' : 'text-slate-700 hover:text-slate-900'); ?>">
                    <i class="fa-solid fa-users text-[11px]"></i>
                    <span>المستخدمون</span>
                </button>
                <button type="button" id="tab-btn-matrix" onclick="switchUsersTab('matrix')"
                        class="px-2.5 py-1 rounded text-xs font-bold transition flex items-center gap-1.5 cursor-pointer <?php echo e($activeTab === 'matrix' ? 'bg-primary text-white shadow-xs' : 'text-slate-700 hover:text-slate-900'); ?>">
                    <i class="fa-solid fa-table-cells text-[11px]"></i>
                    <span>مصفوفة الصلاحيات</span>
                </button>
            </div>

            <!-- أدوات تبويب المستخدمين -->
            <div id="toolbar-users-controls" class="flex flex-wrap items-center gap-1.5 flex-1 min-w-0 <?php echo e($activeTab === 'users' ? '' : 'hidden'); ?>">
                <form method="GET" action="<?php echo e(route('users.index')); ?>" class="flex flex-wrap items-center gap-1.5 flex-1 min-w-0">
                    <div class="relative w-full sm:w-48 shrink-0">
                        <input type="text" name="search" value="<?php echo e(request('search')); ?>" data-auto-filter
                               placeholder="بحث باسم المستخدم أو الكادر..."
                               class="w-full bg-slate-50 border border-slate-300 px-2.5 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white pr-7 font-medium rounded-md">
                        <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                    </div>

                    <select name="role_code" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-32">
                        <option value="">كافة الأدوار</option>
                        <?php $__currentLoopData = $roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($r->role_code); ?>" <?php echo e(request('role_code') == $r->role_code ? 'selected' : ''); ?>><?php echo e($r->role_name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>

                    <select name="scope_level" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-28">
                        <option value="">كافة النطاقات</option>
                        <option value="system" <?php echo e(request('scope_level') == 'system' ? 'selected' : ''); ?>>نظام شامل</option>
                        <option value="university" <?php echo e(request('scope_level') == 'university' ? 'selected' : ''); ?>>الجامعة</option>
                        <option value="faculty" <?php echo e(request('scope_level') == 'faculty' ? 'selected' : ''); ?>>الكلية</option>
                        <option value="department" <?php echo e(request('scope_level') == 'department' ? 'selected' : ''); ?>>القسم</option>
                        <option value="self" <?php echo e(request('scope_level') == 'self' ? 'selected' : ''); ?>>ذاتي</option>
                    </select>

                    <select name="status" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-32">
                        <option value="">كل الحالات</option>
                        <option value="active" <?php echo e(request('status') === 'active' ? 'selected' : ''); ?>>الحسابات النشطة</option>
                        <option value="inactive" <?php echo e(request('status') === 'inactive' ? 'selected' : ''); ?>>الحسابات المعطلة</option>
                    </select>

                    <?php if(request('search') || request('role_code') || request('scope_level') || request('status')): ?>
                        <a href="<?php echo e(route('users.index')); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1 px-2 rounded-md text-xs transition border border-slate-300" title="إلغاء التصفية">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- أدوات تبويب مصفوفة الصلاحيات -->
            <div id="toolbar-matrix-controls" class="flex flex-wrap items-center gap-2 <?php echo e($activeTab === 'matrix' ? '' : 'hidden'); ?>">
                <div class="inline-flex items-center bg-slate-100 p-0.5 rounded-md border border-slate-200 shrink-0">
                    <a href="<?php echo e(route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $activeRole?->role_id])); ?>"
                       onclick="event.preventDefault(); loadMatrixSection(this.href)"
                       class="px-2.5 py-1 rounded font-bold transition <?php echo e($matrixMode === 'roles' ? 'bg-slate-800 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'); ?>">
                        الأدوار
                    </a>
                    <a href="<?php echo e(route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $activeMatrixUser?->user_id])); ?>"
                       onclick="event.preventDefault(); loadMatrixSection(this.href)"
                       class="px-2.5 py-1 rounded font-bold transition <?php echo e($matrixMode === 'users' ? 'bg-slate-800 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'); ?>">
                        صلاحيات المستخدمين
                    </a>
                </div>

                <?php if($matrixMode === 'roles'): ?>
                    <select onchange="if(this.value) loadMatrixSection(this.value)"
                            aria-label="اختر الدور الوظيفي"
                            class="bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1 text-xs font-bold text-slate-800 focus:outline-none focus:border-primary min-w-52">
                        <?php $__currentLoopData = $roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e(route('users.index', ['tab' => 'matrix', 'mode' => 'roles', 'role_id' => $r->role_id])); ?>"
                                    <?php echo e($activeRole && $activeRole->role_id === $r->role_id ? 'selected' : ''); ?>>
                                <?php echo e($r->role_name); ?> (<?php echo e($r->role_code); ?>)
                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                <?php else: ?>
                    <select onchange="if(this.value) loadMatrixSection(this.value)"
                            aria-label="اختر المستخدم"
                            class="bg-slate-50 border border-slate-300 rounded-md px-2.5 py-1 text-xs font-bold text-slate-800 focus:outline-none focus:border-primary min-w-56">
                        <?php $__empty_1 = true; $__currentLoopData = $allUsersForMatrix; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $mu): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <?php
                                $muRoleLabel = $mu->roles->pluck('role_name')->implode('، ') ?: 'بدون دور';
                            ?>
                            <option value="<?php echo e(route('users.index', ['tab' => 'matrix', 'mode' => 'users', 'user_id' => $mu->user_id])); ?>"
                                    <?php echo e($activeMatrixUser && $activeMatrixUser->user_id === $mu->user_id ? 'selected' : ''); ?>>
                                <?php echo e($mu->username); ?> — <?php echo e($muRoleLabel); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <option value="">لا يوجد مستخدمون</option>
                        <?php endif; ?>
                    </select>
                <?php endif; ?>
            </div>
        </div>

        <!-- أزرار الإجراءات على اليسار -->
        <div class="flex flex-wrap items-center justify-end gap-1.5 shrink-0 text-xs">
            <div id="toolbar-users-actions" class="flex flex-wrap items-center gap-1.5 <?php echo e($activeTab === 'users' ? '' : 'hidden'); ?>">
                <div class="hidden sm:flex items-center gap-1 font-mono text-[11px]">
                    <span class="bg-slate-100 border border-slate-200 text-slate-700 px-2 py-1 rounded-md">الكل: <strong><?php echo e($stats['total_users']); ?></strong></span>
                    <span class="bg-slate-50 border border-slate-200 text-slate-600 px-2 py-1 rounded-md">نشط: <strong><?php echo e($stats['active_users']); ?></strong></span>
                </div>
                <button type="button" onclick="openModal('modal-create-user')" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1.5 rounded-md text-xs transition flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <i class="fa-solid fa-plus text-xs"></i> مستخدم جديد
                </button>
            </div>

            <div id="toolbar-matrix-actions" class="flex flex-wrap items-center gap-1.5 <?php echo e($activeTab === 'matrix' ? '' : 'hidden'); ?>">
                <button type="button" onclick="openModal('modal-create-role')"
                        class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-bold px-2.5 py-1.5 rounded-md transition flex items-center gap-1 cursor-pointer">
                    <i class="fa-solid fa-plus text-[11px] text-primary"></i>
                    <span>إضافة دور</span>
                </button>

                <?php if($matrixMode === 'roles' && $activeRole): ?>
                    <button type="button"
                            data-update-url="<?php echo e(route('users.roles.update', $activeRole->role_id)); ?>"
                            data-role='<?php echo json_encode($activeRole, 15, 512) ?>'
                            onclick="openEditRoleModal(this)"
                            class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-bold px-2.5 py-1.5 rounded-md transition flex items-center gap-1 cursor-pointer">
                        <i class="fa-solid fa-pen-to-square text-[11px]"></i>
                        <span>تعديل الدور</span>
                    </button>

                    <?php if($activeRole->role_code !== 'SUPER_ADMIN'): ?>
                        <form method="POST" action="<?php echo e(route('users.roles.destroy', $activeRole->role_id)); ?>"
                              onsubmit="return confirm('تأكيد حذف الدور [<?php echo e($activeRole->role_name); ?>] نهائياً؟')"
                              class="inline">
                            <?php echo csrf_field(); ?>
                            <?php echo method_field('DELETE'); ?>
                            <button type="submit"
                                    class="bg-white hover:bg-rose-50 text-rose-700 border border-rose-200 font-bold px-2.5 py-1.5 rounded-md transition flex items-center gap-1 cursor-pointer">
                                <i class="fa-solid fa-trash-can text-[11px]"></i>
                                <span>حذف</span>
                            </button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if(($matrixMode === 'roles' && $activeRole) || ($matrixMode === 'users' && $activeMatrixUser)): ?>
                    <button type="submit" form="matrix-permissions-form"
                            class="bg-primary hover:bg-primary-dark text-white font-bold px-3.5 py-1.5 rounded-md transition flex items-center gap-1.5 shadow-xs cursor-pointer">
                        <i class="fa-solid fa-floppy-disk text-[11px]"></i>
                        <span>حفظ الصلاحيات</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- لوحة جدول المستخدمين -->
    <div id="panel-users" class="flex-1 flex flex-col lg:min-h-0 <?php echo e($activeTab === 'users' ? '' : 'hidden'); ?>">

    <!-- 2. جدول المستخدمين -->
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">
        <!-- بطاقات الهاتف -->
        <div class="md:hidden divide-y divide-slate-100">
            <?php $__empty_1 = true; $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="font-mono font-bold text-slate-900 flex items-center gap-1.5">
                                <span class="truncate"><?php echo e($u->username); ?></span>
                                <?php if($u->username === 'admin'): ?>
                                    <span class="text-[10px] font-sans font-semibold bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded border border-slate-200">رئيسي</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-[11px] text-slate-500 truncate mt-0.5">
                                <?php if($u->employee): ?>
                                    <a href="<?php echo e(route('employees.show', $u->employee->employee_id)); ?>" class="text-primary hover:underline font-semibold" target="_blank"><?php echo e($u->employee->full_name_ar); ?></a>
                                <?php else: ?>
                                    <span class="text-slate-400">غير مرتبط بكادر</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="shrink-0" title="<?php echo e($u->is_active ? 'نشط' : 'معطل'); ?>">
                            <i class="fa-solid <?php echo e($u->is_active ? 'fa-circle-check text-primary' : 'fa-circle-xmark text-rose-500'); ?> text-sm"></i>
                        </span>
                    </div>

                    <div class="flex flex-wrap gap-1">
                        <?php $__currentLoopData = $u->roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $role): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold bg-slate-100 text-slate-700 border border-slate-200"><?php echo e($role->role_name); ?></span>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        <?php if($u->directPermissions->count() > 0): ?>
                            <span class="px-2 py-0.5 rounded text-[10.5px] font-semibold bg-slate-50 text-slate-600 border border-slate-200">+<?php echo e($u->directPermissions->count()); ?> استثنائية</span>
                        <?php endif; ?>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-500 pt-1 border-t border-slate-100">
                        <span><?php echo e(match($u->scope_level) { 'system' => 'نظام شامل', 'university' => 'الجامعة', 'faculty' => 'الكلية', 'department' => 'القسم', default => 'ذاتي' }); ?> · <?php echo e($u->scopeUnit?->unit_name_ar ?? '—'); ?></span>
                        <div class="flex items-center gap-1">
                            <button type="button" data-update-url="<?php echo e(route('users.update', $u->user_id)); ?>" data-user='<?php echo json_encode($u->load('roles', 'directPermissions'), 512) ?>' onclick="openEditUserModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل">
                                <i class="fa-solid fa-pen-to-square"></i>
                            </button>
                            <button type="button" data-perm-url="<?php echo e(route('users.direct_permissions.update', $u->user_id)); ?>" data-user='<?php echo json_encode($u, 15, 512) ?>' onclick="openDirectPermModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="الصلاحيات الاستثنائية">
                                <i class="fa-solid fa-key"></i>
                            </button>
                            <?php if($u->username !== 'admin'): ?>
                                <form method="POST" action="<?php echo e(route('users.toggle', $u->user_id)); ?>" class="inline">
                                    <?php echo csrf_field(); ?>
                                    <button type="submit" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="<?php echo e($u->is_active ? 'تعطيل' : 'تفعيل'); ?>">
                                        <i class="fa-solid <?php echo e($u->is_active ? 'fa-ban' : 'fa-check'); ?>"></i>
                                    </button>
                                </form>
                                <form method="POST" action="<?php echo e(route('users.destroy', $u->user_id)); ?>" class="inline" onsubmit="return confirm('تأكيد حذف حساب المستخدم [<?php echo e($u->username); ?>] نهائياً؟')">
                                    <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                    <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="py-10 text-center text-slate-400 font-medium px-4">
                    <i class="fa-solid fa-users text-3xl text-slate-300 mb-2 block"></i>
                    لا توجد حسابات مطابقة لمعايير البحث.
                </div>
            <?php endif; ?>
        </div>

        <!-- جدول الديسكتوب الرسمي -->
        <div class="hidden md:block flex-1 overflow-x-auto overflow-y-auto min-h-0">
            <table class="w-full table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none">
                    <tr>
                        <th class="py-2.5 px-3 w-10 text-center text-slate-500">#</th>
                        <th class="py-2.5 px-3 w-36 text-slate-900">اسم المستخدم</th>
                        <th class="py-2.5 px-3 w-44 text-slate-700">الكادر المرتبط</th>
                        <th class="py-2.5 px-3 w-44 text-slate-700">الأدوار</th>
                        <th class="py-2.5 px-3 w-28 text-slate-700">نطاق الوصول</th>
                        <th class="py-2.5 px-3 text-slate-700">الوحدة التنظيمية</th>
                        <th class="py-2.5 px-3 w-20 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-3 w-32 text-center text-slate-700">آخر دخول</th>
                        <th class="py-2.5 px-3 w-40 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800">
                    <?php $__empty_1 = true; $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr class="hover:bg-slate-50/80 transition <?php echo e($loop->iteration % 2 == 0 ? 'bg-slate-50/30' : 'bg-white'); ?>">
                            <td class="py-2.5 px-3 text-center text-slate-400 font-mono"><?php echo e($loop->iteration); ?></td>
                            <td class="py-2.5 px-3 font-mono font-bold text-slate-900 truncate">
                                <?php echo e($u->username); ?>

                                <?php if($u->username === 'admin'): ?>
                                    <span class="text-[10px] font-sans font-semibold bg-slate-100 text-slate-600 px-1.5 py-0.5 rounded border border-slate-200 mr-1">رئيسي</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-3 max-w-0 truncate">
                                <?php if($u->employee): ?>
                                    <a href="<?php echo e(route('employees.show', $u->employee->employee_id)); ?>" class="text-primary hover:underline font-bold truncate block" target="_blank" title="<?php echo e($u->employee->full_name_ar); ?>">
                                        <?php echo e($u->employee->full_name_ar); ?>

                                    </a>
                                <?php else: ?>
                                    <span class="text-slate-400 font-normal">غير مرتبط</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-3">
                                <div class="flex flex-wrap gap-1">
                                    <?php $__currentLoopData = $u->roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $role): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <span class="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200"
                                              title="<?php echo e($role->description ?: $role->role_code); ?>">
                                            <?php echo e($role->role_name); ?>

                                        </span>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                    <?php if($u->directPermissions->count() > 0): ?>
                                        <span class="px-1.5 py-0.5 rounded text-[10.5px] font-medium bg-slate-50 text-slate-600 border border-slate-200" title="صلاحيات استثنائية إضافية (منح مباشر)">
                                            +<?php echo e($u->directPermissions->count()); ?> استثنائية
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 whitespace-nowrap">
                                <?php echo e(match($u->scope_level) {
                                    'system'     => 'نظام شامل',
                                    'university' => 'الجامعة',
                                    'faculty'    => 'الكلية',
                                    'department' => 'القسم',
                                    default      => 'ذاتي'
                                }); ?>

                                <?php if(($u->data_domain ?? 'all') !== 'all'): ?>
                                    <span class="block text-[10px] text-slate-500 font-normal"><?php echo e($u->data_domain_label); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700 max-w-0 truncate overflow-hidden" title="<?php echo e($u->scopeUnit?->unit_name_ar ?? ''); ?>">
                                <?php echo e($u->scopeUnit?->unit_name_ar ?? '—'); ?>

                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <i class="fa-solid <?php echo e($u->is_active ? 'fa-circle-check text-primary' : 'fa-circle-xmark text-rose-500'); ?> text-sm" title="<?php echo e($u->is_active ? 'نشط' : 'معطل'); ?>"></i>
                            </td>
                            <td class="py-2.5 px-3 text-center font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                <?php echo e($u->last_login_at ? $u->last_login_at->format('Y-m-d H:i') : '—'); ?>

                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                <div class="flex items-center justify-center gap-1">
                                    <button type="button" data-update-url="<?php echo e(route('users.update', $u->user_id)); ?>" data-user='<?php echo json_encode($u->load('roles', 'directPermissions'), 512) ?>' onclick="openEditUserModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل المستخدم والأدوار">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    <button type="button" data-perm-url="<?php echo e(route('users.direct_permissions.update', $u->user_id)); ?>" data-user='<?php echo json_encode($u, 15, 512) ?>' onclick="openDirectPermModal(this)" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="الصلاحيات الاستثنائية الإضافية (منح مباشر)">
                                        <i class="fa-solid fa-key"></i>
                                    </button>

                                    <?php if($u->username !== 'admin'): ?>
                                        <form method="POST" action="<?php echo e(route('users.toggle', $u->user_id)); ?>" class="inline">
                                            <?php echo csrf_field(); ?>
                                            <button type="submit" class="p-1 px-1.5 text-slate-600 hover:text-slate-900 hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="<?php echo e($u->is_active ? 'تعطيل الحساب' : 'تفعيل الحساب'); ?>">
                                                <i class="fa-solid <?php echo e($u->is_active ? 'fa-ban' : 'fa-check'); ?>"></i>
                                            </button>
                                        </form>

                                        <form method="POST" action="<?php echo e(route('users.destroy', $u->user_id)); ?>" class="inline" onsubmit="return confirm('تأكيد حذف حساب المستخدم [<?php echo e($u->username); ?>] نهائياً؟')">
                                            <?php echo csrf_field(); ?>
                                            <?php echo method_field('DELETE'); ?>
                                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-400 font-medium">
                                <i class="fa-solid fa-users text-3xl text-slate-300 mb-2 block"></i>
                                لا توجد حسابات مطابقة لمعايير البحث.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    </div>

    <!-- لوحة مصفوفة الصلاحيات -->
    <div id="panel-matrix" class="flex-1 flex flex-col lg:min-h-0 <?php echo e($activeTab === 'matrix' ? '' : 'hidden'); ?>">
        <?php echo $__env->make('users.partials._permissions_matrix', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    </div>

</div>

<!-- ============================================================== -->
<!-- 4. النوافذ المنبثقة: إنشاء مستخدم / تعديل مستخدم / مصفوفة الأدوار -->
<!-- ============================================================== -->

<!-- نافذة إنشاء مستخدم جديد -->
<div id="modal-create-user" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-primary text-white px-4 py-2.5 flex justify-between items-center shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-user-plus"></i> حساب جديد
            </span>
            <button type="button" onclick="closeModal('modal-create-user')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="<?php echo e(route('users.store')); ?>" class="p-3.5 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="role_driven" value="1">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">اسم الدخول <span class="text-rose-600">*</span></label>
                    <input type="text" name="username" required maxlength="100" dir="ltr" autocomplete="off" placeholder="ahmed.ali"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">كلمة المرور <span class="text-rose-600">*</span></label>
                    <input type="password" name="password" required minlength="8" dir="ltr" autocomplete="new-password" placeholder="8+ أحرف وأرقام"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:border-primary focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الدور الوظيفي (يحدد الصلاحيات والنطاق تلقائياً) <span class="text-rose-600">*</span></label>
                    <select name="role_id" id="create_role_id" required onchange="syncRoleFormFields('create')" class="w-full bg-white border border-slate-300 rounded px-2.5 py-2 font-bold text-slate-800 focus:border-primary focus:outline-none">
                        <option value="">-- اختر الدور الوظيفي --</option>
                        <?php $__currentLoopData = $roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php $rProf = \App\Support\StaffConstants::ROLE_PROFILES[$r->role_code] ?? null; ?>
                            <option value="<?php echo e($r->role_id); ?>"
                                    data-role-code="<?php echo e($r->role_code); ?>"
                                    data-summary="<?php echo e($rProf['summary'] ?? $r->description); ?>"
                                    data-requires-unit="<?php echo e(!empty($rProf['requires_unit']) ? '1' : '0'); ?>"
                                    data-requires-emp="<?php echo e(!empty($rProf['requires_employee']) ? '1' : '0'); ?>">
                                <?php echo e($r->role_name); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <div id="create_role_summary" class="hidden mt-1.5 px-2.5 py-1.5 rounded bg-primary-surface border border-primary/20 text-primary text-[11px] font-semibold"></div>
                </div>

                <div id="create_unit_wrapper" class="sm:col-span-2 hidden">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الكلية / الوحدة التنظيمية المسندة <span class="text-rose-600">*</span></label>
                    <select name="scope_unit_id" id="create_scope_unit_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- حدد الكلية --</option>
                        <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($u->organizational_unit_id); ?>"><?php echo e($u->unit_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div id="create_emp_wrapper" class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                        ربط بملف الكادر
                        <span id="create_emp_hint" class="text-[10px] font-normal text-slate-400">(اختياري — مطلوب لحساب الموظف العادي لعرض ملفه الشخصي)</span>
                    </label>
                    <select name="employee_id" id="create_employee_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- بدون ربط --</option>
                        <?php $__currentLoopData = $employees; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $emp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($emp->employee_id); ?>"><?php echo e($emp->full_name_ar); ?> (<?php echo e($emp->employee_number ?? '—'); ?>)</option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div class="sm:col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" value="1" checked id="create_is_active" class="rounded text-primary focus:ring-primary">
                    <label for="create_is_active" class="font-bold text-slate-700 cursor-pointer">حساب نشط</label>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2.5 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-create-user')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-1.5 rounded text-xs font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded text-xs cursor-pointer">حفظ</button>
            </div>
        </form>
    </div>
</div>

<!-- نافذة تعديل مستخدم -->
<div id="modal-edit-user" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex justify-between items-center shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-user-pen"></i> تعديل الحساب
            </span>
            <button type="button" onclick="closeModal('modal-edit-user')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-edit-user" method="POST" action="" class="p-3.5 space-y-3 text-xs overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>
            <input type="hidden" name="role_driven" value="1">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">اسم الدخول <span class="text-rose-600">*</span></label>
                    <input type="text" name="username" id="edit_username" required maxlength="100" dir="ltr"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold focus:border-primary focus:outline-none">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">كلمة مرور جديدة (اختياري)</label>
                    <input type="password" name="password" minlength="8" dir="ltr" autocomplete="new-password" placeholder="اتركه فارغاً للإبقاء"
                           class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono focus:border-primary focus:outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الدور الوظيفي (يحدد الصلاحيات والنطاق تلقائياً) <span class="text-rose-600">*</span></label>
                    <select name="role_id" id="edit_role_id" required onchange="syncRoleFormFields('edit')" class="w-full bg-white border border-slate-300 rounded px-2.5 py-2 font-bold text-slate-800 focus:border-primary focus:outline-none">
                        <option value="">-- اختر الدور الوظيفي --</option>
                        <?php $__currentLoopData = $roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php $rProf = \App\Support\StaffConstants::ROLE_PROFILES[$r->role_code] ?? null; ?>
                            <option value="<?php echo e($r->role_id); ?>"
                                    data-role-code="<?php echo e($r->role_code); ?>"
                                    data-summary="<?php echo e($rProf['summary'] ?? $r->description); ?>"
                                    data-requires-unit="<?php echo e(!empty($rProf['requires_unit']) ? '1' : '0'); ?>"
                                    data-requires-emp="<?php echo e(!empty($rProf['requires_employee']) ? '1' : '0'); ?>">
                                <?php echo e($r->role_name); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <div id="edit_role_summary" class="hidden mt-1.5 px-2.5 py-1.5 rounded bg-primary-surface border border-primary/20 text-primary text-[11px] font-semibold"></div>
                </div>

                <div id="edit_unit_wrapper" class="sm:col-span-2 hidden">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">الكلية / الوحدة التنظيمية المسندة <span class="text-rose-600">*</span></label>
                    <select name="scope_unit_id" id="edit_scope_unit_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- حدد الكلية --</option>
                        <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($u->organizational_unit_id); ?>"><?php echo e($u->unit_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div id="edit_emp_wrapper" class="sm:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                        ربط بملف الكادر
                        <span id="edit_emp_hint" class="text-[10px] font-normal text-slate-400">(اختياري — مطلوب لحساب الموظف العادي لعرض ملفه الشخصي)</span>
                    </label>
                    <select name="employee_id" id="edit_employee_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                        <option value="">-- بدون ربط --</option>
                        <?php $__currentLoopData = $employees; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $emp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($emp->employee_id); ?>"><?php echo e($emp->full_name_ar); ?> (<?php echo e($emp->employee_number ?? '—'); ?>)</option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div class="sm:col-span-2 flex items-center gap-2">
                    <input type="checkbox" name="is_active" value="1" id="edit_is_active" class="rounded text-primary focus:ring-primary">
                    <label for="edit_is_active" class="font-bold text-slate-700 cursor-pointer">حساب نشط</label>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2.5 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-edit-user')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-1.5 rounded text-xs font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded text-xs cursor-pointer">حفظ</button>
            </div>
        </form>
    </div>
</div>

<!-- نافذة الصلاحيات الاستثنائية للمستخدم (علاقة صلاحية_استثنائية — منح إضافي فقط) -->
<?php $groupedPermissions = $permissions->groupBy(fn($p) => $p->screen_name ?: 'صلاحيات عامة'); ?>
<div id="modal-direct-permissions" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-2xl max-h-[85vh] flex flex-col overflow-hidden">
        <div class="bg-slate-800 text-white p-3 px-4 flex justify-between items-center border-b border-slate-700 shrink-0">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-key text-slate-300"></i> الصلاحيات الاستثنائية الإضافية — <span id="dp_username_label" class="font-mono"></span>
            </span>
            <button type="button" onclick="closeModal('modal-direct-permissions')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-direct-permissions" method="POST" action="" class="flex-1 flex flex-col min-h-0">
            <?php echo csrf_field(); ?>
            <div class="p-3.5 sm:p-4 space-y-3 overflow-y-auto text-xs flex-1">
                <div class="p-2.5 bg-slate-50 border border-slate-200 rounded text-slate-700 text-[11px]">
                    <i class="fa-solid fa-circle-info ml-1 text-slate-500"></i>
                    تُمنح هذه الصلاحيات كإضافة مباشرة فوق صلاحيات الدور (منح إضافي فقط).
                </div>
                <div class="relative">
                    <input type="text" placeholder="تصفية الصلاحيات..." oninput="filterPermissionCards('#modal-direct-permissions', this.value)" class="w-full bg-white border border-slate-300 rounded-md pr-8 pl-3 py-1.5 text-xs focus:border-primary focus:outline-none">
                    <i class="fa-solid fa-search absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
                </div>
                <div class="space-y-3" id="dp-checkboxes-container">
                    <?php $__currentLoopData = $groupedPermissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $screenName => $screenPerms): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="perm-screen-group space-y-1.5">
                            <div class="text-[11px] font-extrabold text-slate-800 flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                <span><?php echo e($screenName); ?></span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <?php $__currentLoopData = $screenPerms; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $perm): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <label class="perm-item-card flex items-start gap-2 cursor-pointer bg-slate-50 p-2 rounded border border-slate-200 hover:border-slate-400" data-perm-search="<?php echo e(strtolower(($perm->screen_name ?? '') . ' ' . ($perm->operation_name ?? '') . ' ' . ($perm->description ?? '') . ' ' . $perm->permission_code)); ?>">
                                        <input type="checkbox" name="permissions[]" value="<?php echo e($perm->permission_id); ?>" class="dp-chk rounded text-primary focus:ring-primary mt-0.5">
                                        <div class="leading-tight min-w-0">
                                            <span class="font-bold text-slate-800 block text-[11px]"><?php echo e($perm->operation_name ?: $perm->permission_code); ?></span>
                                            <?php if($perm->description): ?>
                                                <span class="text-[10px] text-slate-500 block"><?php echo e($perm->description); ?></span>
                                            <?php endif; ?>
                                            <span class="text-[9.5px] font-mono text-slate-400"><?php echo e($perm->permission_code); ?></span>
                                        </div>
                                    </label>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
            <div class="p-3 bg-slate-100 border-t border-slate-200 flex justify-end gap-2 shrink-0">
                <button type="button" onclick="closeModal('modal-direct-permissions')" class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold px-4 py-1.5 rounded text-xs cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-5 py-1.5 rounded text-xs cursor-pointer">حفظ الصلاحيات الاستثنائية</button>
            </div>
        </form>
    </div>
</div>

<script>
    function filterPermissionCards(modalSelector, query) {
        const modal = document.querySelector(modalSelector);
        if (!modal) return;
        const q = (query || '').trim().toLowerCase();
        modal.querySelectorAll('.perm-screen-group').forEach(group => {
            let visibleInGroup = 0;
            group.querySelectorAll('.perm-item-card').forEach(card => {
                const hay = card.getAttribute('data-perm-search') || '';
                const show = q === '' || hay.includes(q);
                card.classList.toggle('hidden', !show);
                if (show) visibleInGroup++;
            });
            group.classList.toggle('hidden', visibleInGroup === 0);
        });
    }
    function openModal(id) {
        const m = document.getElementById(id);
        if (m) m.classList.remove('hidden');
    }

    function closeModal(id) {
        const m = document.getElementById(id);
        if (m) m.classList.add('hidden');
    }

    function syncRoleFormFields(prefix) {
        const selectEl = document.getElementById(prefix + '_role_id');
        const unitWrap = document.getElementById(prefix + '_unit_wrapper');
        const unitSel = document.getElementById(prefix + '_scope_unit_id');
        const summaryEl = document.getElementById(prefix + '_role_summary');
        const empHint = document.getElementById(prefix + '_emp_hint');
        const empSel = document.getElementById(prefix + '_employee_id');
        if (!selectEl) return;

        const opt = selectEl.options[selectEl.selectedIndex];
        const summary = opt ? (opt.getAttribute('data-summary') || '') : '';
        const requiresUnit = opt && opt.getAttribute('data-requires-unit') === '1';
        const requiresEmp = opt && opt.getAttribute('data-requires-emp') === '1';

        if (summaryEl) {
            summaryEl.textContent = summary;
            summaryEl.classList.toggle('hidden', summary === '');
        }
        if (unitWrap && unitSel) {
            unitWrap.classList.toggle('hidden', !requiresUnit);
            unitSel.required = !!requiresUnit;
            if (!requiresUnit) {
                unitSel.value = '';
            }
        }
        if (empHint && empSel) {
            empHint.textContent = requiresEmp
                ? '(مطلوب لهذا الدور ليعرض الموظف ملفه الشخصي)'
                : '(اختياري — لربط الحساب بملف كادر في النظام)';
            empHint.classList.toggle('text-amber-700', !!requiresEmp);
            empHint.classList.toggle('font-bold', !!requiresEmp);
        }
    }

    function openEditUserModal(btnOrUser) {
        const isEl = btnOrUser instanceof HTMLElement;
        const user = isEl ? JSON.parse(btnOrUser.getAttribute('data-user') || '{}') : btnOrUser;
        const updateUrl = isEl ? btnOrUser.getAttribute('data-update-url') : '';
        if (updateUrl) {
            document.getElementById('form-edit-user').action = updateUrl;
        }
        document.getElementById('edit_username').value = user.username || '';
        document.getElementById('edit_scope_unit_id').value = user.scope_unit_id || '';
        document.getElementById('edit_employee_id').value = user.employee_id || '';
        document.getElementById('edit_is_active').checked = !!user.is_active;

        const primaryRoleId = (user.roles && user.roles.length > 0) ? user.roles[0].role_id : '';
        const editRoleSel = document.getElementById('edit_role_id');
        if (editRoleSel) {
            editRoleSel.value = primaryRoleId;
        }
        syncRoleFormFields('edit');

        openModal('modal-edit-user');
    }

    function openDirectPermModal(btn) {
        const user = JSON.parse(btn.getAttribute('data-user') || '{}');
        const permUrl = btn.getAttribute('data-perm-url') || '';
        document.getElementById('form-direct-permissions').action = permUrl;
        document.getElementById('dp_username_label').textContent = user.username || '';
        const directIds = (user.direct_permissions || []).map(p => p.permission_id);
        document.querySelectorAll('#dp-checkboxes-container .dp-chk').forEach(chk => {
            chk.checked = directIds.includes(chk.value);
        });
        openModal('modal-direct-permissions');
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('[id^="modal-"]').forEach(el => el.classList.add('hidden'));
        }
    });

    document.querySelectorAll('[id^="modal-"]').forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === this) closeModal(this.id);
        });
    });

    function openEditRoleModal(btn) {
        const role = JSON.parse(btn.getAttribute('data-role') || '{}');
        const updateUrl = btn.getAttribute('data-update-url') || '';
        const form = document.getElementById('form-edit-role');
        if (form && updateUrl) form.action = updateUrl;

        const nameEl = document.getElementById('edit_role_name');
        const codeEl = document.getElementById('edit_role_code');
        const descEl = document.getElementById('edit_role_description');
        if (nameEl) nameEl.value = role.role_name || '';
        if (codeEl) {
            codeEl.value = role.role_code || '';
            codeEl.readOnly = role.role_code === 'SUPER_ADMIN';
            codeEl.classList.toggle('bg-slate-100', role.role_code === 'SUPER_ADMIN');
        }
        if (descEl) descEl.value = role.description || '';
        openModal('modal-edit-role');
    }

    function syncMatrixToggles() {
        const allChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk'));
        if (allChks.length === 0) return;

        document.querySelectorAll('#matrix-permissions-form .matrix-row-toggle').forEach(rowToggle => {
            const row = rowToggle.getAttribute('data-row');
            const rowChks = allChks.filter(c => c.getAttribute('data-row') === row);
            rowToggle.disabled = rowChks.length === 0;
            rowToggle.checked = rowChks.length > 0 && rowChks.every(c => c.checked);
        });

        document.querySelectorAll('#matrix-permissions-form .matrix-col-toggle').forEach(colToggle => {
            const col = colToggle.getAttribute('data-col');
            const colChks = allChks.filter(c => c.getAttribute('data-col') === col);
            colToggle.disabled = colChks.length === 0;
            colToggle.checked = colChks.length > 0 && colChks.every(c => c.checked);
        });

        const checkedCount = allChks.filter(c => c.checked).length;
        const countBadge = document.getElementById('matrix-selected-count');
        if (countBadge) {
            countBadge.textContent = checkedCount + ' / ' + allChks.length + ' محددة';
        }
    }

    function toggleMatrixRow(rowIdx, checked) {
        document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk[data-row="' + rowIdx + '"]').forEach(c => {
            c.checked = !!checked;
        });
        syncMatrixToggles();
    }

    function toggleMatrixCol(colKey, checked) {
        document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk[data-col="' + colKey + '"]').forEach(c => {
            c.checked = !!checked;
        });
        syncMatrixToggles();
    }

    function toggleMatrixAll() {
        const allChks = Array.from(document.querySelectorAll('#matrix-permissions-form .matrix-perm-chk'));
        if (allChks.length === 0) return;
        const shouldCheck = !allChks.every(c => c.checked);
        allChks.forEach(c => { c.checked = shouldCheck; });
        syncMatrixToggles();
    }

    function switchUsersTab(tab) {
        const isMatrix = tab === 'matrix';
        const btnUsers = document.getElementById('tab-btn-users');
        const btnMatrix = document.getElementById('tab-btn-matrix');
        const activeCls = ['bg-primary', 'text-white', 'shadow-xs'];
        const idleCls = ['text-slate-700', 'hover:text-slate-900'];

        if (btnUsers && btnMatrix) {
            activeCls.forEach(c => {
                btnUsers.classList.toggle(c, !isMatrix);
                btnMatrix.classList.toggle(c, isMatrix);
            });
            idleCls.forEach(c => {
                btnUsers.classList.toggle(c, isMatrix);
                btnMatrix.classList.toggle(c, !isMatrix);
            });
        }

        document.getElementById('toolbar-users-controls')?.classList.toggle('hidden', isMatrix);
        document.getElementById('toolbar-users-actions')?.classList.toggle('hidden', isMatrix);
        document.getElementById('panel-users')?.classList.toggle('hidden', isMatrix);

        document.getElementById('toolbar-matrix-controls')?.classList.toggle('hidden', !isMatrix);
        document.getElementById('toolbar-matrix-actions')?.classList.toggle('hidden', !isMatrix);
        document.getElementById('panel-matrix')?.classList.toggle('hidden', !isMatrix);

        const url = new URL(window.location.href);
        url.searchParams.set('tab', isMatrix ? 'matrix' : 'users');
        window.history.replaceState({}, '', url.toString());

        if (isMatrix) syncMatrixToggles();
    }

    async function loadMatrixSection(url) {
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) {
                window.location.href = url;
                return;
            }
            const html = await res.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');

            ['toolbar-matrix-controls', 'toolbar-matrix-actions', 'panel-matrix'].forEach(id => {
                const nextEl = doc.getElementById(id);
                const currEl = document.getElementById(id);
                if (nextEl && currEl) {
                    currEl.replaceWith(nextEl);
                }
            });

            window.history.replaceState({}, '', url);
            switchUsersTab('matrix');
        } catch (e) {
            window.location.href = url;
        }
    }

    document.addEventListener('DOMContentLoaded', syncMatrixToggles);
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/users/index.blade.php ENDPATH**/ ?>