@extends('layouts.app')

@section('title', 'جامعة إب - مستكشف وتوثيق API v1 (OpenAPI 3.1)')

@section('content')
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
<div class="flex-1 flex flex-col gap-2 pb-4 lg:min-h-0 overflow-y-auto">

    {{-- شريط الإجراءات --}}
    <div class="bg-white border border-slate-200 rounded-lg p-2 px-3 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-2 shrink-0 select-none">
        <span class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-code text-primary"></i>
            <span>مستكشف وتوثيق واجهة التكامل البرمجي (REST API v1)</span>
        </span>

        <div class="flex flex-wrap items-center gap-1.5 text-xs">
            <a href="{{ route('api.v1.openapi') }}" target="_blank"
               class="px-3 py-1 rounded-md bg-slate-900 hover:bg-slate-800 text-white font-mono font-bold inline-flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-code"></i> OpenAPI JSON
            </a>
            <a href="{{ route('account.show') }}"
               class="px-3 py-1 rounded-md bg-primary hover:bg-primary-dark text-white font-bold transition inline-flex items-center gap-1.5">
                <i class="fa-solid fa-key"></i> إصدار رمز
            </a>
        </div>
    </div>

    {{-- شريط البحث والتصفية --}}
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
@endsection
