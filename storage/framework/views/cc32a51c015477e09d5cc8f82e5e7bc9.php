<?php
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

<?php if($activeTab === 'matrices' && $currentMatrix === 'star1'): ?>
    <button type="button"
            onclick="window.print()"
            title="طباعة رسمية"
            aria-label="طباعة رسمية"
            class="fixed bottom-8 left-4 z-40 w-10 h-10 rounded-full bg-primary hover:bg-primary-dark text-white flex items-center justify-center shadow-lg transition cursor-pointer border border-primary-dark print:hidden">
        <i class="fa-solid fa-print text-gold text-sm"></i>
    </button>
<?php else: ?>
<div class="bg-white border border-slate-300 p-2 sm:p-1.5 sm:px-2.5 flex items-center justify-end gap-2 shadow-xs shrink-0 rounded-md sm:rounded-xs select-none print:hidden w-full max-w-full">
    <div class="flex flex-wrap items-center justify-end gap-1.5 text-xs shrink-0">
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
<?php endif; ?>
<?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\reports\partials\_tabs_bar.blade.php ENDPATH**/ ?>