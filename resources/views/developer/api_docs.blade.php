@extends('layouts.app')

@section('title', 'جامعة إب - مستكشف وتوثيق API v1 (OpenAPI 3.1)')

@php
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
@endphp

@section('subnav_actions')
    <div class="flex flex-wrap items-center justify-between sm:justify-end gap-1.5 flex-auto min-w-0 max-w-full text-xs select-none">
        <span class="sr-only">مستكشف وتوثيق واجهة التكامل البرمجي (REST API v1)</span>

        <div class="flex items-center gap-1 flex-1 min-w-[180px] sm:flex-initial sm:min-w-0">
            <div class="relative flex-1 min-w-[120px] sm:flex-none sm:w-44 xl:w-48">
                <input type="text"
                       id="api-docs-search"
                       oninput="filterApiEndpoints()"
                       placeholder="بحث في المسارات..."
                       class="w-full bg-slate-50 border border-slate-300 rounded-md pr-2.5 pl-8 py-1 text-xs focus:outline-none focus:border-primary focus:bg-white font-medium">
                <i class="fa-solid fa-magnifying-glass absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 text-[11px] pointer-events-none"></i>
            </div>

            <button type="button" id="api-docs-filter-toggle"
                    onclick="document.getElementById('api-docs-adv-filters')?.classList.toggle('hidden')"
                    class="inline-flex items-center gap-1 px-2 py-1 rounded-md border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 text-xs font-bold cursor-pointer transition whitespace-nowrap shrink-0"
                    title="تصفية حسب التصنيف (Tag)">
                <i class="fa-solid fa-sliders text-[10.5px]"></i>
                <span>تصفية</span>
                <span id="api-docs-filter-badge" class="hidden px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-[10px]">1</span>
            </button>

            <button type="button" id="api-docs-reset-btn"
                    onclick="resetApiFilters()"
                    class="hidden px-1.5 py-1 bg-white hover:bg-slate-100 text-slate-600 text-xs font-bold rounded-md border border-slate-300 transition shrink-0 cursor-pointer"
                    title="إلغاء التصفية">
                <i class="fa-solid fa-rotate-left text-[10.5px]"></i>
            </button>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
            <a href="{{ route('api.v1.openapi') }}" target="_blank"
               class="px-2.5 py-1 rounded-md bg-slate-900 hover:bg-slate-800 text-white font-mono font-bold inline-flex items-center gap-1 transition whitespace-nowrap">
                <i class="fa-solid fa-file-code text-[11px]"></i> OpenAPI JSON
            </a>
            <a href="{{ route('account.show') }}"
               class="px-2.5 py-1 rounded-md bg-primary hover:bg-primary-dark text-white font-bold transition inline-flex items-center gap-1 whitespace-nowrap">
                <i class="fa-solid fa-key text-[11px]"></i> إصدار رمز
            </a>
        </div>
    </div>
@endsection

@section('content')
<div class="flex-1 flex flex-col gap-2 pb-4 lg:min-h-0 overflow-y-auto">

    {{-- لوحة التصفية بالتصنيفات (Tags) القابلة للطي --}}
    <div id="api-docs-adv-filters" class="hidden bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-2xs shrink-0 text-xs select-none">
        <div class="flex flex-wrap items-center gap-1.5" id="api-docs-tags">
            <span class="text-[10.5px] font-bold text-slate-500 ml-1">التصنيف:</span>
            <button type="button" data-tag="all" onclick="selectApiTag('all', this)"
                    class="api-tag-btn px-2.5 py-1 rounded-md font-bold text-[11px] bg-primary text-white cursor-pointer transition">
                الكل
            </button>
            @foreach($uniqueTags as $tag)
                <button type="button" data-tag="{{ $tag }}" onclick="selectApiTag('{{ $tag }}', this)"
                        class="api-tag-btn px-2.5 py-1 rounded-md font-bold text-[11px] bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 font-mono cursor-pointer transition">
                    {{ $tag }}
                </button>
            @endforeach
        </div>
    </div>

    {{-- قائمة المسارات --}}
    <div id="api-docs-list" class="space-y-2">
        @foreach($endpoints as $ep)
            @php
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
            @endphp
            <div class="api-endpoint-card bg-white border border-slate-200 rounded-lg p-3 shadow-2xs space-y-1.5 text-xs"
                 data-tag="{{ $ep['tag'] }}"
                 data-search="{{ mb_strtolower($upper . ' /api/v1' . $path . ' ' . ($op['summary'] ?? '') . ' ' . $ep['tag']) }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2 min-w-0">
                        <span class="px-2 py-0.5 rounded border font-mono font-black text-[11px] min-w-[52px] text-center {{ $badgeClass }}">{{ $upper }}</span>
                        <code class="font-mono font-bold text-slate-900 break-all" dir="ltr">/api/v1{{ $path }}</code>
                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-mono font-bold">{{ $ep['tag'] }}</span>
                    </div>
                    <button type="button"
                            onclick="copyCurlSnippet(this)"
                            data-cmd="{{ $curlSnippet }}"
                            class="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[11px] cursor-pointer shrink-0 inline-flex items-center gap-1 transition">
                        <i class="fa-regular fa-copy text-[10px]"></i>
                        <span>نسخ cURL</span>
                    </button>
                </div>

                <p class="text-slate-700 font-medium">{{ $op['summary'] ?? '' }}</p>

                @if(!empty($op['parameters']) || !empty($op['requestBody']))
                    <details class="text-[11px]">
                        <summary class="text-primary font-bold cursor-pointer select-none">Schema</summary>
                        <pre class="mt-1.5 p-2.5 bg-slate-900 text-slate-100 rounded-md overflow-x-auto font-mono text-[10.5px] leading-relaxed text-left" dir="ltr">{{ json_encode(array_filter(['parameters' => $op['parameters'] ?? null, 'requestBody' => $op['requestBody'] ?? null]), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </details>
                @endif
            </div>
        @endforeach

        <div id="api-docs-empty" class="hidden bg-white border border-slate-200 rounded-lg p-6 text-center text-xs text-slate-400">
            لا توجد مسارات مطابقة.
        </div>
    </div>

</div>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
let activeApiTag = 'all';

window.selectApiTag = function (tag, btn) {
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

    const hasTag = tag !== 'all';
    const toggleBtn = document.getElementById('api-docs-filter-toggle');
    const badge = document.getElementById('api-docs-filter-badge');
    if (toggleBtn) {
        toggleBtn.classList.toggle('bg-primary/10', hasTag);
        toggleBtn.classList.toggle('border-primary/40', hasTag);
        toggleBtn.classList.toggle('text-primary', hasTag);
        toggleBtn.classList.toggle('bg-white', !hasTag);
        toggleBtn.classList.toggle('border-slate-300', !hasTag);
        toggleBtn.classList.toggle('text-slate-700', !hasTag);
    }
    if (badge) badge.classList.toggle('hidden', !hasTag);

    window.filterApiEndpoints();
};

window.resetApiFilters = function () {
    const search = document.getElementById('api-docs-search');
    if (search) search.value = '';
    const allBtn = document.querySelector('#api-docs-tags .api-tag-btn[data-tag="all"]');
    window.selectApiTag('all', allBtn);
};

window.filterApiEndpoints = function () {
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

    const resetBtn = document.getElementById('api-docs-reset-btn');
    if (resetBtn) resetBtn.classList.toggle('hidden', q === '' && activeApiTag === 'all');

    const emptyBox = document.getElementById('api-docs-empty');
    if (emptyBox) emptyBox.classList.toggle('hidden', visibleCount > 0);
};

window.copyCurlSnippet = function (btn) {
    const cmd = btn.getAttribute('data-cmd') || '';
    if (!navigator.clipboard || !cmd) return;
    navigator.clipboard.writeText(cmd);
    const label = btn.querySelector('span');
    if (label) label.textContent = 'تم النسخ ✓';
    setTimeout(() => {
        if (label) label.textContent = 'نسخ cURL';
    }, 1500);
};
})();
</script>
@endsection
