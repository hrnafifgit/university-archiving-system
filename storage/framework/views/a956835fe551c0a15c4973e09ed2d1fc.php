<?php $__env->startSection('title', 'جامعة إب - النسخ الاحتياطي وسلامة الأرشيف'); ?>

<?php $__env->startSection('content'); ?>
<div class="flex-1 flex flex-col gap-2.5 lg:min-h-0 overflow-y-auto pb-4">

    
    <div class="bg-white border border-slate-200 p-2 px-3 rounded-lg shadow-xs flex flex-wrap items-center justify-between gap-2 shrink-0 select-none">
        <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-database text-primary"></i>
            <span>النسخ الاحتياطي وسلامة الأرشيف</span>
        </span>

        <div class="flex flex-wrap items-center gap-1.5 shrink-0 text-xs">
            <a href="<?php echo e(route('maintenance.system.index')); ?>"
               class="bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold px-3 py-1 rounded-md inline-flex items-center gap-1.5 transition">
                <i class="fa-solid fa-heart-pulse text-primary"></i>
                <span>صحة النظام</span>
            </a>

            <form method="POST" action="<?php echo e(route('maintenance.archive.verify')); ?>" class="inline">
                <?php echo csrf_field(); ?>
                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white font-bold px-3 py-1 rounded-md inline-flex items-center gap-1.5 cursor-pointer transition">
                    <i class="fa-solid fa-fingerprint"></i>
                    <span>فحص السلامة</span>
                </button>
            </form>

            <form method="POST" action="<?php echo e(route('maintenance.backups.store')); ?>" class="flex items-center gap-2 bg-slate-50 border border-slate-200 rounded-md px-2.5 py-0.5">
                <?php echo csrf_field(); ?>
                <label class="inline-flex items-center gap-1.5 font-bold text-slate-700 cursor-pointer">
                    <input type="checkbox" name="include_archives" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary">
                    <span>تضمين الأرشيف</span>
                </label>
                <button type="submit" class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1 rounded text-xs inline-flex items-center gap-1.5 cursor-pointer transition">
                    <i class="fa-solid fa-cloud-arrow-down"></i>
                    <span>نسخ احتياطي</span>
                </button>
            </form>
        </div>
    </div>

    
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs p-3 shrink-0">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                <i class="fa-solid fa-shield-halved text-primary"></i>
                <span>فحص بصمات SHA-256</span>
            </span>
            <div class="flex items-center gap-2">
                <?php if(!empty($integrityReport)): ?>
                    <span class="px-2 py-0.5 rounded text-[11px] font-bold <?php echo e(($integrityReport['issues_count'] ?? 0) === 0 ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200 font-mono'); ?>">
                        <?php echo e(($integrityReport['issues_count'] ?? 0) === 0 ? 'سليم' : $integrityReport['issues_count'] . ' ملاحظة'); ?>

                    </span>
                <?php endif; ?>
                <?php if(!empty($integrityReport['checked_at'])): ?>
                    <span class="text-[11px] font-mono text-slate-500" dir="ltr">
                        <?php echo e(\Carbon\Carbon::parse($integrityReport['checked_at'])->format('Y-m-d H:i')); ?>

                    </span>
                <?php endif; ?>
            </div>
        </div>

        <?php if(!empty($integrityReport)): ?>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                <div class="bg-white border border-slate-200 rounded-md p-2.5 px-3">
                    <div class="text-slate-500 text-[11px]">الإصدارات</div>
                    <div class="font-mono font-black text-base text-slate-900"><?php echo e(number_format($integrityReport['total_versions'])); ?></div>
                </div>
                <div class="bg-white border border-slate-200 rounded-md p-2.5 px-3">
                    <div class="text-slate-500 text-[11px] flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-primary inline-block"></span> سليمة
                    </div>
                    <div class="font-mono font-black text-base text-primary"><?php echo e(number_format($integrityReport['healthy_count'])); ?></div>
                </div>
                <div class="bg-white border border-slate-200 rounded-md p-2.5 px-3">
                    <div class="text-slate-500 text-[11px] flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full <?php echo e(($integrityReport['missing_count'] ?? 0) > 0 ? 'bg-amber-500' : 'bg-slate-300'); ?> inline-block"></span> مفقودة
                    </div>
                    <div class="font-mono font-black text-base <?php echo e(($integrityReport['missing_count'] ?? 0) > 0 ? 'text-amber-700' : 'text-slate-400'); ?>"><?php echo e(number_format($integrityReport['missing_count'])); ?></div>
                </div>
                <div class="bg-white border border-slate-200 rounded-md p-2.5 px-3">
                    <div class="text-slate-500 text-[11px] flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full <?php echo e(($integrityReport['mismatch_count'] ?? 0) > 0 ? 'bg-rose-500' : 'bg-slate-300'); ?> inline-block"></span> تضارب SHA-256
                    </div>
                    <div class="font-mono font-black text-base <?php echo e(($integrityReport['mismatch_count'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-400'); ?>"><?php echo e(number_format($integrityReport['mismatch_count'])); ?></div>
                </div>
            </div>

            <?php if(($integrityReport['issues_count'] ?? 0) > 0): ?>
                <div class="md:hidden space-y-2 mt-2">
                    <?php $__currentLoopData = $integrityReport['missing_files'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $miss): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="border border-amber-200 bg-amber-50/40 rounded p-2 text-xs space-y-0.5">
                            <div class="font-bold text-amber-800">مفقود: <?php echo e($miss['document_title']); ?></div>
                            <div class="text-[11px] text-slate-700"><?php echo e($miss['employee_name']); ?></div>
                            <div class="font-mono text-[10.5px] text-slate-500 break-all" dir="ltr"><?php echo e($miss['storage_key'] ?? $miss['file_name']); ?></div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    <?php $__currentLoopData = $integrityReport['checksum_mismatches'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bad): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="border border-rose-200 bg-rose-50/40 rounded p-2 text-xs space-y-0.5">
                            <div class="font-bold text-rose-800">تضارب: <?php echo e($bad['document_title']); ?></div>
                            <div class="text-[11px] text-slate-700"><?php echo e($bad['employee_name']); ?></div>
                            <div class="font-mono text-[10.5px] text-rose-700 break-all" dir="ltr"><?php echo e($bad['file_name']); ?></div>
                        </div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>

                <div class="hidden md:block overflow-x-auto border border-slate-200 rounded mt-2 max-h-48">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px] sticky top-0">
                            <tr>
                                <th class="p-2 w-32">الحالة</th>
                                <th class="p-2">الوثيقة</th>
                                <th class="p-2">الكادر</th>
                                <th class="p-2">الملف</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php $__currentLoopData = $integrityReport['missing_files'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $miss): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr class="bg-amber-50/30">
                                    <td class="p-2 font-bold text-amber-800">ملف مفقود</td>
                                    <td class="p-2 font-bold text-slate-900"><?php echo e($miss['document_title']); ?></td>
                                    <td class="p-2 text-slate-700"><?php echo e($miss['employee_name']); ?></td>
                                    <td class="p-2 font-mono text-[11px] text-slate-600 text-left" dir="ltr"><?php echo e($miss['storage_key'] ?? $miss['file_name']); ?></td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            <?php $__currentLoopData = $integrityReport['checksum_mismatches'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bad): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr class="bg-rose-50/40">
                                    <td class="p-2 font-bold text-rose-800">تضارب SHA-256</td>
                                    <td class="p-2 font-bold text-slate-900"><?php echo e($bad['document_title']); ?></td>
                                    <td class="p-2 text-slate-700"><?php echo e($bad['employee_name']); ?></td>
                                    <td class="p-2 font-mono text-[11px] text-rose-700 text-left" dir="ltr"><?php echo e($bad['file_name']); ?></td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <div class="text-xs text-slate-500">لم يتم تشغيل الفحص بعد.</div>
        <?php endif; ?>
    </div>

    
    <div class="bg-white border border-slate-200 rounded-lg shadow-xs overflow-hidden flex-1 flex flex-col min-h-[220px]">
        <div class="bg-slate-50 border-b border-slate-200 px-3 py-2 flex items-center justify-between text-xs shrink-0">
            <span class="font-bold text-slate-800">النسخ المحفوظة (<?php echo e(count($backups)); ?>)</span>
        </div>

        <div class="md:hidden divide-y divide-slate-200">
            <?php $__empty_1 = true; $__currentLoopData = $backups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $idx => $bkp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php
                    $sizeLabel = $bkp['size_bytes'] >= 1048576
                        ? number_format($bkp['size_bytes'] / 1048576, 2) . ' MB'
                        : number_format(max(1, $bkp['size_bytes'] / 1024), 1) . ' KB';
                ?>
                <div class="p-3 space-y-2 text-xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="font-mono font-bold text-primary break-all" dir="ltr"><?php echo e($bkp['filename']); ?></div>
                        <?php if($idx === 0): ?>
                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold shrink-0">الأحدث</span>
                        <?php endif; ?>
                    </div>
                    <div class="grid grid-cols-2 gap-1.5 text-[11px] bg-slate-50 rounded p-2">
                        <div><span class="text-slate-400">الطريقة:</span> <strong class="font-mono"><?php echo e($bkp['db_dump_method']); ?></strong></div>
                        <div><span class="text-slate-400">الأرشيف:</span> <strong class="font-mono"><?php echo e(!empty($bkp['include_archives']) ? $bkp['archived_files_count'] . ' ملف' : 'قاعدة بيانات'); ?></strong></div>
                        <div><span class="text-slate-400">الحجم:</span> <strong class="font-mono" dir="ltr"><?php echo e($sizeLabel); ?></strong></div>
                        <div><span class="text-slate-400">التاريخ:</span> <strong class="font-mono" dir="ltr"><?php echo e(\Carbon\Carbon::parse($bkp['created_at'])->format('Y-m-d H:i')); ?></strong></div>
                    </div>
                    <div class="flex items-center gap-2 pt-1 border-t border-slate-100">
                        <form method="POST" action="<?php echo e(route('maintenance.backups.verify', $bkp['filename'])); ?>" class="flex-1">
                            <?php echo csrf_field(); ?>
                            <button type="submit" class="w-full py-1.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100 font-bold text-[11px] cursor-pointer">
                                <i class="fa-solid fa-check-double"></i> تحقق
                            </button>
                        </form>
                        <a href="<?php echo e(route('maintenance.backups.download', $bkp['filename'])); ?>" class="px-3 py-1.5 rounded bg-white border border-slate-300 text-slate-700 font-bold text-[11px]">
                            <i class="fa-solid fa-download"></i> تنزيل
                        </a>
                        <form method="POST" action="<?php echo e(route('maintenance.backups.destroy', $bkp['filename'])); ?>" onsubmit="return confirm('تأكيد حذف هذه النسخة الاحتياطية؟')" class="inline">
                            <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                            <button type="submit" class="px-2.5 py-1.5 rounded bg-rose-50 border border-rose-200 text-rose-600 text-[11px] cursor-pointer">
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                <div class="p-6 text-center text-slate-400 text-xs">لا توجد نسخ احتياطية محفوظة.</div>
            <?php endif; ?>
        </div>

        <div class="hidden md:block overflow-auto flex-1">
            <table class="w-full min-w-[780px] text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px] sticky top-0 z-10">
                    <tr>
                        <th class="p-2.5 w-10 text-center font-mono text-slate-400">#</th>
                        <th class="p-2.5">الملف</th>
                        <th class="p-2.5 text-center">الطريقة</th>
                        <th class="p-2.5 text-center">الأرشيف</th>
                        <th class="p-2.5 text-center">الحجم</th>
                        <th class="p-2.5">SHA-256</th>
                        <th class="p-2.5 text-center">التاريخ</th>
                        <th class="p-2.5 text-center w-36">إجراءات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php $__empty_1 = true; $__currentLoopData = $backups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $idx => $bkp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php
                            $sizeLabel = $bkp['size_bytes'] >= 1048576
                                ? number_format($bkp['size_bytes'] / 1048576, 2) . ' MB'
                                : number_format(max(1, $bkp['size_bytes'] / 1024), 1) . ' KB';
                        ?>
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="p-2.5 text-center font-mono text-slate-400"><?php echo e($idx + 1); ?></td>
                            <td class="p-2.5 font-mono font-bold text-primary">
                                <span dir="ltr"><?php echo e($bkp['filename']); ?></span>
                                <?php if($idx === 0): ?>
                                    <span class="mr-1 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-sans text-[10px] font-bold">الأحدث</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-2.5 text-center">
                                <span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[11px]"><?php echo e($bkp['db_dump_method']); ?></span>
                            </td>
                            <td class="p-2.5 text-center font-mono">
                                <?php echo e(!empty($bkp['include_archives']) ? $bkp['archived_files_count'] . ' ملف' : 'قاعدة بيانات'); ?>

                            </td>
                            <td class="p-2.5 text-center font-mono text-slate-700" dir="ltr"><?php echo e($sizeLabel); ?></td>
                            <td class="p-2.5 font-mono text-[11px] text-slate-500">
                                <div class="inline-flex items-center gap-1.5">
                                    <span dir="ltr" title="<?php echo e($bkp['sha256']); ?>"><?php echo e(substr((string) $bkp['sha256'], 0, 16)); ?>...</span>
                                    <?php if(!empty($bkp['sha256'])): ?>
                                        <button type="button" onclick="copyBackupSha(this, <?php echo \Illuminate\Support\Js::from((string) $bkp['sha256'])->toHtml() ?>)" class="text-slate-400 hover:text-primary px-1 cursor-pointer transition" title="نسخ">
                                            <i class="fa-regular fa-copy"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="p-2.5 text-center font-mono text-slate-600 text-[11px]" dir="ltr">
                                <?php echo e(\Carbon\Carbon::parse($bkp['created_at'])->format('Y-m-d H:i')); ?>

                            </td>
                            <td class="p-2.5 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <form method="POST" action="<?php echo e(route('maintenance.backups.verify', $bkp['filename'])); ?>" class="inline">
                                        <?php echo csrf_field(); ?>
                                        <button type="submit" class="px-2 py-1 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100 font-bold text-[11px] cursor-pointer transition">
                                            <i class="fa-solid fa-check-double"></i> تحقق
                                        </button>
                                    </form>
                                    <a href="<?php echo e(route('maintenance.backups.download', $bkp['filename'])); ?>" class="px-2 py-1 rounded bg-white border border-slate-300 text-slate-700 hover:text-primary font-bold text-[11px] transition" title="تنزيل">
                                        <i class="fa-solid fa-download"></i>
                                    </a>
                                    <form method="POST" action="<?php echo e(route('maintenance.backups.destroy', $bkp['filename'])); ?>" onsubmit="return confirm('تأكيد حذف هذه النسخة الاحتياطية؟')" class="inline">
                                        <?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?>
                                        <button type="submit" class="px-2 py-1 rounded bg-white border border-slate-300 text-slate-400 hover:text-rose-600 hover:border-rose-200 text-[11px] cursor-pointer transition" title="حذف">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="8" class="p-6 text-center text-slate-400 text-xs">لا توجد نسخ احتياطية محفوظة.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
function copyBackupSha(btn, sha) {
    if (!navigator.clipboard || !sha) return;
    navigator.clipboard.writeText(sha);
    btn.innerHTML = '<i class="fa-solid fa-check text-emerald-600"></i>';
    setTimeout(() => {
        btn.innerHTML = '<i class="fa-regular fa-copy"></i>';
    }, 1400);
}
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\maintenance\backups.blade.php ENDPATH**/ ?>