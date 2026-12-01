<?php $__env->startSection('title', 'جامعة إب - المستودع الرقمي والأرشيف'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $isSuperArchive = session('logged_scope_level') === 'system' || session('logged_role_code') === 'SUPER_ADMIN';
    $archivePerms = session('logged_permissions', []);
    $canManageArchive = $isSuperArchive || in_array('archive.create', $archivePerms) || in_array('archive.update', $archivePerms);
    $canDeleteArchive = $isSuperArchive || in_array('archive.delete', $archivePerms);
    $canViewCompliance = $isSuperArchive || in_array('archive.view', $archivePerms) || in_array('reports.view', $archivePerms);
?>
<div id="archive-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 transition-opacity duration-150">

    <?php echo $__env->make('archive.partials._tabs_bar', ['activeArchiveTab' => 'index', 'totalDocsCount' => $totalDocsCount, 'totalVersionsCount' => $totalVersionsCount, 'documentTypes' => $documentTypes, 'faculties' => $faculties, 'isGlobalPrivileged' => $isGlobalPrivileged], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

    <!-- 2. تقسيم ثلاثي مطابق لواجهة الهيكل: تصنيفات الأرشيف يميناً + جدول الوثائق وسطاً + ملخص وتقارير يساراً -->
    <div class="flex-1 min-h-0 flex flex-col lg:flex-row gap-1.5 lg:overflow-hidden">
        <?php echo $__env->make('archive.partials._sidebar', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>

        <div class="flex-1 min-w-0 min-h-0 w-full flex flex-col lg:flex-row gap-1.5 lg:h-full lg:overflow-hidden">
            <?php if(! ($isListMode ?? false)): ?>
                <?php echo $__env->make('archive.partials._folder_tree', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
            <?php else: ?>
            <div class="flex-1 min-w-0 bg-white border border-slate-200 flex flex-col lg:min-h-0 rounded-lg overflow-hidden relative">

        <!-- بطاقات الهاتف لوثائق الأرشيف -->
        <div class="md:hidden divide-y divide-slate-200">
            <?php $__empty_1 = true; $__currentLoopData = $documents; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $doc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php 
                    $v = $doc->currentVersion ?? $doc->versions->first(); 
                    $hasFile = $v && $v->file_size_bytes > 0;
                ?>
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="font-extrabold text-slate-900 flex items-center gap-1.5">
                                <i class="fa-regular fa-file-lines text-primary shrink-0"></i>
                                <span class="truncate"><?php echo e($doc->document_title); ?></span>
                            </div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                <?php if($doc->employee): ?>
                                    <a href="<?php echo e(route('employees.show', $doc->employee->employee_id)); ?>" class="font-bold text-primary hover:underline">
                                        <?php echo e($doc->employee->full_name_ar); ?>

                                    </a>
                                    <span class="font-mono text-slate-400">(<?php echo e($doc->employee->employee_number); ?>)</span>
                                <?php else: ?>
                                    <span>سجل عام</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-[10px] border border-slate-200 shrink-0 font-bold">
                            <?php echo e($doc->documentType?->type_name_ar ?? 'عام'); ?>

                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-1.5 text-[10.5px]">
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">القيد</span><strong class="font-mono"><?php echo e($doc->auto_link_number ?? '—'); ?></strong></div>
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">الحجم</span><strong class="font-mono"><?php echo e($hasFile ? number_format($v->file_size_bytes / 1024, 0) . ' KB' : 'ورقي'); ?></strong></div>
                        <div class="bg-slate-50 rounded px-2 py-1"><span class="text-slate-400 block">التاريخ</span><strong class="font-mono"><?php echo e($doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—')); ?></strong></div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-100">
                        <?php if($v): ?>
                            <?php
                                $viewerData = [
                                    'title' => $doc->document_title,
                                    'typeName' => $doc->documentType?->type_name_ar ?? 'عام',
                                    'autoLinkNumber' => $doc->auto_link_number,
                                    'employeeName' => $doc->employee?->full_name_ar,
                                    'employeeUrl' => $doc->employee ? route('employees.show', $doc->employee->employee_id, false) : null,
                                    'versionId' => $v->document_version_id,
                                    'versionNumber' => (int) $v->version_number,
                                    'mimeType' => $v->mime_type,
                                    'fileName' => $v->original_file_name,
                                    'fileSizeBytes' => (int) $v->file_size_bytes,
                                    'sha256' => $v->checksum_sha256,
                                    'previewUrl' => route('archive.preview', $v->document_version_id, false),
                                    'downloadUrl' => route('archive.download', $v->document_version_id, false),
                                    'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                                ];
                            ?>
                            <a href="<?php echo e(route('archive.preview', $v->document_version_id)); ?>"
                               data-doc-viewer="<?php echo e(json_encode($viewerData, JSON_UNESCAPED_UNICODE)); ?>"
                               class="flex-1 justify-center bg-primary-surface text-primary px-2.5 py-1.5 rounded font-bold inline-flex items-center gap-1">
                                <i class="fa-regular fa-eye"></i> معاينة
                            </a>
                            <?php if($hasFile): ?>
                                <a href="<?php echo e(route('archive.download', $v->document_version_id)); ?>" class="px-2.5 py-1.5 bg-slate-100 text-slate-700 rounded border border-slate-200 font-bold inline-flex items-center gap-1">
                                    <i class="fa-solid fa-download"></i>
                                </a>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if($canManageArchive): ?>
                            <button type="button" data-update-url="<?php echo e(route('archive.update_metadata', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openArchiveEditMetaModal(this)" class="px-2.5 py-1.5 bg-white text-slate-700 border border-slate-300 rounded font-bold inline-flex items-center gap-1 cursor-pointer" title="تعديل بيانات وربط الوثيقة">
                                <i class="fa-solid fa-pen-to-square text-slate-600 text-[10px]"></i> تعديل
                            </button>
                            <button type="button" data-upgrade-url="<?php echo e(route('archive.versions.store', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="upgradeDocVersion(this)" class="px-2.5 py-1.5 bg-white text-slate-700 border border-slate-300 rounded font-bold inline-flex items-center gap-1 cursor-pointer">
                                <i class="fa-solid fa-cloud-arrow-up text-primary text-[10px]"></i> ترقية
                            </button>
                        <?php endif; ?>
                        <button type="button" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openVersionsModal(this)" class="px-2.5 py-1.5 bg-white text-slate-700 border border-slate-300 rounded font-bold font-mono inline-flex items-center gap-1 cursor-pointer">
                            <i class="fa-solid fa-layer-group text-slate-500 text-[10px]"></i> v<?php echo e($doc->versions_count ?? 0); ?>

                        </button>
                        <?php if($canDeleteArchive): ?>
                            <form method="POST" action="<?php echo e(route('archive.destroy', $doc->document_id)); ?>" onsubmit="return confirm('تأكيد حذف الوثيقة وكافة إصداراتها من الأرشيف؟')" class="inline">
                                <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                <button type="submit" class="px-2.5 py-1.5 bg-rose-50 text-rose-600 border border-rose-200 rounded cursor-pointer"><i class="fa-solid fa-trash-can"></i></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="py-10 text-center text-slate-400 font-medium px-4">
                    <i class="fa-solid fa-inbox text-3xl text-slate-300 mb-2 block"></i>
                    لا توجد وثائق مؤرشفة مطابقة للبحث أو التصفية.
                </div>
            <?php endif; ?>
        </div>

        <div id="archive-scroll-container" class="hidden md:block flex-1 overflow-x-auto overflow-y-auto min-h-0 relative">
            <table class="w-full min-w-[680px] table-fixed text-right text-xs border-collapse">
                <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 select-none text-xs border-b border-slate-200 shadow-2xs">
                    <tr>
                        <th class="py-2.5 px-2 w-9 text-center font-mono text-slate-500 font-bold">#</th>
                        <th class="py-2.5 px-2 w-[24%] text-slate-900">عنوان الوثيقة</th>
                        <th class="py-2.5 px-2 w-[13%] text-slate-700">التصنيف</th>
                        <th class="py-2.5 px-2 w-[20%] text-slate-700">الكادر المعني</th>
                        <th class="py-2.5 px-2 w-[13%] text-center text-slate-700">حالة الملف</th>
                        <th class="py-2.5 px-2 w-[10%] text-center text-slate-700">تاريخ الأرشفة</th>
                        <th class="py-2.5 px-2 w-[18%] text-center text-slate-700">الإجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-semibold text-slate-800 text-xs">
                    <?php $__empty_1 = true; $__currentLoopData = $documents; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $doc): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php 
                            $v = $doc->currentVersion ?? $doc->versions->first(); 
                            $hasFile = $v && $v->file_size_bytes > 0;
                        ?>
                        <tr class="hover:bg-slate-50/80 transition <?php echo e($index % 2 == 0 ? 'bg-white' : 'bg-slate-50/30'); ?>">
                            <td class="py-2.5 px-2 text-center text-slate-400 font-mono text-xs"><?php echo e($documents->firstItem() + $index); ?></td>
                            <td class="py-2.5 px-2 min-w-0">
                                <span class="font-bold text-slate-800 flex items-center gap-1.5 min-w-0">
                                    <i class="fa-regular fa-file-lines text-slate-400 text-sm shrink-0"></i>
                                    <span class="truncate" title="<?php echo e($doc->document_title); ?>"><?php echo e($doc->document_title); ?></span>
                                    <?php if($doc->is_confidential): ?>
                                        <span class="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[9.5px] font-bold shrink-0">سري</span>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td class="py-2.5 px-2 text-slate-700 font-medium min-w-0">
                                <span class="inline-block max-w-full truncate bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-[11px] border border-slate-200" title="<?php echo e($doc->documentType?->type_name_ar ?? 'عام'); ?>">
                                    <?php echo e($doc->documentType?->type_name_ar ?? 'عام'); ?>

                                </span>
                            </td>
                            <td class="py-2.5 px-2 min-w-0">
                                <?php if($doc->employee): ?>
                                    <a href="<?php echo e(route('employees.show', $doc->employee->employee_id)); ?>" class="font-bold text-primary hover:underline flex items-center gap-1 min-w-0" title="<?php echo e($doc->employee->full_name_ar); ?> (<?php echo e($doc->employee->employee_number); ?>)">
                                        <span class="truncate"><?php echo e($doc->employee->full_name_ar); ?></span>
                                        <span class="text-[10.5px] text-slate-400 font-mono font-normal shrink-0">(<?php echo e($doc->employee->employee_number); ?>)</span>
                                    </a>
                                <?php else: ?>
                                    <span class="text-slate-400 font-normal">سجل عام</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-2 text-center min-w-0">
                                <?php if($hasFile): ?>
                                    <span class="inline-flex items-center gap-1 max-w-full bg-slate-100 text-slate-700 border border-slate-200 px-2 py-0.5 rounded text-[11px] font-medium" title="بصمة التحقق الرقمية: <?php echo e($v?->checksum_sha256); ?>">
                                        <i class="fa-solid fa-check text-slate-500 text-[10px] shrink-0"></i>
                                        <span class="truncate">مؤرشف (<?php echo e(number_format($v->file_size_bytes / 1024, 0)); ?> KB)</span>
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 bg-slate-50 text-slate-400 border border-slate-200 px-2 py-0.5 rounded text-[11px]">
                                        <span>قيد ورقي</span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-2 text-center font-mono text-slate-600 text-[11px] whitespace-nowrap">
                                <?php echo e($doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—')); ?>

                            </td>
                            <td class="py-2.5 px-2 text-center">
                                <div class="flex flex-nowrap items-center justify-center gap-1">
                                    <?php if($v): ?>
                                        <?php
                                            $viewerRowData = [
                                                'title' => $doc->document_title,
                                                'typeName' => $doc->documentType?->type_name_ar ?? 'عام',
                                                'autoLinkNumber' => $doc->auto_link_number,
                                                'employeeName' => $doc->employee?->full_name_ar,
                                                'employeeUrl' => $doc->employee ? route('employees.show', $doc->employee->employee_id, false) : null,
                                                'versionId' => $v->document_version_id,
                                                'versionNumber' => (int) $v->version_number,
                                                'mimeType' => $v->mime_type,
                                                'fileName' => $v->original_file_name,
                                                'fileSizeBytes' => (int) $v->file_size_bytes,
                                                'sha256' => $v->checksum_sha256,
                                                'previewUrl' => route('archive.preview', $v->document_version_id, false),
                                                'downloadUrl' => route('archive.download', $v->document_version_id, false),
                                                'versionsUrl' => route('archive.viewer_meta', $doc->document_id, false),
                                            ];
                                        ?>
                                        <a href="<?php echo e(route('archive.preview', $v->document_version_id)); ?>"
                                           data-doc-viewer="<?php echo e(json_encode($viewerRowData, JSON_UNESCAPED_UNICODE)); ?>"
                                           class="w-6 h-6 bg-white hover:bg-slate-50 text-slate-700 hover:text-primary rounded border border-slate-300 transition text-[11px] inline-flex items-center justify-center shrink-0 shadow-2xs cursor-pointer"
                                           title="معاينة الوثيقة">
                                            <i class="fa-regular fa-eye"></i>
                                        </a>
                                        <?php if($hasFile): ?>
                                            <a href="<?php echo e(route('archive.download', $v->document_version_id)); ?>"
                                               class="w-6 h-6 bg-white hover:bg-slate-50 text-slate-700 hover:text-primary rounded border border-slate-300 transition text-[11px] inline-flex items-center justify-center shrink-0 shadow-2xs cursor-pointer"
                                               title="تنزيل الملف">
                                                <i class="fa-solid fa-download text-slate-500"></i>
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if($canManageArchive): ?>
                                        <button type="button" data-update-url="<?php echo e(route('archive.update_metadata', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openArchiveEditMetaModal(this)"
                                                class="w-6 h-6 bg-white hover:bg-slate-50 text-slate-700 hover:text-primary rounded border border-slate-300 transition text-[11px] inline-flex items-center justify-center shrink-0 cursor-pointer shadow-2xs"
                                                title="تعديل بيانات وربط الوثيقة">
                                            <i class="fa-solid fa-pen-to-square text-slate-600"></i>
                                        </button>
                                        <button type="button" data-upgrade-url="<?php echo e(route('archive.versions.store', $doc->document_id)); ?>" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="upgradeDocVersion(this)"
                                                class="w-6 h-6 bg-white hover:bg-slate-50 text-primary rounded border border-slate-300 transition text-[11px] inline-flex items-center justify-center shrink-0 cursor-pointer shadow-2xs"
                                                title="تحديث أو ترقية إصدار الوثيقة">
                                            <i class="fa-solid fa-cloud-arrow-up"></i>
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" data-doc='<?php echo json_encode($doc, 15, 512) ?>' onclick="openVersionsModal(this)"
                                            class="w-6 h-6 bg-white hover:bg-slate-50 text-slate-600 hover:text-primary rounded border border-slate-300 transition text-[11px] inline-flex items-center justify-center shrink-0 cursor-pointer shadow-2xs"
                                            title="عرض وإدارة إصدارات الوثيقة (<?php echo e($doc->versions_count ?? 0); ?>)">
                                        <i class="fa-solid fa-layer-group"></i>
                                    </button>
                                    <?php if($canDeleteArchive): ?>
                                        <form method="POST" action="<?php echo e(route('archive.destroy', $doc->document_id)); ?>" onsubmit="return confirm('تأكيد حذف الوثيقة وكافة إصداراتها من الأرشيف؟')" class="inline-flex shrink-0">
                                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                            <button type="submit" class="w-6 h-6 bg-white hover:bg-rose-50 text-slate-400 hover:text-rose-600 rounded border border-slate-300 transition text-[11px] inline-flex items-center justify-center cursor-pointer shadow-2xs" title="حذف الوثيقة">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400 font-medium bg-white">
                                <i class="fa-solid fa-inbox text-3xl text-slate-300 mb-2 block"></i>
                                لا توجد وثائق مؤرشفة مطابقة للبحث أو التصفية.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if($documents->hasPages()): ?>
            <div class="px-3 py-1.5 border-t border-slate-100 bg-white flex items-center justify-between gap-2 text-[11px] shrink-0 select-none">
                <span class="text-slate-500 font-mono">
                    صفحة <strong class="text-slate-800"><?php echo e($documents->currentPage()); ?></strong> من <strong class="text-slate-800"><?php echo e($documents->lastPage()); ?></strong>
                </span>
                <div class="flex items-center gap-1.5">
                    <?php if($documents->onFirstPage()): ?>
                        <span class="px-2.5 py-0.5 rounded border border-slate-200 bg-slate-50 text-slate-400 cursor-not-allowed">السابق</span>
                    <?php else: ?>
                        <a href="<?php echo e($documents->previousPageUrl()); ?>" class="px-2.5 py-0.5 rounded border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold transition">السابق</a>
                    <?php endif; ?>
                    <?php if($documents->hasMorePages()): ?>
                        <a href="<?php echo e($documents->nextPageUrl()); ?>" class="px-2.5 py-0.5 rounded border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold transition">التالي</a>
                    <?php else: ?>
                        <span class="px-2.5 py-0.5 rounded border border-slate-200 bg-slate-50 text-slate-400 cursor-not-allowed">التالي</span>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php echo $__env->make('archive.partials._stats_panel', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </div>
    </div>

<?php if($canManageArchive): ?>
<!-- Modal أرشفة وثيقة مباشرة من المستودع -->
<div id="directUploadModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-lg max-h-[90vh] flex flex-col shadow-2xl rounded-lg overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-cloud-arrow-up text-primary"></i> أرشفة وثيقة جديدة في المستودع
            </span>
            <button onclick="document.getElementById('directUploadModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form method="POST" action="<?php echo e(route('archive.store')); ?>" enctype="multipart/form-data" onsubmit="return validateArchiveUploadEmp()" class="p-3.5 sm:p-4 text-xs space-y-2.5 overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <div id="archive-upload-emp-picker">
                <label class="block font-bold mb-1 text-slate-700">الكادر المعني بالوثيقة: <span class="text-rose-600">*</span></label>
                <input type="hidden" name="employee_id" id="archive_upload_employee_id" value="">
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
                    <input type="search"
                           id="archive-emp-search-input"
                           value=""
                           data-search-url="<?php echo e(route('employees.search')); ?>"
                           autocomplete="off"
                           placeholder="ابحث عن الكادر بالاسم أو الرقم الوظيفي..."
                           oninput="debouncedArchiveEmpSearch(this)"
                           class="w-full bg-slate-50 border border-slate-300 pr-8 pl-2.5 py-1.5 text-xs focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                    <div id="archive-emp-search-results"
                         class="hidden absolute right-0 left-0 top-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg max-h-48 overflow-y-auto z-50 divide-y divide-slate-100">
                    </div>
                </div>
                <p id="archive-upload-emp-error" class="hidden mt-1 text-[11px] text-rose-600 font-semibold">يرجى البحث واختيار الكادر المعني من القائمة.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تصنيف الوثيقة: <span class="text-rose-600">*</span></label>
                    <select name="document_type_id" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
                        <?php $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($dt->document_type_id); ?>"><?php echo e($dt->type_name_ar); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم الربط الآلي / القيد:</label>
                    <input type="text" name="auto_link_number" placeholder="رقم القيد أو القرار..." class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">عنوان وموضوع الوثيقة: <span class="text-rose-600">*</span></label>
                <input type="text" name="document_title" required placeholder="مثال: شهادة دكتوراه، قرار ترقية، وثيقة هوية..." class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-medium rounded-md">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ الوثيقة:</label>
                    <input type="date" name="document_date" value="<?php echo e(date('Y-m-d')); ?>" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs focus:outline-none focus:border-primary font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">ملف الوثيقة (PDF أو صورة حتى 50MB): <span class="text-rose-600">*</span></label>
                    <input type="file" name="document_file" required accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 p-1 text-xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs text-xs">
                </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
                <input type="checkbox" id="conf_check" name="is_confidential" value="1" class="rounded text-primary border-slate-300">
                <label for="conf_check" class="text-slate-700 font-medium cursor-pointer">وثيقة سرية / محمية</label>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('directUploadModal').classList.add('hidden')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <i class="fa-solid fa-cloud-arrow-up text-xs"></i> رفع وأرشفة
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal رفع إصدار أحدث v+ لوثيقة موجودة -->
<div id="upgradeVersionModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-md flex flex-col shadow-2xl rounded-lg overflow-hidden">
        <div class="bg-slate-50 border-b border-slate-200 px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs text-slate-800 flex items-center gap-2">
                <i class="fa-solid fa-code-branch text-primary"></i> ترقية إصدار الوثيقة الأرشيفية
            </span>
            <button onclick="document.getElementById('upgradeVersionModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form id="form-upgrade-version" method="POST" action="" enctype="multipart/form-data" class="p-4 text-xs space-y-3">
            <?php echo csrf_field(); ?>
            <div class="bg-slate-50 border border-slate-200 rounded-md p-2.5 text-slate-800">
                <div class="font-bold text-xs mb-0.5 text-primary" id="upgrade_doc_title"></div>
                <div class="text-[11px] text-slate-600" id="upgrade_doc_meta"></div>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">الملف الإلكتروني المحدث (PDF أو صورة حتى 50MB): <span class="text-rose-600">*</span></label>
                <input type="file" name="document_file" required accept="application/pdf,image/*" class="w-full bg-slate-50 border border-slate-300 p-1 text-xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded-md file:text-xs text-xs">
            </div>
            <p class="text-[11px] text-slate-500 leading-relaxed">
                <i class="fa-solid fa-shield-halved text-emerald-600"></i> سيتم أرشفة النسخة السابقة تلقائياً وتعيين الملف الجديد كإصدار حالي مع حساب بصمة رقمية SHA-256 جديدة.
            </p>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('upgradeVersionModal').classList.add('hidden')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold flex items-center gap-1.5 cursor-pointer shadow-xs">
                    <i class="fa-solid fa-upload text-xs"></i> تأكيد الترقية
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal استعراض وإدارة كافة إصدارات الوثيقة -->
<div id="manageVersionsModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-2xl flex flex-col shadow-2xl rounded-lg overflow-hidden max-h-[85vh]">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs flex items-center gap-2">
                <i class="fa-solid fa-layer-group text-gold"></i>
                <span id="versions_modal_title">سجل إصدارات الوثيقة</span>
            </span>
            <button type="button" onclick="document.getElementById('manageVersionsModal').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold text-base cursor-pointer">&times;</button>
        </div>
        <div class="p-4 overflow-y-auto space-y-3 text-xs">
            <div class="bg-slate-50 border border-slate-200 rounded p-2.5 text-slate-700 font-medium" id="versions_modal_meta"></div>
            <div class="overflow-x-auto border border-slate-200 rounded">
                <table class="w-full text-right text-xs">
                    <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                        <tr>
                            <th class="p-2 text-center">الإصدار</th>
                            <th class="p-2">اسم الملف</th>
                            <th class="p-2 text-center">الحجم</th>
                            <th class="p-2 text-center">التاريخ</th>
                            <th class="p-2 text-center">الحالة</th>
                            <th class="p-2 text-center">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody id="versions_modal_tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if($canManageArchive): ?>
<!-- Modal تعديل البيانات الوصفية والربط للوثيقة -->
<div id="archiveEditMetaModal" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-xs flex items-center justify-center p-2.5 sm:p-4 select-none">
    <div class="bg-white border border-slate-200 w-full max-w-md max-h-[90vh] flex flex-col shadow-2xl rounded-lg overflow-hidden">
        <div class="bg-slate-900 text-white px-4 py-2.5 flex items-center justify-between shrink-0">
            <span class="font-bold text-xs flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-gold"></i> تعديل البيانات الوصفية للوثيقة
            </span>
            <button type="button" onclick="document.getElementById('archiveEditMetaModal').classList.add('hidden')" class="text-slate-400 hover:text-white font-bold text-base cursor-pointer">&times;</button>
        </div>
        <form id="form-archive-edit-meta" method="POST" action="" class="p-4 text-xs space-y-3 overflow-y-auto flex-1">
            <?php echo csrf_field(); ?>
            <?php echo method_field('PUT'); ?>
            <div>
                <label class="block font-bold mb-1 text-slate-700">تصنيف الوثيقة: <span class="text-rose-600">*</span></label>
                <select name="document_type_id" id="arch_meta_type_id" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs font-medium rounded-md">
                    <?php $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($dt->document_type_id); ?>"><?php echo e($dt->type_name_ar); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div>
                <label class="block font-bold mb-1 text-slate-700">عنوان الوثيقة: <span class="text-rose-600">*</span></label>
                <input type="text" name="document_title" id="arch_meta_title" required class="w-full bg-slate-50 border border-slate-300 p-2 text-xs font-bold rounded-md">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold mb-1 text-slate-700">رقم القيد / الربط الآلي:</label>
                    <input type="text" name="auto_link_number" id="arch_meta_link_num" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs font-mono rounded-md">
                </div>
                <div>
                    <label class="block font-bold mb-1 text-slate-700">تاريخ الوثيقة:</label>
                    <input type="date" name="document_date" id="arch_meta_date" class="w-full bg-slate-50 border border-slate-300 p-2 text-xs font-mono rounded-md">
                </div>
            </div>
            <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                <input type="checkbox" name="is_confidential" id="arch_meta_confidential" value="1" class="rounded text-primary">
                <span>وثيقة سرية / محمية</span>
            </label>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="document.getElementById('archiveEditMetaModal').classList.add('hidden')" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-md font-bold border border-slate-300 cursor-pointer">إلغاء</button>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white px-4 py-1.5 rounded-md font-bold cursor-pointer">حفظ التعديلات</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    const archiveCanManage = <?php echo json_encode($canManageArchive, 15, 512) ?>;
    const archiveCanDelete = <?php echo json_encode($canDeleteArchive, 15, 512) ?>;
    const archiveCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    window.initArchiveScrollIndicator = function () {
        const scrollContainer = document.getElementById('archive-scroll-container');
        const scrollIndicator = document.getElementById('scroll-down-indicator');
        if (!scrollIndicator || !scrollContainer) return;

        const update = function () {
            const canScroll = scrollContainer.scrollHeight > scrollContainer.clientHeight + 10;
            const isNearBottom = (scrollContainer.scrollTop + scrollContainer.clientHeight) >= (scrollContainer.scrollHeight - 25);
            scrollIndicator.classList.toggle('hidden', !(canScroll && !isNearBottom));
        };

        if (scrollContainer.dataset.scrollBound !== '1') {
            scrollContainer.dataset.scrollBound = '1';
            scrollContainer.addEventListener('scroll', update);
        }
        setTimeout(update, 150);
    };

    window.scrollArchiveDown = function () {
        const scrollContainer = document.getElementById('archive-scroll-container');
        if (!scrollContainer) return;
        scrollContainer.scrollBy({ top: 220, behavior: 'smooth' });
    };

    window.openArchiveEditMetaModal = function (btn) {
        const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
        document.getElementById('form-archive-edit-meta').action = btn.getAttribute('data-update-url') || '';
        document.getElementById('arch_meta_type_id').value = doc.document_type_id || '';
        document.getElementById('arch_meta_title').value = doc.document_title || '';
        document.getElementById('arch_meta_link_num').value = doc.auto_link_number || '';
        document.getElementById('arch_meta_date').value = doc.document_date ? String(doc.document_date).substring(0, 10) : '';
        document.getElementById('arch_meta_confidential').checked = Boolean(doc.is_confidential);
        document.getElementById('archiveEditMetaModal').classList.remove('hidden');
    };

    window.upgradeDocVersion = function (btnOrDoc) {
        const isEl = btnOrDoc instanceof HTMLElement;
        const doc = isEl ? JSON.parse(btnOrDoc.getAttribute('data-doc') || '{}') : btnOrDoc;
        const upgradeUrl = isEl ? btnOrDoc.getAttribute('data-upgrade-url') : '';
        if (upgradeUrl) {
            document.getElementById('form-upgrade-version').action = upgradeUrl;
        }
        document.getElementById('upgrade_doc_title').innerText = doc.document_title || 'وثيقة';
        const empName = doc.employee ? doc.employee.full_name_ar : 'سجل عام';
        document.getElementById('upgrade_doc_meta').innerText = 'الكادر: ' + empName + ' | عدد الإصدارات المسجلة: ' + (doc.versions ? doc.versions.length : 1);
        document.getElementById('upgradeVersionModal').classList.remove('hidden');
    };

    window.openVersionsModal = function (btn) {
        const doc = JSON.parse(btn.getAttribute('data-doc') || '{}');
        const versions = Array.isArray(doc.versions) ? doc.versions : [];
        const empName = doc.employee ? doc.employee.full_name_ar : 'سجل عام';

        document.getElementById('versions_modal_title').textContent = 'سجل إصدارات: ' + (doc.document_title || 'وثيقة');
        document.getElementById('versions_modal_meta').textContent = 'الكادر: ' + empName + ' | إجمالي الإصدارات: ' + versions.length;

        const tbody = document.getElementById('versions_modal_tbody');
        tbody.innerHTML = '';

        versions.forEach(function (v) {
            const tr = document.createElement('tr');
            tr.className = 'hover:bg-slate-50';
            const vid = v.document_version_id;
            const sizeKb = v.file_size_bytes ? Math.max(1, Math.round(v.file_size_bytes / 1024)) + ' KB' : '—';
            const uploadedAt = v.uploaded_at ? String(v.uploaded_at).substring(0, 10) : '—';

            let actionsHtml = ''
                + '<a href="/archive/preview/' + encodeURIComponent(vid) + '" target="_blank" class="px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 hover:text-primary font-bold" title="معاينة"><i class="fa-regular fa-eye"></i></a> '
                + '<a href="/archive/download/' + encodeURIComponent(vid) + '" class="px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 hover:text-primary font-bold" title="تنزيل"><i class="fa-solid fa-download"></i></a> ';

            if (archiveCanManage && !v.is_current) {
                actionsHtml += '<form method="POST" action="/archive/' + encodeURIComponent(doc.document_id) + '/versions/' + encodeURIComponent(vid) + '/activate" class="inline">'
                    + '<input type="hidden" name="_token" value="' + archiveCsrfToken + '">'
                    + '<button type="submit" class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100 font-bold cursor-pointer">اعتماد كحالي</button>'
                    + '</form> ';
            }

            if (archiveCanDelete && versions.length > 1) {
                actionsHtml += '<form method="POST" action="/archive/' + encodeURIComponent(doc.document_id) + '/versions/' + encodeURIComponent(vid) + '" onsubmit="return confirm(\'حذف هذا الإصدار نهائياً؟\')" class="inline">'
                    + '<input type="hidden" name="_token" value="' + archiveCsrfToken + '">'
                    + '<input type="hidden" name="_method" value="DELETE">'
                    + '<button type="submit" class="px-1.5 py-0.5 rounded border border-rose-200 text-rose-600 hover:bg-rose-50 cursor-pointer" title="حذف الإصدار"><i class="fa-solid fa-trash-can"></i></button>'
                    + '</form>';
            }

            tr.innerHTML = ''
                + '<td class="p-2 text-center font-mono font-bold text-primary">v' + (v.version_number || 1) + '</td>'
                + '<td class="p-2 font-mono text-slate-700 max-w-[180px] truncate"></td>'
                + '<td class="p-2 text-center font-mono text-slate-600">' + sizeKb + '</td>'
                + '<td class="p-2 text-center font-mono text-slate-600">' + uploadedAt + '</td>'
                + '<td class="p-2 text-center">' + (v.is_current ? '<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold">الحالي</span>' : '<span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600">سابق</span>') + '</td>'
                + '<td class="p-2 text-center whitespace-nowrap">' + actionsHtml + '</td>';

            tr.children[1].textContent = v.original_file_name || '—';
            tbody.appendChild(tr);
        });

        document.getElementById('manageVersionsModal').classList.remove('hidden');
    };

    if (!window.__archiveResizeBound) {
        window.__archiveResizeBound = true;
        window.addEventListener('resize', function () {
            if (typeof window.initArchiveScrollIndicator === 'function') {
                window.initArchiveScrollIndicator();
            }
        });
    }

    window.initArchiveScrollIndicator();
})();

    var archiveEmpSearchTimer = null;
    var archiveEmpSearchAbort = null;

    function debouncedArchiveEmpSearch(input) {
        const hiddenId = document.getElementById('archive_upload_employee_id');
        if (hiddenId) hiddenId.value = '';
        clearTimeout(archiveEmpSearchTimer);
        const q = (input?.value || '').trim();
        const resultsEl = document.getElementById('archive-emp-search-results');
        if (!resultsEl) return;
        if (q === '') {
            resultsEl.classList.add('hidden');
            resultsEl.innerHTML = '';
            return;
        }
        archiveEmpSearchTimer = setTimeout(async () => {
            if (archiveEmpSearchAbort) archiveEmpSearchAbort.abort();
            archiveEmpSearchAbort = new AbortController();
            try {
                const url = new URL(input.dataset.searchUrl, window.location.origin);
                url.searchParams.set('q', q);
                const res = await fetch(url.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    signal: archiveEmpSearchAbort.signal,
                });
                if (!res.ok) return;
                const items = await res.json();
                resultsEl.innerHTML = '';
                if (!Array.isArray(items) || items.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'px-3 py-2 text-xs text-slate-400 text-center';
                    empty.textContent = 'لا توجد نتائج مطابقة';
                    resultsEl.appendChild(empty);
                } else {
                    items.forEach(emp => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'w-full text-right px-3 py-2 text-xs hover:bg-primary/5 transition flex items-center justify-between gap-2 cursor-pointer';
                        const nameSpan = document.createElement('span');
                        nameSpan.className = 'font-bold text-slate-800';
                        nameSpan.textContent = emp.full_name_ar || '';
                        const numSpan = document.createElement('span');
                        numSpan.className = 'text-[10.5px] font-mono text-slate-400 shrink-0';
                        numSpan.textContent = emp.employee_number || '';
                        btn.appendChild(nameSpan);
                        btn.appendChild(numSpan);
                        btn.addEventListener('click', () => {
                            if (hiddenId) hiddenId.value = emp.employee_id;
                            input.value = emp.full_name_ar + (emp.employee_number ? ' (' + emp.employee_number + ')' : '');
                            document.getElementById('archive-upload-emp-error')?.classList.add('hidden');
                            resultsEl.classList.add('hidden');
                        });
                        resultsEl.appendChild(btn);
                    });
                }
                resultsEl.classList.remove('hidden');
            } catch (e) {
                if (e.name !== 'AbortError') resultsEl.classList.add('hidden');
            }
        }, 200);
    }

    function validateArchiveUploadEmp() {
        const hiddenId = document.getElementById('archive_upload_employee_id');
        const errEl = document.getElementById('archive-upload-emp-error');
        if (!hiddenId || !hiddenId.value) {
            if (errEl) errEl.classList.remove('hidden');
            document.getElementById('archive-emp-search-input')?.focus();
            return false;
        }
        return true;
    }

    document.addEventListener('click', (e) => {
        const picker = document.getElementById('archive-upload-emp-picker');
        const resultsEl = document.getElementById('archive-emp-search-results');
        if (picker && resultsEl && !picker.contains(e.target)) {
            resultsEl.classList.add('hidden');
        }
    });
</script>
</div>
<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<?php echo $__env->make('archive.partials._workspace_scripts', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/archive/index.blade.php ENDPATH**/ ?>