@php
    $digitalPct = $filteredDocsCount > 0 ? round(($filteredDigitalCount / $filteredDocsCount) * 100) : 0;
    $sizeLabel = $filteredTotalBytes >= 1073741824
        ? number_format($filteredTotalBytes / 1073741824, 2).' GB'
        : ($filteredTotalBytes >= 1048576
            ? number_format($filteredTotalBytes / 1048576, 1).' MB'
            : number_format($filteredTotalBytes / 1024, 0).' KB');
    $maxTypeTotal = max(1, (int) ($topTypesBreakdown->max('total') ?? 1));
    $maxUnitTotal = max(1, (int) ($topUnitsBreakdown->max('total') ?? 1));
@endphp

<aside id="archive-stats-panel"
       class="w-full lg:w-56 xl:w-64 2xl:w-72 shrink-0 bg-white rounded-lg border border-slate-200 p-2.5 overflow-y-auto no-scrollbar flex flex-col gap-2.5 min-h-0 text-xs">

    <div class="flex items-center justify-between gap-2 pb-1.5 border-b border-slate-100">
        <span id="archive-stats-title" class="font-bold text-slate-700 text-[11px] truncate">ملخص الأرشيف</span>
        <button type="button" onclick="toggleArchiveStatsPanel()" id="archive-stats-collapse-btn"
                title="طي / توسيع ملخص الأرشيف"
                class="w-6 h-6 rounded border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-500 hover:text-slate-800 flex items-center justify-center shrink-0 cursor-pointer transition-colors">
            <i id="archive-stats-collapse-icon" class="fa-solid fa-angles-left text-[10px]"></i>
        </button>
    </div>

    <div id="archive-stats-body" class="flex flex-col gap-2.5 flex-1 min-h-0">

    <div class="grid grid-cols-2 gap-1.5">
        <div class="border border-slate-200 rounded-md p-2">
            <div class="text-[10.5px] text-slate-500">المطابق</div>
            <div class="text-sm font-extrabold text-slate-900 font-mono mt-0.5">{{ number_format($filteredDocsCount) }}</div>
        </div>
        <div class="border border-slate-200 rounded-md p-2">
            <div class="text-[10.5px] text-slate-500">الحجم</div>
            <div class="text-sm font-extrabold text-primary font-mono mt-0.5">{{ $sizeLabel }}</div>
        </div>
    </div>

    <div class="space-y-1">
        <div class="flex items-center justify-between text-[11px]">
            <span class="font-bold text-slate-700">رقمي {{ number_format($filteredDigitalCount) }} · ورقي {{ number_format($filteredPaperCount) }}</span>
            <span class="font-mono font-bold text-primary">{{ $digitalPct }}%</span>
        </div>
        <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
            <div class="h-full bg-primary rounded-full" style="width: {{ $digitalPct }}%"></div>
        </div>
    </div>

    @if($topTypesBreakdown->count() > 1)
        <div class="space-y-1.5 pt-2 border-t border-slate-100">
            <div class="font-bold text-slate-700 text-[11px]">أبرز التصنيفات</div>
            @foreach($topTypesBreakdown as $tb)
                @php $w = round(($tb->total / $maxTypeTotal) * 100); @endphp
                <div class="space-y-0.5">
                    <div class="flex items-center justify-between gap-1.5 text-[11px]">
                        <span class="text-slate-700 truncate">{{ $tb->label }}</span>
                        <span class="font-mono font-bold text-slate-900 shrink-0">{{ number_format($tb->total) }}</span>
                    </div>
                    <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-primary/80 rounded-full" style="width: {{ $w }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if($topUnitsBreakdown->isNotEmpty())
        <div class="space-y-1.5 pt-2 border-t border-slate-100">
            <div class="font-bold text-slate-700 text-[11px]">أبرز الجهات</div>
            @foreach($topUnitsBreakdown as $ub)
                @php $w = round(($ub->total / $maxUnitTotal) * 100); @endphp
                <div class="space-y-0.5">
                    <div class="flex items-center justify-between gap-1.5 text-[11px]">
                        <span class="text-slate-700 truncate">{{ $ub->label }}</span>
                        <span class="font-mono font-bold text-slate-900 shrink-0">{{ number_format($ub->total) }}</span>
                    </div>
                    <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-gold rounded-full" style="width: {{ $w }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="mt-auto pt-2 border-t border-slate-100 grid grid-cols-2 gap-1.5">
        <a href="{{ route('archive.export', array_merge(request()->query(), ['format' => 'xlsx'])) }}"
           class="bg-emerald-700 hover:bg-emerald-800 text-white font-bold py-1.5 px-2 rounded text-[11px] flex items-center justify-center gap-1 transition">
            <i class="fa-solid fa-file-excel text-[10px]"></i> Excel
        </a>
        <a href="{{ route('archive.export', array_merge(request()->query(), ['format' => 'csv'])) }}"
           class="bg-slate-800 hover:bg-slate-900 text-white font-bold py-1.5 px-2 rounded text-[11px] flex items-center justify-center gap-1 transition">
            <i class="fa-solid fa-file-csv text-[10px]"></i> CSV
        </a>
    </div>
    </div>
</aside>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    function applyArchiveStatsState(collapsed) {
        const panel = document.getElementById('archive-stats-panel');
        const body = document.getElementById('archive-stats-body');
        const title = document.getElementById('archive-stats-title');
        const icon = document.getElementById('archive-stats-collapse-icon');
        if (!panel || !body) return;
        body.classList.toggle('hidden', collapsed);
        panel.classList.toggle('lg:w-56', !collapsed);
        panel.classList.toggle('xl:w-64', !collapsed);
        panel.classList.toggle('2xl:w-72', !collapsed);
        panel.classList.toggle('lg:w-auto', collapsed);
        if (title) title.classList.toggle('lg:hidden', collapsed);
        if (icon) {
            icon.classList.toggle('fa-angles-left', !collapsed);
            icon.classList.toggle('fa-angles-right', collapsed);
        }
    }

    window.toggleArchiveStatsPanel = function () {
        let collapsed = false;
        try {
            collapsed = localStorage.getItem('uas_archive_stats_collapsed') !== '1';
            localStorage.setItem('uas_archive_stats_collapsed', collapsed ? '1' : '0');
        } catch (e) {
            const body = document.getElementById('archive-stats-body');
            collapsed = body ? !body.classList.contains('hidden') : false;
        }
        applyArchiveStatsState(collapsed);
    };

    function initArchiveStatsPanel() {
        let collapsed = false;
        try {
            collapsed = localStorage.getItem('uas_archive_stats_collapsed') === '1';
        } catch (e) {}
        applyArchiveStatsState(collapsed);
    }

    if (!window.__uasArchiveStatsBound) {
        window.__uasArchiveStatsBound = true;
        document.addEventListener('uas:page-load', initArchiveStatsPanel);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initArchiveStatsPanel, { once: true });
    } else {
        initArchiveStatsPanel();
    }
})();
</script>
