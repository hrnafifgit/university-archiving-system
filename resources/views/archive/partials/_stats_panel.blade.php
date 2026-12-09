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
       class="w-full lg:w-56 xl:w-64 2xl:w-72 shrink-0 bg-white rounded-lg border border-slate-200 p-2.5 lg:overflow-y-auto no-scrollbar flex flex-col gap-2.5 lg:min-h-0 text-xs">

    <div class="flex items-center gap-2 pb-1.5 border-b border-slate-100">
        <span id="archive-stats-title" class="font-bold text-slate-700 text-compact truncate">ملخص الأرشيف</span>
    </div>

    <div id="archive-stats-body" class="flex flex-col gap-2.5 flex-1 min-h-0">

    <div class="grid grid-cols-2 gap-1.5">
        <div class="border border-slate-200 rounded-md p-2">
            <div class="text-2xs-plus text-slate-500">المطابق</div>
            <div id="archive-stats-docs-count" class="text-sm font-extrabold text-slate-900 font-mono mt-0.5">{{ number_format($filteredDocsCount) }}</div>
        </div>
        <div class="border border-slate-200 rounded-md p-2">
            <div class="text-2xs-plus text-slate-500">الحجم</div>
            <div id="archive-stats-size" class="text-sm font-extrabold text-primary font-mono mt-0.5">{{ $sizeLabel }}</div>
        </div>
    </div>

    <div class="space-y-1">
        <div class="flex items-center justify-between text-compact">
            <span class="font-bold text-slate-700">رقمي <span id="archive-stats-digital-count">{{ number_format($filteredDigitalCount) }}</span> · ورقي <span id="archive-stats-paper-count">{{ number_format($filteredPaperCount) }}</span></span>
            <span id="archive-stats-digital-pct" class="font-mono font-bold text-primary">{{ $digitalPct }}%</span>
        </div>
        <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
            <div id="archive-stats-digital-bar" class="h-full bg-primary rounded-full" style="width: {{ $digitalPct }}%"></div>
        </div>
    </div>

        <div id="archive-stats-types" class="space-y-1.5 pt-2 border-t border-slate-100 {{ $topTypesBreakdown->count() > 1 ? '' : 'hidden' }}">
            <div class="font-bold text-slate-700 text-compact">أبرز التصنيفات</div>
            <div id="archive-stats-types-items" class="space-y-1.5">
                @foreach($topTypesBreakdown as $tb)
                    @php $w = round(($tb->total / $maxTypeTotal) * 100); @endphp
                    <div class="space-y-0.5">
                        <div class="flex items-center justify-between gap-1.5 text-compact">
                            <span class="text-slate-700 truncate">{{ $tb->label }}</span>
                            <span class="font-mono font-bold text-slate-900 shrink-0">{{ number_format($tb->total) }}</span>
                        </div>
                        <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full bg-primary/80 rounded-full" style="width: {{ $w }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div id="archive-stats-units" class="space-y-1.5 pt-2 border-t border-slate-100 {{ $topUnitsBreakdown->isNotEmpty() ? '' : 'hidden' }}">
            <div class="font-bold text-slate-700 text-compact">أبرز الجهات</div>
            <div id="archive-stats-units-items" class="space-y-1.5">
                @foreach($topUnitsBreakdown as $ub)
                    @php $w = round(($ub->total / $maxUnitTotal) * 100); @endphp
                    <div class="space-y-0.5">
                        <div class="flex items-center justify-between gap-1.5 text-compact">
                            <span class="text-slate-700 truncate">{{ $ub->label }}</span>
                            <span class="font-mono font-bold text-slate-900 shrink-0">{{ number_format($ub->total) }}</span>
                        </div>
                        <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full bg-gold rounded-full" style="width: {{ $w }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

    </div>
</aside>
