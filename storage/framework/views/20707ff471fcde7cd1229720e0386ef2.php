<?php
    $actions = \App\Support\StaffConstants::PERMISSION_ACTIONS;
    $screens = array_diff_key(
        \App\Support\StaffConstants::PERMISSION_SCREENS,
        array_flip(\App\Support\StaffConstants::SYSTEM_ADMIN_ONLY_SCREENS)
    );

    // فهرسة الصلاحيات حسب (screen_key => [action_key => AppPermission])
    $permsByMatrix = [];
    foreach ($permissions as $perm) {
        $sk = $perm->screen_key;
        $ak = $perm->action_key;
        if (!$sk || !$ak) {
            $meta = \App\Support\StaffConstants::PERMISSION_METADATA[$perm->permission_code] ?? null;
            $sk = $meta['screen_key'] ?? null;
            $ak = $meta['action_key'] ?? null;
        }
        if ($sk && $ak) {
            $permsByMatrix[$sk][$ak] = $perm;
        }
    }

    $activeRole = $roles->firstWhere('role_id', $selectedRoleId) ?? $roles->first();

    $isSelfTarget = ($matrixMode === 'roles' && $activeRole?->role_code === 'EMPLOYEE_SELF')
        || ($matrixMode === 'users' && $activeMatrixUser?->isSelfOnly());
    if ($isSelfTarget) {
        $screens = array_diff_key(
            $screens,
            array_flip(\App\Support\StaffConstants::EMPLOYEE_SELF_EXCLUDED_SCREENS)
        );
    }

    $activeRolePermIds = $activeRole ? $activeRole->permissions->pluck('permission_id')->all() : [];
    $inheritedPermIds = $activeMatrixUser
        ? $activeMatrixUser->roles->flatMap(fn ($r) => $r->permissions->pluck('permission_id'))->unique()->values()->all()
        : [];
    $directPermIds = $activeMatrixUser
        ? $activeMatrixUser->directPermissions->pluck('permission_id')->all()
        : [];
?>

<!-- مصفوفة الصلاحيات الاحترافية (الشاشة × الإجراء) -->
<div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col lg:min-h-0 overflow-hidden">
    <?php if(($matrixMode === 'roles' && $activeRole) || ($matrixMode === 'users' && $activeMatrixUser)): ?>
        <?php
            $currentScopeLevel = $matrixMode === 'roles'
                ? $activeRole->effectiveScopeLevel()
                : ($activeMatrixUser->scope_level ?? 'university');
            $currentStaffTypes = $matrixMode === 'roles'
                ? $activeRole->effectiveStaffTypes()
                : $activeMatrixUser->effectiveStaffTypes();
            $isAllTypes = in_array('all', $currentStaffTypes, true);
        ?>

        <form id="matrix-permissions-form"
              method="POST"
              action="<?php echo e($matrixMode === 'roles' ? route('users.role_permissions.update') : route('users.direct_permissions.update', $activeMatrixUser->user_id)); ?>"
              class="flex-1 flex flex-col min-h-0">
            <?php echo csrf_field(); ?>
            <?php if($matrixMode === 'roles'): ?>
                <input type="hidden" name="role_id" value="<?php echo e($activeRole->role_id); ?>">
            <?php else: ?>
                <input type="hidden" name="redirect_tab" value="matrix">
            <?php endif; ?>
            <input type="hidden" name="scope_configured" value="1">

            
            <div class="px-3 py-1.5 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs shrink-0 select-none">
                <div class="flex items-center gap-2 min-w-0">
                    <i class="fa-solid fa-table-cells text-primary text-xs"></i>
                    <?php if($matrixMode === 'roles'): ?>
                        <span class="font-extrabold text-primary truncate"><?php echo e($activeRole->role_name); ?></span>
                    <?php else: ?>
                        <?php $activeUserParts = $activeMatrixUser->matrixDisplayParts(); ?>
                        <span class="font-extrabold text-primary"><?php echo e($activeUserParts['name']); ?></span>
                        <?php if($activeUserParts['meta'] !== ''): ?>
                            <span class="text-[11px] font-normal text-slate-500"><?php echo e($activeUserParts['meta']); ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                    <span id="matrix-selected-count" class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600 font-mono text-[10.5px]"></span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <?php
                        $allowSystemOption = $matrixMode === 'roles'
                            ? $activeRole->role_code === 'SUPER_ADMIN'
                            : $activeMatrixUser->hasRole('SUPER_ADMIN');
                        $scopeOptions = $allowSystemOption
                            ? \App\Support\StaffConstants::SCOPE_LEVELS
                            : \App\Support\StaffConstants::ASSIGNABLE_SCOPE_LEVELS;
                    ?>
                    <select name="<?php echo e($matrixMode === 'roles' ? 'default_scope_level' : 'scope_level'); ?>"
                            id="matrix-scope-level"
                            onchange="toggleMatrixScopeUnit(this.value)"
                            title="النطاق المكاني"
                            class="bg-white border border-slate-300 rounded px-2 py-1 text-xs font-bold text-slate-800 focus:border-primary focus:outline-none">
                        <?php $__currentLoopData = $scopeOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sKey => $sLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($sKey); ?>" <?php echo e($currentScopeLevel === $sKey ? 'selected' : ''); ?>><?php echo e($sLabel); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>

                    <?php if($matrixMode === 'roles' && $activeRole->role_code !== 'SUPER_ADMIN'): ?>
                        <label class="inline-flex items-center gap-1 bg-white border border-slate-200 rounded px-2 py-1 cursor-pointer hover:border-primary transition text-[11px]"
                               title="عند التفعيل فقط يتم تحديث النطاق للمستخدمين أصحاب هذا الدور">
                            <input type="checkbox" name="apply_scope_to_users" value="1" class="rounded text-primary border-slate-300 focus:ring-primary cursor-pointer">
                            <span class="font-semibold text-slate-700">تعميم النطاق</span>
                        </label>
                    <?php endif; ?>

                    <?php if($matrixMode === 'users'): ?>
                        <select name="scope_unit_id" id="matrix-scope-unit-id"
                                title="الوحدة التنظيمية"
                                class="<?php echo e(in_array($currentScopeLevel, ['faculty', 'department'], true) ? '' : 'hidden'); ?> bg-white border border-slate-300 rounded px-2 py-1 text-xs font-semibold text-slate-800 focus:border-primary focus:outline-none">
                            <option value="">-- الوحدة التنظيمية --</option>
                            <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $u): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($u->organizational_unit_id); ?>" <?php echo e($activeMatrixUser->scope_unit_id === $u->organizational_unit_id ? 'selected' : ''); ?>><?php echo e($u->unit_name_ar); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    <?php endif; ?>

                    <div class="flex items-center gap-1.5">
                        <?php $__currentLoopData = \App\Support\StaffConstants::STAFF_CATEGORY_OPTIONS; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $catKey => $catLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <?php $catChecked = $isAllTypes || in_array($catKey, $currentStaffTypes, true); ?>
                            <label class="inline-flex items-center gap-1 bg-white border border-slate-200 rounded px-2 py-1 cursor-pointer hover:border-primary transition">
                                <input type="checkbox"
                                       name="allowed_staff_types[]"
                                       value="<?php echo e($catKey); ?>"
                                       <?php echo e($catChecked ? 'checked' : ''); ?>

                                       class="matrix-staff-type-chk rounded text-primary border-slate-300 focus:ring-primary cursor-pointer">
                                <span class="font-bold text-slate-700"><?php echo e($catLabel); ?></span>
                            </label>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>

                    <button type="button" onclick="toggleMatrixAll()" id="btn-matrix-select-all"
                            class="inline-flex items-center gap-1 text-primary hover:text-primary-dark font-bold cursor-pointer transition px-1.5 py-1"
                            title="تحديد / إلغاء تحديد كافة الصلاحيات">
                        <i class="fa-solid fa-check-double text-[11px]"></i>
                        <span>تحديد الكل</span>
                    </button>
                </div>
            </div>

            <div class="flex-1 overflow-x-auto overflow-y-auto min-h-0">
            <table class="w-full min-w-[760px] text-right text-xs border-collapse">
                <thead class="bg-slate-50/90 text-slate-700 font-bold sticky top-0 z-10 border-b border-slate-200 select-none">
                    <tr>
                        <th class="py-2.5 px-4 w-56 text-slate-800">الشاشة</th>
                        <?php $__currentLoopData = $actions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $actionKey => $actionMeta): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <th class="py-2 px-2 text-center w-24">
                                <div class="flex flex-col items-center justify-center gap-1">
                                    <span class="inline-flex items-center gap-1 text-[11.5px] text-slate-700">
                                        <i class="fa-solid <?php echo e($actionMeta['icon']); ?> text-[10px] text-slate-500"></i>
                                        <span><?php echo e($actionMeta['label']); ?></span>
                                    </span>
                                    <input type="checkbox"
                                           class="matrix-col-toggle w-3.5 h-3.5 rounded text-primary border-slate-300 focus:ring-primary cursor-pointer"
                                           data-col="<?php echo e($actionKey); ?>"
                                           onchange="toggleMatrixCol('<?php echo e($actionKey); ?>', this.checked)"
                                           title="تحديد / إلغاء تحديد عمود <?php echo e($actionMeta['label']); ?>">
                                </div>
                            </th>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        <th class="py-2.5 px-3 w-20 text-center text-slate-700">الكل</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php $__currentLoopData = $screens; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $screenKey => $screenMeta): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php $rowIndex = $loop->index; ?>
                        <tr class="hover:bg-slate-50/70 transition-colors <?php echo e($loop->even ? 'bg-slate-50/30' : 'bg-white'); ?>" data-matrix-row="<?php echo e($rowIndex); ?>">
                            <td class="py-2.5 px-4 font-bold text-slate-800 whitespace-nowrap">
                                <div class="flex items-center gap-2.5">
                                    <span class="w-7 h-7 rounded-md bg-slate-100 text-primary flex items-center justify-center shrink-0 text-xs">
                                        <i class="fa-solid <?php echo e($screenMeta['icon']); ?>"></i>
                                    </span>
                                    <span><?php echo e($screenMeta['name']); ?></span>
                                </div>
                            </td>

                            <?php $__currentLoopData = $actions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $actionKey => $actionMeta): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $perm = $permsByMatrix[$screenKey][$actionKey] ?? null;
                                    $viewPerm = $permsByMatrix[$screenKey]['view'] ?? null;
                                    $rowHasView = !$viewPerm
                                        || ($matrixMode === 'users' && in_array($viewPerm->permission_id, $inheritedPermIds, true))
                                        || ($matrixMode === 'roles'
                                            ? in_array($viewPerm->permission_id, $activeRolePermIds, true)
                                            : in_array($viewPerm->permission_id, $directPermIds, true));
                                ?>
                                <td class="py-2.5 px-2 text-center align-middle">
                                    <?php if(!$perm): ?>
                                        <span class="text-slate-300 font-bold select-none">—</span>
                                    <?php else: ?>
                                        <?php
                                            $isInherited = $matrixMode === 'users' && in_array($perm->permission_id, $inheritedPermIds, true);
                                            $isDependentDisabled = !$isInherited && $actionKey !== 'view' && !$rowHasView;
                                            $isChecked = !$isDependentDisabled && ($matrixMode === 'roles'
                                                ? in_array($perm->permission_id, $activeRolePermIds, true)
                                                : in_array($perm->permission_id, $directPermIds, true));
                                            $defaultTitle = "{$screenMeta['name']} — {$actionMeta['label']} ({$perm->permission_code})";
                                        ?>

                                        <?php if($isInherited): ?>
                                            <span data-matrix-inherited="1"
                                                  data-row="<?php echo e($rowIndex); ?>"
                                                  data-col="<?php echo e($actionKey); ?>"
                                                  class="inline-flex items-center justify-center w-4 h-4 rounded bg-primary/10 border border-primary/30 text-primary text-[10px]"
                                                  title="ممنوحة تلقائياً من الدور (<?php echo e($perm->permission_code); ?>)">
                                                <i class="fa-solid fa-check"></i>
                                            </span>
                                        <?php else: ?>
                                            <input type="checkbox"
                                                   name="permissions[]"
                                                   value="<?php echo e($perm->permission_id); ?>"
                                                   data-row="<?php echo e($rowIndex); ?>"
                                                   data-col="<?php echo e($actionKey); ?>"
                                                   data-default-title="<?php echo e($defaultTitle); ?>"
                                                   onchange="syncMatrixToggles()"
                                                   <?php echo e($isChecked ? 'checked' : ''); ?>

                                                   <?php echo e($isDependentDisabled ? 'disabled' : ''); ?>

                                                   title="<?php echo e($isDependentDisabled ? 'يتطلب تفعيل صلاحية العرض أولاً' : $defaultTitle); ?>"
                                                   class="matrix-perm-chk w-4 h-4 rounded text-primary border-slate-300 focus:ring-primary <?php echo e($isDependentDisabled ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer'); ?>">
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                            <td class="py-2.5 px-3 text-center align-middle">
                                <input type="checkbox"
                                       class="matrix-row-toggle w-4 h-4 rounded text-primary border-slate-300 focus:ring-primary cursor-pointer"
                                       data-row="<?php echo e($rowIndex); ?>"
                                       onchange="toggleMatrixRow(<?php echo e($rowIndex); ?>, this.checked)"
                                       title="تحديد / إلغاء تحديد كافة صلاحيات <?php echo e($screenMeta['name']); ?>">
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
            </table>
            </div>
        </form>
    <?php else: ?>
        <div class="py-12 text-center text-slate-400 text-xs">
            <i class="fa-solid fa-shield-halved text-3xl text-slate-300 mb-2 block"></i>
            لا توجد بيانات لعرضها في المصفوفة.
        </div>
    <?php endif; ?>
</div>

<!-- نافذة إضافة دور جديد -->
<div id="modal-create-role" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-lg overflow-hidden">
        <div class="bg-primary text-white px-4 py-2.5 flex justify-between items-center">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-plus-circle"></i> إضافة دور وظيفي جديد
            </span>
            <button type="button" onclick="closeModal('modal-create-role')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form method="POST" action="<?php echo e(route('users.roles.store')); ?>" class="p-4 space-y-3 text-xs">
            <?php echo csrf_field(); ?>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">اسم الدور <span class="text-rose-600">*</span></label>
                <input type="text" name="role_name" required maxlength="100" placeholder="مثال: مدقق الأرشيف"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:border-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">رمز الدور البرمجي (بالإنجليزية) <span class="text-rose-600">*</span></label>
                <input type="text" name="role_code" required maxlength="50" dir="ltr" placeholder="ARCHIVE_AUDITOR"
                       oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9_]/g, '')"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold uppercase focus:border-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">نسخ الصلاحيات الأولية من دور حالي (اختياري)</label>
                <select name="copy_from_role_id" class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none">
                    <option value="">-- بدء بدون صلاحيات --</option>
                    <?php $__currentLoopData = $roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $r): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($r->role_id); ?>"><?php echo e($r->role_name); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">الوصف</label>
                <textarea name="description" rows="2" maxlength="500" placeholder="وصف مختصر لمهام ونطاق هذا الدور..."
                          class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-create-role')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-1.5 rounded font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded cursor-pointer">إنشاء الدور</button>
            </div>
        </form>
    </div>
</div>

<!-- نافذة تعديل الدور -->
<div id="modal-edit-role" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center p-2.5 sm:p-4 backdrop-blur-xs">
    <div class="bg-white border border-slate-200 rounded-lg shadow-xl w-full max-w-lg overflow-hidden">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex justify-between items-center">
            <span class="font-bold text-xs sm:text-sm flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square"></i> تعديل بيانات الدور
            </span>
            <button type="button" onclick="closeModal('modal-edit-role')" class="text-white/80 hover:text-white text-base font-bold cursor-pointer">✕</button>
        </div>
        <form id="form-edit-role" method="POST" action="" class="p-4 space-y-3 text-xs">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">اسم الدور <span class="text-rose-600">*</span></label>
                <input type="text" name="role_name" id="edit_role_name" required maxlength="100"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-bold focus:border-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">رمز الدور البرمجي <span class="text-rose-600">*</span></label>
                <input type="text" name="role_code" id="edit_role_code" required maxlength="50" dir="ltr"
                       oninput="if(!this.readOnly) this.value = this.value.toUpperCase().replace(/[^A-Z0-9_]/g, '')"
                       class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 font-mono font-bold uppercase focus:border-primary focus:outline-none">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">الوصف</label>
                <textarea name="description" id="edit_role_description" rows="2" maxlength="500"
                          class="w-full bg-white border border-slate-300 rounded px-2.5 py-1.5 focus:border-primary focus:outline-none"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="closeModal('modal-edit-role')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-1.5 rounded font-bold cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-4 py-1.5 rounded cursor-pointer">حفظ التعديلات</button>
            </div>
        </form>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/users/partials/_permissions_matrix.blade.php ENDPATH**/ ?>