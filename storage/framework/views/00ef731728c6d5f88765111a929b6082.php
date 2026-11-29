

<?php $__env->startSection('title', 'ط§ظ„ظ…ظ„ظپ ط§ظ„ط£ظƒط§ط¯ظٹظ…ظٹ ظˆط§ظ„ظˆط¸ظٹظپظٹ â€” ' . $employee->full_name_ar); ?>

<?php $__env->startSection('content'); ?>
<div class="flex-1 flex flex-col gap-2 lg:min-h-0 pb-2 lg:pb-0">

    <?php 
        $photoDocId = $employee->photoDocument?->document_id;
        $archivedDocs = $employee->documents
            ->filter(fn ($d) => $d->document_id !== $photoDocId && $d->documentType?->type_code !== 'PHOTO')
            ->sortByDesc('created_at');
        $curr = $employee->active_employment;
        $currUnit = $employee->current_unit;
        $acadRank = $employee->current_academic_rank;
        $canManage = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('employees.create', session('logged_permissions', [])) || in_array('employees.update', session('logged_permissions', []));
        $canManageDecisions = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('decisions.create', session('logged_permissions', [])) || in_array('decisions.update', session('logged_permissions', []));
        $canArchive = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('archive.create', session('logged_permissions', [])) || in_array('archive.update', session('logged_permissions', []));
        $canDeleteDocs = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('archive.delete', session('logged_permissions', []));
        $canViewReports = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('reports.view', session('logged_permissions', []));
        $canManageChangeRequests = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('change_requests.create', session('logged_permissions', []));
        $isSelf = session('logged_scope_level') === 'self' || session('logged_role_code') === 'EMPLOYEE_SELF';
    ?>

    <!-- ظ…ط³ط§ط­ط© ط§ظ„ط¹ظ…ظ„ ط§ظ„ط±ط¦ظٹط³ظٹط© ط§ظ„ظ…ظˆط­ط¯ط© -->
    <div id="main-workspace-grid" class="flex-1 flex flex-col min-h-0">

        <!-- ظ„ظˆط­ط© ظ…ظ„ظپ ط§ظ„ظƒط§ط¯ط± ط§ظ„ظ…ظˆط­ط¯ط© ظƒط§ظ…ظ„ط© ط§ظ„ط¹ط±ط¶ -->
        <div id="col-profile-panel" class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col lg:min-h-0 overflow-hidden w-full">
            
            <!-- ظ…ط­طھظˆظ‰ ظ…ظ„ظپ ط§ظ„ظƒط§ط¯ط± (ط¹ط±ط¶ ط´ط§ظ…ظ„ ط¨ط§ظ„طھظ…ط±ظٹط± ط§ظ„ظ…ط³طھظ…ط±) -->
            <div id="profile-scroll-container" class="flex-1 lg:overflow-y-auto no-scrollbar scroll-smooth p-2.5 sm:p-3 space-y-4">
                
                <!-- ========================================== -->
                <!-- ط§ظ„طھط¨ظˆظٹط¨ 1: ط§ظ„ط¨ظٹط§ظ†ط§طھ ط§ظ„ط£ط³ط§ط³ظٹط© ظˆط§ظ„طھط³ظƒظٹظ† -->
                <!-- ========================================== -->
                <div id="content-tab-summary" class="profile-tab-content space-y-2.5">
                    
                    <!-- 1.1 ط§ظ„ط¨ظٹط§ظ†ط§طھ ط§ظ„ط£ط³ط§ط³ظٹط© -->
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                        <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-user-check text-primary"></i> ط§ظ„ط¨ظٹط§ظ†ط§طھ ط§ظ„ط£ط³ط§ط³ظٹط©
                                </h2>
                                <?php $apStatus = $employee->approval_status ?? 'approved'; ?>
                                <?php if($apStatus !== 'approved'): ?>
                                    <span class="text-[11px] px-2 py-0.5 rounded font-bold border <?php echo e($apStatus === 'rejected' ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-amber-50 text-amber-800 border-amber-200'); ?>">
                                        <?php echo e($employee->approval_status_label); ?>

                                    </span>
                                <?php endif; ?>
                                <?php if($employee->hasDualRoleConflict()): ?>
                                    <span class="text-[11px] px-2 py-0.5 rounded font-bold border bg-rose-50 text-rose-800 border-rose-200" title="<?php echo e($employee->dual_role_conflict_note); ?>">
                                        <i class="fa-solid fa-triangle-exclamation"></i> طھط¶ط§ط±ط¨ ظ…ط³ط§ط±
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <?php if($canManage): ?>
                                    <button type="button" onclick="openModal('modal-edit-basic')" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer">
                                        <i class="fa-solid fa-pen text-[10px]"></i>
                                        <span>طھط¹ط¯ظٹظ„</span>
                                    </button>
                                <?php endif; ?>
                                <?php if($canViewReports): ?>
                                    <a href="<?php echo e(route('reports.index', ['employee_id' => $employee->employee_id])); ?>" class="bg-white hover:bg-slate-100 text-slate-700 font-medium px-2 py-1 rounded text-xs transition border border-slate-300 flex items-center gap-1 whitespace-nowrap">
                                        <i class="fa-solid fa-print text-slate-400"></i>
                                        <span>ط¨ظٹط§ظ† ط­ط§ظ„ط©</span>
                                    </a>
                                <?php endif; ?>
                                <a href="<?php echo e($isSelf ? route('dashboard') : route('employees.index')); ?>" class="bg-white hover:bg-slate-100 text-slate-600 font-medium px-2 py-1 rounded text-xs transition border border-slate-300" title="ط±ط¬ظˆط¹">
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                        
                        <div class="flex flex-col sm:flex-row">
                            <div class="sm:w-36 shrink-0 bg-slate-50/50 border-b sm:border-b-0 sm:border-l border-slate-200 p-3 flex flex-col items-center justify-center text-center gap-1.5">
                                <div <?php if($canManage): ?> onclick="openModal('modal-edit-basic')" title="طھط­ط¯ظٹط« ط§ظ„طµظˆط±ط©" <?php endif; ?>
                                     class="w-20 h-20 rounded-lg overflow-hidden bg-white border border-slate-200 flex items-center justify-center text-slate-400 shadow-2xs <?php echo e($canManage ? 'cursor-pointer hover:border-primary transition' : ''); ?>">
                                    <?php if($employee->photoDocument?->currentVersion): ?>
                                        <img src="<?php echo e(route('archive.preview', $employee->photoDocument->currentVersion->document_version_id)); ?>" class="w-full h-full object-cover" alt="<?php echo e($employee->full_name_ar); ?>">
                                    <?php elseif($employee->gender == 'female'): ?>
                                        <i class="fa-solid fa-user text-primary text-2xl"></i>
                                    <?php else: ?>
                                        <i class="fa-solid fa-user-tie text-primary text-2xl"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="text-[11px] font-bold text-slate-700">
                                    <?php if($employee->isAcademic() && $employee->isAdministrative()): ?>
                                        ظ…ط²ط¯ظˆط¬
                                    <?php elseif($employee->isAcademic()): ?>
                                        ط£ظƒط§ط¯ظٹظ…ظٹ
                                    <?php elseif($employee->isAdministrative()): ?>
                                        ط¥ط¯ط§ط±ظٹ
                                    <?php elseif($employee->isHourly()): ?>
                                        ظ…طھط¹ط§ظ‚ط¯
                                    <?php endif; ?>
                                    <?php if($acadRank): ?>
                                        <span class="block text-[10px] font-medium text-slate-500"><?php echo e($acadRank->rank_name_ar); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <dl class="flex-1 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-px bg-slate-100 text-xs">
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط§ط³ظ… ط§ظ„ظƒط§ظ…ظ„</dt>
                                    <dd class="font-bold text-slate-900 truncate" title="<?php echo e($employee->full_name_ar); ?>"><?php echo e($employee->full_name_ar); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط±ظ‚ظ… ط§ظ„ظˆط¸ظٹظپظٹ</dt>
                                    <dd class="font-mono font-bold text-primary"><?php echo e($employee->employee_number ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط±ظ‚ظ… ط§ظ„ظˆط·ظ†ظٹ</dt>
                                    <dd class="font-mono text-slate-800 font-medium"><?php echo e($employee->national_id ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط¬ظ†ط³</dt>
                                    <dd class="text-slate-800 font-medium"><?php echo e($employee->gender == 'female' ? 'ط£ظ†ط«ظ‰' : 'ط°ظƒط±'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظ…ظٹظ„ط§ط¯</dt>
                                    <dd class="text-slate-800 font-medium truncate">
                                        <span class="font-mono"><?php echo e($employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : 'â€”'); ?></span>
                                        <?php if($employee->place_of_birth): ?> <span class="text-slate-500">(<?php echo e($employee->place_of_birth); ?>)</span> <?php endif; ?>
                                    </dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظ‡ط§طھظپ</dt>
                                    <dd class="font-mono text-slate-800 font-medium"><?php echo e($employee->phone_number ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط¨ط±ظٹط¯ ط§ظ„ط¥ظ„ظƒطھط±ظˆظ†ظٹ</dt>
                                    <dd class="font-mono text-slate-800 font-medium truncate" title="<?php echo e($employee->email); ?>"><?php echo e($employee->email ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط¹ظ†ظˆط§ظ†</dt>
                                    <dd class="text-slate-800 font-medium truncate"><?php echo e($employee->address ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„طھط¹ظٹظٹظ† ط§ظ„ط£ظˆظ„</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->first_appointment_date ? $employee->first_appointment_date->format('Y-m-d') : 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط¬ظ‡ط© ط§ظ„طھط¹ظٹظٹظ†</dt>
                                    <dd class="text-slate-800 font-medium truncate"><?php echo e($employee->initial_appointing_entity ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„طھط®طµطµ ط§ظ„ط¯ظ‚ظٹظ‚</dt>
                                    <dd class="font-semibold text-primary truncate"><?php echo e($employee->exactSpecialization?->specialization_name_ar ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظ…ط¤ظ‡ظ„ ط¹ظ†ط¯ ط§ظ„طھط¹ظٹظٹظ†</dt>
                                    <dd class="text-slate-800 font-medium truncate"><?php echo e($employee->appointmentQualLevel?->level_name_ar ?? 'â€”'); ?></dd>
                                </div>
                                <?php if($employee->notes): ?>
                                    <div class="bg-white px-3 py-1.5 col-span-2 sm:col-span-3 lg:col-span-4 flex items-center gap-2">
                                        <dt class="text-[10.5px] text-slate-400 font-medium shrink-0">ظ…ظ„ط§ط­ط¸ط§طھ:</dt>
                                        <dd class="text-slate-700 truncate"><?php echo e($employee->notes); ?></dd>
                                    </div>
                                <?php endif; ?>
                            </dl>
                        </div>
                    </div>

                    <!-- 1.2 ط§ظ„طھط³ظƒظٹظ† ط§ظ„ط­ط§ظ„ظٹ -->
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                        <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-sitemap text-primary"></i> ط§ظ„طھط³ظƒظٹظ† ط§ظ„ط­ط§ظ„ظٹ
                            </h2>
                            <?php if($canManage): ?>
                                <div class="flex items-center gap-3 shrink-0">
                                    <button type="button" onclick="openUnitModal()" class="text-slate-700 hover:text-primary font-bold text-xs flex items-center gap-1 cursor-pointer">
                                        <i class="fa-solid fa-right-left text-[10px]"></i>
                                        <span>ظ†ظ‚ظ„ ظˆط­ط¯ط©</span>
                                    </button>
                                    <button type="button" onclick="openModal('modal-new-assignment')" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer">
                                        <i class="fa-solid fa-plus text-[10px]"></i>
                                        <span>ط­ط±ظƒط© ظˆط¸ظٹظپظٹط©</span>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <dl class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-px bg-slate-100 text-xs">
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظƒظ„ظٹط© / ط§ظ„ط¬ظ‡ط©</dt>
                                <dd class="font-bold text-slate-900 truncate"><?php echo e($currUnit?->parent?->unit_name_ar ?? $currUnit?->unit_name_ar ?? 'â€”'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظ‚ط³ظ… / ط§ظ„ظˆط­ط¯ط©</dt>
                                <dd class="font-bold text-slate-900 truncate"><?php echo e($currUnit?->unit_name_ar ?? 'â€”'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط­ط§ظ„ط© ط§ظ„ظˆط¸ظٹظپظٹط©</dt>
                                <dd class="font-semibold text-emerald-700"><?php echo e($curr?->employmentStatus?->status_name_ar ?? 'â€”'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظ…ظˆظ‚ظپ ط§ظ„ظˆط¸ظٹظپظٹ</dt>
                                <dd class="font-medium text-slate-800 truncate"><?php echo e($curr?->jobPosition?->position_name_ar ?? 'â€”'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظ…ط³ظ…ظ‰ ط§ظ„ظˆط¸ظٹظپظٹ</dt>
                                <dd class="font-medium text-slate-800 truncate"><?php echo e($curr?->jobTitle?->title_name_ar ?? 'â€”'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط¯ط±ط¬ط© ط§ظ„ظˆط¸ظٹظپظٹط©</dt>
                                <dd class="font-medium text-slate-800"><?php echo e($employee->current_job_grade?->grade_name_ar ?? 'â€”'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">طھط§ط±ظٹط® ط§ظ„ظ…ط¨ط§ط´ط±ط©</dt>
                                <dd class="font-mono font-medium text-slate-800"><?php echo e($curr?->start_date ? $curr->start_date->format('Y-m-d') : 'â€”'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">ط¢ط®ط± ظƒط´ظپ ط±ط§طھط¨</dt>
                                <dd class="font-bold text-primary truncate">
                                    <?php echo e($employee->latestPayroll?->payrollStatus?->status_name_ar ?? 'ط؛ظٹط± ظ…ط³ط¬ظ„'); ?>

                                    <?php if($employee->latestPayroll?->payroll_month): ?>
                                        <span class="text-[10px] font-mono text-slate-500">(<?php echo e($employee->latestPayroll->payroll_month); ?>)</span>
                                    <?php endif; ?>
                                </dd>
                            </div>
                            <?php if($curr?->notes): ?>
                                <div class="bg-white px-3 py-1.5 col-span-2 sm:col-span-3 lg:col-span-4 flex items-center gap-2">
                                    <dt class="text-[10.5px] text-slate-400 font-medium shrink-0">ظ…ظ„ط§ط­ط¸ط§طھ:</dt>
                                    <dd class="text-slate-700 truncate"><?php echo e($curr->notes); ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>
                    </div>

                </div>

                <!-- ========================================== -->
                <!-- ط§ظ„طھط¨ظˆظٹط¨ 2: طھطµظ†ظٹظپ ظˆطھط®طµطµ ط§ظ„ظƒط§ط¯ط± -->
                <!-- ========================================== -->
                <div id="content-tab-staff-types" class="profile-tab-content space-y-2.5">
                    
                    <!-- 2.1 ط§ظ„ظƒط§ط¯ط± ط§ظ„ط£ظƒط§ط¯ظٹظ…ظٹ -->
                    <?php if($employee->isAcademic()): ?>
                        <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                            <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-graduation-cap text-primary"></i> ط§ظ„ظ…ط³ط§ط± ط§ظ„ط£ظƒط§ط¯ظٹظ…ظٹ
                                </h2>
                                <?php if($canManage): ?>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <button type="button" onclick="openRankModal()" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer">
                                            <i class="fa-solid fa-plus text-[10px]"></i>
                                            <span>طھط±ظ‚ظٹط©</span>
                                        </button>
                                        <button type="button" onclick="openModal('modal-edit-academic')" class="text-slate-700 hover:text-primary font-bold text-xs flex items-center gap-1 cursor-pointer">
                                            <i class="fa-solid fa-pen text-[10px]"></i>
                                            <span>طھط¹ط¯ظٹظ„</span>
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-px bg-slate-100 text-xs">
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط©</dt>
                                    <dd class="font-bold text-primary"><?php echo e($acadRank?->rank_name_ar ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">طھط§ط±ظٹط® ط§ظ„ط±طھط¨ط©</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->academicStaff->currentRankAssignment?->start_date ? $employee->academicStaff->currentRankAssignment->start_date->format('Y-m-d') : 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„طھط¹ظٹظٹظ† ط§ظ„ط£ظƒط§ط¯ظٹظ…ظٹ</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->academicStaff->academic_appointment_date ? \Carbon\Carbon::parse($employee->academicStaff->academic_appointment_date)->format('Y-m-d') : 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط±ط¦ط§ط³ط© ط§ظ„ظ‚ط³ظ…</dt>
                                    <dd class="font-medium text-slate-800">
                                        <?php if($employee->academicStaff->is_department_head): ?>
                                            <span class="text-emerald-700 font-bold">ط±ط¦ظٹط³ ظ‚ط³ظ…</span>
                                        <?php else: ?>
                                            <span class="text-slate-500">ظ„ط§</span>
                                        <?php endif; ?>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    <?php else: ?>
                        <div class="border border-dashed border-slate-300 rounded-lg px-3 py-2 bg-white flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-600 flex items-center gap-2">
                                <i class="fa-solid fa-graduation-cap text-slate-400"></i> ط§ظ„ظ…ط³ط§ط± ط§ظ„ط£ظƒط§ط¯ظٹظ…ظٹ ط؛ظٹط± ظ…ظپط¹ظ„
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-edit-academic')" class="px-3 py-1 bg-primary hover:bg-primary-dark text-white rounded text-xs font-bold cursor-pointer shrink-0">
                                    طھظپط¹ظٹظ„
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- 2.2 ط§ظ„ظƒط§ط¯ط± ط§ظ„ط¥ط¯ط§ط±ظٹ -->
                    <?php if($employee->isAdministrative()): ?>
                        <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                            <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-briefcase text-primary"></i> ط§ظ„ظ…ط³ط§ط± ط§ظ„ط¥ط¯ط§ط±ظٹ
                                </h2>
                                <?php if($canManage): ?>
                                    <button type="button" onclick="openModal('modal-edit-administrative')" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                        <i class="fa-solid fa-pen text-[10px]"></i>
                                        <span>طھط¹ط¯ظٹظ„</span>
                                    </button>
                                <?php endif; ?>
                            </div>

                            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-px bg-slate-100 text-xs">
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„طھط¹ظٹظٹظ† ط§ظ„ط¥ط¯ط§ط±ظٹ</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->administrativeStaff->admin_appointment_date ? \Carbon\Carbon::parse($employee->administrativeStaff->admin_appointment_date)->format('Y-m-d') : 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ظ†ظˆط¹ ط§ظ„ط¹ظ‚ط¯</dt>
                                    <dd class="font-bold text-slate-800"><?php echo e($employee->administrativeStaff->contract_type ?? 'طھط¹ظٹظٹظ† ط«ط§ط¨طھ'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظ…ط³ظ…ظ‰ ط§ظ„ظˆط¸ظٹظپظٹ</dt>
                                    <dd class="font-semibold text-slate-900 truncate"><?php echo e($curr?->jobTitle?->title_name_ar ?? 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط¯ط±ط¬ط© ط§ظ„ظˆط¸ظٹظپظٹط©</dt>
                                    <dd class="font-semibold text-slate-800"><?php echo e($employee->current_job_grade?->grade_name_ar ?? 'â€”'); ?></dd>
                                </div>
                            </dl>
                            <?php if($employee->administrativeStaff->gradeHistories->count() > 0): ?>
                                <div class="border-t border-slate-200 px-3 py-1.5 bg-slate-50/70 flex flex-wrap items-center gap-1.5 text-[11px]">
                                    <span class="font-bold text-slate-500">ط§ظ„طھط¯ط±ط¬:</span>
                                    <?php $__currentLoopData = $employee->administrativeStaff->gradeHistories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $gh): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <span class="px-2 py-0.5 rounded border <?php echo e($gh->is_current && is_null($gh->end_date) ? 'bg-emerald-50 text-emerald-800 border-emerald-200 font-bold' : 'bg-white text-slate-600 border-slate-200'); ?>">
                                            <?php echo e($gh->jobGrade?->grade_name_ar ?? 'â€”'); ?>

                                            <span class="font-mono text-[10px]">(<?php echo e($gh->start_date?->format('Y-m-d')); ?><?php echo e($gh->end_date ? ' â†’ ' . $gh->end_date->format('Y-m-d') : ''); ?>)</span>
                                        </span>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="border border-dashed border-slate-300 rounded-lg px-3 py-2 bg-white flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-600 flex items-center gap-2">
                                <i class="fa-solid fa-briefcase text-slate-400"></i> ط§ظ„ظ…ط³ط§ط± ط§ظ„ط¥ط¯ط§ط±ظٹ ط؛ظٹط± ظ…ظپط¹ظ„
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-edit-administrative')" class="px-3 py-1 bg-primary hover:bg-primary-dark text-white rounded text-xs font-bold cursor-pointer shrink-0">
                                    طھظپط¹ظٹظ„
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- 2.3 ط§ظ„ظ…طھط¹ط§ظ‚ط¯ ط¨ط§ظ„ط³ط§ط¹ط© -->
                    <?php if($employee->isHourly()): ?>
                        <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                            <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-clock text-primary"></i> ط§ظ„طھط¹ط§ظ‚ط¯ ط¨ط§ظ„ط³ط§ط¹ط©
                                </h2>
                                <?php if($canManage): ?>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <button type="button" onclick="openContractModal()" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer">
                                            <i class="fa-solid fa-plus text-[10px]"></i>
                                            <span>ط¥ط¶ط§ظپط© ط¹ظ‚ط¯</span>
                                        </button>
                                        <button type="button" onclick="openModal('modal-edit-hourly')" class="text-slate-700 hover:text-primary font-bold text-xs flex items-center gap-1 cursor-pointer">
                                            <i class="fa-solid fa-pen text-[10px]"></i>
                                            <span>طھط¹ط¯ظٹظ„</span>
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php
                                $latestContract = $employee->hourlyContractor->latestContract;
                                $hourlyEnd = $latestContract?->contract_end_date ?? $employee->hourlyContractor->contract_end_date;
                                $hourlyStart = $latestContract?->contract_start_date ?? $employee->hourlyContractor->contract_start_date;
                                $isHourlyValid = !$hourlyEnd || \Carbon\Carbon::parse($hourlyEnd)->endOfDay()->isFuture();
                            ?>
                            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-px bg-slate-100 text-xs">
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ظˆط­ط¯ط©</dt>
                                    <dd class="font-bold text-slate-900 truncate">
                                        <?php echo e($currUnit?->parent?->unit_name_ar ? $currUnit->parent->unit_name_ar . ' / ' : ''); ?><?php echo e($currUnit?->unit_name_ar ?? 'â€”'); ?>

                                    </dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„طھط¹ط§ظ‚ط¯ ط§ظ„ط£ظˆظ„</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->hourlyContractor->first_contract_date ? \Carbon\Carbon::parse($employee->hourlyContractor->first_contract_date)->format('Y-m-d') : 'â€”'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط±ظ‚ظ… ط§ظ„ط¹ظ‚ط¯ / ط§ظ„ط£ط¬ط±</dt>
                                    <dd class="font-mono text-slate-800 truncate">
                                        <?php echo e($latestContract?->contract_number ?? 'â€”'); ?>

                                        <?php if($latestContract?->wage_system): ?>
                                            (<?php echo e($latestContract->wage_system === 'monthly' ? 'ط´ظ‡ط±ظٹ' : 'ط¨ط§ظ„ط³ط§ط¹ط©'); ?><?php echo e($latestContract->approved_wage !== null ? ' - ' . number_format((float) $latestContract->approved_wage, 2) : ''); ?>)
                                        <?php endif; ?>
                                    </dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">ط§ظ„ط³ط§ط¹ط§طھ / ط§ظ„ط­ط§ظ„ط©</dt>
                                    <dd class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold text-slate-800"><?php echo e($latestContract?->weekly_hours ?? $employee->hourlyContractor->weekly_hours ?? 'â€”'); ?> ط³</span>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold <?php echo e($isHourlyValid ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'); ?>">
                                            <?php echo e($isHourlyValid ? 'ط³ط§ط±ظچ' : 'ظ…ظ†طھظ‡ظچ'); ?>

                                        </span>
                                    </dd>
                                </div>
                            </dl>

                            <?php if(($employee->hourlyContractor->contracts?->count() ?? 0) > 0): ?>
                                <div class="border-t border-slate-200 overflow-x-auto">
                                    <table class="w-full text-right text-[11px]">
                                        <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200">
                                            <tr>
                                                <th class="py-1.5 px-2.5">ط±ظ‚ظ… ط§ظ„ط¹ظ‚ط¯</th>
                                                <th class="py-1.5 px-2.5">ظ†ط¸ط§ظ… ط§ظ„ط£ط¬ط±</th>
                                                <th class="py-1.5 px-2.5">ط§ظ„ط£ط¬ط±</th>
                                                <th class="py-1.5 px-2.5">ط§ظ„ط³ط§ط¹ط§طھ</th>
                                                <th class="py-1.5 px-2.5">ط§ظ„ظ…ط¯ط©</th>
                                                <th class="py-1.5 px-2.5 text-center">ط§ظ„ط­ط§ظ„ط©</th>
                                                <th class="py-1.5 px-2.5 text-center">ط¥ط¬ط±ط§ط،ط§طھ</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php $__currentLoopData = $employee->hourlyContractor->contracts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cnt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <tr class="hover:bg-slate-50/70">
                                                    <td class="py-1.5 px-2.5 font-mono font-bold text-slate-800"><?php echo e($cnt->contract_number ?: 'â€”'); ?></td>
                                                    <td class="py-1.5 px-2.5 font-bold"><?php echo e($cnt->wage_system === 'monthly' ? 'ط´ظ‡ط±ظٹ' : 'ط¨ط§ظ„ط³ط§ط¹ط©'); ?></td>
                                                    <td class="py-1.5 px-2.5 font-mono"><?php echo e($cnt->approved_wage !== null ? number_format((float) $cnt->approved_wage, 2) : 'â€”'); ?></td>
                                                    <td class="py-1.5 px-2.5 font-mono"><?php echo e($cnt->weekly_hours ?? 'â€”'); ?></td>
                                                    <td class="py-1.5 px-2.5 font-mono"><?php echo e($cnt->contract_start_date?->format('Y-m-d')); ?> â€” <?php echo e($cnt->contract_end_date?->format('Y-m-d') ?? 'ظ…ظپطھظˆط­'); ?></td>
                                                    <td class="py-1.5 px-2.5 text-center">
                                                        <?php if($cnt->isActive()): ?>
                                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">ط³ط§ط±ظٹ</span>
                                                        <?php else: ?>
                                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-800 border border-rose-200">ظ…ظ†طھظ‡ظچ</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="py-1.5 px-2.5 text-center whitespace-nowrap">
                                                        <div class="inline-flex items-center gap-1.5">
                                                            <a href="<?php echo e(route('employees.contracts.print', [$employee->employee_id, $cnt->contract_id])); ?>" target="_blank" class="text-primary hover:text-primary-dark font-bold" title="ط·ط¨ط§ط¹ط©">
                                                                <i class="fa-solid fa-print"></i>
                                                            </a>
                                                            <?php if($canManage): ?>
                                                                <button type="button"
                                                                        data-update-url="<?php echo e(route('employees.contracts.update', [$employee->employee_id, $cnt->contract_id])); ?>"
                                                                        data-contract='<?php echo json_encode($cnt, 15, 512) ?>'
                                                                        onclick="openContractModal(this)"
                                                                        class="text-slate-600 hover:text-primary cursor-pointer" title="طھط¹ط¯ظٹظ„">
                                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                                </button>
                                                                <form method="POST" action="<?php echo e(route('employees.contracts.destroy', [$employee->employee_id, $cnt->contract_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ظ‡ط°ط§ ط§ظ„ط¹ظ‚ط¯طں')" class="inline">
                                                                    <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                                    <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer" title="ط­ط°ظپ">
                                                                        <i class="fa-solid fa-trash-can"></i>
                                                                    </button>
                                                                </form>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="border border-dashed border-slate-300 rounded-lg px-3 py-2 bg-white flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-600 flex items-center gap-2">
                                <i class="fa-solid fa-clock text-slate-400"></i> ط§ظ„طھط¹ط§ظ‚ط¯ ط¨ط§ظ„ط³ط§ط¹ط© ط؛ظٹط± ظ…ظپط¹ظ„
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-edit-hourly')" class="px-3 py-1 bg-primary hover:bg-primary-dark text-white rounded text-xs font-bold cursor-pointer shrink-0">
                                    ط¥ط¶ط§ظپط© ط¹ظ‚ط¯
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                </div>

                <!-- ========================================== -->
                <!-- ط§ظ„طھط¨ظˆظٹط¨ 3: ط·ظ„ط¨ط§طھ ط§ظ„طھط¹ط¯ظٹظ„ ظˆط§ظ„ظ…ظˆط§ظپظ‚ط§طھ ط§ظ„ط±ظ‚ظ…ظٹط©  -->
                <!-- ========================================== -->
                <div id="content-tab-change-requests" class="profile-tab-content space-y-3">
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800">
                                ط³ط¬ظ„ ط·ظ„ط¨ط§طھ ط§ظ„طھط¹ط¯ظٹظ„ (<?php echo e($employee->changeRequests->count()); ?>)
                            </span>
                            <button type="button" onclick="openModal('modal-new-change-request')" class="bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-1 rounded text-xs transition flex items-center gap-1 shadow-xs cursor-pointer">
                                <i class="fa-solid fa-plus text-[10px]"></i>
                                <span>ط·ظ„ط¨ طھط¹ط¯ظٹظ„ ط¬ط¯ظٹط¯</span>
                            </button>
                        </div>

                        <!-- ط¨ط·ط§ظ‚ط§طھ ط§ظ„ظ‡ط§طھظپ ظ„ط·ظ„ط¨ط§طھ ط§ظ„طھط¹ط¯ظٹظ„ -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $employee->changeRequests->sortByDesc('submitted_at'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="p-3 space-y-2 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="font-mono font-bold text-slate-900"><?php echo e($cr->reference_code); ?></div>
                                            <div class="text-[11px] text-slate-600 mt-0.5"><?php echo e($cr->category_label); ?></div>
                                        </div>
                                        <?php if($cr->status === 'applied'): ?>
                                            <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-emerald-50 text-emerald-800 border border-emerald-200">طھظ… ط§ظ„طھظ†ظپظٹط°</span>
                                        <?php elseif($cr->status === 'approved'): ?>
                                            <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">ظ…ط¹طھظ…ط¯</span>
                                        <?php elseif($cr->status === 'rejected'): ?>
                                            <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-rose-50 text-rose-800 border border-rose-200">ظ…ط±ظپظˆط¶</span>
                                        <?php else: ?>
                                            <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">ظ‚ظٹط¯ ط§ظ„ظ…ط±ط§ط¬ط¹ط©</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="bg-slate-50 border border-slate-200 rounded p-2 font-mono text-[10.5px] text-slate-700 break-all">
                                        <?php echo e(json_encode($cr->requested_values, JSON_UNESCAPED_UNICODE)); ?>

                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500">
                                        <span><?php echo e($cr->requestedBy?->display_name ?? 'ظ…ط³طھط®ط¯ظ…'); ?> آ· <?php echo e($cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : 'â€”'); ?></span>
                                        <div class="flex items-center gap-2">
                                            <a href="<?php echo e(route('change_requests.print', $cr->request_id)); ?>" target="_blank" class="text-slate-600 hover:text-primary font-bold">ط·ط¨ط§ط¹ط©</a>
                                            <a href="<?php echo e(route('change_requests.index', ['status' => $cr->status])); ?>" class="text-primary font-bold hover:underline">ظ…طھط§ط¨ط¹ط©</a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">ظ„ط§ طھظˆط¬ط¯ ط·ظ„ط¨ط§طھ طھط¹ط¯ظٹظ„ ظ…ط³ط¬ظ„ط© ظ„ظ‡ط°ط§ ط§ظ„ظƒط§ط¯ط±.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block">
                            <table class="w-full table-fixed text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2 w-10 text-center">#</th>
                                        <th class="p-2 w-28">ط±ظ‚ظ… ط§ظ„ط·ظ„ط¨</th>
                                        <th class="p-2 w-32">ط§ظ„طھطµظ†ظٹظپ</th>
                                        <th class="p-2">ط§ظ„ط¨ظٹط§ظ†ط§طھ ط§ظ„ظ…ظ‚طھط±ط­ط©</th>
                                        <th class="p-2 w-32">ظ…ظ‚ط¯ظ… ط§ظ„ط·ظ„ط¨</th>
                                        <th class="p-2 w-24 text-center">ط§ظ„ط­ط§ظ„ط©</th>
                                        <th class="p-2 w-24 text-center">ط§ظ„طھط§ط±ظٹط®</th>
                                        <th class="p-2 w-24 text-center">طھظپط§طµظٹظ„</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $employee->changeRequests->sortByDesc('submitted_at'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 text-center font-mono text-slate-400"><?php echo e($loop->iteration); ?></td>
                                            <td class="p-2 font-mono font-bold text-slate-900 truncate"><?php echo e($cr->reference_code); ?></td>
                                            <td class="p-2 text-slate-700 font-medium truncate">
                                                <?php echo e($cr->category_label); ?>

                                            </td>
                                            <td class="p-2 max-w-0 truncate overflow-hidden text-slate-700 font-mono text-[11px]" title="<?php echo e(json_encode($cr->requested_values, JSON_UNESCAPED_UNICODE)); ?>">
                                                <?php echo e(json_encode($cr->requested_values, JSON_UNESCAPED_UNICODE)); ?>

                                            </td>
                                            <td class="p-2 text-slate-700 truncate"><?php echo e($cr->requestedBy?->display_name ?? 'ظ…ط³طھط®ط¯ظ…'); ?></td>
                                            <td class="p-2 text-center whitespace-nowrap">
                                                <?php if($cr->status === 'applied'): ?>
                                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-emerald-50 text-emerald-800 border border-emerald-200">طھظ… ط§ظ„طھظ†ظپظٹط°</span>
                                                <?php elseif($cr->status === 'approved'): ?>
                                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">ظ…ط¹طھظ…ط¯</span>
                                                <?php elseif($cr->status === 'rejected'): ?>
                                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-rose-50 text-rose-800 border border-rose-200">ظ…ط±ظپظˆط¶</span>
                                                <?php else: ?>
                                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">ظ‚ظٹط¯ ط§ظ„ظ…ط±ط§ط¬ط¹ط©</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-2 text-center font-mono text-slate-600 text-[11px] whitespace-nowrap">
                                                <?php echo e($cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : 'â€”'); ?>

                                            </td>
                                            <td class="p-2 text-center whitespace-nowrap">
                                                <div class="inline-flex items-center gap-2">
                                                    <a href="<?php echo e(route('change_requests.print', $cr->request_id)); ?>" target="_blank" class="text-slate-500 hover:text-primary" title="ط·ط¨ط§ط¹ط© ط®ظ„ط§طµط© ط§ظ„ط·ظ„ط¨"><i class="fa-solid fa-print text-xs"></i></a>
                                                    <a href="<?php echo e(route('change_requests.index', ['status' => $cr->status])); ?>" class="text-primary hover:underline font-bold text-xs">
                                                        ظ…طھط§ط¨ط¹ط©
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr>
                                            <td colspan="8" class="p-6 text-center text-slate-400 text-xs">
                                                ظ„ط§ طھظˆط¬ط¯ ط·ظ„ط¨ط§طھ طھط¹ط¯ظٹظ„ ظ…ط³ط¬ظ„ط© ظ„ظ‡ط°ط§ ط§ظ„ظƒط§ط¯ط±.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- ط§ظ„طھط¨ظˆظٹط¨ 4: ظˆط«ط§ط¦ظ‚ ط§ظ„ط£ط±ط´ظٹظپ                    -->
                <!-- ========================================== -->
                <div id="content-tab-docs" class="profile-tab-content space-y-3">
                    
                    <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-700">
                            ظˆط«ط§ط¦ظ‚ ط§ظ„ط£ط±ط´ظٹظپ ط§ظ„ط¥ظ„ظƒطھط±ظˆظ†ظٹ (<?php echo e($archivedDocs->count()); ?>)
                        </span>

                        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                            <input type="text" id="docSearchInput" onkeyup="filterDocsTable(this.value)" placeholder="ط¨ط­ط« ط³ط±ظٹط¹..." class="px-2.5 py-1 text-xs border border-slate-300 rounded focus:border-primary focus:outline-hidden flex-1 sm:w-44 transition">
                            <?php if($archivedDocs->count() > 0): ?>
                                <a href="<?php echo e(route('employees.documents.zip', $employee->employee_id)); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold px-2.5 py-1 rounded text-xs transition flex items-center gap-1 cursor-pointer shrink-0" title="طھظ†ط²ظٹظ„ ظƒط§ظپط© ظˆط«ط§ط¦ظ‚ ط§ظ„ظƒط§ط¯ط± ط§ظ„ظ…طھط§ط­ط© ظƒط­ط²ظ…ط© ZIP">
                                    <i class="fa-solid fa-file-zipper text-amber-700 text-[10px]"></i>
                                    <span>ZIP</span>
                                </a>
                            <?php endif; ?>
                            <?php if($canArchive): ?>
                                <button type="button" onclick="openModal('modal-new-doc')" class="bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-1 rounded text-xs transition flex items-center gap-1 shadow-xs cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>ط£ط±ط´ظپط© ظˆط«ظٹظ‚ط©</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <!-- ط¨ط·ط§ظ‚ط§طھ ط§ظ„ظ‡ط§طھظپ ظ„ظˆط«ط§ط¦ظ‚ ط§ظ„ظƒط§ط¯ط± -->
                        <div class="md:hidden divide-y divide-slate-100" id="cards-all-documents">
                            <?php $__empty_1 = true; $__currentLoopData = $archivedDocs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $doc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <?php
                                    $v = $doc->currentVersion;
                                    $hasFile = $v && $v->file_size_bytes > 0;
                                    $previewUrl = $v ? route('archive.preview', $v->document_version_id ?? $v->version_id) : '#';
                                    $downloadUrl = $v ? route('archive.download', $v->document_version_id ?? $v->version_id) : '#';
                                    $fileSize = $hasFile ? ($v->file_size_bytes >= 1048576 ? number_format($v->file_size_bytes / 1048576, 1) . ' MB' : number_format($v->file_size_bytes / 1024, 0) . ' KB') : null;
                                ?>
                                <div class="p-3 space-y-2 text-xs doc-card" data-search="<?php echo e(strtolower($doc->document_title . ' ' . ($doc->documentType?->type_name_ar ?? '') . ' ' . ($doc->auto_link_number ?? ''))); ?>">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="font-bold text-slate-900 flex-1">
                                            <?php echo e($doc->document_title); ?>

                                            <?php if($doc->auto_link_number): ?>
                                                <span class="text-[10px] font-mono text-slate-600 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded mr-1">#<?php echo e($doc->auto_link_number); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] shrink-0"><?php echo e($doc->documentType?->type_name_ar ?? 'ط¹ط§ظ…'); ?></span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                        <span class="font-mono"><?php echo e($doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : 'â€”')); ?></span>
                                        <span>â€¢</span>
                                        <span class="font-mono"><?php echo e($hasFile ? $fileSize : 'ط¨ط§ظ†طھط¸ط§ط± ط§ظ„ظ…ط³ط­'); ?></span>
                                        <?php if($doc->is_confidential): ?>
                                            <span class="text-[10px] text-slate-600 bg-slate-100 border border-slate-200 px-1 rounded">ط³ط±ظٹ</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center gap-2 pt-1 border-t border-slate-100">
                                        <?php if($hasFile): ?>
                                            <?php
                                                $empViewerMobile = [
                                                    'title' => $doc->document_title,
                                                    'typeName' => $doc->documentType?->type_name_ar ?? 'ط¹ط§ظ…',
                                                    'autoLinkNumber' => $doc->auto_link_number,
                                                    'employeeName' => $employee->full_name_ar,
                                                    'versionId' => $v->document_version_id ?? $v->version_id,
                                                    'versionNumber' => (int) ($v->version_number ?? 1),
                                                    'mimeType' => $v->mime_type,
                                                    'fileName' => $v->original_file_name,
                                                    'fileSizeBytes' => (int) $v->file_size_bytes,
                                                    'sha256' => $v->checksum_sha256,
                                                    'previewUrl' => $previewUrl,
                                                    'downloadUrl' => $downloadUrl,
                                                    'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                                                ];
                                            ?>
                                            <a href="<?php echo e($previewUrl); ?>" data-doc-viewer="<?php echo e(json_encode($empViewerMobile, JSON_UNESCAPED_UNICODE)); ?>" class="flex-1 justify-center py-1 bg-primary-surface text-primary rounded font-bold text-xs inline-flex items-center gap-1">
                                                <i class="fa-regular fa-eye text-[10px]"></i> ظ…ط¹ط§ظٹظ†ط©
                                            </a>
                                            <a href="<?php echo e($downloadUrl); ?>" class="px-3 py-1 bg-slate-100 text-slate-700 rounded border border-slate-200 font-bold text-xs inline-flex items-center gap-1">
                                                <i class="fa-solid fa-download text-[10px]"></i> طھظ†ط²ظٹظ„
                                            </a>
                                        <?php elseif($canArchive): ?>
                                            <button type="button" onclick="openModal('modal-new-doc')" class="text-amber-700 font-bold text-xs cursor-pointer">ط±ظپط¹ ظ…ظ„ظپ</button>
                                        <?php endif; ?>
                                        <?php if($canArchive): ?>
                                            <button type="button" data-update-url="<?php echo e(route('archive.update_metadata', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openEditDocMetaModal(this)" class="px-2.5 py-1 bg-slate-100 text-slate-700 rounded border border-slate-200 text-xs font-bold cursor-pointer" title="طھط¹ط¯ظٹظ„ ط¨ظٹط§ظ†ط§طھ ظˆط±ط¨ط· ط§ظ„ظˆط«ظٹظ‚ط©"><i class="fa-solid fa-pen-to-square"></i></button>
                                        <?php endif; ?>
                                        <?php if($canDeleteDocs): ?>
                                            <form method="POST" action="<?php echo e(route('employees.documents.destroy', [$employee->employee_id, $doc->document_id])); ?>" class="inline" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ظ‡ط°ظ‡ ط§ظ„ظˆط«ظٹظ‚ط©طں')">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="px-2.5 py-1 bg-rose-50 text-rose-600 rounded border border-rose-200 text-xs cursor-pointer"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">ظ„ط§ طھظˆط¬ط¯ ظˆط«ط§ط¦ظ‚ ظ…ط¤ط±ط´ظپط© ظ„ظ‡ط°ط§ ط§ظ„ظƒط§ط¯ط±.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-right text-xs" id="table-all-documents">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2 w-8 text-center">#</th>
                                        <th class="p-2">ط§ظ„ظˆط«ظٹظ‚ط©</th>
                                        <th class="p-2">ط§ظ„ظ†ظˆط¹</th>
                                        <th class="p-2">ط§ظ„طھط§ط±ظٹط®</th>
                                        <th class="p-2">ط§ظ„ط­ط¬ظ…</th>
                                        <th class="p-2 text-center">ط¥ط¬ط±ط§ط،ط§طھ</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $archivedDocs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $idx => $doc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <?php
                                            $v = $doc->currentVersion;
                                            $hasFile = $v && $v->file_size_bytes > 0;
                                            $previewUrl = $v ? route('archive.preview', $v->document_version_id ?? $v->version_id) : '#';
                                            $downloadUrl = $v ? route('archive.download', $v->document_version_id ?? $v->version_id) : '#';
                                            $fileSize = $hasFile ? ($v->file_size_bytes >= 1048576 ? number_format($v->file_size_bytes / 1048576, 1) . ' MB' : number_format($v->file_size_bytes / 1024, 0) . ' KB') : null;
                                        ?>
                                        <tr class="hover:bg-slate-50/70 transition doc-row" data-search="<?php echo e(strtolower($doc->document_title . ' ' . ($doc->documentType?->type_name_ar ?? '') . ' ' . ($doc->auto_link_number ?? ''))); ?>">
                                            <td class="p-2 text-center font-mono text-slate-400"><?php echo e($loop->iteration); ?></td>
                                            <td class="p-2">
                                                <div class="font-bold text-slate-900 flex items-center gap-1.5 flex-wrap">
                                                    <span><?php echo e($doc->document_title); ?></span>
                                                    <?php if($doc->auto_link_number): ?>
                                                        <span class="text-[10px] font-mono text-slate-600 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded">#<?php echo e($doc->auto_link_number); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($doc->is_confidential): ?>
                                                        <span class="text-[10px] text-slate-500 bg-slate-100 border border-slate-200 px-1 py-0.5 rounded font-medium">ط³ط±ظٹ</span>
                                                    <?php endif; ?>
                                                    <?php if($doc->qualification): ?>
                                                        <span class="text-[10px] text-blue-700 bg-blue-50 border border-blue-200 px-1.5 py-0.5 rounded font-medium">
                                                            طھط«ط¨طھ ظ…ط¤ظ‡ظ„ط§ظ‹: <?php echo e($doc->qualification->level?->level_name_ar ?? $doc->qualification->degree_title); ?>

                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if($doc->decision): ?>
                                                        <span class="text-[10px] text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded font-medium">
                                                            طھط«ط¨طھ ظ‚ط±ط§ط±ط§ظ‹: <?php echo e($doc->decision->decision_number); ?>

                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if($doc->contract): ?>
                                                        <span class="text-[10px] text-emerald-800 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded font-medium">
                                                            طھط«ط¨طھ ط¹ظ‚ط¯ط§ظ‹: <?php echo e($doc->contract->contract_number ?: $doc->contract->contract_start_date?->format('Y-m-d')); ?>

                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="p-2 text-slate-600">
                                                <?php echo e($doc->documentType?->type_name_ar ?? 'ط¹ط§ظ…'); ?>

                                            </td>
                                            <td class="p-2 font-mono text-slate-600 text-[11px]">
                                                <?php echo e($doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : 'â€”')); ?>

                                            </td>
                                            <td class="p-2">
                                                <?php if($hasFile): ?>
                                                    <span class="font-mono text-[11px] text-slate-600">
                                                        <?php echo e($fileSize); ?>

                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-[11px] text-slate-400">ط¨ط§ظ†طھط¸ط§ط± ط§ظ„ظ…ط³ط­</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-2 text-center">
                                                <div class="inline-flex items-center gap-1.5 justify-center">
                                                    <?php if($hasFile): ?>
                                                        <?php
                                                            $empViewerDesktop = [
                                                                'title' => $doc->document_title,
                                                                'typeName' => $doc->documentType?->type_name_ar ?? 'ط¹ط§ظ…',
                                                                'autoLinkNumber' => $doc->auto_link_number,
                                                                'employeeName' => $employee->full_name_ar,
                                                                'versionId' => $v->document_version_id ?? $v->version_id,
                                                                'versionNumber' => (int) ($v->version_number ?? 1),
                                                                'mimeType' => $v->mime_type,
                                                                'fileName' => $v->original_file_name,
                                                                'fileSizeBytes' => (int) $v->file_size_bytes,
                                                                'sha256' => $v->checksum_sha256,
                                                                'previewUrl' => $previewUrl,
                                                                'downloadUrl' => $downloadUrl,
                                                                'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                                                            ];
                                                        ?>
                                                        <a href="<?php echo e($previewUrl); ?>"
                                                           data-doc-viewer="<?php echo e(json_encode($empViewerDesktop, JSON_UNESCAPED_UNICODE)); ?>"
                                                           class="text-primary hover:underline text-xs font-bold inline-flex items-center gap-1" 
                                                           title="ظ…ط¹ط§ظٹظ†ط© ط¯ط§ط®ظ„ ط§ظ„ط¹ط§ط±ط¶ ط§ظ„ظ…ط¯ظ…ط¬">
                                                            <i class="fa-regular fa-eye text-[10px]"></i> ظ…ط¹ط§ظٹظ†ط©
                                                        </a>
                                                        <span class="text-slate-300">|</span>
                                                        <a href="<?php echo e($downloadUrl); ?>" class="text-slate-500 hover:text-slate-900 transition" title="طھظ†ط²ظٹظ„">
                                                            <i class="fa-solid fa-download text-xs"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <?php if($canArchive): ?>
                                                            <button type="button" onclick="openModal('modal-new-doc')" class="text-amber-700 hover:underline text-xs font-bold inline-flex items-center gap-1" title="ط±ظپط¹ ظ…ظ„ظپ PDF">
                                                                <i class="fa-solid fa-cloud-arrow-up text-[10px]"></i> ط±ظپط¹
                                                            </button>
                                                        <?php else: ?>
                                                            <span class="text-[11px] text-slate-400">â€”</span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <?php if($canArchive): ?>
                                                        <span class="text-slate-300">|</span>
                                                        <button type="button" data-update-url="<?php echo e(route('archive.update_metadata', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openEditDocMetaModal(this)" class="text-slate-500 hover:text-primary transition cursor-pointer" title="طھط¹ط¯ظٹظ„ ط¨ظٹط§ظ†ط§طھ ظˆط±ط¨ط· ط§ظ„ظˆط«ظٹظ‚ط©">
                                                            <i class="fa-solid fa-pen-to-square text-xs"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if($canDeleteDocs): ?>
                                                        <span class="text-slate-300">|</span>
                                                        <form method="POST" action="<?php echo e(route('employees.documents.destroy', [$employee->employee_id, $doc->document_id])); ?>" class="inline" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ظ‡ط°ظ‡ ط§ظ„ظˆط«ظٹظ‚ط©طں')">
                                                            <?php echo csrf_field(); ?>
                                                            <?php echo method_field('DELETE'); ?>
                                                            <button type="submit" class="text-slate-400 hover:text-rose-600 transition cursor-pointer" title="ط­ط°ظپ">
                                                                <i class="fa-solid fa-trash-can text-xs"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr>
                                            <td colspan="6" class="p-6 text-center text-slate-400 text-xs">
                                                ظ„ط§ طھظˆط¬ط¯ ظˆط«ط§ط¦ظ‚ ظ…ط¤ط±ط´ظپط© ظ„ظ‡ط°ط§ ط§ظ„ظƒط§ط¯ط±.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- ط§ظ„طھط¨ظˆظٹط¨ 5: ط§ظ„ظ…ط¤ظ‡ظ„ط§طھ ط§ظ„ط¹ظ„ظ…ظٹط©                -->
                <!-- ========================================== -->
                <div id="content-tab-quals" class="profile-tab-content space-y-2.5">
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3.5 py-2 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-800">
                                ط§ظ„ظ…ط¤ظ‡ظ„ط§طھ ط§ظ„ط¹ظ„ظ…ظٹط© ظˆط§ظ„ط£ظƒط§ط¯ظٹظ…ظٹط© (<?php echo e($employee->qualifications->count()); ?>)
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-new-qual')" class="text-primary hover:text-primary-dark font-medium text-xs flex items-center gap-1 cursor-pointer">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>ط¥ط¶ط§ظپط© ظ…ط¤ظ‡ظ„</span>
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="p-3">
                            <?php if($employee->qualifications->count() > 0): ?>
                                <?php
                                    $verifStyles = [
                                        'verified' => ['label' => 'ظ…ظˆط«ظ‚ ظˆظ…ط·ط§ط¨ظ‚', 'cls' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                                        'pending' => ['label' => 'ظ‚ظٹط¯ ط§ظ„ظ…ط±ط§ط¬ط¹ط©', 'cls' => 'bg-amber-50 text-amber-800 border-amber-200'],
                                        'rejected' => ['label' => 'ظ…ط±ظپظˆط¶', 'cls' => 'bg-rose-50 text-rose-800 border-rose-200'],
                                        'unknown' => ['label' => 'ط؛ظٹط± ظ…ط­ط¯ط¯', 'cls' => 'bg-slate-100 text-slate-600 border-slate-200'],
                                    ];
                                ?>
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                                    <?php $__currentLoopData = $employee->qualifications; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $qual): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <?php
                                            $vStatus = $qual->verification_status ?? 'unknown';
                                            $vMeta = $verifStyles[$vStatus] ?? $verifStyles['unknown'];
                                            $qualDoc = $employee->documents->firstWhere('qualification_id', $qual->qualification_id);
                                        ?>
                                        <div class="bg-white border border-slate-200 rounded-lg p-3 flex flex-col justify-between gap-2 text-xs">
                                            <div class="space-y-1">
                                                <div class="flex items-start justify-between gap-2">
                                                    <div class="font-bold text-slate-900 flex items-center gap-1.5 flex-wrap">
                                                        <span><?php echo e($qual->degree_title); ?></span>
                                                        <?php if($qual->is_highest_qualification): ?>
                                                            <span class="text-[9.5px] font-bold text-primary bg-primary-surface border border-primary/20 px-1.5 py-0.5 rounded">ط£ط¹ظ„ظ‰ ظ…ط¤ظ‡ظ„</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <span class="text-[9.5px] font-bold px-1.5 py-0.5 rounded border shrink-0 <?php echo e($vMeta['cls']); ?>"><?php echo e($vMeta['label']); ?></span>
                                                </div>
                                                <div class="text-[11px] text-slate-600 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                                    <span class="font-semibold text-slate-800"><?php echo e($qual->level?->level_name_ar ?? 'ظ…ط¤ظ‡ظ„'); ?></span>
                                                    <?php if($qual->specialization): ?>
                                                        <span>â€¢ <?php echo e($qual->specialization->specialization_name_ar); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->university): ?>
                                                        <span>â€¢ <?php echo e($qual->university->university_name_ar); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->country): ?>
                                                        <span>â€¢ <?php echo e($qual->country->country_name_ar); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-[10.5px] text-slate-500 font-mono flex flex-wrap items-center gap-x-2.5 gap-y-0.5">
                                                    <?php if($qual->grade_or_gpa): ?>
                                                        <span class="font-sans">ط§ظ„طھظ‚ط¯ظٹط±: <strong class="text-slate-700"><?php echo e($qual->grade_or_gpa); ?></strong></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->graduation_date): ?>
                                                        <span>طھط®ط±ط¬: <?php echo e(\Carbon\Carbon::parse($qual->graduation_date)->format('Y-m-d')); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->award_date): ?>
                                                        <span>ظ…ظ†ط­: <?php echo e(\Carbon\Carbon::parse($qual->award_date)->format('Y-m-d')); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->study_mode): ?>
                                                        <span class="font-sans">ظ†ظ…ط·: <strong class="text-slate-700"><?php echo e($qual->study_mode === 'external' ? 'ط®ط§ط±ط¬ظٹ (ط¥ظٹظپط§ط¯)' : 'ط¯ط§ط®ظ„ظٹ'); ?></strong></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->dispatchDecision): ?>
                                                        <span class="font-sans">ظ‚ط±ط§ط± ط§ظ„ط¥ظٹظپط§ط¯: <strong class="font-mono text-primary"><?php echo e($qual->dispatchDecision->decision_number); ?></strong></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="flex items-center justify-between pt-1.5 border-t border-slate-100">
                                                <div>
                                                    <?php if($qualDoc?->currentVersion): ?>
                                                        <?php
                                                            $qv = $qualDoc->currentVersion;
                                                            $qualViewer = [
                                                                'title' => $qualDoc->document_title,
                                                                'typeName' => $qualDoc->documentType?->type_name_ar ?? 'ظˆط«ظٹظ‚ط© ظ…ط¤ظ‡ظ„',
                                                                'autoLinkNumber' => $qualDoc->auto_link_number,
                                                                'employeeName' => $employee->full_name_ar,
                                                                'versionId' => $qv->document_version_id,
                                                                'versionNumber' => (int) ($qv->version_number ?? 1),
                                                                'mimeType' => $qv->mime_type,
                                                                'fileName' => $qv->original_file_name,
                                                                'fileSizeBytes' => (int) $qv->file_size_bytes,
                                                                'sha256' => $qv->checksum_sha256,
                                                                'previewUrl' => route('archive.preview', $qv->document_version_id, false),
                                                                'downloadUrl' => route('archive.download', $qv->document_version_id, false),
                                                                'versionsUrl' => route('archive.viewer_meta', $qualDoc->document_id, false),
                                                            ];
                                                        ?>
                                                        <a href="<?php echo e(route('archive.preview', $qv->document_version_id)); ?>" data-doc-viewer="<?php echo e(json_encode($qualViewer, JSON_UNESCAPED_UNICODE)); ?>" class="text-primary hover:underline font-bold flex items-center gap-1 text-[11px]">
                                                            <i class="fa-solid fa-file-pdf text-[10px]"></i> ظ…ط¹ط§ظٹظ†ط© ط§ظ„ط´ظ‡ط§ط¯ط©
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="text-[10.5px] text-slate-400">ط؛ظٹط± ظ…ط±ظپظ‚ط© ط¨ظ…ظ„ظپ</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if($canManage): ?>
                                                    <div class="flex items-center gap-1">
                                                        <button type="button" data-update-url="<?php echo e(route('employees.qualifications.update', [$employee->employee_id, $qual->qualification_id])); ?>" data-qual='<?php echo json_encode($qual, 15, 512) ?>' onclick="editQual(this)" class="text-slate-500 hover:text-primary p-1 cursor-pointer" title="طھط¹ط¯ظٹظ„">
                                                            <i class="fa-solid fa-pen text-xs"></i>
                                                        </button>
                                                        <form method="POST" action="<?php echo e(route('employees.qualifications.destroy', [$employee->employee_id, $qual->qualification_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ظ‡ط°ط§ ط§ظ„ظ…ط¤ظ‡ظ„طں')">
                                                            <?php echo csrf_field(); ?>
                                                            <?php echo method_field('DELETE'); ?>
                                                            <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 cursor-pointer" title="ط­ط°ظپ">
                                                                <i class="fa-solid fa-trash-can text-xs"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                            <?php else: ?>
                                <div class="py-6 text-center text-slate-400 text-xs">
                                    ظ„ط§ طھظˆط¬ط¯ ظ…ط¤ظ‡ظ„ط§طھ ظ…ط³ط¬ظ„ط©.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- ط§ظ„طھط¨ظˆظٹط¨ 6: ط§ظ„ط³ط¬ظ„ ط§ظ„ظˆط¸ظٹظپظٹ ظˆط§ظ„ظˆط­ط¯ط§طھ ظˆط§ظ„ط±طھط¨     -->
                <!-- ========================================== -->
                <div id="content-tab-history" class="profile-tab-content space-y-3">
                    <!-- 6.1 ط³ط¬ظ„ ط§ظ„ظˆط­ط¯ط§طھ ط§ظ„طھظ†ط¸ظٹظ…ظٹط© ظˆط§ظ„طھظ†ظ‚ظ„ط§طھ (ط¹ظ„ط§ظ‚ط© ظٹط¹ظ…ظ„_ظپظٹ N:M) -->
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800">
                                ط³ط¬ظ„ ط§ظ„ظˆط­ط¯ط§طھ ط§ظ„طھظ†ط¸ظٹظ…ظٹط© ظˆط§ظ„طھظ†ظ‚ظ„ط§طھ â€” ط¹ظ„ط§ظ‚ط© ظٹط¹ظ…ظ„_ظپظٹ (<?php echo e($employee->unitAssignments->count()); ?>)
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openUnitModal()" class="text-primary hover:text-primary-dark font-medium text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>ط¥ط¶ط§ظپط© ط§ظ†طھظ‚ط§ظ„ / ظˆط­ط¯ط©</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- ط¨ط·ط§ظ‚ط§طھ ط§ظ„ظ‡ط§طھظپ ظ„ط³ط¬ظ„ ط§ظ„ظˆط­ط¯ط§طھ -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $employee->unitAssignments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ua): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="p-3 space-y-1.5 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="font-bold text-slate-900"><?php echo e($ua->organizationalUnit?->parent?->unit_name_ar ?? $ua->organizationalUnit?->unit_name_ar ?? 'â€”'); ?></div>
                                            <div class="text-[11px] text-slate-600"><?php echo e($ua->organizationalUnit?->parent ? $ua->organizationalUnit->unit_name_ar : 'ظ…ط¨ط§ط´ط±ط© ط¨ط§ظ„ظˆط­ط¯ط©'); ?></div>
                                        </div>
                                        <span class="text-[10px] font-medium px-2 py-0.5 rounded shrink-0 <?php echo e($ua->is_primary_unit ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-600'); ?>">
                                            <?php echo e($ua->is_primary_unit ? 'ط£ط³ط§ط³ظٹط©' : 'ظپط±ط¹ظٹط©'); ?>

                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500 font-mono">
                                        <span><?php echo e($ua->start_date ? $ua->start_date->format('Y-m-d') : 'â€”'); ?> â†’ <?php echo e($ua->end_date ? $ua->end_date->format('Y-m-d') : 'ظ…ط³طھظ…ط±'); ?></span>
                                        <?php if($canManage): ?>
                                            <div class="inline-flex items-center gap-2">
                                                <button type="button" data-update-url="<?php echo e(route('employees.units.update', [$employee->employee_id, $ua->unit_assignment_id])); ?>" data-unit='<?php echo json_encode($ua, 15, 512) ?>' onclick="openUnitModal(this)" class="text-primary font-bold cursor-pointer">طھط¹ط¯ظٹظ„</button>
                                                <?php if($employee->unitAssignments->count() > 1): ?>
                                                    <form method="POST" action="<?php echo e(route('employees.units.destroy', [$employee->employee_id, $ua->unit_assignment_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ط­ط±ظƒط© ط§ظ„ظˆط­ط¯ط© ط§ظ„طھظ†ط¸ظٹظ…ظٹط© ظ‡ط°ظ‡طں')" class="inline">
                                                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                        <button type="submit" class="text-rose-600 font-bold cursor-pointer">ط­ط°ظپ</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-4 text-center text-slate-400 text-xs">ظ„ط§ طھظˆط¬ط¯ طھظ†ظ‚ظ„ط§طھ ظˆط­ط¯ط§طھ ظ…ط³ط¬ظ„ط©.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2">ط§ظ„ظˆط­ط¯ط© ط§ظ„ط±ط¦ظٹط³ظٹط© / ط§ظ„ظƒظ„ظٹط©</th>
                                        <th class="p-2">ط§ظ„ظˆط­ط¯ط© ط§ظ„ظ…ط¨ط§ط´ط±ط© / ط§ظ„ظ‚ط³ظ…</th>
                                        <th class="p-2">ظ…ظ† طھط§ط±ظٹط®</th>
                                        <th class="p-2">ط¥ظ„ظ‰ طھط§ط±ظٹط®</th>
                                        <th class="p-2">ط§ظ„طµظپط©</th>
                                        <th class="p-2 text-center">ط¥ط¬ط±ط§ط،</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $employee->unitAssignments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ua): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 font-bold text-slate-900"><?php echo e($ua->organizationalUnit?->parent?->unit_name_ar ?? $ua->organizationalUnit?->unit_name_ar ?? 'â€”'); ?></td>
                                            <td class="p-2 text-slate-700"><?php echo e($ua->organizationalUnit?->parent ? $ua->organizationalUnit->unit_name_ar : 'â€”'); ?></td>
                                            <td class="p-2 font-mono text-slate-600"><?php echo e($ua->start_date ? $ua->start_date->format('Y-m-d') : 'â€”'); ?></td>
                                            <td class="p-2 font-mono text-slate-600"><?php echo e($ua->end_date ? $ua->end_date->format('Y-m-d') : 'ظ…ط³طھظ…ط±'); ?></td>
                                            <td class="p-2">
                                                <span class="text-[10.5px] font-medium px-2 py-0.5 rounded <?php echo e($ua->is_primary_unit ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-600'); ?>">
                                                    <?php echo e($ua->is_primary_unit ? 'ظˆط­ط¯ط© ط£ط³ط§ط³ظٹط©' : 'ظپط±ط¹ظٹط© / طھظƒظ„ظٹظپ'); ?>

                                                </span>
                                            </td>
                                            <td class="p-2 text-center">
                                                <?php if($canManage): ?>
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button type="button" data-update-url="<?php echo e(route('employees.units.update', [$employee->employee_id, $ua->unit_assignment_id])); ?>" data-unit='<?php echo json_encode($ua, 15, 512) ?>' onclick="openUnitModal(this)" class="text-slate-500 hover:text-primary p-1 text-xs cursor-pointer" title="طھط¹ط¯ظٹظ„">
                                                            <i class="fa-solid fa-pen-to-square"></i>
                                                        </button>
                                                        <?php if($employee->unitAssignments->count() > 1): ?>
                                                            <form method="POST" action="<?php echo e(route('employees.units.destroy', [$employee->employee_id, $ua->unit_assignment_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ط­ط±ظƒط© ط§ظ„ظˆط­ط¯ط© ط§ظ„طھظ†ط¸ظٹظ…ظٹط© ظ‡ط°ظ‡طں')" class="inline">
                                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                                <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 text-xs cursor-pointer" title="ط­ط°ظپ">
                                                                    <i class="fa-solid fa-trash-can"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-slate-400">â€”</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr><td colspan="6" class="p-4 text-center text-slate-400 text-xs">ظ„ط§ طھظˆط¬ط¯ طھظ†ظ‚ظ„ط§طھ ظˆط­ط¯ط§طھ ظ…ط³ط¬ظ„ط©.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- 6.2 ط³ط¬ظ„ ط§ظ„طھط¯ط±ط¬ ط¨ط§ظ„ط±طھط¨ ط§ظ„ط¹ظ„ظ…ظٹط© (ظٹطھط¯ط±ط¬_ط¨ط±طھط¨ط© N:M) -->
                    <?php if($employee->isAcademic() || ($employee->academicStaff?->rankHistories?->count() ?? 0) > 0): ?>
                        <div class="border border-blue-200 rounded-lg overflow-hidden bg-white shadow-xs">
                            <div class="bg-blue-50/70 border-b border-blue-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-bold text-blue-900">
                                    ط³ط¬ظ„ ط§ظ„طھط¯ط±ط¬ ط¨ط§ظ„ط±طھط¨ ط§ظ„ط¹ظ„ظ…ظٹط© â€” ط¹ظ„ط§ظ‚ط© ظٹطھط¯ط±ط¬_ط¨ط±طھط¨ط© (<?php echo e($employee->academicStaff?->rankHistories?->count() ?? 0); ?>)
                                </span>
                                <?php if($canManage && $employee->isAcademic()): ?>
                                    <button type="button" onclick="openRankModal()" class="text-blue-700 hover:text-blue-900 font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                        <i class="fa-solid fa-plus text-[10px]"></i>
                                        <span>ط¥ط¶ط§ظپط© / طھط±ظ‚ظٹط© ط±طھط¨ط©</span>
                                    </button>
                                <?php endif; ?>
                            </div>

                            <!-- ط¨ط·ط§ظ‚ط§طھ ط§ظ„ظ‡ط§طھظپ ظ„ظ„طھط¯ط±ط¬ ط¨ط§ظ„ط±طھط¨ -->
                            <div class="md:hidden divide-y divide-slate-100">
                                <?php $__empty_1 = true; $__currentLoopData = $employee->academicStaff?->rankHistories ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rh): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <div class="p-3 space-y-1.5 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-primary"><?php echo e($rh->academicRank?->rank_name_ar ?? 'â€”'); ?></span>
                                            <span class="text-[10px] font-medium px-2 py-0.5 rounded <?php echo e($rh->is_current ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-slate-100 text-slate-600'); ?>">
                                                <?php echo e($rh->is_current ? 'ط§ظ„ط±طھط¨ط© ط§ظ„ط­ط§ظ„ظٹط©' : 'ط±طھط¨ط© ط³ط§ط¨ظ‚ط©'); ?>

                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between text-[11px] text-slate-500 font-mono">
                                            <span><?php echo e($rh->start_date ? $rh->start_date->format('Y-m-d') : 'â€”'); ?> â†’ <?php echo e($rh->end_date ? $rh->end_date->format('Y-m-d') : 'ظ…ط³طھظ…ط±'); ?></span>
                                            <?php if($canManage): ?>
                                                <div class="inline-flex items-center gap-2">
                                                    <button type="button" data-update-url="<?php echo e(route('employees.ranks.update', [$employee->employee_id, $rh->rank_history_id])); ?>" data-rank='<?php echo json_encode($rh, 15, 512) ?>' onclick="openRankModal(this)" class="text-primary font-bold cursor-pointer">طھط¹ط¯ظٹظ„</button>
                                                    <form method="POST" action="<?php echo e(route('employees.ranks.destroy', [$employee->employee_id, $rh->rank_history_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ط³ط¬ظ„ ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط©طں')" class="inline">
                                                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                        <button type="submit" class="text-rose-600 font-bold cursor-pointer">ط­ط°ظپ</button>
                                                    </form>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <div class="p-4 text-center text-slate-400 text-xs">ظ„ظ… طھظڈط³ط¬ظ„ ط±طھط¨ ط¹ظ„ظ…ظٹط© ظپظٹ ط§ظ„ط³ط¬ظ„ ط¨ط¹ط¯.</div>
                                <?php endif; ?>
                            </div>

                            <div class="hidden md:block overflow-x-auto">
                                <table class="w-full text-right text-xs">
                                    <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                        <tr>
                                            <th class="p-2">ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط©</th>
                                            <th class="p-2">طھط§ط±ظٹط® ط§ظ„ط¨ط¯ط،</th>
                                            <th class="p-2">طھط§ط±ظٹط® ط§ظ„ط§ظ†طھظ‡ط§ط،</th>
                                            <th class="p-2">ط§ظ„ط­ط§ظ„ط©</th>
                                            <th class="p-2 text-center">ط¥ط¬ط±ط§ط،</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php $__empty_1 = true; $__currentLoopData = $employee->academicStaff?->rankHistories ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rh): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                            <tr class="hover:bg-slate-50/70 transition">
                                                <td class="p-2 font-bold text-primary"><?php echo e($rh->academicRank?->rank_name_ar ?? 'â€”'); ?></td>
                                                <td class="p-2 font-mono text-slate-600"><?php echo e($rh->start_date ? $rh->start_date->format('Y-m-d') : 'â€”'); ?></td>
                                                <td class="p-2 font-mono text-slate-600"><?php echo e($rh->end_date ? $rh->end_date->format('Y-m-d') : 'ظ…ط³طھظ…ط±'); ?></td>
                                                <td class="p-2">
                                                    <span class="text-[10.5px] font-medium px-2 py-0.5 rounded <?php echo e($rh->is_current ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-slate-100 text-slate-600'); ?>">
                                                        <?php echo e($rh->is_current ? 'ط§ظ„ط±طھط¨ط© ط§ظ„ط­ط§ظ„ظٹط©' : 'ط±طھط¨ط© ط³ط§ط¨ظ‚ط©'); ?>

                                                    </span>
                                                </td>
                                                <td class="p-2 text-center">
                                                    <?php if($canManage): ?>
                                                        <div class="inline-flex items-center gap-1.5">
                                                            <button type="button" data-update-url="<?php echo e(route('employees.ranks.update', [$employee->employee_id, $rh->rank_history_id])); ?>" data-rank='<?php echo json_encode($rh, 15, 512) ?>' onclick="openRankModal(this)" class="text-slate-500 hover:text-primary p-1 text-xs cursor-pointer" title="طھط¹ط¯ظٹظ„">
                                                                <i class="fa-solid fa-pen-to-square"></i>
                                                            </button>
                                                            <form method="POST" action="<?php echo e(route('employees.ranks.destroy', [$employee->employee_id, $rh->rank_history_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ط³ط¬ظ„ ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط©طں')" class="inline">
                                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                                <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 text-xs cursor-pointer" title="ط­ط°ظپ">
                                                                    <i class="fa-solid fa-trash-can"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-slate-400">â€”</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                            <tr><td colspan="5" class="p-4 text-center text-slate-400 text-xs">ظ„ظ… طھظڈط³ط¬ظ„ ط±طھط¨ ط¹ظ„ظ…ظٹط© ظپظٹ ط§ظ„ط³ط¬ظ„ ط¨ط¹ط¯.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- 6.3 ط§ظ„ط³ط¬ظ„ ط§ظ„ظˆط¸ظٹظپظٹ ظˆط§ظ„ط­ط±ظƒط§طھ (employment_records) -->
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800">
                                ط§ظ„ط³ط¬ظ„ ط§ظ„ظˆط¸ظٹظپظٹ ظˆط­ط±ظƒط§طھ ط§ظ„طھط¹ظٹظٹظ† ظˆط§ظ„ظ…ظˆظ‚ظپ (<?php echo e($employee->employmentRecords->count()); ?>)
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-new-assignment')" class="text-primary hover:text-primary-dark font-medium text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>ط¥ط¶ط§ظپط© ط­ط±ظƒط©</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- ط¨ط·ط§ظ‚ط§طھ ط§ظ„ظ‡ط§طھظپ ظ„ظ„ط³ط¬ظ„ ط§ظ„ظˆط¸ظٹظپظٹ -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $employee->employmentRecords->sortByDesc('start_date'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $hist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="p-3 space-y-1.5 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="font-bold text-slate-900"><?php echo e($hist->employmentStatus?->status_name_ar ?? 'â€”'); ?> â€” <?php echo e($hist->jobPosition?->position_name_ar ?? 'â€”'); ?></div>
                                            <div class="text-[11px] text-slate-600"><?php echo e($hist->jobTitle?->title_name_ar ?: 'â€”'); ?></div>
                                        </div>
                                        <?php if($hist->is_primary && is_null($hist->end_date)): ?>
                                            <span class="text-[10px] font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded shrink-0">ط­ط§ظ„ظٹ</span>
                                        <?php else: ?>
                                            <span class="text-[10px] font-medium text-slate-500 bg-slate-100 px-2 py-0.5 rounded shrink-0">ط³ط§ط¨ظ‚</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500 font-mono">
                                        <span><?php echo e($hist->start_date ? $hist->start_date->format('Y-m-d') : 'â€”'); ?> â†’ <?php echo e($hist->end_date ? $hist->end_date->format('Y-m-d') : 'ظ…ط³طھظ…ط±'); ?></span>
                                        <?php if($canManage): ?>
                                            <div class="inline-flex items-center gap-2">
                                                <button type="button" data-update-url="<?php echo e(route('employees.assignments.update', [$employee->employee_id, $hist->employment_record_id])); ?>" data-hist='<?php echo json_encode($hist, 15, 512) ?>' onclick="editAssignment(this)" class="text-primary font-bold cursor-pointer">طھط¹ط¯ظٹظ„</button>
                                                <?php if($employee->employmentRecords->count() > 1): ?>
                                                    <form method="POST" action="<?php echo e(route('employees.assignments.destroy', [$employee->employee_id, $hist->employment_record_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ظ‡ط°ط§ ط§ظ„ط³ط¬ظ„ ط§ظ„ظˆط¸ظٹظپظٹطں')" class="inline">
                                                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                        <button type="submit" class="text-rose-600 font-bold cursor-pointer">ط­ط°ظپ</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">ظ„ط§ ظٹظˆط¬ط¯ ط³ط¬ظ„ طھط§ط±ظٹط®ظٹ ظ…ط³ط¬ظ„.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2">ط§ظ„ط­ط§ظ„ط© ط§ظ„ظˆط¸ظٹظپظٹط©</th>
                                        <th class="p-2">ط§ظ„ظ…ظˆظ‚ظپ ط§ظ„ظˆط¸ظٹظپظٹ</th>
                                        <th class="p-2">ط§ظ„ظ…ط³ظ…ظ‰ ط§ظ„ظˆط¸ظٹظپظٹ</th>
                                        <th class="p-2">ظ…ظ†</th>
                                        <th class="p-2">ط¥ظ„ظ‰</th>
                                        <th class="p-2">ط§ظ„ط­ط§ظ„ط©</th>
                                        <th class="p-2 text-center">ط¥ط¬ط±ط§ط،</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $employee->employmentRecords->sortByDesc('start_date'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $hist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 font-bold text-slate-900"><?php echo e($hist->employmentStatus?->status_name_ar ?? 'â€”'); ?></td>
                                            <td class="p-2 text-slate-700"><?php echo e($hist->jobPosition?->position_name_ar ?? 'â€”'); ?></td>
                                            <td class="p-2 text-slate-700">
                                                <?php echo e($hist->jobTitle?->title_name_ar ?: 'â€”'); ?>

                                            </td>
                                            <td class="p-2 font-mono text-slate-600"><?php echo e($hist->start_date ? $hist->start_date->format('Y-m-d') : 'â€”'); ?></td>
                                            <td class="p-2 font-mono text-slate-600"><?php echo e($hist->end_date ? $hist->end_date->format('Y-m-d') : 'ظ…ط³طھظ…ط±'); ?></td>
                                            <td class="p-2">
                                                <?php if($hist->is_primary && is_null($hist->end_date)): ?>
                                                    <span class="text-[10.5px] font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded">ط­ط§ظ„ظٹ</span>
                                                <?php else: ?>
                                                    <span class="text-[10.5px] font-medium text-slate-500 bg-slate-100 px-2 py-0.5 rounded">ط³ط§ط¨ظ‚</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-2 text-center">
                                                <?php if($canManage): ?>
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button type="button" data-update-url="<?php echo e(route('employees.assignments.update', [$employee->employee_id, $hist->employment_record_id])); ?>" data-hist='<?php echo json_encode($hist, 15, 512) ?>' onclick="editAssignment(this)" class="text-slate-500 hover:text-primary p-1 text-xs cursor-pointer" title="طھط¹ط¯ظٹظ„">
                                                            <i class="fa-solid fa-pen-to-square"></i>
                                                        </button>
                                                        <?php if($employee->employmentRecords->count() > 1): ?>
                                                            <form method="POST" action="<?php echo e(route('employees.assignments.destroy', [$employee->employee_id, $hist->employment_record_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ظ‡ط°ط§ ط§ظ„ط³ط¬ظ„ ط§ظ„ظˆط¸ظٹظپظٹطں')" class="inline">
                                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                                <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 text-xs cursor-pointer" title="ط­ط°ظپ">
                                                                    <i class="fa-solid fa-trash-can"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-slate-400 text-xs">â€”</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr>
                                            <td colspan="7" class="p-6 text-center text-slate-400 text-xs">ظ„ط§ ظٹظˆط¬ط¯ ط³ط¬ظ„ طھط§ط±ظٹط®ظٹ ظ…ط³ط¬ظ„.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- ط§ظ„طھط¨ظˆظٹط¨ 7: ظƒط´ظˆظپ ط§ظ„ط±ط§طھط¨ (ظƒط´ظپ ط±ط§طھط¨)             -->
                <!-- ========================================== -->
                <div id="content-tab-payrolls" class="profile-tab-content space-y-2.5">
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-money-check-dollar text-gold"></i>
                                ط³ط¬ظ„ ظƒط´ظˆظپ ط§ظ„ط±ط§طھط¨ ط§ظ„ظ…ط³طھظ‚ظ„ط© (<?php echo e($employee->payrollRecords->count()); ?>)
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openPayrollModal()" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>ط¥ط¶ط§ظپط© ظƒط´ظپ ط±ط§طھط¨</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- ط¨ط·ط§ظ‚ط§طھ ط§ظ„ظ‡ط§طھظپ ظ„ظƒط´ظˆظپ ط§ظ„ط±ط§طھط¨ -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $employee->payrollRecords; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="p-3 space-y-1.5 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-mono font-bold text-primary"><?php echo e($pr->payroll_month); ?></span>
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800 text-[11px] font-bold"><?php echo e($pr->payrollStatus?->status_name_ar ?? 'â€”'); ?></span>
                                    </div>
                                    <div class="text-[11px] text-slate-600"><?php echo e(collect([$pr->jobTitle?->title_name_ar, $pr->jobGrade?->grade_name_ar])->filter()->implode(' â€¢ ') ?: 'â€”'); ?></div>
                                    <?php if($pr->notes): ?>
                                        <div class="text-[11px] text-slate-500"><?php echo e($pr->notes); ?></div>
                                    <?php endif; ?>
                                    <?php if($canManage): ?>
                                        <div class="flex items-center justify-end gap-3 pt-1 border-t border-slate-100 text-[11px]">
                                            <button type="button" data-update-url="<?php echo e(route('employees.payrolls.update', [$employee->employee_id, $pr->payroll_id])); ?>" data-payroll='<?php echo json_encode($pr, 15, 512) ?>' onclick="openPayrollModal(this)" class="text-primary font-bold cursor-pointer">طھط¹ط¯ظٹظ„</button>
                                            <form method="POST" action="<?php echo e(route('employees.payrolls.destroy', [$employee->employee_id, $pr->payroll_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ظƒط´ظپ ط§ظ„ط±ط§طھط¨طں')" class="inline">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="text-rose-600 font-bold cursor-pointer">ط­ط°ظپ</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">ظ„ط§ طھظˆط¬ط¯ ظƒط´ظˆظپ ط±ط§طھط¨ ظ…ط³ط¬ظ„ط© ظ„ظ‡ط°ط§ ط§ظ„ظƒط§ط¯ط±.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2">ط´ظ‡ط± ط§ظ„ظƒط´ظپ</th>
                                        <th class="p-2">ط­ط§ظ„ط© ط§ظ„طµط±ظپ ط¨ط§ظ„ظƒط´ظپ</th>
                                        <th class="p-2">ط§ظ„ظˆط¸ظٹظپط© ط¨ظƒط´ظپ ط§ظ„ط±ط§طھط¨</th>
                                        <th class="p-2">ط§ظ„ط¯ط±ط¬ط© ط¨ظƒط´ظپ ط§ظ„ط±ط§طھط¨</th>
                                        <th class="p-2">ظ…ظ„ط§ط­ط¸ط§طھ</th>
                                        <th class="p-2 text-center">ط¥ط¬ط±ط§ط،</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $employee->payrollRecords; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 font-mono font-bold text-primary"><?php echo e($pr->payroll_month); ?></td>
                                            <td class="p-2 font-semibold text-slate-800"><?php echo e($pr->payrollStatus?->status_name_ar ?? 'â€”'); ?></td>
                                            <td class="p-2 text-slate-700"><?php echo e($pr->jobTitle?->title_name_ar ?? 'â€”'); ?></td>
                                            <td class="p-2 text-slate-700"><?php echo e($pr->jobGrade?->grade_name_ar ?? 'â€”'); ?></td>
                                            <td class="p-2 text-slate-500 max-w-xs truncate"><?php echo e($pr->notes ?: 'â€”'); ?></td>
                                            <td class="p-2 text-center">
                                                <?php if($canManage): ?>
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button type="button" data-update-url="<?php echo e(route('employees.payrolls.update', [$employee->employee_id, $pr->payroll_id])); ?>" data-payroll='<?php echo json_encode($pr, 15, 512) ?>' onclick="openPayrollModal(this)" class="text-slate-500 hover:text-primary p-1 cursor-pointer" title="طھط¹ط¯ظٹظ„">
                                                            <i class="fa-solid fa-pen-to-square text-xs"></i>
                                                        </button>
                                                        <form method="POST" action="<?php echo e(route('employees.payrolls.destroy', [$employee->employee_id, $pr->payroll_id])); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ظƒط´ظپ ط§ظ„ط±ط§طھط¨طں')" class="inline">
                                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                            <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 cursor-pointer" title="ط­ط°ظپ">
                                                                <i class="fa-solid fa-trash-can text-xs"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-slate-400">â€”</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr><td colspan="6" class="p-6 text-center text-slate-400 text-xs">ظ„ط§ طھظˆط¬ط¯ ظƒط´ظˆظپ ط±ط§طھط¨ ظ…ط³ط¬ظ„ط© ظ„ظ‡ط°ط§ ط§ظ„ظƒط§ط¯ط±.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- ط§ظ„طھط¨ظˆظٹط¨ 8: ط§ظ„ظ‚ط±ط§ط±ط§طھ ط§ظ„ط¥ط¯ط§ط±ظٹط© (employee_decisions) -->
                <!-- ========================================== -->
                <div id="content-tab-decisions" class="profile-tab-content space-y-2.5">
                    <?php $empDecisions = $employee->decisions->sortByDesc('issue_date'); ?>
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-gavel text-gold"></i>
                                ط³ط¬ظ„ ط§ظ„ظ‚ط±ط§ط±ط§طھ ط§ظ„ط¥ط¯ط§ط±ظٹط© ط§ظ„طµط§ط¯ط±ط© ط¨ط­ظ‚ ط§ظ„ظƒط§ط¯ط± (<?php echo e($empDecisions->count()); ?>)
                            </span>
                            <?php if($canManageDecisions): ?>
                                <button type="button" onclick="openEmployeeDecisionModal()" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>ط¥طµط¯ط§ط± ظ‚ط±ط§ط± ط¥ط¯ط§ط±ظٹ</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- ط¨ط·ط§ظ‚ط§طھ ط§ظ„ظ‡ط§طھظپ ظ„ظ„ظ‚ط±ط§ط±ط§طھ -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $empDecisions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dec): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <?php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; ?>
                                <div class="p-3 space-y-2 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="font-mono font-black text-primary"><?php echo e($dec->decision_number ?: 'â€”'); ?></div>
                                            <div class="text-[11px] font-bold text-slate-800"><?php echo e($dec->type?->type_name_ar ?? 'ظ‚ط±ط§ط± ط¥ط¯ط§ط±ظٹ'); ?></div>
                                        </div>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold border shrink-0 <?php echo e($dec->is_valid ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200'); ?>">
                                            <?php echo e($dec->is_valid ? 'ط³ط§ط±ظچ' : 'ط؛ظٹط± ط³ط§ط±ظچ'); ?>

                                        </span>
                                    </div>
                                    <div class="grid grid-cols-3 gap-1.5 text-[10.5px] bg-slate-50 rounded p-2">
                                        <div><span class="text-slate-400 block">ط§ظ„ط¥طµط¯ط§ط±</span><strong class="font-mono"><?php echo e($dec->issue_date ? $dec->issue_date->format('Y-m-d') : 'â€”'); ?></strong></div>
                                        <div><span class="text-slate-400 block">ط§ظ„ظ†ظپط§ط°</span><strong class="font-mono"><?php echo e($dec->effective_start_date ? $dec->effective_start_date->format('Y-m-d') : 'â€”'); ?></strong></div>
                                        <div><span class="text-slate-400 block">ط§ظ„ط§ظ†طھظ‡ط§ط،</span><strong class="font-mono"><?php echo e($dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'ظ…ظپطھظˆط­'); ?></strong></div>
                                    </div>
                                    <?php if($dec->notes): ?>
                                        <p class="text-[11px] text-slate-600 leading-snug"><?php echo e($dec->notes); ?></p>
                                    <?php endif; ?>
                                    <div class="flex items-center justify-end gap-2 pt-1 border-t border-slate-100">
                                        <?php if($decVerFirst): ?>
                                            <?php
                                                $empDecViewerMob = [
                                                    'title' => $decDocFirst->document_title,
                                                    'typeName' => $dec->type?->type_name_ar ?? 'ظ‚ط±ط§ط± ط¥ط¯ط§ط±ظٹ',
                                                    'autoLinkNumber' => $dec->decision_number,
                                                    'employeeName' => $employee->full_name_ar,
                                                    'versionId' => $decVerFirst->document_version_id,
                                                    'versionNumber' => (int) $decVerFirst->version_number,
                                                    'mimeType' => $decVerFirst->mime_type,
                                                    'fileName' => $decVerFirst->original_file_name,
                                                    'fileSizeBytes' => (int) $decVerFirst->file_size_bytes,
                                                    'sha256' => $decVerFirst->checksum_sha256,
                                                    'previewUrl' => route('archive.preview', $decVerFirst->document_version_id, false),
                                                    'downloadUrl' => route('archive.download', $decVerFirst->document_version_id, false),
                                                    'versionsUrl' => route('archive.viewer_meta', $decDocFirst->document_id, false),
                                                ];
                                            ?>
                                            <a href="<?php echo e(route('archive.preview', $decVerFirst->document_version_id)); ?>" data-doc-viewer="<?php echo e(json_encode($empDecViewerMob, JSON_UNESCAPED_UNICODE)); ?>" class="px-2.5 py-1 bg-primary-surface text-primary rounded font-bold inline-flex items-center gap-1">
                                                <i class="fa-solid fa-file-pdf"></i> ط§ظ„ظˆط«ظٹظ‚ط©
                                            </a>
                                        <?php endif; ?>
                                        <?php if($canManageDecisions): ?>
                                            <button type="button" data-update-url="<?php echo e(route('decisions.update', $dec->decision_id)); ?>" data-dec='<?php echo json_encode($dec, 15, 512) ?>' onclick="openEmployeeDecisionModal(this)" class="text-primary font-bold cursor-pointer">طھط¹ط¯ظٹظ„</button>
                                            <form method="POST" action="<?php echo e(route('decisions.destroy', $dec->decision_id)); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ط§ظ„ظ‚ط±ط§ط± ط§ظ„ط¥ط¯ط§ط±ظٹطں')" class="inline">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <input type="hidden" name="redirect_to" value="employee">
                                                <button type="submit" class="text-rose-600 font-bold cursor-pointer">ط­ط°ظپ</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">ظ„ط§ طھظˆط¬ط¯ ظ‚ط±ط§ط±ط§طھ ط¥ط¯ط§ط±ظٹط© ظ…ط³ط¬ظ„ط© ظ„ظ‡ط°ط§ ط§ظ„ظƒط§ط¯ط±.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block">
                            <table class="w-full table-fixed text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2 w-24">ط±ظ‚ظ… ط§ظ„ظ‚ط±ط§ط±</th>
                                        <th class="p-2 w-32">ظ†ظˆط¹ ط§ظ„ظ‚ط±ط§ط±</th>
                                        <th class="p-2 w-24 text-center">طھط§ط±ظٹط® ط§ظ„ط¥طµط¯ط§ط±</th>
                                        <th class="p-2 w-24 text-center">ط§ظ„ظ†ظپط§ط°</th>
                                        <th class="p-2 w-24 text-center">ط§ظ„ط§ظ†طھظ‡ط§ط،</th>
                                        <th class="p-2 w-20 text-center">ط§ظ„ط­ط§ظ„ط©</th>
                                        <th class="p-2">ط§ظ„ظ…ظ„ط§ط­ط¸ط§طھ</th>
                                        <th class="p-2 w-20 text-center">ط¥ط¬ط±ط§ط،</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $empDecisions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dec): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <?php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 font-mono font-bold text-primary"><?php echo e($dec->decision_number ?: 'â€”'); ?></td>
                                            <td class="p-2 font-semibold text-slate-800"><?php echo e($dec->type?->type_name_ar ?? 'ط¹ط§ظ…'); ?></td>
                                            <td class="p-2 text-center font-mono text-slate-600"><?php echo e($dec->issue_date ? $dec->issue_date->format('Y-m-d') : 'â€”'); ?></td>
                                            <td class="p-2 text-center font-mono text-slate-600"><?php echo e($dec->effective_start_date ? $dec->effective_start_date->format('Y-m-d') : 'â€”'); ?></td>
                                            <td class="p-2 text-center font-mono text-slate-600"><?php echo e($dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'ظ…ظپطھظˆط­'); ?></td>
                                            <td class="p-2 text-center">
                                                <span class="px-2 py-0.5 rounded text-[10.5px] font-bold border <?php echo e($dec->is_valid ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200'); ?>">
                                                    <?php echo e($dec->is_valid ? 'ط³ط§ط±ظچ' : 'ط؛ظٹط± ط³ط§ط±ظچ'); ?>

                                                </span>
                                            </td>
                                            <td class="p-2 text-slate-600 max-w-0 truncate overflow-hidden" title="<?php echo e($dec->notes); ?>"><?php echo e($dec->notes ?: 'â€”'); ?></td>
                                            <td class="p-2 text-center whitespace-nowrap">
                                                <div class="inline-flex items-center gap-1.5">
                                                    <?php if($decVerFirst): ?>
                                                        <?php
                                                            $empDecViewerDesk = [
                                                                'title' => $decDocFirst->document_title,
                                                                'typeName' => $dec->type?->type_name_ar ?? 'ظ‚ط±ط§ط± ط¥ط¯ط§ط±ظٹ',
                                                                'autoLinkNumber' => $dec->decision_number,
                                                                'employeeName' => $employee->full_name_ar,
                                                                'versionId' => $decVerFirst->document_version_id,
                                                                'versionNumber' => (int) $decVerFirst->version_number,
                                                                'mimeType' => $decVerFirst->mime_type,
                                                                'fileName' => $decVerFirst->original_file_name,
                                                                'fileSizeBytes' => (int) $decVerFirst->file_size_bytes,
                                                                'sha256' => $decVerFirst->checksum_sha256,
                                                                'previewUrl' => route('archive.preview', $decVerFirst->document_version_id, false),
                                                                'downloadUrl' => route('archive.download', $decVerFirst->document_version_id, false),
                                                                'versionsUrl' => route('archive.viewer_meta', $decDocFirst->document_id, false),
                                                            ];
                                                        ?>
                                                        <a href="<?php echo e(route('archive.preview', $decVerFirst->document_version_id)); ?>" data-doc-viewer="<?php echo e(json_encode($empDecViewerDesk, JSON_UNESCAPED_UNICODE)); ?>" class="text-primary hover:text-primary-dark p-1" title="ظ…ط¹ط§ظٹظ†ط© ظˆط«ظٹظ‚ط© ط§ظ„ظ‚ط±ط§ط±">
                                                            <i class="fa-solid fa-file-pdf text-xs"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if($canManageDecisions): ?>
                                                        <button type="button" data-update-url="<?php echo e(route('decisions.update', $dec->decision_id)); ?>" data-dec='<?php echo json_encode($dec, 15, 512) ?>' onclick="openEmployeeDecisionModal(this)" class="text-slate-500 hover:text-primary p-1 cursor-pointer" title="طھط¹ط¯ظٹظ„ ط§ظ„ظ‚ط±ط§ط±">
                                                            <i class="fa-solid fa-pen-to-square text-xs"></i>
                                                        </button>
                                                        <form method="POST" action="<?php echo e(route('decisions.destroy', $dec->decision_id)); ?>" onsubmit="return confirm('طھط£ظƒظٹط¯ ط­ط°ظپ ط§ظ„ظ‚ط±ط§ط± ط§ظ„ط¥ط¯ط§ط±ظٹطں')" class="inline">
                                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                            <input type="hidden" name="redirect_to" value="employee">
                                                            <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 cursor-pointer" title="ط­ط°ظپ ط§ظ„ظ‚ط±ط§ط±">
                                                                <i class="fa-solid fa-trash-can text-xs"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr><td colspan="8" class="p-6 text-center text-slate-400 text-xs">ظ„ط§ طھظˆط¬ط¯ ظ‚ط±ط§ط±ط§طھ ط¥ط¯ط§ط±ظٹط© ظ…ط³ط¬ظ„ط© ظ„ظ‡ط°ط§ ط§ظ„ظƒط§ط¯ط±.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>

        </div>

    </div>

</div>

<!-- ========================================================================= -->
<!-- ط§ظ„ظ†ظˆط§ظپط° ط§ظ„ظ…ظ†ط¨ط«ظ‚ط© ظ„ظ„ط¹ظ…ظ„ظٹط§طھ ط§ظ„طھظپط§ط¹ظ„ظٹط© (Modals)                                -->
<!-- ========================================================================= -->
<?php if($canManage): ?>
    <?php echo $__env->make('employees.modals.edit_basic', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.edit_academic', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.edit_administrative', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.edit_hourly', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.new_contract', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.new_assignment', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.edit_assignment', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.new_unit_assignment', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.new_rank_history', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.new_payroll', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.new_qual', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.edit_qual', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php endif; ?>
<?php if($canManageDecisions): ?>
    <?php echo $__env->make('employees.modals.new_decision', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php endif; ?>
<?php echo $__env->make('employees.modals.new_change_request', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php if($canArchive): ?>
    <?php echo $__env->make('employees.modals.new_doc', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php echo $__env->make('employees.modals.edit_doc_meta', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php endif; ?>

<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<script>
    // ط§ظ„طھظ…ط±ظٹط± ط§ظ„ط³ظ„ط³ ط¥ظ„ظ‰ ط§ظ„ظ‚ط³ظ… ط§ظ„ظ…ط·ظ„ظˆط¨ ظپظٹ ظ…ظ„ظپ ط§ظ„ظƒط§ط¯ط±
    function switchProfileTab(tabId) {
        const activeContent = document.getElementById('content-' + tabId);
        if (activeContent) {
            activeContent.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        document.querySelectorAll('.profile-tab-btn').forEach(b => {
            b.classList.remove('bg-primary', 'text-white', 'shadow-xs');
            b.classList.add('bg-white', 'text-slate-700', 'border', 'border-slate-200');
        });

        const activeNav = document.getElementById('nav-' + tabId);
        if (activeNav) {
            activeNav.classList.remove('bg-white', 'text-slate-700', 'border', 'border-slate-200');
            activeNav.classList.add('bg-primary', 'text-white', 'shadow-xs');
        }
    }

    // طھطµظپظٹط© ط¬ط¯ظˆظ„ ظˆط¨ط·ط§ظ‚ط§طھ ط§ظ„ظˆط«ط§ط¦ظ‚ ظپظˆط±ظٹط§ظ‹
    function filterDocsTable(query) {
        query = (query || '').toLowerCase().trim();
        document.querySelectorAll('#table-all-documents .doc-row, #cards-all-documents .doc-card').forEach(el => {
            const text = el.getAttribute('data-search') || '';
            el.style.display = text.includes(query) ? '' : 'none';
        });
    }

    function openModal(id) {
        const modal = document.getElementById(id);
        if (modal) modal.classList.remove('hidden');
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        if (modal) modal.classList.add('hidden');
    }

    function openContractModal(btn = null) {
        const form = document.getElementById('form-contract');
        const methodInput = document.getElementById('contract-form-method');
        const titleEl = document.getElementById('contract-modal-title');
        if (!form) return;

        if (btn && btn.getAttribute('data-update-url')) {
            const c = JSON.parse(btn.getAttribute('data-contract') || '{}');
            form.action = btn.getAttribute('data-update-url');
            methodInput.value = 'PUT';
            titleEl.textContent = 'طھط¹ط¯ظٹظ„ ط¨ظٹط§ظ†ط§طھ ط§ظ„ط¹ظ‚ط¯';
            document.getElementById('contract_number_field').value = c.contract_number || '';
            document.getElementById('contract_wage_system_field').value = c.wage_system || 'hourly';
            document.getElementById('contract_approved_wage_field').value = c.approved_wage ?? '';
            document.getElementById('contract_weekly_hours_field').value = c.weekly_hours ?? '';
            document.getElementById('contract_start_date_field').value = c.contract_start_date ? c.contract_start_date.substring(0, 10) : '';
            document.getElementById('contract_end_date_field').value = c.contract_end_date ? c.contract_end_date.substring(0, 10) : '';
            document.getElementById('contract_notes_field').value = c.notes || '';
        } else {
            form.action = "<?php echo e(route('employees.contracts.store', $employee->employee_id)); ?>";
            methodInput.value = 'POST';
            titleEl.textContent = 'ط¥ط¶ط§ظپط© ط¹ظ‚ط¯ ظ…طھط¹ط§ظ‚ط¯ ط¬ط¯ظٹط¯';
            document.getElementById('contract_number_field').value = '';
            document.getElementById('contract_wage_system_field').value = 'hourly';
            document.getElementById('contract_approved_wage_field').value = '';
            document.getElementById('contract_weekly_hours_field').value = '';
            document.getElementById('contract_start_date_field').value = '<?php echo e(date('Y-m-d')); ?>';
            document.getElementById('contract_end_date_field').value = '';
            document.getElementById('contract_notes_field').value = '';
        }

        openModal('modal-contract');
    }

    // طھط¹ط¨ط¦ط© ظˆظپطھط­ ظ†ط§ظپط°ط© طھط¹ط¯ظٹظ„ ط§ظ„ظ…ط¤ظ‡ظ„
    function editQual(btnOrQual) {
        const isEl = btnOrQual instanceof HTMLElement;
        const qual = isEl ? JSON.parse(btnOrQual.getAttribute('data-qual') || '{}') : btnOrQual;
        const actionUrl = isEl ? btnOrQual.getAttribute('data-update-url') : '';
        if (actionUrl) {
            document.getElementById('form-edit-qual').action = actionUrl;
        }
        document.getElementById('edit_qual_level_id').value = qual.qualification_level_id || '';
        document.getElementById('edit_qual_degree_title').value = qual.degree_title || '';
        if (document.getElementById('edit_qual_specialization_id')) {
            document.getElementById('edit_qual_specialization_id').value = qual.specialization_id || '';
        }
        if (document.getElementById('edit_qual_university_id')) {
            document.getElementById('edit_qual_university_id').value = qual.university_id || '';
        }
        if (document.getElementById('edit_qual_country_id')) {
            document.getElementById('edit_qual_country_id').value = qual.country_id || '';
        }
        document.getElementById('edit_qual_graduation_date').value = qual.graduation_date ? qual.graduation_date.substring(0, 10) : '';
        if (document.getElementById('edit_qual_award_date')) {
            document.getElementById('edit_qual_award_date').value = qual.award_date ? qual.award_date.substring(0, 10) : '';
        }
        if (document.getElementById('edit_qual_study_mode')) {
            document.getElementById('edit_qual_study_mode').value = qual.study_mode || '';
        }
        if (document.getElementById('edit_qual_dispatch_decision_id')) {
            document.getElementById('edit_qual_dispatch_decision_id').value = qual.dispatch_decision_id || '';
        }
        document.getElementById('edit_qual_grade_or_gpa').value = qual.grade_or_gpa || '';
        if (document.getElementById('edit_qual_verification_status')) {
            document.getElementById('edit_qual_verification_status').value = qual.verification_status || 'unknown';
        }
        document.getElementById('edit_is_highest').checked = !!qual.is_highest_qualification;
        openModal('modal-edit-qual');
    }

    function openEditDocMetaModal(btn) {
        const form = document.getElementById('form-edit-doc-meta');
        if (!form) return;
        const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
        form.action = btn.getAttribute('data-update-url') || '';
        document.getElementById('edit_doc_meta_type_id').value = doc.document_type_id || '';
        document.getElementById('edit_doc_meta_title').value = doc.document_title || '';
        document.getElementById('edit_doc_meta_link_num').value = doc.auto_link_number || '';
        document.getElementById('edit_doc_meta_date').value = doc.document_date ? String(doc.document_date).substring(0, 10) : '';
        if (document.getElementById('edit_doc_meta_qual_id')) {
            document.getElementById('edit_doc_meta_qual_id').value = doc.qualification_id || '';
        }
        if (document.getElementById('edit_doc_meta_dec_id')) {
            document.getElementById('edit_doc_meta_dec_id').value = doc.decision_id || '';
        }
        document.getElementById('edit_doc_meta_confidential').checked = Boolean(doc.is_confidential);
        openModal('modal-edit-doc-meta');
    }

    function openEmployeeDecisionModal(btn) {
        const form = document.getElementById('form-employee-decision');
        if (!form) return;
        const methodEl = document.getElementById('emp_dec_method');
        const titleEl = document.getElementById('emp_dec_modal_title');
        if (btn) {
            const dec = JSON.parse(btn.getAttribute('data-dec') || '{}');
            form.action = btn.getAttribute('data-update-url') || '';
            methodEl.value = 'PUT';
            titleEl.textContent = 'طھط¹ط¯ظٹظ„ ط¨ظٹط§ظ†ط§طھ ط§ظ„ظ‚ط±ط§ط± ط§ظ„ط¥ط¯ط§ط±ظٹ';
            document.getElementById('emp_dec_type_id').value = dec.decision_type_id || '';
            document.getElementById('emp_dec_number').value = dec.decision_number || '';
            if (document.getElementById('emp_dec_annual_number')) document.getElementById('emp_dec_annual_number').value = dec.annual_number || '';
            if (document.getElementById('emp_dec_year')) document.getElementById('emp_dec_year').value = dec.decision_year || '';
            document.getElementById('emp_dec_issue_date').value = dec.issue_date ? String(dec.issue_date).substring(0, 10) : '';
            document.getElementById('emp_dec_start_date').value = dec.effective_start_date ? String(dec.effective_start_date).substring(0, 10) : '';
            document.getElementById('emp_dec_end_date').value = dec.effective_end_date ? String(dec.effective_end_date).substring(0, 10) : '';
            document.getElementById('emp_dec_is_valid').value = dec.is_valid ? '1' : '0';
            document.getElementById('emp_dec_notes').value = dec.notes || '';
            if (document.getElementById('emp_dec_statement')) document.getElementById('emp_dec_statement').value = dec.statement || '';
            document.getElementById('emp_dec_existing_doc_id').value = '';
        } else {
            form.action = "<?php echo e(route('decisions.store')); ?>";
            methodEl.value = 'POST';
            titleEl.textContent = 'ط¥طµط¯ط§ط± ظ‚ط±ط§ط± ط¥ط¯ط§ط±ظٹ ظ„ظ„ظƒط§ط¯ط±';
            document.getElementById('emp_dec_type_id').selectedIndex = 0;
            document.getElementById('emp_dec_number').value = '';
            if (document.getElementById('emp_dec_annual_number')) document.getElementById('emp_dec_annual_number').value = '';
            if (document.getElementById('emp_dec_year')) document.getElementById('emp_dec_year').value = "<?php echo e(date('Y')); ?>";
            document.getElementById('emp_dec_issue_date').value = "<?php echo e(date('Y-m-d')); ?>";
            document.getElementById('emp_dec_start_date').value = "<?php echo e(date('Y-m-d')); ?>";
            document.getElementById('emp_dec_end_date').value = '';
            document.getElementById('emp_dec_is_valid').value = '1';
            document.getElementById('emp_dec_notes').value = '';
            if (document.getElementById('emp_dec_statement')) document.getElementById('emp_dec_statement').value = '';
            document.getElementById('emp_dec_existing_doc_id').value = '';
        }
        openModal('modal-employee-decision');
    }

    // طھط¹ط¨ط¦ط© ظˆظپطھط­ ظ†ط§ظپط°ط© طھط¹ط¯ظٹظ„ ط§ظ„ط³ط¬ظ„ ط§ظ„ظˆط¸ظٹظپظٹ
    function editAssignment(btnOrHist) {
        const isEl = btnOrHist instanceof HTMLElement;
        const hist = isEl ? JSON.parse(btnOrHist.getAttribute('data-hist') || '{}') : btnOrHist;
        const actionUrl = isEl ? btnOrHist.getAttribute('data-update-url') : '';
        if (actionUrl) {
            document.getElementById('form-edit-assignment').action = actionUrl;
        }
        document.getElementById('edit_assign_status_id').value = hist.employment_status_id || '';
        document.getElementById('edit_assign_position_id').value = hist.job_position_id || '';
        document.getElementById('edit_assign_job_title_id').value = hist.job_title_id || '';
        document.getElementById('edit_assign_start_date').value = hist.start_date ? hist.start_date.substring(0, 10) : '';
        document.getElementById('edit_assign_end_date').value = hist.end_date ? hist.end_date.substring(0, 10) : '';
        document.getElementById('edit_assign_notes').value = hist.notes || '';
        openModal('modal-edit-assignment');
    }

    function openUnitModal(btn) {
        const form = document.getElementById('form-unit-assignment');
        const methodInput = document.getElementById('unit_form_method');
        const title = document.getElementById('unit_modal_title');
        if (btn) {
            const ua = JSON.parse(btn.getAttribute('data-unit') || '{}');
            form.action = btn.getAttribute('data-update-url');
            methodInput.value = 'PUT';
            title.textContent = 'طھط¹ط¯ظٹظ„ ط³ط¬ظ„ ط§ظ„ظˆط­ط¯ط© ط§ظ„طھظ†ط¸ظٹظ…ظٹط©';
            document.getElementById('unit_modal_org_id').value = ua.organizational_unit_id || '';
            document.getElementById('unit_modal_start_date').value = ua.start_date ? ua.start_date.substring(0, 10) : '';
            document.getElementById('unit_modal_end_date').value = ua.end_date ? ua.end_date.substring(0, 10) : '';
            document.getElementById('unit_modal_is_primary').checked = !!ua.is_primary_unit;
        } else {
            form.action = "<?php echo e(route('employees.units.store', $employee->employee_id)); ?>";
            methodInput.value = 'POST';
            title.textContent = 'طھط³ط¬ظٹظ„ ط§ظ†طھظ‚ط§ظ„ / ظˆط­ط¯ط© طھظ†ط¸ظٹظ…ظٹط© (ظٹط¹ظ…ظ„_ظپظٹ)';
            document.getElementById('unit_modal_org_id').value = '';
            document.getElementById('unit_modal_start_date').value = "<?php echo e(date('Y-m-d')); ?>";
            document.getElementById('unit_modal_end_date').value = '';
            document.getElementById('unit_modal_is_primary').checked = true;
        }
        openModal('modal-unit-assignment');
    }

    function openRankModal(btn) {
        const form = document.getElementById('form-rank-history');
        if (!form) return;
        const methodInput = document.getElementById('rank_form_method');
        const title = document.getElementById('rank_modal_title');
        const rankSelect = document.getElementById('rank_modal_rank_id');
        if (btn) {
            Array.from(rankSelect.options).forEach(opt => { opt.disabled = false; });
            const rh = JSON.parse(btn.getAttribute('data-rank') || '{}');
            form.action = btn.getAttribute('data-update-url');
            methodInput.value = 'PUT';
            title.textContent = 'طھط¹ط¯ظٹظ„ ط³ط¬ظ„ ط§ظ„ط±طھط¨ط© ط§ظ„ط¹ظ„ظ…ظٹط©';
            rankSelect.value = rh.academic_rank_id || '';
            document.getElementById('rank_modal_start_date').value = rh.start_date ? rh.start_date.substring(0, 10) : '';
            document.getElementById('rank_modal_end_date').value = rh.end_date ? rh.end_date.substring(0, 10) : '';
            document.getElementById('rank_modal_is_current').checked = !!rh.is_current;
        } else {
            Array.from(rankSelect.options).forEach(opt => {
                opt.disabled = opt.getAttribute('data-allowed') === '0';
            });
            const firstAllowed = Array.from(rankSelect.options).find(opt => !opt.disabled);
            if (firstAllowed) {
                rankSelect.value = firstAllowed.value;
            }
            form.action = "<?php echo e(route('employees.ranks.store', $employee->employee_id)); ?>";
            methodInput.value = 'POST';
            title.textContent = 'ط¥ط¶ط§ظپط© ط±طھط¨ط© ط¹ظ„ظ…ظٹط© ط¬ط¯ظٹط¯ط© (ظٹطھط¯ط±ط¬_ط¨ط±طھط¨ط©)';
            document.getElementById('rank_modal_start_date').value = "<?php echo e(date('Y-m-d')); ?>";
            document.getElementById('rank_modal_end_date').value = '';
            document.getElementById('rank_modal_is_current').checked = true;
        }
        openModal('modal-rank-history');
    }

    function openPayrollModal(btn) {
        const form = document.getElementById('form-payroll-record');
        const methodInput = document.getElementById('payroll_form_method');
        const title = document.getElementById('payroll_modal_title');
        if (btn) {
            const pr = JSON.parse(btn.getAttribute('data-payroll') || '{}');
            form.action = btn.getAttribute('data-update-url');
            methodInput.value = 'PUT';
            title.textContent = 'طھط¹ط¯ظٹظ„ ظƒط´ظپ ط§ظ„ط±ط§طھط¨';
            document.getElementById('payroll_modal_month').value = pr.payroll_month || '';
            document.getElementById('payroll_modal_status_id').value = pr.payroll_status_id || '';
            document.getElementById('payroll_modal_title_id').value = pr.job_title_id || '';
            document.getElementById('payroll_modal_grade_id').value = pr.job_grade_id || '';
            document.getElementById('payroll_modal_notes').value = pr.notes || '';
        } else {
            form.action = "<?php echo e(route('employees.payrolls.store', $employee->employee_id)); ?>";
            methodInput.value = 'POST';
            title.textContent = 'ط¥ط¶ط§ظپط© ظƒط´ظپ ط±ط§طھط¨ ط´ظ‡ط±ظٹ';
            document.getElementById('payroll_modal_month').value = "<?php echo e(now()->format('Y-m')); ?>";
            document.getElementById('payroll_modal_status_id').value = '';
            document.getElementById('payroll_modal_title_id').value = '';
            document.getElementById('payroll_modal_grade_id').value = '';
            document.getElementById('payroll_modal_notes').value = '';
        }
        openModal('modal-payroll-record');
    }

    document.addEventListener('DOMContentLoaded', function() {
        const reqTab = new URLSearchParams(window.location.search).get('tab');
        if (reqTab && document.getElementById('content-tab-' + reqTab)) {
            switchProfileTab('tab-' + reqTab);
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('[id^="modal-"]').forEach(el => el.classList.add('hidden'));
        }
    });

    document.querySelectorAll('[id^="modal-"]').forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal(this.id);
            }
        });
    });
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/employees/show.blade.php ENDPATH**/ ?>