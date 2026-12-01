<?php
    $currUnit = $selfEmployee?->current_unit;
    $currEmp = $selfEmployee?->active_employment;
    $unitName = $currUnit?->unit_name_ar ?? 'غير محدد';
    $parentUnit = $currUnit?->parent?->unit_name_ar;
    $statusName = $currEmp?->employmentStatus?->status_name_ar ?? 'غير محدد';
    $selfPerms = session('logged_permissions', []);
    $canSubmitRequests = in_array('change_requests.create', $selfPerms);
    $selfPhotoVer = $selfEmployee?->photoDocument?->currentVersion;
?>

<div class="flex-1 min-h-0 overflow-y-auto no-scrollbar space-y-3 sm:space-y-4 pb-4">
    
    <div class="bg-white rounded-xl border border-slate-200 shadow-2xs p-3.5 sm:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5 sm:gap-4">
        <div class="flex items-start gap-3 sm:gap-4 min-w-0">
            <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-xl overflow-hidden bg-primary-surface border border-primary/20 text-primary flex items-center justify-center text-lg sm:text-xl font-bold shrink-0">
                <?php if($selfPhotoVer): ?>
                    <img src="<?php echo e(route('archive.preview', $selfPhotoVer->document_version_id)); ?>"
                         alt="<?php echo e($selfEmployee->full_name_ar); ?>"
                         class="w-full h-full object-cover">
                <?php elseif($selfEmployee?->gender === 'female'): ?>
                    <i class="fa-solid fa-user"></i>
                <?php else: ?>
                    <i class="fa-solid fa-user-tie"></i>
                <?php endif; ?>
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                    <h2 class="text-sm sm:text-base md:text-lg font-extrabold text-slate-900">
                        <?php echo e($selfEmployee?->full_name_ar ?? session('logged_username')); ?>

                    </h2>
                    <?php if($selfEmployee): ?>
                        <?php if (isset($component)) { $__componentOriginal4d5b0e786e3196d435db236403e91fae = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal4d5b0e786e3196d435db236403e91fae = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.staff-type-badge','data' => ['employee' => $selfEmployee]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('staff-type-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['employee' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($selfEmployee)]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal4d5b0e786e3196d435db236403e91fae)): ?>
<?php $attributes = $__attributesOriginal4d5b0e786e3196d435db236403e91fae; ?>
<?php unset($__attributesOriginal4d5b0e786e3196d435db236403e91fae); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal4d5b0e786e3196d435db236403e91fae)): ?>
<?php $component = $__componentOriginal4d5b0e786e3196d435db236403e91fae; ?>
<?php unset($__componentOriginal4d5b0e786e3196d435db236403e91fae); ?>
<?php endif; ?>
                    <?php endif; ?>
                    <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $statusName,'tone' => 'success']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($statusName),'tone' => 'success']); ?>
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
                <div class="mt-1.5 flex flex-wrap items-center gap-x-3 sm:gap-x-4 gap-y-1 text-xs text-slate-600">
                    <span class="min-w-0"><i class="fa-solid fa-building-columns text-primary ml-1"></i> <?php echo e($parentUnit ? "{$parentUnit} - {$unitName}" : $unitName); ?></span>
                    <?php if($selfEmployee?->employee_number): ?>
                        <span><i class="fa-solid fa-id-badge text-primary ml-1"></i> الرقم الوظيفي: <strong class="font-mono"><?php echo e($selfEmployee->employee_number); ?></strong></span>
                    <?php endif; ?>
                    <?php if($selfEmployee?->national_id): ?>
                        <span><i class="fa-solid fa-address-card text-primary ml-1"></i> الرقم الوطني: <strong class="font-mono"><?php echo e($selfEmployee->national_id); ?></strong></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 w-full lg:w-auto">
            <?php if($selfEmployee): ?>
                <a href="<?php echo e(route('employees.show', $selfEmployee->employee_id)); ?>" class="bg-primary hover:bg-primary-dark text-white px-3.5 py-1.5 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 shadow-xs transition">
                    <i class="fa-solid fa-id-card-clip"></i> ملفي الشخصي
                </a>
                <a href="<?php echo e(route('employees.show', ['id' => $selfEmployee->employee_id, 'tab' => 'docs'])); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 px-3 py-1.5 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 transition">
                    <i class="fa-solid fa-box-archive text-primary"></i> وثائقي
                </a>
                <a href="<?php echo e(route('employees.show', ['id' => $selfEmployee->employee_id, 'tab' => 'decisions'])); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 px-3 py-1.5 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 transition">
                    <i class="fa-solid fa-file-signature text-gold"></i> قراراتي
                </a>
            <?php endif; ?>
            <?php if($canSubmitRequests): ?>
                <a href="<?php echo e(route('change_requests.index')); ?>" class="bg-slate-800 hover:bg-slate-900 text-white px-3.5 py-1.5 rounded-lg text-xs font-bold flex items-center justify-center gap-1.5 shadow-xs transition">
                    <i class="fa-solid fa-code-pull-request"></i> طلبات التعديل
                </a>
            <?php endif; ?>
        </div>
    </div>

    
    <div class="grid grid-cols-2 sm:grid-cols-4 <?php echo e($canSubmitRequests ? 'lg:grid-cols-5' : ''); ?> gap-2.5">
        <div class="bg-white rounded-lg border border-slate-200 p-3 shadow-2xs">
            <div class="text-xs text-slate-500 font-medium">اكتمال الملف</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-primary font-mono"><?php echo e($completionScore ?? 0); ?>%</span>
                <i class="fa-solid fa-shield-halved text-slate-300 text-base"></i>
            </div>
            <div class="mt-2 h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                <div class="h-full bg-primary rounded-full" style="width: <?php echo e(min(100, $completionScore ?? 0)); ?>%"></div>
            </div>
        </div>

        <div class="bg-white rounded-lg border border-slate-200 p-3 shadow-2xs">
            <div class="text-xs text-slate-500 font-medium">المؤهلات</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-slate-800 font-mono"><?php echo e($selfQualificationsCount ?? 0); ?></span>
                <i class="fa-solid fa-graduation-cap text-slate-300 text-base"></i>
            </div>
        </div>

        <a href="<?php echo e(route('archive.index')); ?>" class="bg-white rounded-lg border border-slate-200 hover:border-primary/40 p-3 shadow-2xs transition block">
            <div class="text-xs text-slate-500 font-medium">الوثائق</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-slate-800 font-mono"><?php echo e($selfDocumentsCount ?? 0); ?></span>
                <i class="fa-solid fa-box-archive text-slate-300 text-base"></i>
            </div>
        </a>

        <a href="<?php echo e(route('decisions.index')); ?>" class="bg-white rounded-lg border border-slate-200 hover:border-primary/40 p-3 shadow-2xs transition block">
            <div class="text-xs text-slate-500 font-medium">القرارات</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-slate-800 font-mono"><?php echo e($selfDecisionsCount ?? 0); ?></span>
                <i class="fa-solid fa-file-signature text-slate-300 text-base"></i>
            </div>
        </a>

        <?php if($canSubmitRequests): ?>
        <div class="bg-white rounded-lg border border-slate-200 p-3 shadow-2xs col-span-2 sm:col-span-1">
            <div class="text-xs text-slate-500 font-medium">طلبات التعديل</div>
            <div class="mt-1 flex items-baseline justify-between">
                <span class="text-xl font-extrabold text-slate-800 font-mono"><?php echo e($selfChangeRequestsCount ?? 0); ?></span>
                <span class="text-[11px] text-slate-500 font-mono"><?php echo e($selfPendingCRCount ?? 0); ?> معلق / <?php echo e($selfApprovedCRCount ?? 0); ?> منفذ</span>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="grid grid-cols-1 <?php echo e($canSubmitRequests ? 'lg:grid-cols-3' : 'lg:grid-cols-2'); ?> gap-3">
        
        <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                <h3 class="text-xs font-bold text-slate-800 flex items-center gap-2">
                    <i class="fa-solid fa-file-signature text-gold"></i>
                    قراراتي الإدارية
                </h3>
                <a href="<?php echo e(route('decisions.index')); ?>" class="text-[11px] font-bold text-primary hover:underline">عرض الكل</a>
            </div>
            <div class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $selfDecisions ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dec): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php $decDoc = $dec->documents->first(); $decVer = $decDoc?->currentVersion; ?>
                    <div class="px-3.5 sm:px-4 py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800 truncate">
                                <span class="font-mono text-primary"><?php echo e($dec->decision_number ?: '—'); ?></span>
                                <span class="text-slate-400 mx-1">•</span>
                                <span><?php echo e($dec->type?->type_name_ar ?? 'قرار إداري'); ?></span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-0.5 font-mono">
                                <?php echo e($dec->issue_date?->format('Y-m-d') ?? '—'); ?>

                            </div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $dec->is_valid ? 'سارٍ' : 'منتهٍ','tone' => $dec->is_valid ? 'success' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($dec->is_valid ? 'سارٍ' : 'منتهٍ'),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($dec->is_valid ? 'success' : 'neutral')]); ?>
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
                            <?php if($decVer): ?>
                                <?php
                                    $selfDecViewer = [
                                        'title' => $decDoc->document_title,
                                        'typeName' => $dec->type?->type_name_ar ?? 'قرار إداري',
                                        'autoLinkNumber' => $dec->decision_number,
                                        'versionId' => $decVer->document_version_id,
                                        'versionNumber' => (int) $decVer->version_number,
                                        'mimeType' => $decVer->mime_type,
                                        'fileName' => $decVer->original_file_name,
                                        'fileSizeBytes' => (int) $decVer->file_size_bytes,
                                        'sha256' => $decVer->checksum_sha256,
                                        'previewUrl' => route('archive.preview', $decVer->document_version_id, false),
                                        'downloadUrl' => route('archive.download', $decVer->document_version_id, false),
                                        'versionsUrl' => route('archive.viewer_meta', $decDoc->document_id, false),
                                    ];
                                ?>
                                <a href="<?php echo e(route('archive.preview', $decVer->document_version_id)); ?>"
                                   data-doc-viewer="<?php echo e(json_encode($selfDecViewer, JSON_UNESCAPED_UNICODE)); ?>"
                                   class="px-2 py-1 rounded bg-primary-surface text-primary hover:bg-primary hover:text-white font-bold transition">
                                    معاينة
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'fa-solid fa-file-signature','title' => 'لا توجد قرارات إدارية مسجلة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'fa-solid fa-file-signature','title' => 'لا توجد قرارات إدارية مسجلة']); ?>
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
            </div>
        </div>

        
        <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                <h3 class="text-xs font-bold text-slate-800 flex items-center gap-2">
                    <i class="fa-solid fa-folder-open text-primary"></i>
                    وثائقي المؤرشفة
                </h3>
                <a href="<?php echo e(route('archive.index')); ?>" class="text-[11px] font-bold text-primary hover:underline">عرض الكل</a>
            </div>
            <div class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $selfDocuments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $doc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php $ver = $doc->currentVersion; ?>
                    <div class="px-3.5 sm:px-4 py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800 truncate"><?php echo e($doc->document_title); ?></div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                <?php echo e($doc->documentType?->type_name_ar ?? 'وثيقة'); ?> — <?php echo e($doc->created_at?->format('Y-m-d') ?? '-'); ?>

                            </div>
                        </div>
                        <?php if($ver): ?>
                            <?php
                                $selfViewerData = [
                                    'title' => $doc->document_title,
                                    'typeName' => $doc->documentType?->type_name_ar ?? 'وثيقة',
                                    'autoLinkNumber' => $doc->auto_link_number,
                                    'versionId' => $ver->document_version_id,
                                    'versionNumber' => (int) $ver->version_number,
                                    'mimeType' => $ver->mime_type,
                                    'fileName' => $ver->original_file_name,
                                    'fileSizeBytes' => (int) $ver->file_size_bytes,
                                    'sha256' => $ver->checksum_sha256,
                                    'previewUrl' => route('archive.preview', $ver->document_version_id, false),
                                    'downloadUrl' => route('archive.download', $ver->document_version_id, false),
                                    'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                                ];
                            ?>
                            <a href="<?php echo e(route('archive.preview', $ver->document_version_id)); ?>"
                               data-doc-viewer="<?php echo e(json_encode($selfViewerData, JSON_UNESCAPED_UNICODE)); ?>"
                               class="px-2.5 py-1 rounded bg-primary-surface text-primary hover:bg-primary hover:text-white font-bold transition shrink-0">
                                معاينة
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'fa-solid fa-file-circle-xmark','title' => 'لا توجد وثائق مؤرشفة بعد']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'fa-solid fa-file-circle-xmark','title' => 'لا توجد وثائق مؤرشفة بعد']); ?>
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
            </div>
        </div>

        <?php if($canSubmitRequests): ?>
        
        <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
                <h3 class="text-xs font-bold text-slate-800 flex items-center gap-2">
                    <i class="fa-solid fa-code-pull-request text-primary"></i>
                    طلبات تعديل البيانات
                </h3>
                <a href="<?php echo e(route('change_requests.index')); ?>" class="text-[11px] font-bold text-primary hover:underline">عرض الكل</a>
            </div>
            <div class="divide-y divide-slate-100">
                <?php $__empty_1 = true; $__currentLoopData = $selfChangeRequests; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <?php
                        $tone = match($cr->status) {
                            'approved', 'applied' => 'success',
                            'rejected' => 'danger',
                            'in_review' => 'info',
                            default => 'warning',
                        };
                    ?>
                    <div class="px-3.5 sm:px-4 py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-2 text-xs">
                        <div class="min-w-0 flex-1">
                            <div class="font-bold text-slate-800 truncate"><?php echo e($cr->category_label); ?></div>
                            <div class="text-[11px] text-slate-500 mt-0.5 break-all">
                                <span class="font-mono"><?php echo e($cr->reference_code); ?></span>
                                — <?php echo e($cr->submitted_at?->format('Y-m-d') ?? '-'); ?>

                            </div>
                        </div>
                        <?php if (isset($component)) { $__componentOriginal8c81617a70e11bcf247c4db924ab1b62 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8c81617a70e11bcf247c4db924ab1b62 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.status-badge','data' => ['label' => $cr->status_label,'tone' => $tone]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('status-badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($cr->status_label),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($tone)]); ?>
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
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <?php if (isset($component)) { $__componentOriginal074a021b9d42f490272b5eefda63257c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal074a021b9d42f490272b5eefda63257c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.empty-state','data' => ['icon' => 'fa-solid fa-inbox','title' => 'لا توجد طلبات تعديل مقدمة']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('empty-state'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['icon' => 'fa-solid fa-inbox','title' => 'لا توجد طلبات تعديل مقدمة']); ?>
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
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\dashboard\_self.blade.php ENDPATH**/ ?>