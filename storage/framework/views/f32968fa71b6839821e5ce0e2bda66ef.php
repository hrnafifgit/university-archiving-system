<?php
    $tabs = [
        [
            'key' => 'individual',
            'label' => 'بيان الحالة',
            'icon' => 'fa-id-card',
            'icon_mobile_only' => true,
            'url' => route('reports.index', ['type' => 'individual']),
            'title' => 'بيان الحالة الفردية للكادر التدريسي',
        ],
        [
            'key' => 'roster_19',
            'label' => 'كشف الكادر الشامل',
            'icon' => 'fa-table-list',
            'icon_mobile_only' => true,
            'url' => route('reports.index', ['type' => 'roster_19']),
            'title' => 'كشف الكادر الشامل المفلتر',
        ],
        [
            'key' => 'custom_builder',
            'label' => 'تقرير مخصص',
            'icon' => 'fa-sliders',
            'icon_mobile_only' => true,
            'url' => route('reports.index', ['type' => 'custom_builder']),
            'title' => 'تقرير مخصص حسب اختيار الأعمدة',
        ],
        [
            'key' => 'matrices',
            'label' => 'تقارير الإحصائيات',
            'icon' => 'fa-chart-column',
            'icon_mobile_only' => true,
            'url' => route('reports.index', ['type' => 'matrices', 'matrix' => 'eh2']),
            'title' => 'تقارير الإحصائيات والمصفوفات البيانية',
        ],
        [
            'key' => 'decisions',
            'label' => 'تقرير القرارات',
            'icon' => 'fa-gavel',
            'icon_mobile_only' => false,
            'url' => route('reports.decisions'),
            'title' => 'تقرير القرارات الإدارية حسب السنة والنوع',
        ],
        [
            'key' => 'contractors',
            'label' => 'تقرير المتعاقدين',
            'icon' => 'fa-file-signature',
            'icon_mobile_only' => false,
            'url' => route('reports.contractors'),
            'title' => 'تقرير عقود المتعاقدين بالساعة وحالاتها',
        ],
    ];

    $xlsxUrl = null;
    $csvUrl = null;
    $currentMatrix = $matrixCode ?? 'eh2';

    if ($activeTab === 'matrices' && $currentMatrix !== 'star1') {
        $xlsxUrl = route('reports.matrix.export', array_merge(['matrix' => $currentMatrix, 'format' => 'xlsx'], request()->except('matrix', 'format')));
        $csvUrl = route('reports.matrix.export', array_merge(['matrix' => $currentMatrix, 'format' => 'csv'], request()->except('matrix', 'format')));
    } elseif (in_array($activeTab, ['roster_19', 'custom_builder'], true)) {
        $xlsxUrl = route('reports.export', array_merge(request()->query(), ['format' => 'xlsx']));
        $csvUrl = route('reports.export', array_merge(request()->query(), ['format' => 'csv']));
    } elseif ($activeTab === 'decisions') {
        $xlsxUrl = route('reports.decisions', array_merge(request()->query(), ['format' => 'xlsx']));
        $csvUrl = route('reports.decisions', array_merge(request()->query(), ['format' => 'csv']));
    } elseif ($activeTab === 'contractors') {
        $xlsxUrl = route('reports.contractors', array_merge(request()->query(), ['format' => 'xlsx']));
        $csvUrl = route('reports.contractors', array_merge(request()->query(), ['format' => 'csv']));
    }
?>

<div class="bg-white border border-slate-300 p-2 sm:p-1.5 sm:px-2.5 flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center justify-between gap-2 shadow-xs shrink-0 rounded-md sm:rounded-xs select-none print:hidden w-full max-w-full">
    <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-1.5 sm:gap-1 text-xs w-full sm:w-auto">
        <?php $__currentLoopData = $tabs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tab): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php $isActive = $activeTab === $tab['key']; ?>
            <a href="<?php echo e($tab['url']); ?>"
               data-report-tab
               class="px-2.5 py-1.5 sm:py-0.5 rounded text-xs font-bold transition flex items-center justify-center sm:justify-start gap-1.5 text-center <?php echo e($isActive ? 'bg-primary text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'); ?>"
               title="<?php echo e($tab['title']); ?>">
                <i class="fa-solid <?php echo e($tab['icon']); ?> text-[10px] <?php echo e($tab['icon_mobile_only'] ? 'sm:hidden' : ''); ?>"></i>
                <span><?php echo e($tab['label']); ?></span>
            </a>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </div>

    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-1.5 text-xs shrink-0 pt-1 sm:pt-0 border-t border-slate-100 sm:border-t-0">
        <?php if($xlsxUrl && $csvUrl): ?>
            <div class="inline-flex items-center rounded overflow-hidden shadow-2xs border border-emerald-800">
                <a href="<?php echo e($xlsxUrl); ?>"
                   class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold px-2.5 py-1 sm:py-0.5 text-xs transition flex items-center gap-1 cursor-pointer">
                    <i class="fa-solid fa-file-excel text-emerald-200 text-[10px]"></i> Excel (.xlsx)
                </a>
                <a href="<?php echo e($csvUrl); ?>"
                   class="bg-emerald-800 hover:bg-emerald-900 text-emerald-100 font-bold px-2 py-1 sm:py-0.5 text-[11px] border-r border-emerald-600 transition cursor-pointer" title="CSV UTF-8">
                    CSV
                </a>
            </div>
        <?php endif; ?>

        <button type="button" onclick="window.print()"
                class="bg-primary hover:bg-primary-dark text-white font-bold px-3 py-1 sm:py-0.5 rounded text-xs transition flex items-center gap-1.5 shadow-2xs cursor-pointer border border-primary-dark mr-auto sm:mr-0">
            <i class="fa-solid fa-print text-gold text-xs"></i>
            <span>طباعة رسمية</span>
        </button>
    </div>
</div>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views/reports/partials/_tabs_bar.blade.php ENDPATH**/ ?>