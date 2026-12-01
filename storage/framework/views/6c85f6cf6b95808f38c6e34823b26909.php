<?php
    $appliesLabels = [
        'employee' => 'ملف الكادر',
        'qualification' => 'المؤهل العلمي',
        'decision' => 'القرارات الإدارية',
        'employment' => 'التكليف الوظيفي',
        'general' => 'عام',
    ];
?>


<div id="md-panel-ranks" data-tab-panel="ranks" class="<?php echo e($tab === 'ranks' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">الرتب الأكاديمية</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-rank')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة رتبة</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $ranks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->rank_name_ar); ?></span>
                    <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">#<?php echo e($item->rank_order); ?> • <?php echo e($item->rank_code); ?></span>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->rank_name_en ?: '—'); ?></span>
                    <div class="inline-flex items-center gap-1">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.ranks.update', $item->academic_rank_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-rank', 'modal-edit-rank', {rank_code:'edit_rank_code', rank_name_ar:'edit_rank_name_ar', rank_name_en:'edit_rank_name_en', rank_order:'edit_rank_order'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.ranks.destroy', $item->academic_rank_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد رتب مسجلة</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الترتيب</th>
                    <th class="px-3 py-2">الرمز</th>
                    <th class="px-3 py-2">الاسم بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $ranks; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono font-bold"><?php echo e($item->rank_order); ?></td>
                        <td class="px-3 py-2 font-mono"><?php echo e($item->rank_code); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->rank_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->rank_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.ranks.update', $item->academic_rank_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-rank', 'modal-edit-rank', {rank_code:'edit_rank_code', rank_name_ar:'edit_rank_name_ar', rank_name_en:'edit_rank_name_en', rank_order:'edit_rank_order'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.ranks.destroy', $item->academic_rank_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '5','title' => 'لا توجد رتب مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '5','title' => 'لا توجد رتب مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-grades" data-tab-panel="grades" class="<?php echo e($tab === 'grades' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">الدرجات الوظيفية (الخدمة المدنية)</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-grade')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة درجة</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->grade_name_ar); ?></span>
                    <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded"><?php echo e($item->grade_code); ?></span>
                </div>
                <?php if($item->grade_name_en): ?>
                    <div class="text-[11px] text-slate-500 font-mono"><?php echo e($item->grade_name_en); ?></div>
                <?php endif; ?>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->description ?: '—'); ?></span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.grades.update', $item->job_grade_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-grade', 'modal-edit-grade', {grade_code:'edit_grade_code', grade_name_ar:'edit_grade_name_ar', grade_name_en:'edit_grade_name_en', description:'edit_grade_description'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.grades.destroy', $item->job_grade_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد درجات وظيفية</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">المسمى بالعربية</th>
                    <th class="px-3 py-2">المسمى بالإنجليزية</th>
                    <th class="px-3 py-2">الوصف</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $grades; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono"><?php echo e($item->grade_code); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->grade_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->grade_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->description ?: '—'); ?></td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.grades.update', $item->job_grade_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-grade', 'modal-edit-grade', {grade_code:'edit_grade_code', grade_name_ar:'edit_grade_name_ar', grade_name_en:'edit_grade_name_en', description:'edit_grade_description'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.grades.destroy', $item->job_grade_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '5','title' => 'لا توجد درجات وظيفية']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '5','title' => 'لا توجد درجات وظيفية']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-statuses" data-tab-panel="statuses" class="<?php echo e($tab === 'statuses' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">الحالات الوظيفية</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-status')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة حالة</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->status_name_ar); ?></span>
                    <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active_status ? 'نشط' : 'غير نشط','tone' => $item->is_active_status ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active_status ? 'نشط' : 'غير نشط'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active_status ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span class="font-mono"><?php echo e($item->status_code); ?><?php echo e($item->status_name_en ? ' • ' . $item->status_name_en : ''); ?></span>
                    <div class="inline-flex items-center gap-1">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.statuses.update', $item->employment_status_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditStatus(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.statuses.destroy', $item->employment_status_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد حالات مسجلة</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">اسم الحالة بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">تُحتسب ضمن رأس العمل</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono"><?php echo e($item->status_code); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->status_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->status_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active_status ? 'نعم (نشط)' : 'لا (غير نشط)','tone' => $item->is_active_status ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active_status ? 'نعم (نشط)' : 'لا (غير نشط)'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active_status ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.statuses.update', $item->employment_status_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditStatus(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.statuses.destroy', $item->employment_status_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '5','title' => 'لا توجد حالات مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '5','title' => 'لا توجد حالات مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-job_positions" data-tab-panel="job_positions" class="<?php echo e($tab === 'job_positions' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">المواقف الوظيفية</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-position')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة موقف</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $jobPositions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->position_name_ar); ?></span>
                    <div class="flex items-center gap-1.5">
                        <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded"><?php echo e($item->position_code); ?></span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->position_name_en ?: '—'); ?></span>
                    <div class="inline-flex items-center gap-1">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.positions.update', $item->job_position_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-position', 'modal-edit-position', {position_code:'edit_position_code', position_name_ar:'edit_position_name_ar', position_name_en:'edit_position_name_en', is_active:'edit_position_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.positions.destroy', $item->job_position_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد مواقف وظيفية مسجلة</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">المسمى بالعربية</th>
                    <th class="px-3 py-2">المسمى بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $jobPositions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono"><?php echo e($item->position_code); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->position_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->position_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.positions.update', $item->job_position_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-position', 'modal-edit-position', {position_code:'edit_position_code', position_name_ar:'edit_position_name_ar', position_name_en:'edit_position_name_en', is_active:'edit_position_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.positions.destroy', $item->job_position_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '5','title' => 'لا توجد مواقف وظيفية مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '5','title' => 'لا توجد مواقف وظيفية مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-payroll_statuses" data-tab-panel="payroll_statuses" class="<?php echo e($tab === 'payroll_statuses' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">حالات كشف الراتب</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-payrollstatus')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة حالة راتب</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $payrollStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->status_name_ar); ?></span>
                    <div class="flex items-center gap-1.5">
                        <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded"><?php echo e($item->status_code); ?></span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>النطاق: <?php echo e($item->scope === 'academic' ? 'أكاديمي' : ($item->scope === 'administrative' ? 'إداري' : 'الجميع')); ?></span>
                    <div class="inline-flex items-center gap-1">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.payroll_statuses.update', $item->payroll_status_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-payrollstatus', 'modal-edit-payrollstatus', {status_code:'edit_ps_code', status_name_ar:'edit_ps_name_ar', scope:'edit_ps_scope', is_active:'edit_ps_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.payroll_statuses.destroy', $item->payroll_status_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد حالات كشف راتب مسجلة</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">الحالة</th>
                    <th class="px-3 py-2">النطاق</th>
                    <th class="px-3 py-2 text-center">مفعلة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $payrollStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono"><?php echo e($item->status_code); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->status_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-600"><?php echo e($item->scope === 'academic' ? 'أكاديمي' : ($item->scope === 'administrative' ? 'إداري' : 'الجميع')); ?></td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.payroll_statuses.update', $item->payroll_status_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-payrollstatus', 'modal-edit-payrollstatus', {status_code:'edit_ps_code', status_name_ar:'edit_ps_name_ar', scope:'edit_ps_scope', is_active:'edit_ps_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.payroll_statuses.destroy', $item->payroll_status_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '5','title' => 'لا توجد حالات كشف راتب مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '5','title' => 'لا توجد حالات كشف راتب مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-doc_types" data-tab-panel="doc_types" class="<?php echo e($tab === 'doc_types' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">أنواع الوثائق الأرشيفية</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-doctype')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة نوع وثيقة</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->type_name_ar); ?></span>
                    <div class="flex items-center gap-1">
                        <?php if($item->is_required_by_default): ?>
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => 'إلزامي','tone' => 'amber']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'إلزامي','tone' => 'amber']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        <?php endif; ?>
                        <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded"><?php echo e($item->type_code); ?></span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($appliesLabels[$item->applies_to] ?? $item->applies_to); ?><?php echo e($item->type_name_en ? ' • ' . $item->type_name_en : ''); ?></span>
                    <div class="inline-flex items-center gap-1">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.doctypes.update', $item->document_type_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-doctype', 'modal-edit-doctype', {type_code:'edit_doctype_code', type_name_ar:'edit_doctype_name_ar', type_name_en:'edit_doctype_name_en', applies_to:'edit_doctype_applies_to', is_required_by_default:'edit_doctype_is_required', is_active:'edit_doctype_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.doctypes.destroy', $item->document_type_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد أنواع وثائق</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">اسم النوع بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2">ينطبق على</th>
                    <th class="px-3 py-2 text-center">مطلوب افتراضياً</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono"><?php echo e($item->type_code); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->type_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->type_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2"><?php echo e($appliesLabels[$item->applies_to] ?? $item->applies_to); ?></td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_required_by_default ? 'نعم' : 'اختياري','tone' => $item->is_required_by_default ? 'amber' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_required_by_default ? 'نعم' : 'اختياري'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_required_by_default ? 'amber' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.doctypes.update', $item->document_type_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-doctype', 'modal-edit-doctype', {type_code:'edit_doctype_code', type_name_ar:'edit_doctype_name_ar', type_name_en:'edit_doctype_name_en', applies_to:'edit_doctype_applies_to', is_required_by_default:'edit_doctype_is_required', is_active:'edit_doctype_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.doctypes.destroy', $item->document_type_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '7','title' => 'لا توجد أنواع وثائق']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '7','title' => 'لا توجد أنواع وثائق']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-job_titles" data-tab-panel="job_titles" class="<?php echo e($tab === 'job_titles' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">المسميات الوظيفية</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-jobtitle')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة مسمى</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $jobTitles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->title_name_ar); ?></span>
                    <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->title_name_en ?: '—'); ?></span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.jobtitles.update', $item->job_title_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-jobtitle', 'modal-edit-jobtitle', {title_name_ar:'edit_jobtitle_name_ar', title_name_en:'edit_jobtitle_name_en', is_active:'edit_jobtitle_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.jobtitles.destroy', $item->job_title_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد مسميات وظيفية</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">المسمى بالعربية</th>
                    <th class="px-3 py-2">المسمى بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $jobTitles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->title_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->title_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.jobtitles.update', $item->job_title_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-jobtitle', 'modal-edit-jobtitle', {title_name_ar:'edit_jobtitle_name_ar', title_name_en:'edit_jobtitle_name_en', is_active:'edit_jobtitle_is_active'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.jobtitles.destroy', $item->job_title_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '4','title' => 'لا توجد مسميات وظيفية']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '4','title' => 'لا توجد مسميات وظيفية']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-decision_types" data-tab-panel="decision_types" class="<?php echo e($tab === 'decision_types' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">أنواع القرارات الإدارية</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-decisiontype')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة نوع قرار</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $decisionTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->type_name_ar); ?></span>
                    <div class="flex items-center gap-1">
                        <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded"><?php echo e($item->type_code); ?></span>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->type_name_en ? $item->type_name_en . ' • ' : ''); ?>تاريخ انتهاء: <strong class="text-slate-700"><?php echo e($item->requires_end_date ? 'نعم' : 'لا'); ?></strong></span>
                    <div class="inline-flex items-center gap-1">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.decisiontypes.update', $item->decision_type_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditDecisionType(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.decisiontypes.destroy', $item->decision_type_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد أنواع قرارات</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">اسم النوع بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">يتطلب تاريخ انتهاء</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $decisionTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono"><?php echo e($item->type_code); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->type_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->type_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->requires_end_date ? 'نعم' : 'لا','tone' => $item->requires_end_date ? 'info' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->requires_end_date ? 'نعم' : 'لا'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->requires_end_date ? 'info' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.decisiontypes.update', $item->decision_type_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditDecisionType(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.decisiontypes.destroy', $item->decision_type_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '6','title' => 'لا توجد أنواع قرارات']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '6','title' => 'لا توجد أنواع قرارات']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-universities" data-tab-panel="universities" class="<?php echo e($tab === 'universities' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">الجامعات المانحة للمؤهلات</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-university')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة جامعة</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $universities; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="font-bold text-slate-900"><?php echo e($item->university_name_ar); ?></div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->country?->country_name_ar ?? '—'); ?></span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.universities.update', $item->university_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-university', 'modal-edit-university', {university_name_ar:'edit_university_name_ar', country_id:'edit_university_country_id'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.universities.destroy', $item->university_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد جامعات مسجلة</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">اسم الجامعة</th>
                    <th class="px-3 py-2">الدولة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $universities; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->university_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-600"><?php echo e($item->country?->country_name_ar ?? '—'); ?></td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.universities.update', $item->university_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-university', 'modal-edit-university', {university_name_ar:'edit_university_name_ar', country_id:'edit_university_country_id'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.universities.destroy', $item->university_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '3','title' => 'لا توجد جامعات مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '3','title' => 'لا توجد جامعات مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-specializations" data-tab-panel="specializations" class="<?php echo e($tab === 'specializations' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">التخصصات العلمية (العامة والدقيقة)</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-specialization')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة تخصص</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $specializations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->specialization_name_ar); ?></span>
                    <div class="flex items-center gap-1">
                        <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->specialization_type === 'general' ? 'تخصص عام' : 'تخصص دقيق','tone' => $item->specialization_type === 'general' ? 'info' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->specialization_type === 'general' ? 'تخصص عام' : 'تخصص دقيق'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->specialization_type === 'general' ? 'info' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                    </div>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->parent?->specialization_name_ar ?? ($item->specialization_name_en ?: '—')); ?></span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.specializations.update', $item->specialization_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditSpecialization(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.specializations.destroy', $item->specialization_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد تخصصات مسجلة</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">التخصص بالعربية</th>
                    <th class="px-3 py-2">التخصص بالإنجليزية</th>
                    <th class="px-3 py-2">النوع</th>
                    <th class="px-3 py-2">التخصص الرئيسي</th>
                    <th class="px-3 py-2 text-center">الحالة</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $specializations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->specialization_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->specialization_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->specialization_type === 'general' ? 'تخصص عام' : 'تخصص دقيق','tone' => $item->specialization_type === 'general' ? 'info' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->specialization_type === 'general' ? 'تخصص عام' : 'تخصص دقيق'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->specialization_type === 'general' ? 'info' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2"><?php echo e($item->parent?->specialization_name_ar ?? '—'); ?></td>
                        <td class="px-3 py-2 text-center">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $item->is_active ? 'مفعل' : 'معطل','tone' => $item->is_active ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'مفعل' : 'معطل'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item->is_active ? 'success' : 'neutral')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $attributes = $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__attributesOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62)): ?>
<?php $component = $__componentOriginal8c81617a70e11bcf247c4db924ab1b62; ?>
<?php unset($__componentOriginal8c81617a70e11bcf247c4db924ab1b62); ?>
<?php endif; ?>
                        </td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.specializations.update', $item->specialization_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditSpecialization(this)" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.specializations.destroy', $item->specialization_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '6','title' => 'لا توجد تخصصات مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '6','title' => 'لا توجد تخصصات مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-qualification_levels" data-tab-panel="qualification_levels" class="<?php echo e($tab === 'qualification_levels' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">المستويات العلمية للمؤهلات</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-quallevel')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة مستوى علمي</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $qualificationLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->level_name_ar); ?></span>
                    <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded">#<?php echo e($item->level_order); ?> • <?php echo e($item->level_code); ?></span>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->level_name_en ?: '—'); ?></span>
                    <div class="inline-flex items-center gap-1">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.quallevels.update', $item->qualification_level_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-quallevel', 'modal-edit-quallevel', {level_code:'edit_quallevel_code', level_name_ar:'edit_quallevel_name_ar', level_name_en:'edit_quallevel_name_en', level_order:'edit_quallevel_order'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.quallevels.destroy', $item->qualification_level_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد مستويات علمية مسجلة</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2">الترتيب</th>
                    <th class="px-3 py-2">الكود</th>
                    <th class="px-3 py-2">المستوى بالعربية</th>
                    <th class="px-3 py-2">المستوى بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $qualificationLevels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono font-bold"><?php echo e($item->level_order); ?></td>
                        <td class="px-3 py-2 font-mono"><?php echo e($item->level_code); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->level_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->level_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.quallevels.update', $item->qualification_level_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-quallevel', 'modal-edit-quallevel', {level_code:'edit_quallevel_code', level_name_ar:'edit_quallevel_name_ar', level_name_en:'edit_quallevel_name_en', level_order:'edit_quallevel_order'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.quallevels.destroy', $item->qualification_level_id)); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '5','title' => 'لا توجد مستويات علمية مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '5','title' => 'لا توجد مستويات علمية مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>


<div id="md-panel-countries" data-tab-panel="countries" class="<?php echo e($tab === 'countries' ? '' : 'hidden'); ?> bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden flex-1 flex flex-col min-h-0">
    <div class="px-3 sm:px-4 py-2.5 sm:py-3 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-slate-800">دليل الدول والجنسيات (Countries)</h3>
        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.create')): ?>
            <button type="button" onclick="openModal('modal-add-country')" class="bg-primary hover:bg-primary-dark text-white px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">+ إضافة دولة</button>
        <?php endif; ?>
    </div>
    <div class="md:hidden divide-y divide-slate-100">
        <?php $__empty_1 = true; $__currentLoopData = $countries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
            <div class="p-3 text-xs space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-slate-900"><?php echo e($item->country_name_ar); ?></span>
                    <span class="font-mono text-[10.5px] bg-slate-100 px-2 py-0.5 rounded uppercase"><?php echo e($item->iso_code ?: '—'); ?></span>
                </div>
                <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span><?php echo e($item->country_name_en ?: '—'); ?></span>
                    <div class="inline-flex items-center gap-1 shrink-0">
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                            <button type="button" data-update-url="<?php echo e(route('master_data.countries.update', $item->country_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-country', 'modal-edit-country', {country_name_ar:'edit_country_name_ar', country_name_en:'edit_country_name_en', iso_code:'edit_country_iso_code'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                        <?php endif; ?>
                        <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                            <form method="POST" action="<?php echo e(route('master_data.countries.destroy', $item->country_id)); ?>" class="inline" onsubmit="return confirm('تأكيد حذف الدولة؟')">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
            <div class="p-6 text-center text-slate-400 text-xs">لا توجد دول مسجلة</div>
        <?php endif; ?>
    </div>
    <div class="hidden md:block overflow-x-auto no-scrollbar">
        <table class="w-full text-right text-xs">
            <thead class="bg-slate-50 text-slate-500 border-b border-slate-200">
                <tr>
                    <th class="px-3 py-2 w-24">رمز ISO</th>
                    <th class="px-3 py-2">اسم الدولة بالعربية</th>
                    <th class="px-3 py-2">الاسم بالإنجليزية</th>
                    <th class="px-3 py-2 text-center">الإجراءات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $countries; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-3 py-2 font-mono uppercase"><?php echo e($item->iso_code ?: '—'); ?></td>
                        <td class="px-3 py-2 font-bold text-slate-800"><?php echo e($item->country_name_ar); ?></td>
                        <td class="px-3 py-2 text-slate-500"><?php echo e($item->country_name_en ?: '—'); ?></td>
                        <td class="px-3 py-2 text-center whitespace-nowrap">
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.update')): ?>
                                <button type="button" data-update-url="<?php echo e(route('master_data.countries.update', $item->country_id)); ?>" data-payload='<?php echo json_encode($item, 15, 512) ?>' onclick="openEditModalFromBtn(this, 'form-edit-country', 'modal-edit-country', {country_name_ar:'edit_country_name_ar', country_name_en:'edit_country_name_en', iso_code:'edit_country_iso_code'})" class="p-1 px-1.5 text-slate-600 hover:text-primary hover:bg-slate-100 rounded border border-slate-200 transition text-xs cursor-pointer" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                            <?php endif; ?>
                            <?php if(($currentUser ?? \App\Models\AppUser::current())?->hasPermission('master_data.delete')): ?>
                                <form method="POST" action="<?php echo e(route('master_data.countries.destroy', $item->country_id)); ?>" class="inline" onsubmit="return confirm('تأكيد حذف الدولة؟')">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="p-1 px-1.5 text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded border border-slate-200 transition text-xs cursor-pointer" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['colspan' => '4','title' => 'لا توجد دول مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['colspan' => '4','title' => 'لا توجد دول مسجلة']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $attributes = $__attributesOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__attributesOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal074a021b9d42f490272b5eefda63257c)): ?>
<?php $component = $__componentOriginal074a021b9d42f490272b5eefda63257c; ?>
<?php unset($__componentOriginal074a021b9d42f490272b5eefda63257c); ?>
<?php endif; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\master_data\partials\_lookup_tables.blade.php ENDPATH**/ ?>