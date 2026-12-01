<?php $__env->startSection('title', 'ملف الكادر — ' . $employee->full_name_ar); ?>

<?php $__env->startSection('content'); ?>
<?php
    $photoDocId = $employee->photoDocument?->document_id;
    $archivedDocs = $employee->documents
        ->filter(fn ($d) => $d->document_id !== $photoDocId && $d->documentType?->type_code !== 'PHOTO')
        ->sortByDesc('created_at');
    $curr = $employee->active_employment;
    $currUnit = $employee->current_unit;
    $acadRank = $employee->current_academic_rank;
    $authUser = \App\Models\AppUser::current();
    $canManage = $authUser?->hasPermission('employees.update') ?? false;
    $canManageDecisions = $authUser?->hasPermission('decisions.create|decisions.update') ?? false;
    $canArchiveCreate = $authUser?->hasPermission('archive.create') ?? false;
    $canArchiveUpdate = $authUser?->hasPermission('archive.update') ?? false;
    $canDeleteDocs = $authUser?->hasPermission('archive.delete') ?? false;
    $canViewReports = $authUser?->hasPermission('reports.view') ?? false;
    $canManageChangeRequests = $authUser?->hasPermission('change_requests.create') ?? false;
    $isSelf = $authUser?->isSelfOnly() ?? false;
    $apStatus = $employee->approval_status ?? 'approved';
    $hasConflict = $employee->hasDualRoleConflict();
    $empDecisions = $employee->decisions->sortByDesc('issue_date');
?>

<div class="w-full pb-4">
    
    <div class="w-full bg-white border border-slate-300 rounded-md divide-y divide-slate-200">

        
        <div class="px-5 py-4 flex flex-col md:flex-row md:items-center justify-between gap-4 border-b-2" style="border-bottom-color: #c69a47;">
            <div class="flex items-center gap-4 min-w-0">
                <div <?php if($canManage): ?> onclick="openModal('modal-edit-basic')" title="تحديث الصورة والبيانات" <?php endif; ?>
                     class="w-14 h-14 rounded-md overflow-hidden bg-white border border-slate-300 flex items-center justify-center text-primary shrink-0 <?php echo e($canManage ? 'cursor-pointer hover:border-primary transition' : ''); ?>">
                    <?php if($employee->photoDocument?->currentVersion): ?>
                        <img src="<?php echo e(route('archive.preview', $employee->photoDocument->currentVersion->document_version_id)); ?>" class="w-full h-full object-cover" alt="" onerror="this.style.display='none'; this.nextElementSibling.classList.remove('hidden');">
                        <i class="fa-solid <?php echo e($employee->gender == 'female' ? 'fa-user' : 'fa-user-tie'); ?> text-xl hidden"></i>
                    <?php elseif($employee->gender == 'female'): ?>
                        <i class="fa-solid fa-user text-xl"></i>
                    <?php else: ?>
                        <i class="fa-solid fa-user-tie text-xl"></i>
                    <?php endif; ?>
                </div>

                <div class="min-w-0 space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-base sm:text-lg font-extrabold text-slate-900"><?php echo e($employee->full_name_ar); ?></h1>
                        <?php if($employee->employee_number): ?>
                            <span class="text-xs font-bold text-primary border border-primary/30 px-2 py-0.5 rounded">
                                <?php echo e($employee->employee_number); ?>

                            </span>
                        <?php endif; ?>
                        <?php if($apStatus !== 'approved'): ?>
                            <span class="text-xs font-bold text-slate-700 border border-slate-300 px-2 py-0.5 rounded">
                                <?php echo e($employee->approval_status_label); ?>

                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs text-slate-600 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <span class="font-bold text-primary"><?php echo e($acadRank?->rank_name_ar ?? $curr?->jobTitle?->title_name_ar ?? $employee->staff_type_label); ?></span>
                        <span class="text-slate-300">|</span>
                        <span><?php echo e($currUnit?->parent?->unit_name_ar ? $currUnit->parent->unit_name_ar . ' / ' : ''); ?><?php echo e($currUnit?->unit_name_ar ?? 'غير محدد'); ?></span>
                        <?php if($curr?->employmentStatus?->status_name_ar): ?>
                            <span class="text-slate-300">|</span>
                            <span class="font-semibold text-slate-800"><?php echo e($curr->employmentStatus->status_name_ar); ?></span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                <?php if($canManage): ?>
                    <button type="button" onclick="openModal('modal-edit-basic')" class="bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 font-bold px-3 py-1.5 rounded text-xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-pen text-[10px] text-primary"></i> تعديل
                    </button>
                <?php endif; ?>
                <?php if($canManageChangeRequests): ?>
                    <button type="button" onclick="openModal('modal-new-change-request')" class="bg-white hover:bg-slate-50 text-slate-800 border border-slate-300 font-bold px-3 py-1.5 rounded text-xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-code-pull-request text-[10px] text-gold"></i> طلب تعديل
                    </button>
                <?php endif; ?>
                <?php if($canArchiveCreate): ?>
                    <button type="button" onclick="openModal('modal-new-doc')" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1.5 rounded text-xs transition flex items-center gap-1.5 cursor-pointer">
                        <i class="fa-solid fa-cloud-arrow-up text-[10px]"></i> أرشفة
                    </button>
                <?php endif; ?>
                <?php if($canViewReports): ?>
                    <a href="<?php echo e(route('reports.index', ['employee_id' => $employee->employee_id])); ?>" class="bg-white hover:bg-slate-50 text-slate-700 font-semibold px-3 py-1.5 rounded text-xs transition border border-slate-300 flex items-center gap-1.5">
                        <i class="fa-solid fa-print text-slate-400 text-[10px]"></i> بيان حالة
                    </a>
                <?php endif; ?>
                <a href="<?php echo e($isSelf ? route('dashboard') : route('employees.index')); ?>" class="bg-white hover:bg-slate-50 text-slate-600 font-semibold px-3 py-1.5 rounded text-xs transition border border-slate-300 flex items-center gap-1.5">
                    <i class="fa-solid fa-arrow-right text-[10px]"></i> رجوع
                </a>
            </div>
        </div>

        <?php if($hasConflict): ?>
            <div class="px-5 py-2 text-rose-800 text-xs font-bold flex items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>تنبيه تضارب مسار: <?php echo e($employee->dual_role_conflict_note); ?></span>
            </div>
        <?php endif; ?>

        
        <section class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">البيانات الشخصية والتعيين</h2>
                <?php if($canManage): ?>
                    <div class="flex items-center gap-3 text-[11px] font-bold">
                        <button type="button" onclick="openModal('modal-edit-basic')" class="text-primary hover:underline cursor-pointer">تعديل البيانات</button>
                        <?php if($employee->isAcademic()): ?>
                            <button type="button" onclick="openModal('modal-edit-academic')" class="text-slate-700 hover:text-primary cursor-pointer">المسار الأكاديمي</button>
                        <?php endif; ?>
                        <?php if($employee->isAdministrative()): ?>
                            <button type="button" onclick="openModal('modal-edit-administrative')" class="text-slate-700 hover:text-primary cursor-pointer">المسار الإداري</button>
                        <?php endif; ?>
                        <?php if($employee->isHourly()): ?>
                            <button type="button" onclick="openModal('modal-edit-hourly')" class="text-slate-700 hover:text-primary cursor-pointer">بيانات التعاقد</button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-x-6 gap-y-3 pt-1">
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">الرقم الوطني</span>
                    <span class="font-bold text-slate-900"><?php echo e($employee->national_id ?? '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">الجنس</span>
                    <span class="font-bold text-slate-900"><?php echo e($employee->gender == 'female' ? 'أنثى' : 'ذكر'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">تاريخ الميلاد</span>
                    <span class="font-bold text-slate-900"><?php echo e($employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">مكان الميلاد</span>
                    <span class="font-bold text-slate-900"><?php echo e($employee->place_of_birth ?? '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">رقم الهاتف</span>
                    <span class="font-bold text-slate-900"><?php echo e($employee->phone_number ?? '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">البريد الإلكتروني</span>
                    <span class="font-semibold text-slate-900 break-all"><?php echo e($employee->email ?? '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">التصنيف الوظيفي</span>
                    <span class="font-bold text-primary"><?php echo e($employee->staff_type_label); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">التخصص الدقيق</span>
                    <span class="font-bold text-slate-900"><?php echo e($employee->exactSpecialization?->specialization_name_ar ?? '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">مؤهل التعيين</span>
                    <span class="font-bold text-slate-900"><?php echo e($employee->appointmentQualLevel?->level_name_ar ?? '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">تاريخ التعيين الأول</span>
                    <span class="font-bold text-slate-900"><?php echo e($employee->first_appointment_date ? $employee->first_appointment_date->format('Y-m-d') : '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">جهة التعيين</span>
                    <span class="font-semibold text-slate-900"><?php echo e($employee->initial_appointing_entity ?? '—'); ?></span>
                </div>
                <div class="border-b border-slate-200 pb-2">
                    <span class="block text-[11px] text-slate-500">الدرجة / الرتبة الحالية</span>
                    <span class="font-bold text-slate-900"><?php echo e($acadRank?->rank_name_ar ?? $employee->current_job_grade?->grade_name_ar ?? '—'); ?></span>
                </div>
                <?php if($employee->address): ?>
                    <div class="border-b border-slate-200 pb-2 col-span-2">
                        <span class="block text-[11px] text-slate-500">العنوان</span>
                        <span class="font-semibold text-slate-900"><?php echo e($employee->address); ?></span>
                    </div>
                <?php endif; ?>
                <?php if($employee->notes): ?>
                    <div class="border-b border-slate-200 pb-2 col-span-2">
                        <span class="block text-[11px] text-slate-500">ملاحظات</span>
                        <span class="text-slate-700"><?php echo e($employee->notes); ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        
        <section id="content-tab-quals" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">المؤهلات العلمية (<?php echo e($employee->qualifications->count()); ?>)</h2>
                <?php if($canManage): ?>
                    <button type="button" onclick="openModal('modal-new-qual')" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ إضافة مؤهل</button>
                <?php endif; ?>
            </div>

            <?php if($employee->qualifications->count() > 0): ?>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الدرجة العلمية</th>
                                <th class="p-2.5 border-l border-slate-200">المستوى والتخصص</th>
                                <th class="p-2.5 border-l border-slate-200">الجامعة / الدولة</th>
                                <th class="p-2.5 border-l border-slate-200">التقدير</th>
                                <th class="p-2.5 border-l border-slate-200">تاريخ التخرج</th>
                                <th class="p-2.5 text-center w-24">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php $__currentLoopData = $employee->qualifications; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $qual): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php $qualDoc = $employee->documents->firstWhere('qualification_id', $qual->qualification_id); ?>
                                <tr class="hover:bg-slate-50/50">
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">
                                        <?php echo e($qual->degree_title); ?>

                                        <?php if($qual->is_highest_qualification): ?>
                                            <span class="text-[10px] font-bold text-primary border border-gold px-1.5 py-0.5 rounded mr-1">أعلى مؤهل</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e(collect([$qual->level?->level_name_ar, $qual->specialization?->specialization_name_ar])->filter()->implode(' — ') ?: '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e(collect([$qual->university?->university_name_ar, $qual->country?->country_name_ar])->filter()->implode(' • ') ?: '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($qual->grade_or_gpa ?? '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($qual->graduation_date ? \Carbon\Carbon::parse($qual->graduation_date)->format('Y-m-d') : '—'); ?></td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        <?php if($qualDoc?->currentVersion): ?>
                                            <a href="<?php echo e(route('archive.preview', $qualDoc->currentVersion->document_version_id)); ?>" target="_blank" class="font-bold text-primary hover:underline ml-2">الوثيقة</a>
                                        <?php endif; ?>
                                        <?php if($canManage): ?>
                                            <button type="button" data-update-url="<?php echo e(route('employees.qualifications.update', [$employee->employee_id, $qual->qualification_id])); ?>" data-qual='<?php echo json_encode($qual, 15, 512) ?>' onclick="editQual(this)" class="text-slate-500 hover:text-primary cursor-pointer" title="تعديل"><i class="fa-solid fa-pen"></i></button>
                                            <form method="POST" action="<?php echo e(route('employees.qualifications.destroy', [$employee->employee_id, $qual->qualification_id])); ?>" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-slate-400 text-xs">لا توجد مؤهلات علمية مسجلة.</p>
            <?php endif; ?>
        </section>

        
        <section id="content-tab-history" class="p-5 space-y-3 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">السجل والتدرج الوظيفي</h2>
                <?php if($canManage): ?>
                    <div class="flex flex-wrap items-center gap-3 text-xs font-bold">
                        <button type="button" onclick="openUnitModal()" class="text-primary hover:underline cursor-pointer">+ وحدة</button>
                        <button type="button" onclick="openModal('modal-new-assignment')" class="text-primary hover:underline cursor-pointer">+ حركة وظيفية</button>
                        <?php if($employee->isAcademic()): ?>
                            <button type="button" onclick="openRankModal()" class="text-primary hover:underline cursor-pointer">+ رتبة علمية</button>
                        <?php endif; ?>
                        <?php if($employee->isHourly()): ?>
                            <button type="button" onclick="openContractModal()" class="text-primary hover:underline cursor-pointer">+ عقد</button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if($employee->unitAssignments->count() > 0): ?>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الكلية / الوحدة</th>
                                <th class="p-2.5 border-l border-slate-200">القسم</th>
                                <th class="p-2.5 border-l border-slate-200">الفترة</th>
                                <th class="p-2.5 border-l border-slate-200">الصفة</th>
                                <?php if($canManage): ?><th class="p-2.5 text-center w-20">إجراء</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php $__currentLoopData = $employee->unitAssignments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ua): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900"><?php echo e($ua->organizationalUnit?->parent?->unit_name_ar ?? $ua->organizationalUnit?->unit_name_ar ?? '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($ua->organizationalUnit?->parent ? $ua->organizationalUnit->unit_name_ar : '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($ua->start_date ? $ua->start_date->format('Y-m-d') : '—'); ?> ← <?php echo e($ua->end_date ? $ua->end_date->format('Y-m-d') : 'مستمر'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary"><?php echo e($ua->is_primary_unit ? 'أساسية' : 'فرعية'); ?></td>
                                    <?php if($canManage): ?>
                                        <td class="p-2.5 text-center whitespace-nowrap">
                                            <button type="button" data-update-url="<?php echo e(route('employees.units.update', [$employee->employee_id, $ua->unit_assignment_id])); ?>" data-unit='<?php echo json_encode($ua, 15, 512) ?>' onclick="openUnitModal(this)" class="text-slate-500 hover:text-primary cursor-pointer"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <?php if($employee->unitAssignments->count() > 1): ?>
                                                <form method="POST" action="<?php echo e(route('employees.units.destroy', [$employee->employee_id, $ua->unit_assignment_id])); ?>" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                    <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                    <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if($employee->isAcademic() && ($employee->academicStaff?->rankHistories?->count() ?? 0) > 0): ?>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الرتبة العلمية</th>
                                <th class="p-2.5 border-l border-slate-200">الفترة</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <?php if($canManage): ?><th class="p-2.5 text-center w-20">إجراء</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php $__currentLoopData = $employee->academicStaff->rankHistories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $rh): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary"><?php echo e($rh->academicRank?->rank_name_ar ?? '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($rh->start_date ? $rh->start_date->format('Y-m-d') : '—'); ?> ← <?php echo e($rh->end_date ? $rh->end_date->format('Y-m-d') : 'مستمر'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 font-semibold text-slate-700"><?php echo e($rh->is_current ? 'حالية' : 'سابقة'); ?></td>
                                    <?php if($canManage): ?>
                                        <td class="p-2.5 text-center whitespace-nowrap">
                                            <button type="button" data-update-url="<?php echo e(route('employees.ranks.update', [$employee->employee_id, $rh->rank_history_id])); ?>" data-rank='<?php echo json_encode($rh, 15, 512) ?>' onclick="openRankModal(this)" class="text-slate-500 hover:text-primary cursor-pointer"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <form method="POST" action="<?php echo e(route('employees.ranks.destroy', [$employee->employee_id, $rh->rank_history_id])); ?>" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if($employee->employmentRecords->count() > 0): ?>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">المسمى الوظيفي</th>
                                <th class="p-2.5 border-l border-slate-200">الموقف</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة الوظيفية</th>
                                <th class="p-2.5 border-l border-slate-200">الفترة</th>
                                <?php if($canManage): ?><th class="p-2.5 text-center w-20">إجراء</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php $__currentLoopData = $employee->employmentRecords->sortByDesc('start_date'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $hist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900"><?php echo e($hist->jobTitle?->title_name_ar ?: '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($hist->jobPosition?->position_name_ar ?? '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($hist->employmentStatus?->status_name_ar ?? '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($hist->start_date ? $hist->start_date->format('Y-m-d') : '—'); ?> ← <?php echo e($hist->end_date ? $hist->end_date->format('Y-m-d') : 'مستمر'); ?></td>
                                    <?php if($canManage): ?>
                                        <td class="p-2.5 text-center whitespace-nowrap">
                                            <button type="button" data-update-url="<?php echo e(route('employees.assignments.update', [$employee->employee_id, $hist->employment_record_id])); ?>" data-hist='<?php echo json_encode($hist, 15, 512) ?>' onclick="editAssignment(this)" class="text-slate-500 hover:text-primary cursor-pointer"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <?php if($employee->employmentRecords->count() > 1): ?>
                                                <form method="POST" action="<?php echo e(route('employees.assignments.destroy', [$employee->employee_id, $hist->employment_record_id])); ?>" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                    <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                    <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if($employee->isHourly() && ($employee->hourlyContractor?->contracts?->count() ?? 0) > 0): ?>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">رقم العقد</th>
                                <th class="p-2.5 border-l border-slate-200">نظام الأجر</th>
                                <th class="p-2.5 border-l border-slate-200">الأجر</th>
                                <th class="p-2.5 border-l border-slate-200">الساعات</th>
                                <th class="p-2.5 border-l border-slate-200">المدة</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <th class="p-2.5 text-center w-24">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php $__currentLoopData = $employee->hourlyContractor->contracts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cnt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900"><?php echo e($cnt->contract_number ?: '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($cnt->wage_system === 'monthly' ? 'شهري' : 'بالساعة'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-800"><?php echo e($cnt->approved_wage !== null ? number_format((float) $cnt->approved_wage, 2) : '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($cnt->weekly_hours ?? '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($cnt->contract_start_date?->format('Y-m-d')); ?> — <?php echo e($cnt->contract_end_date?->format('Y-m-d') ?? 'مفتوح'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold <?php echo e($cnt->isActive() ? 'text-primary' : 'text-rose-700'); ?>"><?php echo e($cnt->isActive() ? 'سارٍ' : 'منتهٍ'); ?></td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        <a href="<?php echo e(route('employees.contracts.print', [$employee->employee_id, $cnt->contract_id])); ?>" target="_blank" class="text-primary hover:underline" title="طباعة"><i class="fa-solid fa-print"></i></a>
                                        <?php if($canManage): ?>
                                            <button type="button" data-update-url="<?php echo e(route('employees.contracts.update', [$employee->employee_id, $cnt->contract_id])); ?>" data-contract='<?php echo json_encode($cnt, 15, 512) ?>' onclick="openContractModal(this)" class="text-slate-500 hover:text-primary cursor-pointer mr-1" title="تعديل"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <form method="POST" action="<?php echo e(route('employees.contracts.destroy', [$employee->employee_id, $cnt->contract_id])); ?>" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1" title="حذف"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        
        <section id="content-tab-decisions" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">القرارات الإدارية (<?php echo e($empDecisions->count()); ?>)</h2>
                <?php if($canManageDecisions): ?>
                    <button type="button" onclick="openEmployeeDecisionModal()" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ إصدار قرار</button>
                <?php endif; ?>
            </div>

            <?php if($empDecisions->count() > 0): ?>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">رقم القرار</th>
                                <th class="p-2.5 border-l border-slate-200">النوع</th>
                                <th class="p-2.5 border-l border-slate-200">تاريخ الإصدار</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <th class="p-2.5 text-center w-24">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php $__currentLoopData = $empDecisions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dec): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; ?>
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary"><?php echo e($dec->decision_number ?: '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 font-semibold text-slate-800"><?php echo e($dec->type?->type_name_ar ?? 'قرار إداري'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700 font-semibold"><?php echo e($dec->is_valid ? 'سارٍ' : 'غير سارٍ'); ?></td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        <?php if($decVerFirst): ?>
                                            <a href="<?php echo e(route('archive.preview', $decVerFirst->document_version_id)); ?>" target="_blank" class="text-primary" title="معاينة"><i class="fa-solid fa-file-pdf"></i></a>
                                        <?php endif; ?>
                                        <?php if($canManageDecisions): ?>
                                            <button type="button" data-update-url="<?php echo e(route('decisions.update', $dec->decision_id)); ?>" data-dec='<?php echo json_encode($dec, 15, 512) ?>' onclick="openEmployeeDecisionModal(this)" class="text-slate-500 hover:text-primary cursor-pointer mr-1"><i class="fa-solid fa-pen-to-square"></i></button>
                                            <form method="POST" action="<?php echo e(route('decisions.destroy', $dec->decision_id)); ?>" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <input type="hidden" name="redirect_to" value="employee">
                                                <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-slate-400 text-xs">لا توجد قرارات إدارية مسجلة.</p>
            <?php endif; ?>
        </section>

        
        <section id="content-tab-docs" class="p-5 space-y-3 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">الوثائق المؤرشفة (<?php echo e($archivedDocs->count()); ?>)</h2>
                <div class="flex items-center gap-3">
                    <?php if($archivedDocs->count() > 2): ?>
                        <input type="text" id="docSearchInput" onkeyup="filterDocsTable(this.value)" placeholder="بحث في الوثائق..." class="px-2.5 py-1 text-xs border border-slate-300 rounded focus:border-primary focus:outline-hidden w-44">
                    <?php endif; ?>
                    <?php if($archivedDocs->count() > 0): ?>
                        <a href="<?php echo e(route('employees.documents.zip', $employee->employee_id)); ?>" class="text-slate-600 hover:text-primary font-bold text-xs">تنزيل ZIP</a>
                    <?php endif; ?>
                    <?php if($canArchiveCreate): ?>
                        <button type="button" onclick="openModal('modal-new-doc')" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ أرشفة وثيقة</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if($archivedDocs->count() > 0): ?>
                <div id="cards-all-documents" class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse" id="table-all-documents">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الوثيقة</th>
                                <th class="p-2.5 border-l border-slate-200">النوع</th>
                                <th class="p-2.5 border-l border-slate-200">التاريخ</th>
                                <th class="p-2.5 text-center w-28">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php $__currentLoopData = $archivedDocs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $doc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $v = $doc->currentVersion;
                                    $hasFile = $v && $v->file_size_bytes > 0;
                                    $previewUrl = $v ? route('archive.preview', $v->document_version_id ?? $v->version_id) : '#';
                                    $downloadUrl = $v ? route('archive.download', $v->document_version_id ?? $v->version_id) : '#';
                                ?>
                                <tr class="doc-row" data-search="<?php echo e(strtolower($doc->document_title . ' ' . ($doc->documentType?->type_name_ar ?? '') . ' ' . ($doc->auto_link_number ?? ''))); ?>">
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">
                                        <span><?php echo e($doc->document_title); ?></span>
                                        <?php if($doc->auto_link_number): ?> <span class="text-[10px] text-slate-500 mr-1">#<?php echo e($doc->auto_link_number); ?></span> <?php endif; ?>
                                        <?php if($doc->qualification): ?> <span class="text-[10px] px-1.5 py-0.5 rounded border border-slate-300 text-primary mr-1">تثبت مؤهلاً: <?php echo e($doc->qualification->level?->level_name_ar ?? $doc->qualification->degree_title); ?></span> <?php endif; ?>
                                        <?php if($doc->decision): ?> <span class="text-[10px] px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 mr-1">تثبت قراراً: <?php echo e($doc->decision->decision_number); ?></span> <?php endif; ?>
                                        <?php if($doc->contract): ?> <span class="text-[10px] px-1.5 py-0.5 rounded border border-slate-300 text-primary mr-1">تثبت عقداً: <?php echo e($doc->contract->contract_number ?: $doc->contract->contract_start_date?->format('Y-m-d')); ?></span> <?php endif; ?>
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($doc->documentType?->type_name_ar ?? 'عام'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—')); ?></td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        <?php if($hasFile): ?>
                                            <a href="<?php echo e($previewUrl); ?>" target="_blank" class="font-bold text-primary hover:underline ml-1.5">معاينة</a>
                                            <a href="<?php echo e($downloadUrl); ?>" class="text-slate-500 hover:text-slate-900" title="تنزيل"><i class="fa-solid fa-download"></i></a>
                                        <?php endif; ?>
                                        <?php if($canArchiveUpdate): ?>
                                            <button type="button" data-update-url="<?php echo e(route('archive.update_metadata', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openEditDocMetaModal(this)" class="text-slate-500 hover:text-primary cursor-pointer mr-1"><i class="fa-solid fa-pen-to-square"></i></button>
                                        <?php endif; ?>
                                        <?php if($canDeleteDocs): ?>
                                            <form method="POST" action="<?php echo e(route('employees.documents.destroy', [$employee->employee_id, $doc->document_id])); ?>" class="inline" onsubmit="return confirm('تأكيد الحذف؟')">
                                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div id="cards-all-documents"><p class="text-slate-400 text-xs">لا توجد وثائق مؤرشفة.</p></div>
            <?php endif; ?>
        </section>

        
        <?php if($employee->payrollRecords->count() > 0 || $canManage): ?>
            <section id="content-tab-payrolls" class="p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">كشوف الراتب (<?php echo e($employee->payrollRecords->count()); ?>)</h2>
                    <?php if($canManage): ?>
                        <button type="button" onclick="openPayrollModal()" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ كشف راتب</button>
                    <?php endif; ?>
                </div>
                <?php if($employee->payrollRecords->count() > 0): ?>
                    <div class="overflow-x-auto border border-slate-300 rounded">
                        <table class="w-full text-right text-xs border-collapse">
                            <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                                <tr>
                                    <th class="p-2.5 border-l border-slate-200">الشهر</th>
                                    <th class="p-2.5 border-l border-slate-200">حالة الصرف</th>
                                    <th class="p-2.5 border-l border-slate-200">الوظيفة</th>
                                    <th class="p-2.5 border-l border-slate-200">الدرجة</th>
                                    <?php if($canManage): ?><th class="p-2.5 text-center w-20">إجراء</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <?php $__currentLoopData = $employee->payrollRecords; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <tr>
                                        <td class="p-2.5 border-l border-slate-200 font-bold text-primary"><?php echo e($pr->payroll_month); ?></td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-800"><?php echo e($pr->payrollStatus?->status_name_ar ?? '—'); ?></td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($pr->jobTitle?->title_name_ar ?? '—'); ?></td>
                                        <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($pr->jobGrade?->grade_name_ar ?? '—'); ?></td>
                                        <?php if($canManage): ?>
                                            <td class="p-2.5 text-center whitespace-nowrap">
                                                <button type="button" data-update-url="<?php echo e(route('employees.payrolls.update', [$employee->employee_id, $pr->payroll_id])); ?>" data-payroll='<?php echo json_encode($pr, 15, 512) ?>' onclick="openPayrollModal(this)" class="text-slate-500 hover:text-primary cursor-pointer"><i class="fa-solid fa-pen-to-square"></i></button>
                                                <form method="POST" action="<?php echo e(route('employees.payrolls.destroy', [$employee->employee_id, $pr->payroll_id])); ?>" onsubmit="return confirm('تأكيد الحذف؟')" class="inline">
                                                    <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                                    <button type="submit" class="text-slate-400 hover:text-rose-600 cursor-pointer mr-1"><i class="fa-solid fa-trash-can"></i></button>
                                                </form>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-slate-400 text-xs">لا توجد كشوف راتب مسجلة.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        
        <?php if($employee->changeRequests->count() > 0): ?>
            <section id="content-tab-change-requests" class="p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">سجل طلبات التعديل (<?php echo e($employee->changeRequests->count()); ?>)</h2>
                    <?php if($canManageChangeRequests): ?>
                        <button type="button" onclick="openModal('modal-new-change-request')" class="font-bold text-xs text-primary hover:underline cursor-pointer">+ طلب تعديل</button>
                    <?php endif; ?>
                </div>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-[11px]">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">المرجع</th>
                                <th class="p-2.5 border-l border-slate-200">الموضوع</th>
                                <th class="p-2.5 border-l border-slate-200">التاريخ</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <th class="p-2.5 text-center w-20">طباعة</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <?php $__currentLoopData = $employee->changeRequests->sortByDesc('submitted_at'); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cr): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-800"><?php echo e($cr->reference_code); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700"><?php echo e($cr->action_summary); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600"><?php echo e($cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : '—'); ?></td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold <?php echo e($cr->status === 'applied' ? 'text-primary' : ($cr->status === 'rejected' ? 'text-rose-700' : 'text-slate-700')); ?>">
                                        <?php echo e($cr->status_label); ?>

                                    </td>
                                    <td class="p-2.5 text-center">
                                        <a href="<?php echo e(route('change_requests.print', $cr->request_id)); ?>" target="_blank" class="text-slate-500 hover:text-primary"><i class="fa-solid fa-print"></i></a>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

    </div>
</div>

<!-- النوافذ المنبثقة للعمليات التفاعلية (Modals) -->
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
<?php if($canManageChangeRequests): ?>
    <?php echo $__env->make('employees.modals.new_change_request', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php endif; ?>
<?php if($canArchiveCreate): ?>
    <?php echo $__env->make('employees.modals.new_doc', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php endif; ?>
<?php if($canArchiveUpdate): ?>
    <?php echo $__env->make('employees.modals.edit_doc_meta', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<script>
    function filterDocsTable(query) {
        query = (query || '').toLowerCase().trim();
        document.querySelectorAll('#table-all-documents .doc-row').forEach(el => {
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

    function editQual(btnOrQual) {
        const isEl = btnOrQual instanceof HTMLElement;
        const qual = isEl ? JSON.parse(btnOrQual.getAttribute('data-qual') || '{}') : btnOrQual;
        const actionUrl = isEl ? btnOrQual.getAttribute('data-update-url') : '';
        if (actionUrl) document.getElementById('form-edit-qual').action = actionUrl;
        document.getElementById('edit_qual_level_id').value = qual.qualification_level_id || '';
        document.getElementById('edit_qual_degree_title').value = qual.degree_title || '';
        if (document.getElementById('edit_qual_specialization_id')) document.getElementById('edit_qual_specialization_id').value = qual.specialization_id || '';
        if (document.getElementById('edit_qual_university_id')) document.getElementById('edit_qual_university_id').value = qual.university_id || '';
        if (document.getElementById('edit_qual_country_id')) document.getElementById('edit_qual_country_id').value = qual.country_id || '';
        document.getElementById('edit_qual_graduation_date').value = qual.graduation_date ? qual.graduation_date.substring(0, 10) : '';
        if (document.getElementById('edit_qual_award_date')) document.getElementById('edit_qual_award_date').value = qual.award_date ? qual.award_date.substring(0, 10) : '';
        if (document.getElementById('edit_qual_study_mode')) document.getElementById('edit_qual_study_mode').value = qual.study_mode || '';
        if (document.getElementById('edit_qual_dispatch_decision_id')) document.getElementById('edit_qual_dispatch_decision_id').value = qual.dispatch_decision_id || '';
        document.getElementById('edit_qual_grade_or_gpa').value = qual.grade_or_gpa || '';
        if (document.getElementById('edit_qual_verification_status')) document.getElementById('edit_qual_verification_status').value = qual.verification_status || 'unknown';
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
        if (document.getElementById('edit_doc_meta_qual_id')) document.getElementById('edit_doc_meta_qual_id').value = doc.qualification_id || '';
        if (document.getElementById('edit_doc_meta_dec_id')) document.getElementById('edit_doc_meta_dec_id').value = doc.decision_id || '';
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

    function editAssignment(btnOrHist) {
        const isEl = btnOrHist instanceof HTMLElement;
        const hist = isEl ? JSON.parse(btnOrHist.getAttribute('data-hist') || '{}') : btnOrHist;
        const actionUrl = isEl ? btnOrHist.getAttribute('data-update-url') : '';
        if (actionUrl) document.getElementById('form-edit-assignment').action = actionUrl;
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
            title.textContent = 'تسجيل انتقال / وحدة تنظيمية';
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
            if (firstAllowed) rankSelect.value = firstAllowed.value;
            form.action = "<?php echo e(route('employees.ranks.store', $employee->employee_id)); ?>";
            methodInput.value = 'POST';
            title.textContent = 'إضافة رتبة علمية جديدة';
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
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\employees\show.blade.php ENDPATH**/ ?>