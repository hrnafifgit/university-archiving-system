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

<div id="archive-stats-panel" class="shrink-0 border-b border-slate-200 bg-white text-xs">
    {{-- شريط ملخص مضغوط --}}
    <div class="flex flex-wrap items-center justify-between gap-x-5 gap-y-2 px-3 py-2">
        <div class="flex flex-wrap items-center gap-x-5 gap-y-1">
            <span class="text-slate-500">المطابق <strong class="text-slate-900 font-mono text-sm">{{ number_format($filteredDocsCount) }}</strong></span>
            <span class="text-slate-500">الحجم <strong class="text-slate-900 font-mono text-sm">{{ $sizeLabel }}</strong></span>
            <span class="text-slate-500">رقمي <strong class="text-slate-900 font-mono">{{ number_format($filteredDigitalCount) }}</strong>
                · ورقي <strong class="text-slate-900 font-mono">{{ number_format($filteredPaperCount) }}</strong>
                <span class="font-mono text-slate-400">({{ $digitalPct }}%)</span></span>
        </div>
        <div class="flex items-center gap-1.5">
            <a href="{{ route('archive.export', array_merge(request()->query(), ['format' => 'xlsx'])) }}"
               class="border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold px-2.5 py-1 rounded text-xs inline-flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-excel text-xs text-slate-400"></i> تصدير Excel
            </a>
            <a href="{{ route('archive.export', array_merge(request()->query(), ['format' => 'csv'])) }}"
               class="border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold px-2.5 py-1 rounded text-xs inline-flex items-center gap-1.5 transition">
                <i class="fa-solid fa-file-csv text-xs text-slate-400"></i> تصدير CSV
            </a>
        </div>
    </div>

    {{-- التفاصيل: مطوية افتراضياً --}}
    @if($topTypesBreakdown->count() > 1 || $topUnitsBreakdown->isNotEmpty())
        <details class="border-t border-slate-100">
            <summary class="px-3 py-1.5 text-xs font-semibold text-slate-600 hover:text-primary cursor-pointer select-none">تفاصيل التوزيع</summary>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-3 px-3 pb-3 pt-1">
                @if($topTypesBreakdown->count() > 1)
                    <div class="space-y-1.5">
                        <div class="font-bold text-slate-700">أبرز التصنيفات</div>
                        @foreach($topTypesBreakdown as $tb)
                            @php $w = round(($tb->total / $maxTypeTotal) * 100); @endphp
                            <div class="space-y-0.5">
                                <div class="flex items-center justify-between gap-1.5">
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
                    <div class="space-y-1.5">
                        <div class="font-bold text-slate-700">أبرز الجهات</div>
                        @foreach($topUnitsBreakdown as $ub)
                            @php $w = round(($ub->total / $maxUnitTotal) * 100); @endphp
                            <div class="space-y-0.5">
                                <div class="flex items-center justify-between gap-1.5">
                                    <span class="text-slate-700 truncate">{{ $ub->label }}</span>
                                    <span class="font-mono font-bold text-slate-900 shrink-0">{{ number_format($ub->total) }}</span>
                                </div>
                                <div class="w-full h-1 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-slate-400 rounded-full" style="width: {{ $w }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </details>
    @endif
</div>
