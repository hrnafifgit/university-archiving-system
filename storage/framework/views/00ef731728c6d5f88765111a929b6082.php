<?php $__env->startSection('title', 'الملف الأكاديمي والوظيفي — ' . $employee->full_name_ar); ?>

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
        $canManage = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('manage_employees', session('logged_permissions', []));
        $canManageDecisions = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('manage_decisions', session('logged_permissions', []));
        $canArchive = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('manage_archive', session('logged_permissions', []));
        $canDeleteDocs = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('delete_archive', session('logged_permissions', []));
        $canViewReports = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('view_reports', session('logged_permissions', []));
        $canManageChangeRequests = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN' || in_array('manage_change_requests', session('logged_permissions', []));
        $isSelf = session('logged_scope_level') === 'self' || session('logged_role_code') === 'EMPLOYEE_SELF';
    ?>

    <!-- مساحة العمل الرئيسية الموحدة -->
    <div id="main-workspace-grid" class="flex-1 flex flex-col min-h-0">

        <!-- لوحة ملف الكادر الموحدة كاملة العرض -->
        <div id="col-profile-panel" class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col lg:min-h-0 overflow-hidden w-full">
            
            <!-- شريط التبويبات والأفعال (مخفي) -->
            <div class="hidden bg-slate-50 border-b border-slate-200 p-1.5 sm:px-2.5 shrink-0 select-none flex flex-col lg:flex-row lg:items-center justify-between gap-1.5">
                <div class="grid grid-cols-2 sm:flex sm:flex-wrap lg:flex-nowrap items-center gap-1 overflow-x-auto no-scrollbar min-w-0">
                    <button type="button" onclick="switchProfileTab('tab-summary')" id="nav-tab-summary" class="profile-tab-btn active px-2 py-1 rounded text-xs font-bold transition flex items-center justify-center sm:justify-start gap-1 bg-primary text-white shadow-xs cursor-pointer whitespace-nowrap shrink-0">
                        <i class="fa-solid fa-id-card shrink-0 text-[11px]"></i>
                        <span>البيانات والتسكين</span>
                    </button>

                    <button type="button" onclick="switchProfileTab('tab-staff-types')" id="nav-tab-staff-types" class="profile-tab-btn px-2 py-1 rounded text-xs font-medium transition flex items-center justify-center sm:justify-start gap-1 bg-white text-slate-700 border border-slate-200 hover:bg-slate-100 cursor-pointer whitespace-nowrap shrink-0">
                        <i class="fa-solid fa-network-wired text-slate-400 shrink-0 text-[11px]"></i>
                        <span>التصنيف</span>
                        <span class="bg-slate-200 text-slate-700 px-1 py-0.2 rounded text-[10px] font-mono shrink-0">
                            <?php echo e(($employee->isAcademic() ? 1 : 0) + ($employee->isAdministrative() ? 1 : 0) + ($employee->isHourly() ? 1 : 0)); ?>

                        </span>
                    </button>

                    <button type="button" onclick="switchProfileTab('tab-change-requests')" id="nav-tab-change-requests" class="profile-tab-btn px-2 py-1 rounded text-xs font-medium transition flex items-center justify-center sm:justify-start gap-1 bg-white text-slate-700 border border-slate-200 hover:bg-slate-100 cursor-pointer whitespace-nowrap shrink-0">
                        <i class="fa-solid fa-code-pull-request text-slate-400 shrink-0 text-[11px]"></i>
                        <span>الطلبات</span>
                        <span class="bg-slate-200 text-slate-700 px-1 py-0.2 rounded text-[10px] font-mono shrink-0"><?php echo e($employee->changeRequests->count()); ?></span>
                    </button>

                    <button type="button" onclick="switchProfileTab('tab-docs')" id="nav-tab-docs" class="profile-tab-btn px-2 py-1 rounded text-xs font-medium transition flex items-center justify-center sm:justify-start gap-1 bg-white text-slate-700 border border-slate-200 hover:bg-slate-100 cursor-pointer whitespace-nowrap shrink-0">
                        <i class="fa-solid fa-folder-closed text-slate-400 shrink-0 text-[11px]"></i>
                        <span>الوثائق</span>
                        <span class="bg-slate-200 text-slate-700 px-1 py-0.2 rounded text-[10px] font-mono shrink-0"><?php echo e($archivedDocs->count()); ?></span>
                    </button>

                    <button type="button" onclick="switchProfileTab('tab-quals')" id="nav-tab-quals" class="profile-tab-btn px-2 py-1 rounded text-xs font-medium transition flex items-center justify-center sm:justify-start gap-1 bg-white text-slate-700 border border-slate-200 hover:bg-slate-100 cursor-pointer whitespace-nowrap shrink-0">
                        <i class="fa-solid fa-graduation-cap text-slate-400 shrink-0 text-[11px]"></i>
                        <span>المؤهلات</span>
                        <span class="bg-slate-200 text-slate-700 px-1 py-0.2 rounded text-[10px] font-mono shrink-0"><?php echo e($employee->qualifications->count()); ?></span>
                    </button>

                    <button type="button" onclick="switchProfileTab('tab-history')" id="nav-tab-history" class="profile-tab-btn px-2 py-1 rounded text-xs font-medium transition flex items-center justify-center sm:justify-start gap-1 bg-white text-slate-700 border border-slate-200 hover:bg-slate-100 cursor-pointer whitespace-nowrap shrink-0">
                        <i class="fa-solid fa-clock-rotate-left text-slate-400 shrink-0 text-[11px]"></i>
                        <span>السجل والوحدات</span>
                        <span class="bg-slate-200 text-slate-700 px-1 py-0.2 rounded text-[10px] font-mono shrink-0"><?php echo e($employee->employmentRecords->count() + $employee->unitAssignments->count()); ?></span>
                    </button>

                    <button type="button" onclick="switchProfileTab('tab-payrolls')" id="nav-tab-payrolls" class="profile-tab-btn px-2 py-1 rounded text-xs font-medium transition flex items-center justify-center sm:justify-start gap-1 bg-white text-slate-700 border border-slate-200 hover:bg-slate-100 cursor-pointer whitespace-nowrap shrink-0">
                        <i class="fa-solid fa-money-check-dollar text-slate-400 shrink-0 text-[11px]"></i>
                        <span>الرواتب</span>
                        <span class="bg-slate-200 text-slate-700 px-1 py-0.2 rounded text-[10px] font-mono shrink-0"><?php echo e($employee->payrollRecords->count()); ?></span>
                    </button>

                    <button type="button" onclick="switchProfileTab('tab-decisions')" id="nav-tab-decisions" class="col-span-2 sm:col-span-1 profile-tab-btn px-2 py-1 rounded text-xs font-medium transition flex items-center justify-center sm:justify-start gap-1 bg-white text-slate-700 border border-slate-200 hover:bg-slate-100 cursor-pointer whitespace-nowrap shrink-0">
                        <i class="fa-solid fa-gavel text-slate-400 shrink-0 text-[11px]"></i>
                        <span>القرارات</span>
                        <span class="bg-slate-200 text-slate-700 px-1 py-0.2 rounded text-[10px] font-mono shrink-0"><?php echo e($employee->decisions->count()); ?></span>
                    </button>
                </div>

                <div class="flex items-center gap-1 shrink-0 justify-end">
                    <?php if($canManageChangeRequests): ?>
                    <button type="button" onclick="openModal('modal-new-change-request')" class="bg-slate-800 hover:bg-slate-900 text-white font-bold px-2 py-1 rounded text-xs transition flex items-center gap-1 cursor-pointer whitespace-nowrap">
                        <i class="fa-solid fa-code-pull-request"></i>
                        <span>طلب تعديل</span>
                    </button>
                    <?php endif; ?>
                    <?php if($canArchive): ?>
                    <button type="button" onclick="openModal('modal-new-doc')" class="bg-primary hover:bg-primary-dark text-white font-bold px-2 py-1 rounded text-xs transition flex items-center gap-1 cursor-pointer whitespace-nowrap">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <span>أرشفة</span>
                    </button>
                    <?php endif; ?>
                    <?php if($canViewReports): ?>
                    <a href="<?php echo e(route('reports.index', ['employee_id' => $employee->employee_id])); ?>" class="bg-white hover:bg-slate-100 text-slate-700 font-medium px-2 py-1 rounded text-xs transition border border-slate-300 flex items-center gap-1 whitespace-nowrap">
                        <i class="fa-solid fa-print text-slate-400"></i>
                        <span class="hidden xl:inline">بيان حالة</span>
                    </a>
                    <?php endif; ?>
                    <a href="<?php echo e($isSelf ? route('dashboard') : route('employees.index')); ?>" class="bg-white hover:bg-slate-100 text-slate-600 font-medium px-2 py-1 rounded text-xs transition border border-slate-300" title="رجوع">
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
            </div>

            <!-- محتوى ملف الكادر (عرض شامل بالتمرير المستمر) -->
            <div id="profile-scroll-container" class="flex-1 lg:overflow-y-auto no-scrollbar scroll-smooth p-2.5 sm:p-3 space-y-4">
                
                <!-- ========================================== -->
                <!-- التبويب 1: البيانات الأساسية والتسكين -->
                <!-- ========================================== -->
                <div id="content-tab-summary" class="profile-tab-content space-y-2.5">
                    
                    <!-- 1.1 البيانات الأساسية -->
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                        <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-user-check text-primary"></i> البيانات الأساسية
                                </h2>
                                <?php $apStatus = $employee->approval_status ?? 'approved'; ?>
                                <?php if($apStatus !== 'approved'): ?>
                                    <span class="text-[11px] px-2 py-0.5 rounded font-bold border <?php echo e($apStatus === 'rejected' ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-amber-50 text-amber-800 border-amber-200'); ?>">
                                        <?php echo e($employee->approval_status_label); ?>

                                    </span>
                                <?php endif; ?>
                                <?php if($employee->hasDualRoleConflict()): ?>
                                    <span class="text-[11px] px-2 py-0.5 rounded font-bold border bg-rose-50 text-rose-800 border-rose-200" title="<?php echo e($employee->dual_role_conflict_note); ?>">
                                        <i class="fa-solid fa-triangle-exclamation"></i> تضارب مسار
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <?php if($canManage): ?>
                                    <button type="button" onclick="openModal('modal-edit-basic')" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer">
                                        <i class="fa-solid fa-pen text-[10px]"></i>
                                        <span>تعديل</span>
                                    </button>
                                <?php endif; ?>
                                <?php if($canViewReports): ?>
                                    <a href="<?php echo e(route('reports.index', ['employee_id' => $employee->employee_id])); ?>" class="bg-white hover:bg-slate-100 text-slate-700 font-medium px-2 py-1 rounded text-xs transition border border-slate-300 flex items-center gap-1 whitespace-nowrap">
                                        <i class="fa-solid fa-print text-slate-400"></i>
                                        <span>بيان حالة</span>
                                    </a>
                                <?php endif; ?>
                                <a href="<?php echo e($isSelf ? route('dashboard') : route('employees.index')); ?>" class="bg-white hover:bg-slate-100 text-slate-600 font-medium px-2 py-1 rounded text-xs transition border border-slate-300" title="رجوع">
                                    <i class="fa-solid fa-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                        
                        <div class="flex flex-col sm:flex-row">
                            <div class="sm:w-36 shrink-0 bg-slate-50/50 border-b sm:border-b-0 sm:border-l border-slate-200 p-3 flex flex-col items-center justify-center text-center gap-1.5">
                                <div <?php if($canManage): ?> onclick="openModal('modal-edit-basic')" title="تحديث الصورة" <?php endif; ?>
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
                                        مزدوج
                                    <?php elseif($employee->isAcademic()): ?>
                                        أكاديمي
                                    <?php elseif($employee->isAdministrative()): ?>
                                        إداري
                                    <?php elseif($employee->isHourly()): ?>
                                        متعاقد
                                    <?php endif; ?>
                                    <?php if($acadRank): ?>
                                        <span class="block text-[10px] font-medium text-slate-500"><?php echo e($acadRank->rank_name_ar); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <dl class="flex-1 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-px bg-slate-100 text-xs">
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الاسم الكامل</dt>
                                    <dd class="font-bold text-slate-900 truncate" title="<?php echo e($employee->full_name_ar); ?>"><?php echo e($employee->full_name_ar); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الرقم الوظيفي</dt>
                                    <dd class="font-mono font-bold text-primary"><?php echo e($employee->employee_number ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الرقم الوطني</dt>
                                    <dd class="font-mono text-slate-800 font-medium"><?php echo e($employee->national_id ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الجنس</dt>
                                    <dd class="text-slate-800 font-medium"><?php echo e($employee->gender == 'female' ? 'أنثى' : 'ذكر'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الميلاد</dt>
                                    <dd class="text-slate-800 font-medium truncate">
                                        <span class="font-mono"><?php echo e($employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : '—'); ?></span>
                                        <?php if($employee->place_of_birth): ?> <span class="text-slate-500">(<?php echo e($employee->place_of_birth); ?>)</span> <?php endif; ?>
                                    </dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الهاتف</dt>
                                    <dd class="font-mono text-slate-800 font-medium"><?php echo e($employee->phone_number ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">البريد الإلكتروني</dt>
                                    <dd class="font-mono text-slate-800 font-medium truncate" title="<?php echo e($employee->email); ?>"><?php echo e($employee->email ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">العنوان</dt>
                                    <dd class="text-slate-800 font-medium truncate"><?php echo e($employee->address ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">التعيين الأول</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->first_appointment_date ? $employee->first_appointment_date->format('Y-m-d') : '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">جهة التعيين</dt>
                                    <dd class="text-slate-800 font-medium truncate"><?php echo e($employee->initial_appointing_entity ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">التخصص الدقيق</dt>
                                    <dd class="font-semibold text-primary truncate"><?php echo e($employee->exactSpecialization?->specialization_name_ar ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">المؤهل عند التعيين</dt>
                                    <dd class="text-slate-800 font-medium truncate"><?php echo e($employee->appointmentQualLevel?->level_name_ar ?? '—'); ?></dd>
                                </div>
                                <?php if($employee->notes): ?>
                                    <div class="bg-white px-3 py-1.5 col-span-2 sm:col-span-3 lg:col-span-4 flex items-center gap-2">
                                        <dt class="text-[10.5px] text-slate-400 font-medium shrink-0">ملاحظات:</dt>
                                        <dd class="text-slate-700 truncate"><?php echo e($employee->notes); ?></dd>
                                    </div>
                                <?php endif; ?>
                            </dl>
                        </div>
                    </div>

                    <!-- 1.2 التسكين الحالي -->
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                        <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2">
                            <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-sitemap text-primary"></i> التسكين الحالي
                            </h2>
                            <?php if($canManage): ?>
                                <div class="flex items-center gap-3 shrink-0">
                                    <button type="button" onclick="openUnitModal()" class="text-slate-700 hover:text-primary font-bold text-xs flex items-center gap-1 cursor-pointer">
                                        <i class="fa-solid fa-right-left text-[10px]"></i>
                                        <span>نقل وحدة</span>
                                    </button>
                                    <button type="button" onclick="openModal('modal-new-assignment')" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer">
                                        <i class="fa-solid fa-plus text-[10px]"></i>
                                        <span>حركة وظيفية</span>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <dl class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-px bg-slate-100 text-xs">
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">الكلية / الجهة</dt>
                                <dd class="font-bold text-slate-900 truncate"><?php echo e($currUnit?->parent?->unit_name_ar ?? $currUnit?->unit_name_ar ?? '—'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">القسم / الوحدة</dt>
                                <dd class="font-bold text-slate-900 truncate"><?php echo e($currUnit?->unit_name_ar ?? '—'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">الحالة الوظيفية</dt>
                                <dd class="font-semibold text-emerald-700"><?php echo e($curr?->employmentStatus?->status_name_ar ?? '—'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">الموقف الوظيفي</dt>
                                <dd class="font-medium text-slate-800 truncate"><?php echo e($curr?->jobPosition?->position_name_ar ?? '—'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">المسمى الوظيفي</dt>
                                <dd class="font-medium text-slate-800 truncate"><?php echo e($curr?->jobTitle?->title_name_ar ?? '—'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">الدرجة الوظيفية</dt>
                                <dd class="font-medium text-slate-800"><?php echo e($employee->current_job_grade?->grade_name_ar ?? '—'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">تاريخ المباشرة</dt>
                                <dd class="font-mono font-medium text-slate-800"><?php echo e($curr?->start_date ? $curr->start_date->format('Y-m-d') : '—'); ?></dd>
                            </div>
                            <div class="bg-white px-3 py-1.5">
                                <dt class="text-[10.5px] text-slate-400 font-medium">آخر كشف راتب</dt>
                                <dd class="font-bold text-primary truncate">
                                    <?php echo e($employee->latestPayroll?->payrollStatus?->status_name_ar ?? 'غير مسجل'); ?>

                                    <?php if($employee->latestPayroll?->payroll_month): ?>
                                        <span class="text-[10px] font-mono text-slate-500">(<?php echo e($employee->latestPayroll->payroll_month); ?>)</span>
                                    <?php endif; ?>
                                </dd>
                            </div>
                            <?php if($curr?->notes): ?>
                                <div class="bg-white px-3 py-1.5 col-span-2 sm:col-span-3 lg:col-span-4 flex items-center gap-2">
                                    <dt class="text-[10.5px] text-slate-400 font-medium shrink-0">ملاحظات:</dt>
                                    <dd class="text-slate-700 truncate"><?php echo e($curr->notes); ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>
                    </div>

                </div>

                <!-- ========================================== -->
                <!-- التبويب 2: تصنيف وتخصص الكادر -->
                <!-- ========================================== -->
                <div id="content-tab-staff-types" class="profile-tab-content space-y-2.5">
                    
                    <!-- 2.1 الكادر الأكاديمي -->
                    <?php if($employee->isAcademic()): ?>
                        <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                            <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-graduation-cap text-primary"></i> المسار الأكاديمي
                                </h2>
                                <?php if($canManage): ?>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <button type="button" onclick="openRankModal()" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer">
                                            <i class="fa-solid fa-plus text-[10px]"></i>
                                            <span>ترقية</span>
                                        </button>
                                        <button type="button" onclick="openModal('modal-edit-academic')" class="text-slate-700 hover:text-primary font-bold text-xs flex items-center gap-1 cursor-pointer">
                                            <i class="fa-solid fa-pen text-[10px]"></i>
                                            <span>تعديل</span>
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-px bg-slate-100 text-xs">
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الرتبة العلمية</dt>
                                    <dd class="font-bold text-primary"><?php echo e($acadRank?->rank_name_ar ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">تاريخ الرتبة</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->academicStaff->currentRankAssignment?->start_date ? $employee->academicStaff->currentRankAssignment->start_date->format('Y-m-d') : '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">التعيين الأكاديمي</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->academicStaff->academic_appointment_date ? \Carbon\Carbon::parse($employee->academicStaff->academic_appointment_date)->format('Y-m-d') : '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">رئاسة القسم</dt>
                                    <dd class="font-medium text-slate-800">
                                        <?php if($employee->academicStaff->is_department_head): ?>
                                            <span class="text-emerald-700 font-bold">رئيس قسم</span>
                                        <?php else: ?>
                                            <span class="text-slate-500">لا</span>
                                        <?php endif; ?>
                                    </dd>
                                </div>
                            </dl>
                        </div>
                    <?php else: ?>
                        <div class="border border-dashed border-slate-300 rounded-lg px-3 py-2 bg-white flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-600 flex items-center gap-2">
                                <i class="fa-solid fa-graduation-cap text-slate-400"></i> المسار الأكاديمي غير مفعل
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-edit-academic')" class="px-3 py-1 bg-primary hover:bg-primary-dark text-white rounded text-xs font-bold cursor-pointer shrink-0">
                                    تفعيل
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- 2.2 الكادر الإداري -->
                    <?php if($employee->isAdministrative()): ?>
                        <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                            <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-briefcase text-primary"></i> المسار الإداري
                                </h2>
                                <?php if($canManage): ?>
                                    <button type="button" onclick="openModal('modal-edit-administrative')" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                        <i class="fa-solid fa-pen text-[10px]"></i>
                                        <span>تعديل</span>
                                    </button>
                                <?php endif; ?>
                            </div>

                            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-px bg-slate-100 text-xs">
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">التعيين الإداري</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->administrativeStaff->admin_appointment_date ? \Carbon\Carbon::parse($employee->administrativeStaff->admin_appointment_date)->format('Y-m-d') : '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">نوع العقد</dt>
                                    <dd class="font-bold text-slate-800"><?php echo e($employee->administrativeStaff->contract_type ?? 'تعيين ثابت'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">المسمى الوظيفي</dt>
                                    <dd class="font-semibold text-slate-900 truncate"><?php echo e($curr?->jobTitle?->title_name_ar ?? '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الدرجة الوظيفية</dt>
                                    <dd class="font-semibold text-slate-800"><?php echo e($employee->current_job_grade?->grade_name_ar ?? '—'); ?></dd>
                                </div>
                            </dl>
                            <?php if($employee->administrativeStaff->gradeHistories->count() > 0): ?>
                                <div class="border-t border-slate-200 px-3 py-1.5 bg-slate-50/70 flex flex-wrap items-center gap-1.5 text-[11px]">
                                    <span class="font-bold text-slate-500">التدرج:</span>
                                    <?php $__currentLoopData = $employee->administrativeStaff->gradeHistories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $gh): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <span class="px-2 py-0.5 rounded border <?php echo e($gh->is_current && is_null($gh->end_date) ? 'bg-emerald-50 text-emerald-800 border-emerald-200 font-bold' : 'bg-white text-slate-600 border-slate-200'); ?>">
                                            <?php echo e($gh->jobGrade?->grade_name_ar ?? '—'); ?>

                                            <span class="font-mono text-[10px]">(<?php echo e($gh->start_date?->format('Y-m-d')); ?><?php echo e($gh->end_date ? ' → ' . $gh->end_date->format('Y-m-d') : ''); ?>)</span>
                                        </span>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="border border-dashed border-slate-300 rounded-lg px-3 py-2 bg-white flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-600 flex items-center gap-2">
                                <i class="fa-solid fa-briefcase text-slate-400"></i> المسار الإداري غير مفعل
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-edit-administrative')" class="px-3 py-1 bg-primary hover:bg-primary-dark text-white rounded text-xs font-bold cursor-pointer shrink-0">
                                    تفعيل
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <!-- 2.3 المتعاقد بالساعة -->
                    <?php if($employee->isHourly()): ?>
                        <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-2xs">
                            <div class="bg-slate-50 border-b border-slate-200 px-3 py-1.5 flex flex-wrap items-center justify-between gap-2">
                                <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                                    <i class="fa-solid fa-clock text-primary"></i> التعاقد بالساعة
                                </h2>
                                <?php if($canManage): ?>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <button type="button" onclick="openContractModal()" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer">
                                            <i class="fa-solid fa-plus text-[10px]"></i>
                                            <span>إضافة عقد</span>
                                        </button>
                                        <button type="button" onclick="openModal('modal-edit-hourly')" class="text-slate-700 hover:text-primary font-bold text-xs flex items-center gap-1 cursor-pointer">
                                            <i class="fa-solid fa-pen text-[10px]"></i>
                                            <span>تعديل</span>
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
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الوحدة</dt>
                                    <dd class="font-bold text-slate-900 truncate">
                                        <?php echo e($currUnit?->parent?->unit_name_ar ? $currUnit->parent->unit_name_ar . ' / ' : ''); ?><?php echo e($currUnit?->unit_name_ar ?? '—'); ?>

                                    </dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">التعاقد الأول</dt>
                                    <dd class="font-mono text-slate-800"><?php echo e($employee->hourlyContractor->first_contract_date ? \Carbon\Carbon::parse($employee->hourlyContractor->first_contract_date)->format('Y-m-d') : '—'); ?></dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">رقم العقد / الأجر</dt>
                                    <dd class="font-mono text-slate-800 truncate">
                                        <?php echo e($latestContract?->contract_number ?? '—'); ?>

                                        <?php if($latestContract?->wage_system): ?>
                                            (<?php echo e($latestContract->wage_system === 'monthly' ? 'شهري' : 'بالساعة'); ?><?php echo e($latestContract->approved_wage !== null ? ' - ' . number_format((float) $latestContract->approved_wage, 2) : ''); ?>)
                                        <?php endif; ?>
                                    </dd>
                                </div>
                                <div class="bg-white px-3 py-1.5">
                                    <dt class="text-[10.5px] text-slate-400 font-medium">الساعات / الحالة</dt>
                                    <dd class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold text-slate-800"><?php echo e($latestContract?->weekly_hours ?? $employee->hourlyContractor->weekly_hours ?? '—'); ?> س</span>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold <?php echo e($isHourlyValid ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'); ?>">
                                            <?php echo e($isHourlyValid ? 'سارٍ' : 'منتهٍ'); ?>

                                        </span>
                                    </dd>
                                </div>
                            </dl>

                            <?php if(($employee->hourlyContractor->contracts?->count() ?? 0) > 0): ?>
                                <div class="border-t border-slate-200 overflow-x-auto">
                                    <table class="w-full text-right text-[11px]">
                                        <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200">
                                            <tr>
                                                <th class="py-1.5 px-2.5">رقم العقد</th>
                                                <th class="py-1.5 px-2.5">نظام الأجر</th>
                                                <th class="py-1.5 px-2.5">الأجر</th>
                                                <th class="py-1.5 px-2.5">الساعات</th>
                                                <th class="py-1.5 px-2.5">المدة</th>
                                                <th class="py-1.5 px-2.5 text-center">الحالة</th>
                                                <th class="py-1.5 px-2.5 text-center">إجراءات</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php $__currentLoopData = $employee->hourlyContractor->contracts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cnt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <tr class="hover:bg-slate-50/70">
                                                    <td class="py-1.5 px-2.5 font-mono font-bold text-slate-800"><?php echo e($cnt->contract_number ?: '—'); ?></td>
                                                    <td class="py-1.5 px-2.5 font-bold"><?php echo e($cnt->wage_system === 'monthly' ? 'شهري' : 'بالساعة'); ?></td>
                                                    <td class="py-1.5 px-2.5 font-mono"><?php echo e($cnt->approved_wage !== null ? number_format((float) $cnt->approved_wage, 2) : '—'); ?></td>
                                                    <td class="py-1.5 px-2.5 font-mono"><?php echo e($cnt->weekly_hours ?? '—'); ?></td>
                                                    <td class="py-1.5 px-2.5 font-mono"><?php echo e($cnt->contract_start_date?->format('Y-m-d')); ?> — <?php echo e($cnt->contract_end_date?->format('Y-m-d') ?? 'مفتوح'); ?></td>
                                                    <td class="py-1.5 px-2.5 text-center">
                                                        <?php if($cnt->isActive()): ?>
                                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">ساري</span>
                                                        <?php else: ?>
                                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-800 border border-rose-200">منتهٍ</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="py-1.5 px-2.5 text-center whitespace-nowrap">
                                                        <div class="inline-flex items-center gap-1.5">
                                                            <a href="<?php echo e(route('employees.contracts.print', [$employee->employee_id, $cnt->contract_id])); ?>" target="_blank" class="text-primary hover:text-primary-dark font-bold" title="طباعة">
                                                                <i class="fa-solid fa-print"></i>
                                                            </a>
                                                            <?php if($canManage): ?>
                                                                <button type="button"
                                                                        data-update-url="<?php echo e(route('employees.contracts.update', [$employee->employee_id, $cnt->contract_id])); ?>"
                                                                        data-contract='<?php echo json_encode($cnt, 15, 512) ?>'
                                                                        onclick="openContractModal(this)"
                                                                        class="text-slate-600 hover:text-primary cursor-pointer" title="تعديل">
                                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                                </button>
                                                                <form method="POST" action="<?php echo e(route('employees.contracts.destroy', [$employee->employee_id, $cnt->contract_id])); ?>" onsubmit="return confirm('تأكيد حذف هذا العقد؟')" class="inline">
                                                                    <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                                    <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer" title="حذف">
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
                                <i class="fa-solid fa-clock text-slate-400"></i> التعاقد بالساعة غير مفعل
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-edit-hourly')" class="px-3 py-1 bg-primary hover:bg-primary-dark text-white rounded text-xs font-bold cursor-pointer shrink-0">
                                    إضافة عقد
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                </div>

                <!-- ========================================== -->
                <!-- التبويب 3: طلبات التعديل والموافقات الرقمية  -->
                <!-- ========================================== -->
                <div id="content-tab-change-requests" class="profile-tab-content space-y-3">
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800">
                                سجل طلبات التعديل (<?php echo e($employee->changeRequests->count()); ?>)
                            </span>
                            <button type="button" onclick="openModal('modal-new-change-request')" class="bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-1 rounded text-xs transition flex items-center gap-1 shadow-xs cursor-pointer">
                                <i class="fa-solid fa-plus text-[10px]"></i>
                                <span>طلب تعديل جديد</span>
                            </button>
                        </div>

                        <!-- بطاقات الهاتف لطلبات التعديل -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $employee->changeRequests->sortByDesc('submitted_at'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="p-3 space-y-2 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="font-mono font-bold text-slate-900"><?php echo e($cr->reference_code); ?></div>
                                            <div class="text-[11px] text-slate-600 mt-0.5"><?php echo e($cr->category_label); ?></div>
                                        </div>
                                        <?php if($cr->status === 'applied'): ?>
                                            <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-emerald-50 text-emerald-800 border border-emerald-200">تم التنفيذ</span>
                                        <?php elseif($cr->status === 'approved'): ?>
                                            <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">معتمد</span>
                                        <?php elseif($cr->status === 'rejected'): ?>
                                            <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-rose-50 text-rose-800 border border-rose-200">مرفوض</span>
                                        <?php else: ?>
                                            <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">قيد المراجعة</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="bg-slate-50 border border-slate-200 rounded p-2 font-mono text-[10.5px] text-slate-700 break-all">
                                        <?php echo e(json_encode($cr->requested_values, JSON_UNESCAPED_UNICODE)); ?>

                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500">
                                        <span><?php echo e($cr->requestedBy?->display_name ?? 'مستخدم'); ?> · <?php echo e($cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : '—'); ?></span>
                                        <div class="flex items-center gap-2">
                                            <a href="<?php echo e(route('change_requests.print', $cr->request_id)); ?>" target="_blank" class="text-slate-600 hover:text-primary font-bold">طباعة</a>
                                            <a href="<?php echo e(route('change_requests.index', ['status' => $cr->status])); ?>" class="text-primary font-bold hover:underline">متابعة</a>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">لا توجد طلبات تعديل مسجلة لهذا الكادر.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block">
                            <table class="w-full table-fixed text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2 w-10 text-center">#</th>
                                        <th class="p-2 w-28">رقم الطلب</th>
                                        <th class="p-2 w-32">التصنيف</th>
                                        <th class="p-2">البيانات المقترحة</th>
                                        <th class="p-2 w-32">مقدم الطلب</th>
                                        <th class="p-2 w-24 text-center">الحالة</th>
                                        <th class="p-2 w-24 text-center">التاريخ</th>
                                        <th class="p-2 w-24 text-center">تفاصيل</th>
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
                                            <td class="p-2 text-slate-700 truncate"><?php echo e($cr->requestedBy?->display_name ?? 'مستخدم'); ?></td>
                                            <td class="p-2 text-center whitespace-nowrap">
                                                <?php if($cr->status === 'applied'): ?>
                                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-emerald-50 text-emerald-800 border border-emerald-200">تم التنفيذ</span>
                                                <?php elseif($cr->status === 'approved'): ?>
                                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">معتمد</span>
                                                <?php elseif($cr->status === 'rejected'): ?>
                                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-rose-50 text-rose-800 border border-rose-200">مرفوض</span>
                                                <?php else: ?>
                                                    <span class="px-2 py-0.5 rounded text-[10.5px] font-medium bg-slate-100 text-slate-700 border border-slate-200">قيد المراجعة</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-2 text-center font-mono text-slate-600 text-[11px] whitespace-nowrap">
                                                <?php echo e($cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : '—'); ?>

                                            </td>
                                            <td class="p-2 text-center whitespace-nowrap">
                                                <div class="inline-flex items-center gap-2">
                                                    <a href="<?php echo e(route('change_requests.print', $cr->request_id)); ?>" target="_blank" class="text-slate-500 hover:text-primary" title="طباعة خلاصة الطلب"><i class="fa-solid fa-print text-xs"></i></a>
                                                    <a href="<?php echo e(route('change_requests.index', ['status' => $cr->status])); ?>" class="text-primary hover:underline font-bold text-xs">
                                                        متابعة
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr>
                                            <td colspan="8" class="p-6 text-center text-slate-400 text-xs">
                                                لا توجد طلبات تعديل مسجلة لهذا الكادر.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- التبويب 4: وثائق الأرشيف                    -->
                <!-- ========================================== -->
                <div id="content-tab-docs" class="profile-tab-content space-y-3">
                    
                    <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-700">
                            وثائق الأرشيف الإلكتروني (<?php echo e($archivedDocs->count()); ?>)
                        </span>

                        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                            <input type="text" id="docSearchInput" onkeyup="filterDocsTable(this.value)" placeholder="بحث سريع..." class="px-2.5 py-1 text-xs border border-slate-300 rounded focus:border-primary focus:outline-hidden flex-1 sm:w-44 transition">
                            <?php if($archivedDocs->count() > 0): ?>
                                <a href="<?php echo e(route('employees.documents.zip', $employee->employee_id)); ?>" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold px-2.5 py-1 rounded text-xs transition flex items-center gap-1 cursor-pointer shrink-0" title="تنزيل كافة وثائق الكادر المتاحة كحزمة ZIP">
                                    <i class="fa-solid fa-file-zipper text-amber-700 text-[10px]"></i>
                                    <span>ZIP</span>
                                </a>
                            <?php endif; ?>
                            <?php if($canArchive): ?>
                                <button type="button" onclick="openModal('modal-new-doc')" class="bg-primary hover:bg-primary-dark text-white font-bold px-2.5 py-1 rounded text-xs transition flex items-center gap-1 shadow-xs cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>أرشفة وثيقة</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <!-- بطاقات الهاتف لوثائق الكادر -->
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
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] shrink-0"><?php echo e($doc->documentType?->type_name_ar ?? 'عام'); ?></span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500">
                                        <span class="font-mono"><?php echo e($doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—')); ?></span>
                                        <span>•</span>
                                        <span class="font-mono"><?php echo e($hasFile ? $fileSize : 'بانتظار المسح'); ?></span>
                                        <?php if($doc->is_confidential): ?>
                                            <span class="text-[10px] text-slate-600 bg-slate-100 border border-slate-200 px-1 rounded">سري</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center gap-2 pt-1 border-t border-slate-100">
                                        <?php if($hasFile): ?>
                                            <?php
                                                $empViewerMobile = [
                                                    'title' => $doc->document_title,
                                                    'typeName' => $doc->documentType?->type_name_ar ?? 'عام',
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
                                                <i class="fa-regular fa-eye text-[10px]"></i> معاينة
                                            </a>
                                            <a href="<?php echo e($downloadUrl); ?>" class="px-3 py-1 bg-slate-100 text-slate-700 rounded border border-slate-200 font-bold text-xs inline-flex items-center gap-1">
                                                <i class="fa-solid fa-download text-[10px]"></i> تنزيل
                                            </a>
                                        <?php elseif($canArchive): ?>
                                            <button type="button" onclick="openModal('modal-new-doc')" class="text-amber-700 font-bold text-xs cursor-pointer">رفع ملف</button>
                                        <?php endif; ?>
                                        <?php if($canArchive): ?>
                                            <button type="button" data-update-url="<?php echo e(route('archive.update_metadata', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openEditDocMetaModal(this)" class="px-2.5 py-1 bg-slate-100 text-slate-700 rounded border border-slate-200 text-xs font-bold cursor-pointer" title="تعديل بيانات وربط الوثيقة"><i class="fa-solid fa-pen-to-square"></i></button>
                                        <?php endif; ?>
                                        <?php if($canDeleteDocs): ?>
                                            <form method="POST" action="<?php echo e(route('employees.documents.destroy', [$employee->employee_id, $doc->document_id])); ?>" class="inline" onsubmit="return confirm('تأكيد حذف هذه الوثيقة؟')">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="px-2.5 py-1 bg-rose-50 text-rose-600 rounded border border-rose-200 text-xs cursor-pointer"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">لا توجد وثائق مؤرشفة لهذا الكادر.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-right text-xs" id="table-all-documents">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2 w-8 text-center">#</th>
                                        <th class="p-2">الوثيقة</th>
                                        <th class="p-2">النوع</th>
                                        <th class="p-2">التاريخ</th>
                                        <th class="p-2">الحجم</th>
                                        <th class="p-2 text-center">إجراءات</th>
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
                                                        <span class="text-[10px] text-slate-500 bg-slate-100 border border-slate-200 px-1 py-0.5 rounded font-medium">سري</span>
                                                    <?php endif; ?>
                                                    <?php if($doc->qualification): ?>
                                                        <span class="text-[10px] text-blue-700 bg-blue-50 border border-blue-200 px-1.5 py-0.5 rounded font-medium">
                                                            تثبت مؤهلاً: <?php echo e($doc->qualification->level?->level_name_ar ?? $doc->qualification->degree_title); ?>

                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if($doc->decision): ?>
                                                        <span class="text-[10px] text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded font-medium">
                                                            تثبت قراراً: <?php echo e($doc->decision->decision_number); ?>

                                                        </span>
                                                    <?php endif; ?>
                                                    <?php if($doc->contract): ?>
                                                        <span class="text-[10px] text-emerald-800 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded font-medium">
                                                            تثبت عقداً: <?php echo e($doc->contract->contract_number ?: $doc->contract->contract_start_date?->format('Y-m-d')); ?>

                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="p-2 text-slate-600">
                                                <?php echo e($doc->documentType?->type_name_ar ?? 'عام'); ?>

                                            </td>
                                            <td class="p-2 font-mono text-slate-600 text-[11px]">
                                                <?php echo e($doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—')); ?>

                                            </td>
                                            <td class="p-2">
                                                <?php if($hasFile): ?>
                                                    <span class="font-mono text-[11px] text-slate-600">
                                                        <?php echo e($fileSize); ?>

                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-[11px] text-slate-400">بانتظار المسح</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-2 text-center">
                                                <div class="inline-flex items-center gap-1.5 justify-center">
                                                    <?php if($hasFile): ?>
                                                        <?php
                                                            $empViewerDesktop = [
                                                                'title' => $doc->document_title,
                                                                'typeName' => $doc->documentType?->type_name_ar ?? 'عام',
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
                                                           title="معاينة داخل العارض المدمج">
                                                            <i class="fa-regular fa-eye text-[10px]"></i> معاينة
                                                        </a>
                                                        <span class="text-slate-300">|</span>
                                                        <a href="<?php echo e($downloadUrl); ?>" class="text-slate-500 hover:text-slate-900 transition" title="تنزيل">
                                                            <i class="fa-solid fa-download text-xs"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <?php if($canArchive): ?>
                                                            <button type="button" onclick="openModal('modal-new-doc')" class="text-amber-700 hover:underline text-xs font-bold inline-flex items-center gap-1" title="رفع ملف PDF">
                                                                <i class="fa-solid fa-cloud-arrow-up text-[10px]"></i> رفع
                                                            </button>
                                                        <?php else: ?>
                                                            <span class="text-[11px] text-slate-400">—</span>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <?php if($canArchive): ?>
                                                        <span class="text-slate-300">|</span>
                                                        <button type="button" data-update-url="<?php echo e(route('archive.update_metadata', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openEditDocMetaModal(this)" class="text-slate-500 hover:text-primary transition cursor-pointer" title="تعديل بيانات وربط الوثيقة">
                                                            <i class="fa-solid fa-pen-to-square text-xs"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if($canDeleteDocs): ?>
                                                        <span class="text-slate-300">|</span>
                                                        <form method="POST" action="<?php echo e(route('employees.documents.destroy', [$employee->employee_id, $doc->document_id])); ?>" class="inline" onsubmit="return confirm('تأكيد حذف هذه الوثيقة؟')">
                                                            <?php echo csrf_field(); ?>
                                                            <?php echo method_field('DELETE'); ?>
                                                            <button type="submit" class="text-slate-400 hover:text-rose-600 transition cursor-pointer" title="حذف">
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
                                                لا توجد وثائق مؤرشفة لهذا الكادر.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- التبويب 5: المؤهلات العلمية                -->
                <!-- ========================================== -->
                <div id="content-tab-quals" class="profile-tab-content space-y-2.5">
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3.5 py-2 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-800">
                                المؤهلات العلمية والأكاديمية (<?php echo e($employee->qualifications->count()); ?>)
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-new-qual')" class="text-primary hover:text-primary-dark font-medium text-xs flex items-center gap-1 cursor-pointer">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>إضافة مؤهل</span>
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="p-3">
                            <?php if($employee->qualifications->count() > 0): ?>
                                <?php
                                    $verifStyles = [
                                        'verified' => ['label' => 'موثق ومطابق', 'cls' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                                        'pending' => ['label' => 'قيد المراجعة', 'cls' => 'bg-amber-50 text-amber-800 border-amber-200'],
                                        'rejected' => ['label' => 'مرفوض', 'cls' => 'bg-rose-50 text-rose-800 border-rose-200'],
                                        'unknown' => ['label' => 'غير محدد', 'cls' => 'bg-slate-100 text-slate-600 border-slate-200'],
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
                                                            <span class="text-[9.5px] font-bold text-primary bg-primary-surface border border-primary/20 px-1.5 py-0.5 rounded">أعلى مؤهل</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <span class="text-[9.5px] font-bold px-1.5 py-0.5 rounded border shrink-0 <?php echo e($vMeta['cls']); ?>"><?php echo e($vMeta['label']); ?></span>
                                                </div>
                                                <div class="text-[11px] text-slate-600 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                                    <span class="font-semibold text-slate-800"><?php echo e($qual->level?->level_name_ar ?? 'مؤهل'); ?></span>
                                                    <?php if($qual->specialization): ?>
                                                        <span>• <?php echo e($qual->specialization->specialization_name_ar); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->university): ?>
                                                        <span>• <?php echo e($qual->university->university_name_ar); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->country): ?>
                                                        <span>• <?php echo e($qual->country->country_name_ar); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-[10.5px] text-slate-500 font-mono flex flex-wrap items-center gap-x-2.5 gap-y-0.5">
                                                    <?php if($qual->grade_or_gpa): ?>
                                                        <span class="font-sans">التقدير: <strong class="text-slate-700"><?php echo e($qual->grade_or_gpa); ?></strong></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->graduation_date): ?>
                                                        <span>تخرج: <?php echo e(\Carbon\Carbon::parse($qual->graduation_date)->format('Y-m-d')); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->award_date): ?>
                                                        <span>منح: <?php echo e(\Carbon\Carbon::parse($qual->award_date)->format('Y-m-d')); ?></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->study_mode): ?>
                                                        <span class="font-sans">نمط: <strong class="text-slate-700"><?php echo e($qual->study_mode === 'external' ? 'خارجي (إيفاد)' : 'داخلي'); ?></strong></span>
                                                    <?php endif; ?>
                                                    <?php if($qual->dispatchDecision): ?>
                                                        <span class="font-sans">قرار الإيفاد: <strong class="font-mono text-primary"><?php echo e($qual->dispatchDecision->decision_number); ?></strong></span>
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
                                                                'typeName' => $qualDoc->documentType?->type_name_ar ?? 'وثيقة مؤهل',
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
                                                            <i class="fa-solid fa-file-pdf text-[10px]"></i> معاينة الشهادة
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="text-[10.5px] text-slate-400">غير مرفقة بملف</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if($canManage): ?>
                                                    <div class="flex items-center gap-1">
                                                        <button type="button" data-update-url="<?php echo e(route('employees.qualifications.update', [$employee->employee_id, $qual->qualification_id])); ?>" data-qual='<?php echo json_encode($qual, 15, 512) ?>' onclick="editQual(this)" class="text-slate-500 hover:text-primary p-1 cursor-pointer" title="تعديل">
                                                            <i class="fa-solid fa-pen text-xs"></i>
                                                        </button>
                                                        <form method="POST" action="<?php echo e(route('employees.qualifications.destroy', [$employee->employee_id, $qual->qualification_id])); ?>" onsubmit="return confirm('تأكيد حذف هذا المؤهل؟')">
                                                            <?php echo csrf_field(); ?>
                                                            <?php echo method_field('DELETE'); ?>
                                                            <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 cursor-pointer" title="حذف">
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
                                    لا توجد مؤهلات مسجلة.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- التبويب 6: السجل الوظيفي والوحدات والرتب     -->
                <!-- ========================================== -->
                <div id="content-tab-history" class="profile-tab-content space-y-3">
                    <!-- 6.1 سجل الوحدات التنظيمية والتنقلات (علاقة يعمل_في N:M) -->
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800">
                                سجل الوحدات التنظيمية والتنقلات — علاقة يعمل_في (<?php echo e($employee->unitAssignments->count()); ?>)
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openUnitModal()" class="text-primary hover:text-primary-dark font-medium text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>إضافة انتقال / وحدة</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- بطاقات الهاتف لسجل الوحدات -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $employee->unitAssignments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ua): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="p-3 space-y-1.5 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="font-bold text-slate-900"><?php echo e($ua->organizationalUnit?->parent?->unit_name_ar ?? $ua->organizationalUnit?->unit_name_ar ?? '—'); ?></div>
                                            <div class="text-[11px] text-slate-600"><?php echo e($ua->organizationalUnit?->parent ? $ua->organizationalUnit->unit_name_ar : 'مباشرة بالوحدة'); ?></div>
                                        </div>
                                        <span class="text-[10px] font-medium px-2 py-0.5 rounded shrink-0 <?php echo e($ua->is_primary_unit ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-600'); ?>">
                                            <?php echo e($ua->is_primary_unit ? 'أساسية' : 'فرعية'); ?>

                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500 font-mono">
                                        <span><?php echo e($ua->start_date ? $ua->start_date->format('Y-m-d') : '—'); ?> → <?php echo e($ua->end_date ? $ua->end_date->format('Y-m-d') : 'مستمر'); ?></span>
                                        <?php if($canManage): ?>
                                            <div class="inline-flex items-center gap-2">
                                                <button type="button" data-update-url="<?php echo e(route('employees.units.update', [$employee->employee_id, $ua->unit_assignment_id])); ?>" data-unit='<?php echo json_encode($ua, 15, 512) ?>' onclick="openUnitModal(this)" class="text-primary font-bold cursor-pointer">تعديل</button>
                                                <?php if($employee->unitAssignments->count() > 1): ?>
                                                    <form method="POST" action="<?php echo e(route('employees.units.destroy', [$employee->employee_id, $ua->unit_assignment_id])); ?>" onsubmit="return confirm('تأكيد حذف حركة الوحدة التنظيمية هذه؟')" class="inline">
                                                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                        <button type="submit" class="text-rose-600 font-bold cursor-pointer">حذف</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-4 text-center text-slate-400 text-xs">لا توجد تنقلات وحدات مسجلة.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2">الوحدة الرئيسية / الكلية</th>
                                        <th class="p-2">الوحدة المباشرة / القسم</th>
                                        <th class="p-2">من تاريخ</th>
                                        <th class="p-2">إلى تاريخ</th>
                                        <th class="p-2">الصفة</th>
                                        <th class="p-2 text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $employee->unitAssignments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ua): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 font-bold text-slate-900"><?php echo e($ua->organizationalUnit?->parent?->unit_name_ar ?? $ua->organizationalUnit?->unit_name_ar ?? '—'); ?></td>
                                            <td class="p-2 text-slate-700"><?php echo e($ua->organizationalUnit?->parent ? $ua->organizationalUnit->unit_name_ar : '—'); ?></td>
                                            <td class="p-2 font-mono text-slate-600"><?php echo e($ua->start_date ? $ua->start_date->format('Y-m-d') : '—'); ?></td>
                                            <td class="p-2 font-mono text-slate-600"><?php echo e($ua->end_date ? $ua->end_date->format('Y-m-d') : 'مستمر'); ?></td>
                                            <td class="p-2">
                                                <span class="text-[10.5px] font-medium px-2 py-0.5 rounded <?php echo e($ua->is_primary_unit ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-600'); ?>">
                                                    <?php echo e($ua->is_primary_unit ? 'وحدة أساسية' : 'فرعية / تكليف'); ?>

                                                </span>
                                            </td>
                                            <td class="p-2 text-center">
                                                <?php if($canManage): ?>
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button type="button" data-update-url="<?php echo e(route('employees.units.update', [$employee->employee_id, $ua->unit_assignment_id])); ?>" data-unit='<?php echo json_encode($ua, 15, 512) ?>' onclick="openUnitModal(this)" class="text-slate-500 hover:text-primary p-1 text-xs cursor-pointer" title="تعديل">
                                                            <i class="fa-solid fa-pen-to-square"></i>
                                                        </button>
                                                        <?php if($employee->unitAssignments->count() > 1): ?>
                                                            <form method="POST" action="<?php echo e(route('employees.units.destroy', [$employee->employee_id, $ua->unit_assignment_id])); ?>" onsubmit="return confirm('تأكيد حذف حركة الوحدة التنظيمية هذه؟')" class="inline">
                                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                                <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 text-xs cursor-pointer" title="حذف">
                                                                    <i class="fa-solid fa-trash-can"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-slate-400">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr><td colspan="6" class="p-4 text-center text-slate-400 text-xs">لا توجد تنقلات وحدات مسجلة.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- 6.2 سجل التدرج بالرتب العلمية (يتدرج_برتبة N:M) -->
                    <?php if($employee->isAcademic() || ($employee->academicStaff?->rankHistories?->count() ?? 0) > 0): ?>
                        <div class="border border-blue-200 rounded-lg overflow-hidden bg-white shadow-xs">
                            <div class="bg-blue-50/70 border-b border-blue-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-bold text-blue-900">
                                    سجل التدرج بالرتب العلمية — علاقة يتدرج_برتبة (<?php echo e($employee->academicStaff?->rankHistories?->count() ?? 0); ?>)
                                </span>
                                <?php if($canManage && $employee->isAcademic()): ?>
                                    <button type="button" onclick="openRankModal()" class="text-blue-700 hover:text-blue-900 font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                        <i class="fa-solid fa-plus text-[10px]"></i>
                                        <span>إضافة / ترقية رتبة</span>
                                    </button>
                                <?php endif; ?>
                            </div>

                            <!-- بطاقات الهاتف للتدرج بالرتب -->
                            <div class="md:hidden divide-y divide-slate-100">
                                <?php $__empty_1 = true; $__currentLoopData = $employee->academicStaff?->rankHistories ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rh): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <div class="p-3 space-y-1.5 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-primary"><?php echo e($rh->academicRank?->rank_name_ar ?? '—'); ?></span>
                                            <span class="text-[10px] font-medium px-2 py-0.5 rounded <?php echo e($rh->is_current ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-slate-100 text-slate-600'); ?>">
                                                <?php echo e($rh->is_current ? 'الرتبة الحالية' : 'رتبة سابقة'); ?>

                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between text-[11px] text-slate-500 font-mono">
                                            <span><?php echo e($rh->start_date ? $rh->start_date->format('Y-m-d') : '—'); ?> → <?php echo e($rh->end_date ? $rh->end_date->format('Y-m-d') : 'مستمر'); ?></span>
                                            <?php if($canManage): ?>
                                                <div class="inline-flex items-center gap-2">
                                                    <button type="button" data-update-url="<?php echo e(route('employees.ranks.update', [$employee->employee_id, $rh->rank_history_id])); ?>" data-rank='<?php echo json_encode($rh, 15, 512) ?>' onclick="openRankModal(this)" class="text-primary font-bold cursor-pointer">تعديل</button>
                                                    <form method="POST" action="<?php echo e(route('employees.ranks.destroy', [$employee->employee_id, $rh->rank_history_id])); ?>" onsubmit="return confirm('تأكيد حذف سجل الرتبة العلمية؟')" class="inline">
                                                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                        <button type="submit" class="text-rose-600 font-bold cursor-pointer">حذف</button>
                                                    </form>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <div class="p-4 text-center text-slate-400 text-xs">لم تُسجل رتب علمية في السجل بعد.</div>
                                <?php endif; ?>
                            </div>

                            <div class="hidden md:block overflow-x-auto">
                                <table class="w-full text-right text-xs">
                                    <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                        <tr>
                                            <th class="p-2">الرتبة العلمية</th>
                                            <th class="p-2">تاريخ البدء</th>
                                            <th class="p-2">تاريخ الانتهاء</th>
                                            <th class="p-2">الحالة</th>
                                            <th class="p-2 text-center">إجراء</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php $__empty_1 = true; $__currentLoopData = $employee->academicStaff?->rankHistories ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rh): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                            <tr class="hover:bg-slate-50/70 transition">
                                                <td class="p-2 font-bold text-primary"><?php echo e($rh->academicRank?->rank_name_ar ?? '—'); ?></td>
                                                <td class="p-2 font-mono text-slate-600"><?php echo e($rh->start_date ? $rh->start_date->format('Y-m-d') : '—'); ?></td>
                                                <td class="p-2 font-mono text-slate-600"><?php echo e($rh->end_date ? $rh->end_date->format('Y-m-d') : 'مستمر'); ?></td>
                                                <td class="p-2">
                                                    <span class="text-[10.5px] font-medium px-2 py-0.5 rounded <?php echo e($rh->is_current ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-slate-100 text-slate-600'); ?>">
                                                        <?php echo e($rh->is_current ? 'الرتبة الحالية' : 'رتبة سابقة'); ?>

                                                    </span>
                                                </td>
                                                <td class="p-2 text-center">
                                                    <?php if($canManage): ?>
                                                        <div class="inline-flex items-center gap-1.5">
                                                            <button type="button" data-update-url="<?php echo e(route('employees.ranks.update', [$employee->employee_id, $rh->rank_history_id])); ?>" data-rank='<?php echo json_encode($rh, 15, 512) ?>' onclick="openRankModal(this)" class="text-slate-500 hover:text-primary p-1 text-xs cursor-pointer" title="تعديل">
                                                                <i class="fa-solid fa-pen-to-square"></i>
                                                            </button>
                                                            <form method="POST" action="<?php echo e(route('employees.ranks.destroy', [$employee->employee_id, $rh->rank_history_id])); ?>" onsubmit="return confirm('تأكيد حذف سجل الرتبة العلمية؟')" class="inline">
                                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                                <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 text-xs cursor-pointer" title="حذف">
                                                                    <i class="fa-solid fa-trash-can"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="text-slate-400">—</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                            <tr><td colspan="5" class="p-4 text-center text-slate-400 text-xs">لم تُسجل رتب علمية في السجل بعد.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- 6.3 السجل الوظيفي والحركات (employment_records) -->
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800">
                                السجل الوظيفي وحركات التعيين والموقف (<?php echo e($employee->employmentRecords->count()); ?>)
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openModal('modal-new-assignment')" class="text-primary hover:text-primary-dark font-medium text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>إضافة حركة</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- بطاقات الهاتف للسجل الوظيفي -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $employee->employmentRecords->sortByDesc('start_date'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $hist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="p-3 space-y-1.5 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="font-bold text-slate-900"><?php echo e($hist->employmentStatus?->status_name_ar ?? '—'); ?> — <?php echo e($hist->jobPosition?->position_name_ar ?? '—'); ?></div>
                                            <div class="text-[11px] text-slate-600"><?php echo e($hist->jobTitle?->title_name_ar ?: '—'); ?></div>
                                        </div>
                                        <?php if($hist->is_primary && is_null($hist->end_date)): ?>
                                            <span class="text-[10px] font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded shrink-0">حالي</span>
                                        <?php else: ?>
                                            <span class="text-[10px] font-medium text-slate-500 bg-slate-100 px-2 py-0.5 rounded shrink-0">سابق</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex items-center justify-between text-[11px] text-slate-500 font-mono">
                                        <span><?php echo e($hist->start_date ? $hist->start_date->format('Y-m-d') : '—'); ?> → <?php echo e($hist->end_date ? $hist->end_date->format('Y-m-d') : 'مستمر'); ?></span>
                                        <?php if($canManage): ?>
                                            <div class="inline-flex items-center gap-2">
                                                <button type="button" data-update-url="<?php echo e(route('employees.assignments.update', [$employee->employee_id, $hist->employment_record_id])); ?>" data-hist='<?php echo json_encode($hist, 15, 512) ?>' onclick="editAssignment(this)" class="text-primary font-bold cursor-pointer">تعديل</button>
                                                <?php if($employee->employmentRecords->count() > 1): ?>
                                                    <form method="POST" action="<?php echo e(route('employees.assignments.destroy', [$employee->employee_id, $hist->employment_record_id])); ?>" onsubmit="return confirm('تأكيد حذف هذا السجل الوظيفي؟')" class="inline">
                                                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                        <button type="submit" class="text-rose-600 font-bold cursor-pointer">حذف</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">لا يوجد سجل تاريخي مسجل.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2">الحالة الوظيفية</th>
                                        <th class="p-2">الموقف الوظيفي</th>
                                        <th class="p-2">المسمى الوظيفي</th>
                                        <th class="p-2">من</th>
                                        <th class="p-2">إلى</th>
                                        <th class="p-2">الحالة</th>
                                        <th class="p-2 text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $employee->employmentRecords->sortByDesc('start_date'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $hist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 font-bold text-slate-900"><?php echo e($hist->employmentStatus?->status_name_ar ?? '—'); ?></td>
                                            <td class="p-2 text-slate-700"><?php echo e($hist->jobPosition?->position_name_ar ?? '—'); ?></td>
                                            <td class="p-2 text-slate-700">
                                                <?php echo e($hist->jobTitle?->title_name_ar ?: '—'); ?>

                                            </td>
                                            <td class="p-2 font-mono text-slate-600"><?php echo e($hist->start_date ? $hist->start_date->format('Y-m-d') : '—'); ?></td>
                                            <td class="p-2 font-mono text-slate-600"><?php echo e($hist->end_date ? $hist->end_date->format('Y-m-d') : 'مستمر'); ?></td>
                                            <td class="p-2">
                                                <?php if($hist->is_primary && is_null($hist->end_date)): ?>
                                                    <span class="text-[10.5px] font-medium text-emerald-800 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded">حالي</span>
                                                <?php else: ?>
                                                    <span class="text-[10.5px] font-medium text-slate-500 bg-slate-100 px-2 py-0.5 rounded">سابق</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-2 text-center">
                                                <?php if($canManage): ?>
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button type="button" data-update-url="<?php echo e(route('employees.assignments.update', [$employee->employee_id, $hist->employment_record_id])); ?>" data-hist='<?php echo json_encode($hist, 15, 512) ?>' onclick="editAssignment(this)" class="text-slate-500 hover:text-primary p-1 text-xs cursor-pointer" title="تعديل">
                                                            <i class="fa-solid fa-pen-to-square"></i>
                                                        </button>
                                                        <?php if($employee->employmentRecords->count() > 1): ?>
                                                            <form method="POST" action="<?php echo e(route('employees.assignments.destroy', [$employee->employee_id, $hist->employment_record_id])); ?>" onsubmit="return confirm('تأكيد حذف هذا السجل الوظيفي؟')" class="inline">
                                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                                <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 text-xs cursor-pointer" title="حذف">
                                                                    <i class="fa-solid fa-trash-can"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-slate-400 text-xs">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr>
                                            <td colspan="7" class="p-6 text-center text-slate-400 text-xs">لا يوجد سجل تاريخي مسجل.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- التبويب 7: كشوف الراتب (كشف راتب)             -->
                <!-- ========================================== -->
                <div id="content-tab-payrolls" class="profile-tab-content space-y-2.5">
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-money-check-dollar text-gold"></i>
                                سجل كشوف الراتب المستقلة (<?php echo e($employee->payrollRecords->count()); ?>)
                            </span>
                            <?php if($canManage): ?>
                                <button type="button" onclick="openPayrollModal()" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>إضافة كشف راتب</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- بطاقات الهاتف لكشوف الراتب -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $employee->payrollRecords; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="p-3 space-y-1.5 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-mono font-bold text-primary"><?php echo e($pr->payroll_month); ?></span>
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800 text-[11px] font-bold"><?php echo e($pr->payrollStatus?->status_name_ar ?? '—'); ?></span>
                                    </div>
                                    <div class="text-[11px] text-slate-600"><?php echo e(collect([$pr->jobTitle?->title_name_ar, $pr->jobGrade?->grade_name_ar])->filter()->implode(' • ') ?: '—'); ?></div>
                                    <?php if($pr->notes): ?>
                                        <div class="text-[11px] text-slate-500"><?php echo e($pr->notes); ?></div>
                                    <?php endif; ?>
                                    <?php if($canManage): ?>
                                        <div class="flex items-center justify-end gap-3 pt-1 border-t border-slate-100 text-[11px]">
                                            <button type="button" data-update-url="<?php echo e(route('employees.payrolls.update', [$employee->employee_id, $pr->payroll_id])); ?>" data-payroll='<?php echo json_encode($pr, 15, 512) ?>' onclick="openPayrollModal(this)" class="text-primary font-bold cursor-pointer">تعديل</button>
                                            <form method="POST" action="<?php echo e(route('employees.payrolls.destroy', [$employee->employee_id, $pr->payroll_id])); ?>" onsubmit="return confirm('تأكيد حذف كشف الراتب؟')" class="inline">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="text-rose-600 font-bold cursor-pointer">حذف</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">لا توجد كشوف راتب مسجلة لهذا الكادر.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block overflow-x-auto">
                            <table class="w-full text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2">شهر الكشف</th>
                                        <th class="p-2">حالة الصرف بالكشف</th>
                                        <th class="p-2">الوظيفة بكشف الراتب</th>
                                        <th class="p-2">الدرجة بكشف الراتب</th>
                                        <th class="p-2">ملاحظات</th>
                                        <th class="p-2 text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $employee->payrollRecords; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 font-mono font-bold text-primary"><?php echo e($pr->payroll_month); ?></td>
                                            <td class="p-2 font-semibold text-slate-800"><?php echo e($pr->payrollStatus?->status_name_ar ?? '—'); ?></td>
                                            <td class="p-2 text-slate-700"><?php echo e($pr->jobTitle?->title_name_ar ?? '—'); ?></td>
                                            <td class="p-2 text-slate-700"><?php echo e($pr->jobGrade?->grade_name_ar ?? '—'); ?></td>
                                            <td class="p-2 text-slate-500 max-w-xs truncate"><?php echo e($pr->notes ?: '—'); ?></td>
                                            <td class="p-2 text-center">
                                                <?php if($canManage): ?>
                                                    <div class="inline-flex items-center gap-1.5">
                                                        <button type="button" data-update-url="<?php echo e(route('employees.payrolls.update', [$employee->employee_id, $pr->payroll_id])); ?>" data-payroll='<?php echo json_encode($pr, 15, 512) ?>' onclick="openPayrollModal(this)" class="text-slate-500 hover:text-primary p-1 cursor-pointer" title="تعديل">
                                                            <i class="fa-solid fa-pen-to-square text-xs"></i>
                                                        </button>
                                                        <form method="POST" action="<?php echo e(route('employees.payrolls.destroy', [$employee->employee_id, $pr->payroll_id])); ?>" onsubmit="return confirm('تأكيد حذف كشف الراتب؟')" class="inline">
                                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                            <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 cursor-pointer" title="حذف">
                                                                <i class="fa-solid fa-trash-can text-xs"></i>
                                                            </button>
                                                        </form>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-slate-400">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr><td colspan="6" class="p-6 text-center text-slate-400 text-xs">لا توجد كشوف راتب مسجلة لهذا الكادر.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- ========================================== -->
                <!-- التبويب 8: القرارات الإدارية (employee_decisions) -->
                <!-- ========================================== -->
                <div id="content-tab-decisions" class="profile-tab-content space-y-2.5">
                    <?php $empDecisions = $employee->decisions->sortByDesc('issue_date'); ?>
                    <div class="border border-slate-200 rounded-lg overflow-hidden bg-white shadow-xs">
                        <div class="bg-slate-50/80 border-b border-slate-200 px-3 sm:px-3.5 py-2 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                <i class="fa-solid fa-gavel text-gold"></i>
                                سجل القرارات الإدارية الصادرة بحق الكادر (<?php echo e($empDecisions->count()); ?>)
                            </span>
                            <?php if($canManageDecisions): ?>
                                <button type="button" onclick="openEmployeeDecisionModal()" class="text-primary hover:text-primary-dark font-bold text-xs flex items-center gap-1 cursor-pointer shrink-0">
                                    <i class="fa-solid fa-plus text-[10px]"></i>
                                    <span>إصدار قرار إداري</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- بطاقات الهاتف للقرارات -->
                        <div class="md:hidden divide-y divide-slate-100">
                            <?php $__empty_1 = true; $__currentLoopData = $empDecisions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dec): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <?php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; ?>
                                <div class="p-3 space-y-2 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="font-mono font-black text-primary"><?php echo e($dec->decision_number ?: '—'); ?></div>
                                            <div class="text-[11px] font-bold text-slate-800"><?php echo e($dec->type?->type_name_ar ?? 'قرار إداري'); ?></div>
                                        </div>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold border shrink-0 <?php echo e($dec->is_valid ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200'); ?>">
                                            <?php echo e($dec->is_valid ? 'سارٍ' : 'غير سارٍ'); ?>

                                        </span>
                                    </div>
                                    <div class="grid grid-cols-3 gap-1.5 text-[10.5px] bg-slate-50 rounded p-2">
                                        <div><span class="text-slate-400 block">الإصدار</span><strong class="font-mono"><?php echo e($dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—'); ?></strong></div>
                                        <div><span class="text-slate-400 block">النفاذ</span><strong class="font-mono"><?php echo e($dec->effective_start_date ? $dec->effective_start_date->format('Y-m-d') : '—'); ?></strong></div>
                                        <div><span class="text-slate-400 block">الانتهاء</span><strong class="font-mono"><?php echo e($dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'مفتوح'); ?></strong></div>
                                    </div>
                                    <?php if($dec->notes): ?>
                                        <p class="text-[11px] text-slate-600 leading-snug"><?php echo e($dec->notes); ?></p>
                                    <?php endif; ?>
                                    <div class="flex items-center justify-end gap-2 pt-1 border-t border-slate-100">
                                        <?php if($decVerFirst): ?>
                                            <?php
                                                $empDecViewerMob = [
                                                    'title' => $decDocFirst->document_title,
                                                    'typeName' => $dec->type?->type_name_ar ?? 'قرار إداري',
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
                                                <i class="fa-solid fa-file-pdf"></i> الوثيقة
                                            </a>
                                        <?php endif; ?>
                                        <?php if($canManageDecisions): ?>
                                            <button type="button" data-update-url="<?php echo e(route('decisions.update', $dec->decision_id)); ?>" data-dec='<?php echo json_encode($dec, 15, 512) ?>' onclick="openEmployeeDecisionModal(this)" class="text-primary font-bold cursor-pointer">تعديل</button>
                                            <form method="POST" action="<?php echo e(route('decisions.destroy', $dec->decision_id)); ?>" onsubmit="return confirm('تأكيد حذف القرار الإداري؟')" class="inline">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <input type="hidden" name="redirect_to" value="employee">
                                                <button type="submit" class="text-rose-600 font-bold cursor-pointer">حذف</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="p-6 text-center text-slate-400 text-xs">لا توجد قرارات إدارية مسجلة لهذا الكادر.</div>
                            <?php endif; ?>
                        </div>

                        <div class="hidden md:block">
                            <table class="w-full table-fixed text-right text-xs">
                                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                                    <tr>
                                        <th class="p-2 w-24">رقم القرار</th>
                                        <th class="p-2 w-32">نوع القرار</th>
                                        <th class="p-2 w-24 text-center">تاريخ الإصدار</th>
                                        <th class="p-2 w-24 text-center">النفاذ</th>
                                        <th class="p-2 w-24 text-center">الانتهاء</th>
                                        <th class="p-2 w-20 text-center">الحالة</th>
                                        <th class="p-2">الملاحظات</th>
                                        <th class="p-2 w-20 text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php $__empty_1 = true; $__currentLoopData = $empDecisions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dec): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                        <?php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; ?>
                                        <tr class="hover:bg-slate-50/70 transition">
                                            <td class="p-2 font-mono font-bold text-primary"><?php echo e($dec->decision_number ?: '—'); ?></td>
                                            <td class="p-2 font-semibold text-slate-800"><?php echo e($dec->type?->type_name_ar ?? 'عام'); ?></td>
                                            <td class="p-2 text-center font-mono text-slate-600"><?php echo e($dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—'); ?></td>
                                            <td class="p-2 text-center font-mono text-slate-600"><?php echo e($dec->effective_start_date ? $dec->effective_start_date->format('Y-m-d') : '—'); ?></td>
                                            <td class="p-2 text-center font-mono text-slate-600"><?php echo e($dec->effective_end_date ? $dec->effective_end_date->format('Y-m-d') : 'مفتوح'); ?></td>
                                            <td class="p-2 text-center">
                                                <span class="px-2 py-0.5 rounded text-[10.5px] font-bold border <?php echo e($dec->is_valid ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200'); ?>">
                                                    <?php echo e($dec->is_valid ? 'سارٍ' : 'غير سارٍ'); ?>

                                                </span>
                                            </td>
                                            <td class="p-2 text-slate-600 max-w-0 truncate overflow-hidden" title="<?php echo e($dec->notes); ?>"><?php echo e($dec->notes ?: '—'); ?></td>
                                            <td class="p-2 text-center whitespace-nowrap">
                                                <div class="inline-flex items-center gap-1.5">
                                                    <?php if($decVerFirst): ?>
                                                        <?php
                                                            $empDecViewerDesk = [
                                                                'title' => $decDocFirst->document_title,
                                                                'typeName' => $dec->type?->type_name_ar ?? 'قرار إداري',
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
                                                        <a href="<?php echo e(route('archive.preview', $decVerFirst->document_version_id)); ?>" data-doc-viewer="<?php echo e(json_encode($empDecViewerDesk, JSON_UNESCAPED_UNICODE)); ?>" class="text-primary hover:text-primary-dark p-1" title="معاينة وثيقة القرار">
                                                            <i class="fa-solid fa-file-pdf text-xs"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if($canManageDecisions): ?>
                                                        <button type="button" data-update-url="<?php echo e(route('decisions.update', $dec->decision_id)); ?>" data-dec='<?php echo json_encode($dec, 15, 512) ?>' onclick="openEmployeeDecisionModal(this)" class="text-slate-500 hover:text-primary p-1 cursor-pointer" title="تعديل القرار">
                                                            <i class="fa-solid fa-pen-to-square text-xs"></i>
                                                        </button>
                                                        <form method="POST" action="<?php echo e(route('decisions.destroy', $dec->decision_id)); ?>" onsubmit="return confirm('تأكيد حذف القرار الإداري؟')" class="inline">
                                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                            <input type="hidden" name="redirect_to" value="employee">
                                                            <button type="submit" class="text-slate-400 hover:text-rose-600 p-1 cursor-pointer" title="حذف القرار">
                                                                <i class="fa-solid fa-trash-can text-xs"></i>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                        <tr><td colspan="8" class="p-6 text-center text-slate-400 text-xs">لا توجد قرارات إدارية مسجلة لهذا الكادر.</td></tr>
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
<!-- النوافذ المنبثقة للعمليات التفاعلية (Modals)                                -->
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
    // التبديل بين تبويبات ملف الكادر (Profile Tabs)
    function switchProfileTab(tabId) {
        document.querySelectorAll('.profile-tab-content').forEach(el => el.classList.add('hidden'));

        document.querySelectorAll('.profile-tab-btn').forEach(b => {
            b.classList.remove('bg-primary', 'text-white', 'shadow-xs');
            b.classList.add('bg-white', 'text-slate-700', 'border', 'border-slate-200');
        });

        const activeNav = document.getElementById('nav-' + tabId);
        const activeContent = document.getElementById('content-' + tabId);

        if (activeContent) {
            activeContent.classList.remove('hidden');
        }

        if (activeNav) {
            activeNav.classList.remove('bg-white', 'text-slate-700', 'border', 'border-slate-200');
            activeNav.classList.add('bg-primary', 'text-white', 'shadow-xs');
        }
    }

    // تصفية جدول وبطاقات الوثائق فورياً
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
            titleEl.textContent = 'تعديل بيانات العقد';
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
            titleEl.textContent = 'إضافة عقد متعاقد جديد';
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

    // تعبئة وفتح نافذة تعديل المؤهل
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
            titleEl.textContent = 'تعديل بيانات القرار الإداري';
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
            titleEl.textContent = 'إصدار قرار إداري للكادر';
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

    // تعبئة وفتح نافذة تعديل السجل الوظيفي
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
            title.textContent = 'تعديل سجل الوحدة التنظيمية';
            document.getElementById('unit_modal_org_id').value = ua.organizational_unit_id || '';
            document.getElementById('unit_modal_start_date').value = ua.start_date ? ua.start_date.substring(0, 10) : '';
            document.getElementById('unit_modal_end_date').value = ua.end_date ? ua.end_date.substring(0, 10) : '';
            document.getElementById('unit_modal_is_primary').checked = !!ua.is_primary_unit;
        } else {
            form.action = "<?php echo e(route('employees.units.store', $employee->employee_id)); ?>";
            methodInput.value = 'POST';
            title.textContent = 'تسجيل انتقال / وحدة تنظيمية (يعمل_في)';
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
            title.textContent = 'تعديل سجل الرتبة العلمية';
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
            title.textContent = 'إضافة رتبة علمية جديدة (يتدرج_برتبة)';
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
            title.textContent = 'تعديل كشف الراتب';
            document.getElementById('payroll_modal_month').value = pr.payroll_month || '';
            document.getElementById('payroll_modal_status_id').value = pr.payroll_status_id || '';
            document.getElementById('payroll_modal_title_id').value = pr.job_title_id || '';
            document.getElementById('payroll_modal_grade_id').value = pr.job_grade_id || '';
            document.getElementById('payroll_modal_notes').value = pr.notes || '';
        } else {
            form.action = "<?php echo e(route('employees.payrolls.store', $employee->employee_id)); ?>";
            methodInput.value = 'POST';
            title.textContent = 'إضافة كشف راتب شهري';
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