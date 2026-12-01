<?php $__env->startSection('title', 'جامعة إب - مستكشف وتوثيق API v1 (OpenAPI 3.1)'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $endpoints = [];
    $tags = [];
    foreach ($spec['paths'] as $path => $methods) {
        foreach ($methods as $httpMethod => $op) {
            $tag = $op['tags'][0] ?? 'General';
            $tags[$tag] = true;
            $endpoints[] = [
                'path' => $path,
                'method' => strtoupper($httpMethod),
                'tag' => $tag,
                'op' => $op,
            ];
        }
    }
    $uniqueTags = array_keys($tags);
?>
<div class="flex-1 flex flex-col gap-2 pb-4 lg:min-h-0 overflow-y-auto">

    
    <div class="bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-2 shrink-0 select-none">
        <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-code text-primary"></i>
            <span>مستكشف وتوثيق واجهة التكامل البرمجي (REST API v1)</span>
        </span>

        <div class="flex flex-wrap items-center gap-1.5 text-xs">
            <a href="<?php echo e(route('api.v1.openapi')); ?>" target="_blank"
               class="px-3 py-1 rounded-md bg-slate-900 hover:bg-slate-800 text-white font-mono font-bold inline-flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-code"></i> OpenAPI JSON
            </a>
            <a href="<?php echo e(route('account.show')); ?>"
               class="px-3 py-1 rounded-md bg-primary hover:bg-primary-dark text-white font-bold transition inline-flex items-center gap-1.5">
                <i class="fa-solid fa-key"></i> إصدار رمز
            </a>
        </div>
    </div>

    
    <div class="bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-2 shrink-0 text-xs select-none">
        <div class="relative w-full md:w-64 shrink-0">
            <input type="search"
                   id="api-docs-search"
                   oninput="filterApiEndpoints()"
                   placeholder="بحث في المسارات..."
                   class="w-full bg-slate-50 border border-slate-300 rounded-md pr-8 pl-3 py-1.5 text-xs focus:outline-none focus:border-primary focus:bg-white">
            <i class="fa-solid fa-magnifying-glass absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs pointer-events-none"></i>
        </div>

        <div class="flex flex-wrap items-center gap-1" id="api-docs-tags">
            <button type="button" data-tag="all" onclick="selectApiTag('all', this)"
                    class="api-tag-btn px-2.5 py-1 rounded-md font-bold text-[11px] bg-primary text-white cursor-pointer transition">
                الكل
            </button>
            <?php $__currentLoopData = $uniqueTags; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $tag): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <button type="button" data-tag="<?php echo e($tag); ?>" onclick="selectApiTag('<?php echo e($tag); ?>', this)"
                        class="api-tag-btn px-2.5 py-1 rounded-md font-bold text-[11px] bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 font-mono cursor-pointer transition">
                    <?php echo e($tag); ?>

                </button>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </div>

    
    <div id="api-docs-list" class="space-y-2">
        <?php $__currentLoopData = $endpoints; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $ep): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <?php
                $upper = $ep['method'];
                $path = $ep['path'];
                $op = $ep['op'];
                $isProtected = !empty($op['security']);
                $badgeClass = match ($upper) {
                    'POST' => 'bg-emerald-50 text-emerald-800 border-emerald-300',
                    'DELETE' => 'bg-rose-50 text-rose-800 border-rose-300',
                    'PUT', 'PATCH' => 'bg-amber-50 text-amber-800 border-amber-300',
                    default => 'bg-sky-50 text-sky-800 border-sky-300',
                };
                $fullUrl = url('/api/v1' . $path);
                $authHeader = $isProtected ? '-H "Authorization: Bearer YOUR_TOKEN" ' : '';
                $curlSnippet = $upper === 'GET'
                    ? "curl {$authHeader}-H \"Accept: application/json\" \"{$fullUrl}\""
                    : "curl -X {$upper} {$authHeader}-H \"Accept: application/json\" \"{$fullUrl}\"";
            ?>
            <div class="api-endpoint-card bg-white border border-slate-200 rounded-lg p-3 shadow-2xs space-y-1.5 text-xs"
                 data-tag="<?php echo e($ep['tag']); ?>"
                 data-search="<?php echo e(mb_strtolower($upper . ' /api/v1' . $path . ' ' . ($op['summary'] ?? '') . ' ' . $ep['tag'])); ?>">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2 min-w-0">
                        <span class="px-2 py-0.5 rounded border font-mono font-black text-[11px] min-w-[52px] text-center <?php echo e($badgeClass); ?>"><?php echo e($upper); ?></span>
                        <code class="font-mono font-bold text-slate-900 break-all" dir="ltr">/api/v1<?php echo e($path); ?></code>
                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-mono font-bold"><?php echo e($ep['tag']); ?></span>
                    </div>
                    <button type="button"
                            onclick="copyCurlSnippet(this)"
                            data-cmd="<?php echo e($curlSnippet); ?>"
                            class="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] cursor-pointer shrink-0 inline-flex items-center gap-1 transition">
                        <i class="fa-regular fa-copy text-[10px]"></i>
                        <span>نسخ cURL</span>
                    </button>
                </div>

                <p class="text-slate-700 font-medium"><?php echo e($op['summary'] ?? ''); ?></p>

                <?php if(!empty($op['parameters']) || !empty($op['requestBody'])): ?>
                    <details class="text-[11px]">
                        <summary class="text-primary font-bold cursor-pointer select-none">Schema</summary>
                        <pre class="mt-1.5 p-2.5 bg-slate-900 text-slate-100 rounded-md overflow-x-auto font-mono text-[10.5px] leading-relaxed text-left" dir="ltr"><?php echo e(json_encode(array_filter(['parameters' => $op['parameters'] ?? null, 'requestBody' => $op['requestBody'] ?? null]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre>
                    </details>
                <?php endif; ?>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

        <div id="api-docs-empty" class="hidden bg-white border border-slate-200 rounded-lg p-6 text-center text-xs text-slate-400">
            لا توجد مسارات مطابقة.
        </div>
    </div>

</div>

<script>
let activeApiTag = 'all';

function selectApiTag(tag, btn) {
    activeApiTag = tag;
    document.querySelectorAll('#api-docs-tags .api-tag-btn').forEach((el) => {
        const isActive = el === btn;
        el.classList.toggle('bg-primary', isActive);
        el.classList.toggle('text-white', isActive);
        el.classList.toggle('bg-slate-100', !isActive);
        el.classList.toggle('text-slate-700', !isActive);
        el.classList.toggle('border', !isActive);
        el.classList.toggle('border-slate-200', !isActive);
    });
    filterApiEndpoints();
}

function filterApiEndpoints() {
    const q = (document.getElementById('api-docs-search')?.value || '').trim().toLowerCase();
    const cards = document.querySelectorAll('#api-docs-list .api-endpoint-card');
    let visibleCount = 0;

    cards.forEach((card) => {
        const cardTag = card.getAttribute('data-tag') || '';
        const haystack = card.getAttribute('data-search') || '';
        const matchesTag = activeApiTag === 'all' || cardTag === activeApiTag;
        const matchesText = q === '' || haystack.includes(q);
        const show = matchesTag && matchesText;
        card.classList.toggle('hidden', !show);
        if (show) visibleCount++;
    });

    const emptyBox = document.getElementById('api-docs-empty');
    if (emptyBox) emptyBox.classList.toggle('hidden', visibleCount > 0);
}

function copyCurlSnippet(btn) {
    const cmd = btn.getAttribute('data-cmd') || '';
    if (!navigator.clipboard || !cmd) return;
    navigator.clipboard.writeText(cmd);
    const label = btn.querySelector('span');
    if (label) label.textContent = 'تم النسخ ✓';
    setTimeout(() => {
        if (label) label.textContent = 'نسخ cURL';
    }, 1500);
}
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH E:\archive\university-archiving-system\uas_backend\resources\views\developer\api_docs.blade.php ENDPATH**/ ?>