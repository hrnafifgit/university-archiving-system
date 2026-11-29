<?php $__env->startSection('title', 'جامعة إب - سجل الاعتمادات'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $canApproveCr = in_array('change_requests.approve', session('logged_permissions', [])) || session('logged_role_code') === 'SUPER_ADMIN';
    $catLabels = \App\Support\StaffConstants::CHANGE_REQUEST_CATEGORIES;
    $statusClasses = [
        'pending'   => 'bg-white text-slate-700 border-slate-200',
        'in_review' => 'bg-white text-slate-700 border-slate-200',
        'approved'  => 'bg-primary/5 text-primary border-primary/20',
        'applied'   => 'bg-primary/5 text-primary border-primary/20',
        'rejected'  => 'bg-white text-rose-700 border-rose-200',
    ];
    $statusDots = [
        'pending'   => 'bg-amber-500',
        'in_review' => 'bg-primary',
        'approved'  => 'bg-primary',
        'applied'   => 'bg-primary',
        'rejected'  => 'bg-rose-500',
    ];
    $statusLabels = [
        'pending'   => 'بانتظار المراجعة',
        'in_review' => 'قيد المراجعة',
        'approved'  => 'معتمد',
        'applied'   => 'معتمد ومطبّق',
        'rejected'  => 'مرفوض',
    ];
    $hasCrFilters = (request('status') && request('status') !== 'all')
        || (request('category') && request('category') !== 'all')
        || (request('request_type') && request('request_type') !== 'all')
        || (request('competent_authority') && request('competent_authority') !== 'all')
        || (request('stage') && request('stage') !== 'all')
        || (request('sender_id') && request('sender_id') !== 'all')
        || (request('queue') && request('queue') !== 'all')
        || request('search')
        || request('sla') === 'overdue';
    $openCount = (int) ($stats['pending'] ?? 0) + (int) ($stats['in_review'] ?? 0);
    $myTurnCount = (int) ($stats['my_turn'] ?? 0);
    $activeQueue = request('queue', 'all');
?>

<div class="flex-1 flex flex-col gap-1.5 lg:min-h-0 pb-2 lg:pb-0">

    
    <div class="bg-white border border-slate-200 p-2 px-3 flex flex-col xl:flex-row items-stretch xl:items-center justify-between gap-2 shadow-xs shrink-0 rounded-lg select-none">
        <div class="flex flex-wrap items-center gap-1.5 text-xs shrink-0">
            <a href="<?php echo e(route('change_requests.index', array_merge(request()->except(['queue', 'status', 'page']), ['queue' => 'all']))); ?>"
               class="px-2.5 py-1 rounded-md font-bold border transition <?php echo e($activeQueue === 'all' && !request('status') ? 'bg-slate-800 text-white border-slate-800' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200'); ?>">
                الكل <span class="font-mono text-[11px] opacity-80 mr-1"><?php echo e($stats['total'] ?? 0); ?></span>
            </a>
            <a href="<?php echo e(route('change_requests.index', array_merge(request()->except(['queue', 'page']), ['queue' => 'my_turn']))); ?>"
               class="px-2.5 py-1 rounded-md font-bold border transition <?php echo e($activeQueue === 'my_turn' ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200'); ?>">
                بانتظار دوري <span class="font-mono text-[11px] opacity-80 mr-1"><?php echo e($myTurnCount); ?></span>
            </a>
            <a href="<?php echo e(route('change_requests.index', array_merge(request()->except(['queue', 'page']), ['queue' => 'in_pipeline']))); ?>"
               class="px-2.5 py-1 rounded-md font-bold border transition <?php echo e($activeQueue === 'in_pipeline' ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200'); ?>">
                في المسار <span class="font-mono text-[11px] opacity-80 mr-1"><?php echo e($stats['in_pipeline'] ?? 0); ?></span>
            </a>
            <a href="<?php echo e(route('change_requests.index', array_merge(request()->except(['status', 'page']), ['status' => 'pending']))); ?>"
               class="px-2.5 py-1 rounded-md font-bold border transition <?php echo e(request('status') === 'pending' ? 'bg-primary text-white border-primary' : 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200'); ?>">
                جديدة <span class="font-mono text-[11px] opacity-80 mr-1"><?php echo e($stats['pending'] ?? 0); ?></span>
            </a>
        </div>

        <form method="GET" action="<?php echo e(route('change_requests.index')); ?>" class="flex flex-wrap items-center gap-1.5 flex-1 justify-end min-w-0 text-xs">
            <input type="hidden" name="queue" value="<?php echo e($activeQueue); ?>">

            <div class="relative w-full sm:w-44 shrink-0">
                <input type="text" name="search" value="<?php echo e(request('search')); ?>" data-auto-filter
                       placeholder="بحث بالاسم أو الرقم..."
                       class="w-full bg-slate-50 border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                <i class="fa-solid fa-search absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
            </div>

            <select name="status" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-32">
                <option value="all" <?php echo e(request('status') === 'all' || !request('status') ? 'selected' : ''); ?>>كل الحالات</option>
                <option value="pending" <?php echo e(request('status') === 'pending' ? 'selected' : ''); ?>>بانتظار المراجعة</option>
                <option value="in_review" <?php echo e(request('status') === 'in_review' ? 'selected' : ''); ?>>قيد المراجعة</option>
                <option value="applied" <?php echo e(request('status') === 'applied' ? 'selected' : ''); ?>>معتمد ومطبّق</option>
                <option value="rejected" <?php echo e(request('status') === 'rejected' ? 'selected' : ''); ?>>مرفوض</option>
            </select>

            <select name="stage" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-32">
                <option value="all">كل المراحل</option>
                <option value="dept" <?php echo e(request('stage') === 'dept' ? 'selected' : ''); ?>>رئاسة القسم</option>
                <option value="faculty" <?php echo e(request('stage') === 'faculty' ? 'selected' : ''); ?>>عمادة الكلية</option>
                <option value="university" <?php echo e(request('stage') === 'university' ? 'selected' : ''); ?>>الجامعة</option>
                <option value="system" <?php echo e(request('stage') === 'system' ? 'selected' : ''); ?>>الاعتماد النهائي</option>
            </select>

            <select name="request_type" onchange="this.form.submit()" class="bg-slate-50 border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:outline-none focus:border-primary font-medium rounded-md w-36">
                <option value="all">كل الأنواع</option>
                <?php $__currentLoopData = \App\Support\StaffConstants::CHANGE_REQUEST_TYPES; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tKey => $tLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <option value="<?php echo e($tKey); ?>" <?php echo e(request('request_type') === $tKey ? 'selected' : ''); ?>><?php echo e($tLabel); ?></option>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </select>

            <?php if($hasCrFilters): ?>
                <a href="<?php echo e(route('change_requests.index')); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-1 px-2 rounded-md text-xs transition border border-slate-300 shrink-0" title="إلغاء التصفية">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            <?php endif; ?>

            <span class="bg-slate-100 border border-slate-200 text-slate-700 font-mono text-[11px] px-2 py-1 rounded-md shrink-0">
                المعروض: <strong><?php echo e($requests->total()); ?></strong>
            </span>
        </form>
    </div>

    
    <div class="flex-1 bg-white border border-slate-200 shadow-xs flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">

        
        <div class="md:hidden divide-y divide-slate-100">
            <?php $__empty_1 = true; $__currentLoopData = $requests; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $req): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php
                    $isOpenCr = in_array($req->status, ['pending', 'in_review']);
                    $slaHours = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
                    $isSlaOverdue = $isOpenCr && $slaHours > 48;
                    $currentStage = $req->current_stage;
                    $stageLabel = $req->current_stage_label;
                    $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
                    $canProcessThisMobile = $isOpenCr && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
                ?>
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start gap-2 min-w-0 flex-1">
                            <?php if($isOpenCr && $canApproveCr): ?>
                                <input type="checkbox" value="<?php echo e($req->request_id); ?>" class="cr-bulk-checkbox mt-1 rounded border-slate-300 text-primary cursor-pointer shrink-0">
                            <?php endif; ?>
                            <div class="min-w-0 flex-1">
                                <a href="<?php echo e(route('employees.show', $req->employee_id)); ?>" class="font-bold text-primary hover:underline block truncate">
                                    <?php echo e($req->employee->full_name_ar ?? 'غير محدد'); ?>

                                </a>
                                <div class="text-[11px] text-slate-500 flex flex-wrap items-center gap-1.5 mt-0.5">
                                    <span class="font-mono"><?php echo e($req->reference_code); ?></span>
                                    <span>·</span>
                                    <span><?php echo e($catLabels[$req->change_category] ?? $req->change_category); ?></span>
                                    <span>·</span>
                                    <span class="font-mono"><?php echo e($req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d') : '—'); ?></span>
                                    <?php if($isSlaOverdue): ?>
                                        <span class="text-rose-700 font-semibold">· متأخر (<?php echo e($slaHours); ?>س)</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[11px] font-medium border shrink-0 <?php echo e($statusClasses[$req->status] ?? 'bg-slate-100 text-slate-700 border-slate-200'); ?>">
                            <?php echo e($statusLabels[$req->status] ?? $req->status); ?>

                        </span>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-500">
                        <span>المرسل: <?php echo e($req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—'); ?></span>
                        <?php if($isOpenCr): ?>
                            <span>بانتظار: <strong class="text-slate-700"><?php echo e($stageLabel); ?></strong></span>
                        <?php endif; ?>
                    </div>

                    <div class="text-[11px] bg-slate-50 border border-slate-200 rounded p-2 space-y-1">
                        <div class="font-bold text-slate-800"><?php echo e($req->action_summary); ?></div>
                        <?php if($req->notes): ?>
                            <div class="text-slate-600"><?php echo e($req->notes); ?></div>
                        <?php endif; ?>
                        <?php $formattedChanges = $req->formatted_changes; ?>
                        <?php if(count($formattedChanges) > 0): ?>
                            <details>
                                <summary class="text-primary hover:underline font-semibold cursor-pointer select-none">مقارنة القيم (<?php echo e(count($formattedChanges)); ?>)</summary>
                                <div class="mt-1 space-y-1 pt-1 border-t border-slate-200">
                                    <?php $__currentLoopData = $formattedChanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $chg): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <div class="flex items-start justify-between gap-2 border-b border-slate-200/60 last:border-b-0 pb-0.5 last:pb-0">
                                            <span class="text-slate-600 shrink-0"><?php echo e($chg['label']); ?>:</span>
                                            <span class="font-mono text-slate-900 break-all">
                                                <?php if($chg['old'] !== '—'): ?>
                                                    <span class="text-slate-400 line-through ml-1"><?php echo e($chg['old']); ?></span>
                                                    <span class="text-slate-400 ml-1">←</span>
                                                <?php endif; ?>
                                                <span class="font-bold text-primary"><?php echo e($chg['new']); ?></span>
                                            </span>
                                        </div>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                            </details>
                        <?php endif; ?>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-100">
                        <span class="text-[11px] text-slate-500"><?php echo e($req->competent_authority_label); ?></span>
                        <div class="flex items-center gap-1">
                            <a href="<?php echo e(route('change_requests.print', $req->request_id)); ?>" target="_blank" class="p-1 px-1.5 rounded text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200" title="طباعة">
                                <i class="fa-solid fa-print text-xs"></i>
                            </a>
                            <?php if($canProcessThisMobile): ?>
                                <button type="button" data-process-url="<?php echo e(route('change_requests.process', $req->request_id)); ?>"
                                        data-current-stage="<?php echo e($currentStage); ?>"
                                        onclick="openApprovalModal(this, '<?php echo e(addslashes($req->employee->full_name_ar ?? '')); ?>', '<?php echo e($req->category_label); ?>', '<?php echo e($currentStage); ?>')"
                                        class="bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded font-bold cursor-pointer">
                                    <?php echo e($currentStage === 'system' && $user->isSuperAdmin() ? 'اعتماد نهائي' : 'مراجعة'); ?>

                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="py-10 text-center text-slate-400 text-xs">لا توجد طلبات.</div>
            <?php endif; ?>
        </div>

        
        <div class="hidden md:block flex-1 overflow-x-auto overflow-y-auto min-h-0 relative">
            <table class="w-full min-w-[960px] table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        <?php if($canApproveCr): ?>
                            <th class="py-2.5 px-2 w-8 text-center">
                                <input type="checkbox" id="cr-select-all" class="rounded border-slate-300 text-primary cursor-pointer" title="تحديد الكل">
                            </th>
                        <?php endif; ?>
                        <th class="py-2.5 px-2 w-10 text-center text-slate-500">#</th>
                        <th class="py-2.5 px-2.5 w-40 text-slate-900">الكادر المعني</th>
                        <th class="py-2.5 px-2.5 w-32 text-slate-700">نوع الطلب</th>
                        <th class="py-2.5 px-2.5 w-24 text-slate-700">مقدم الطلب</th>
                        <th class="py-2.5 px-2 w-24 text-center text-slate-700">التاريخ</th>
                        <th class="py-2.5 px-2.5 text-slate-700">التعديل المطلوب</th>
                        <th class="py-2.5 px-2 w-28 text-center text-slate-700">المرحلة</th>
                        <th class="py-2.5 px-2.5 w-32 text-center text-slate-700">الحالة</th>
                        <th class="py-2.5 px-2.5 w-32 text-center text-slate-700">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    <?php $__empty_1 = true; $__currentLoopData = $requests; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $idx => $req): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php
                            $isOpenRow = in_array($req->status, ['pending', 'in_review']);
                            $slaHoursRow = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
                            $isSlaOverdueRow = $isOpenRow && $slaHoursRow > 48;
                            $currentStage = $req->current_stage;
                            $stageLabel = $req->current_stage_label;
                            $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
                            $canProcessThisRow = $isOpenRow && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
                        ?>
                        <tr class="hover:bg-slate-50/80 transition <?php echo e($idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30'); ?>">
                            <?php if($canApproveCr): ?>
                                <td class="py-2.5 px-2 text-center">
                                    <?php if($isOpenRow): ?>
                                        <input type="checkbox" value="<?php echo e($req->request_id); ?>" class="cr-bulk-checkbox rounded border-slate-300 text-primary cursor-pointer">
                                    <?php else: ?>
                                        <span class="text-slate-300">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td class="py-2.5 px-2.5 text-center text-slate-400 font-mono"><?php echo e($requests->firstItem() + $idx); ?></td>
                            <td class="py-2.5 px-3 max-w-0 truncate">
                                <a href="<?php echo e(route('employees.show', $req->employee_id)); ?>" class="font-bold text-primary hover:underline block truncate" title="<?php echo e($req->employee->full_name_ar ?? ''); ?>">
                                    <?php echo e($req->employee->full_name_ar ?? 'غير محدد'); ?>

                                </a>
                            </td>
                            <td class="py-2.5 px-2.5 max-w-0 truncate">
                                <span class="text-slate-800 font-semibold block truncate" title="<?php echo e($req->request_type_label); ?> — <?php echo e($catLabels[$req->change_category] ?? $req->change_category); ?>">
                                    <?php echo e($req->request_type_label); ?>

                                </span>
                            </td>
                            <td class="py-2.5 px-2.5 max-w-0 truncate text-slate-700">
                                <span class="font-medium text-slate-700 block truncate" title="<?php echo e($req->requestedBy?->display_name ?? $req->requestedBy?->username); ?>">
                                    <?php echo e($req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—'); ?>

                                </span>
                            </td>
                            <td class="py-2.5 px-2 text-center font-mono whitespace-nowrap font-normal <?php echo e($isSlaOverdueRow ? 'text-rose-700 font-semibold' : 'text-slate-600'); ?>" title="<?php echo e($isSlaOverdueRow ? 'متأخر ' . $slaHoursRow . ' ساعة' : ''); ?>">
                                <?php echo e($req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d') : '—'); ?>

                            </td>
                            <td class="py-2.5 px-2.5 max-w-0">
                                <?php $formattedChanges = $req->formatted_changes; ?>
                                <div class="flex items-center justify-between gap-2 min-w-0">
                                    <span class="text-xs font-medium text-slate-800 truncate" title="<?php echo e($req->action_summary); ?>">
                                        <?php echo e($req->action_summary); ?>

                                    </span>
                                    <?php if(count($formattedChanges) > 1): ?>
                                        <details class="text-[11px] font-normal shrink-0">
                                            <summary class="text-primary hover:underline font-semibold cursor-pointer select-none">التفاصيل (<?php echo e(count($formattedChanges)); ?>)</summary>
                                            <div class="bg-slate-50 border border-slate-200 rounded p-2 mt-1 text-[11px] space-y-1 max-h-40 overflow-y-auto">
                                                <?php $__currentLoopData = $formattedChanges; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $chg): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                    <div class="flex items-start justify-between gap-2 border-b border-slate-200/60 last:border-b-0 pb-0.5 last:pb-0">
                                                        <span class="text-slate-600 shrink-0 font-semibold"><?php echo e($chg['label']); ?>:</span>
                                                        <span class="font-mono text-slate-900 break-all">
                                                            <?php if($chg['old'] !== '—'): ?>
                                                                <span class="text-slate-400 line-through ml-1"><?php echo e($chg['old']); ?></span>
                                                                <span class="text-slate-400 ml-1">←</span>
                                                            <?php endif; ?>
                                                            <span class="font-bold text-primary"><?php echo e($chg['new']); ?></span>
                                                        </span>
                                                    </div>
                                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                            </div>
                                        </details>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-2.5 px-3 text-center text-slate-600 font-normal truncate">
                                <?php if($isOpenRow): ?>
                                    <span class="text-[11px] <?php echo e($isMyTurn ? 'font-bold text-primary' : 'text-slate-600'); ?>" title="بانتظار: <?php echo e($stageLabel); ?>">
                                        <?php echo e($stageLabel); ?>

                                    </span>
                                <?php else: ?>
                                    <span class="text-slate-400">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-medium border <?php echo e($statusClasses[$req->status] ?? 'bg-white text-slate-700 border-slate-200'); ?>">
                                    <span class="w-1.5 h-1.5 rounded-full <?php echo e($statusDots[$req->status] ?? 'bg-slate-400'); ?>"></span>
                                    <?php echo e($statusLabels[$req->status] ?? $req->status); ?>

                                </span>
                            </td>
                            <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <a href="<?php echo e(route('change_requests.print', $req->request_id)); ?>" target="_blank"
                                       class="p-1 px-1.5 rounded text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200 transition"
                                       title="طباعة">
                                        <i class="fa-solid fa-print text-xs"></i>
                                    </a>
                                    <?php if($canProcessThisRow): ?>
                                        <button type="button" data-process-url="<?php echo e(route('change_requests.process', $req->request_id)); ?>"
                                                data-current-stage="<?php echo e($currentStage); ?>"
                                                onclick="openApprovalModal(this, '<?php echo e(addslashes($req->employee->full_name_ar ?? '')); ?>', '<?php echo e($req->category_label); ?>', '<?php echo e($currentStage); ?>')"
                                                class="bg-primary hover:bg-primary-dark text-white px-2.5 py-1 rounded font-bold transition cursor-pointer text-[11px]">
                                            <?php echo e($currentStage === 'system' && $user->isSuperAdmin() ? 'اعتماد' : 'مراجعة'); ?>

                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="<?php echo e($canApproveCr ? 10 : 9); ?>" class="py-12 text-center text-slate-400 font-medium bg-white">
                                لا توجد طلبات مطابقة لمعايير البحث.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if($requests->hasPages()): ?>
            <div class="p-2.5 border-t border-slate-200 bg-slate-50 text-xs">
                <?php echo e($requests->links()); ?>

            </div>
        <?php endif; ?>
    </div>
</div>


<div id="approvalModal" class="fixed inset-0 bg-black/40 backdrop-blur-xs z-50 hidden flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white rounded-lg shadow-2xl border border-slate-200 w-full max-w-md max-h-[90vh] flex flex-col overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-stamp text-primary"></i> معالجة طلب التعديل
            </span>
            <button type="button" onclick="closeApprovalModal()" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>

        <form id="approvalForm" method="POST" action="" class="p-4 space-y-3 overflow-y-auto flex-1 text-xs">
            <?php echo csrf_field(); ?>

            <div class="bg-slate-50 border border-slate-200 rounded-md p-2.5 space-y-0.5">
                <div><span class="text-slate-500">الكادر:</span> <strong id="modalEmpName" class="text-slate-800"></strong></div>
                <div><span class="text-slate-500">الفئة:</span> <strong id="modalCategory" class="text-slate-800"></strong></div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">القرار:</label>
                <select name="action" id="modalActionSelect" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs font-medium text-slate-800 focus:outline-none focus:border-primary">
                    <option value="approved">موافقة واعتماد</option>
                    <option value="rejected">رفض الطلب</option>
                    <option value="revision_requested">إعادة للمراجعة</option>
                    <option value="forwarded">تمرير للمستوى الأعلى</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">مستوى الاعتماد:</label>
                <?php
                    $allowedLevels = \App\Services\WorkflowService::allowedApprovalLevels($user);
                    $levelLabels = [
                        'system' => 'مدير النظام (الاعتماد النهائي)',
                        'university' => 'الجهة المختصة بالجامعة',
                        'faculty' => 'عمادة الكلية / المركز',
                        'dept' => 'رئاسة القسم',
                    ];
                ?>
                <select name="approval_level" id="modalApprovalLevelSelect" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs font-medium text-slate-800 focus:outline-none focus:border-primary">
                    <?php $__currentLoopData = $levelLabels; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $lvlKey => $lvlLabel): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php if(in_array($lvlKey, $allowedLevels, true)): ?>
                            <option value="<?php echo e($lvlKey); ?>" <?php echo e(($allowedLevels === [$lvlKey] || (session('logged_scope_level') === 'department' && $lvlKey === 'dept') || session('logged_scope_level') === $lvlKey) ? 'selected' : ''); ?>><?php echo e($lvlLabel); ?></option>
                        <?php endif; ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">المعتمد / التوقيع:</label>
                <input type="text" name="digital_signature" value="<?php echo e(session('logged_username', 'admin')); ?>" required class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs font-mono font-medium text-slate-800 focus:outline-none focus:border-primary">
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">ملاحظات:</label>
                <textarea name="notes" rows="2" class="w-full bg-slate-50 border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary"></textarea>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2 border-t border-slate-200">
                <button type="button" onclick="closeApprovalModal()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <i class="fa-solid fa-check text-xs"></i> حفظ القرار
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openApprovalModal(btnOrId, empName, category, targetStage) {
        const isEl = btnOrId instanceof HTMLElement;
        const processUrl = isEl ? btnOrId.getAttribute('data-process-url') : '';
        const stage = targetStage || (isEl ? btnOrId.getAttribute('data-current-stage') : '');
        document.getElementById('modalEmpName').textContent = empName;
        document.getElementById('modalCategory').textContent = category;
        if (processUrl) {
            document.getElementById('approvalForm').action = processUrl;
        }

        const levelSelect = document.getElementById('modalApprovalLevelSelect');
        if (levelSelect && stage) {
            const hasOption = Array.from(levelSelect.options).some(o => o.value === stage);
            if (hasOption) {
                levelSelect.value = stage;
            }
        }

        document.getElementById('approvalModal').classList.remove('hidden');
    }

    function closeApprovalModal() {
        document.getElementById('approvalModal').classList.add('hidden');
    }

    const selectedCrIds = new Set();

    function syncCrBulkUi() {
        const bar = document.getElementById('cr-bulk-bar');
        const cnt = document.getElementById('cr-selected-count');
        const all = document.getElementById('cr-select-all');
        const boxes = Array.from(document.querySelectorAll('.cr-bulk-checkbox'));
        boxes.forEach(cb => cb.checked = selectedCrIds.has(cb.value));
        if (cnt) cnt.textContent = selectedCrIds.size;
        if (bar) bar.classList.toggle('hidden', selectedCrIds.size === 0);
        if (all && boxes.length > 0) {
            const ids = Array.from(new Set(boxes.map(cb => cb.value)));
            all.checked = ids.length > 0 && ids.every(id => selectedCrIds.has(id));
        }
    }

    window.submitCrBulk = function(action) {
        if (selectedCrIds.size === 0) return;
        const label = action === 'approved' ? 'اعتماد' : 'رفض';
        if (!confirm(`تأكيد ${label} (${selectedCrIds.size}) طلب تعديل دفعة واحدة؟`)) return;
        const container = document.getElementById('cr-bulk-inputs');
        if (!container) return;
        container.innerHTML = '';
        selectedCrIds.forEach(id => {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'request_ids[]';
            inp.value = id;
            container.appendChild(inp);
        });
        document.getElementById('cr-bulk-action').value = action;
        document.getElementById('cr-bulk-form').submit();
    };

    window.clearCrBulk = function() {
        selectedCrIds.clear();
        syncCrBulkUi();
    };

    document.addEventListener('change', function(e) {
        if (e.target && e.target.id === 'cr-select-all') {
            const checked = e.target.checked;
            document.querySelectorAll('.cr-bulk-checkbox').forEach(cb => {
                if (checked) selectedCrIds.add(cb.value);
                else selectedCrIds.delete(cb.value);
            });
            syncCrBulkUi();
            return;
        }
        if (e.target && e.target.classList && e.target.classList.contains('cr-bulk-checkbox')) {
            if (e.target.checked) selectedCrIds.add(e.target.value);
            else selectedCrIds.delete(e.target.value);
            syncCrBulkUi();
        }
    });
</script>

<?php if($canApproveCr): ?>
<?php
    $defaultLevel = match (session('logged_scope_level')) {
        'system' => 'system',
        'university' => 'university',
        'faculty' => 'faculty',
        default => 'dept',
    };
?>
<div id="cr-bulk-bar" class="hidden fixed bottom-3 left-1/2 -translate-x-1/2 z-40 w-[calc(100%-1.5rem)] max-w-2xl bg-slate-900 text-white border border-slate-700 rounded-xl shadow-2xl px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
    <div class="flex items-center gap-2 font-bold">
        <span id="cr-selected-count" class="w-6 h-6 rounded-full bg-gold text-slate-900 font-mono font-black flex items-center justify-center text-[11px]">0</span>
        <span>طلبات محددة</span>
    </div>
    <div class="flex items-center gap-1.5">
        <button type="button" onclick="submitCrBulk('approved')" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">
            اعتماد المحدد
        </button>
        <button type="button" onclick="submitCrBulk('rejected')" class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold cursor-pointer">
            رفض المحدد
        </button>
        <button type="button" onclick="clearCrBulk()" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold cursor-pointer">
            إلغاء
        </button>
    </div>
</div>
<form id="cr-bulk-form" method="POST" action="<?php echo e(route('change_requests.bulk_process')); ?>" class="hidden">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" id="cr-bulk-action" value="approved">
    <input type="hidden" name="approval_level" value="<?php echo e($defaultLevel); ?>">
    <input type="hidden" name="digital_signature" value="<?php echo e(session('logged_username', 'approver')); ?>">
    <div id="cr-bulk-inputs"></div>
</form>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/change_requests/index.blade.php ENDPATH**/ ?>