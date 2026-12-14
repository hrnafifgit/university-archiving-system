@php
    $digitalPct = $filteredDocsCount > 0 ? round(($filteredDigitalCount / $filteredDocsCount) * 100) : 0;
    $sizeLabel = $filteredTotalBytes >= 1073741824
        ? number_format($filteredTotalBytes / 1073741824, 2).' GB'
        : ($filteredTotalBytes >= 1048576
            ? number_format($filteredTotalBytes / 1048576, 1).' MB'
            : number_format($filteredTotalBytes / 1024, 0).' KB');
    $maxTypeTotal = max(1, (int) ($topTypesBreakdown->max('total') ?? 1));
    $maxUnitTotal = max(1, (int) ($topUnitsBreakdown->max('total') ?? 1));
    $ringCircumference = 97.4;
    $digitalArc = round(($digitalPct / 100) * $ringCircumference, 2);
    $paperArc = round(max(0, $ringCircumference - $digitalArc), 2);
@endphp

<aside id="archive-stats-panel"
       class="hidden lg:flex w-full lg:w-72 xl:w-80 shrink-0 bg-white rounded-lg border border-slate-200 shadow-xs p-3.5 lg:overflow-y-auto no-scrollbar flex-col gap-3 lg:h-full lg:min-h-0 text-xs">

    {{-- اسم الوحدة على العرض الكامل (مطابق لصندوق التفاصيل في واجهة الهيكل) --}}
    <div class="flex items-center justify-between gap-2 pb-2 border-b border-slate-100">
        <div class="font-extrabold text-slate-900 text-sm leading-snug w-full truncate" id="archive-stats-title">ملخص الأرشيف</div>
        <button type="button" onclick="toggleArchiveMobileStats(false)" class="lg:hidden w-6 h-6 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 inline-flex items-center justify-center shrink-0 cursor-pointer" title="إغلاق">
            <i class="fa-solid fa-xmark text-xs"></i>
        </button>
    </div>

    <div id="archive-stats-body" class="flex flex-col gap-3 flex-1 min-h-0">

        <div class="grid grid-cols-2 gap-2">
            <div class="flex items-center gap-2.5 min-h-20 bg-white border border-slate-200 rounded-xl p-2.5 shadow-xs">
                <span class="w-10 h-10 shrink-0 rounded-xl bg-primary/10 text-primary flex items-center justify-center">
                    <i class="fa-solid fa-file-lines"></i>
                </span>
                <div class="min-w-0">
                    <div class="text-compact text-slate-500">وثائق</div>
                    <div id="archive-stats-docs-count" class="text-xl font-extrabold font-mono text-slate-900 leading-tight">{{ number_format($filteredDocsCount) }}</div>
                </div>
            </div>
            <div class="flex items-center gap-2.5 min-h-20 bg-white border border-slate-200 rounded-xl p-2.5 shadow-xs">
                <span class="w-10 h-10 shrink-0 rounded-xl bg-amber-500/10 text-amber-700 flex items-center justify-center">
                    <i class="fa-solid fa-hard-drive"></i>
                </span>
                <div class="min-w-0">
                    <div class="text-compact text-slate-500">الحجم</div>
                    <div id="archive-stats-size" class="text-sm font-extrabold font-mono text-slate-900 leading-tight">{{ $sizeLabel }}</div>
                </div>
            </div>
        </div>

        <div class="bg-slate-50/70 border border-slate-200/80 rounded-lg p-2.5 flex items-center gap-3">
            <div class="relative w-20 h-20 shrink-0 flex items-center justify-center">
                <svg class="w-20 h-20 -rotate-90" viewBox="0 0 36 36" role="img" aria-label="الأرشفة الرقمية">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="#e2e8f0" stroke-width="3"></circle>
                    <circle id="archive-stats-digital-ring" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-emerald-900 transition-[stroke-dasharray,stroke-dashoffset] duration-300" stroke-width="3"
                            stroke-dasharray="{{ $digitalArc }} {{ $ringCircumference }}" stroke-linecap="butt"></circle>
                    <circle id="archive-stats-paper-ring" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-slate-400 transition-[stroke-dasharray,stroke-dashoffset] duration-300" stroke-width="3"
                            stroke-dasharray="{{ $paperArc }} {{ $ringCircumference }}" stroke-dashoffset="-{{ $digitalArc }}" stroke-linecap="butt"></circle>
                </svg>
                <span class="absolute text-center">
                    <span id="archive-stats-digital-pct" class="block font-mono text-sm font-extrabold text-slate-800 leading-tight">{{ $digitalPct }}%</span>
                    <span class="text-2xs-plus text-slate-500">رقمي</span>
                </span>
            </div>
            <div class="flex-1 min-w-0 space-y-1.5 text-compact">
                <div class="font-bold text-slate-700">حالة الأرشفة</div>
                <div class="flex items-center justify-between gap-2">
                    <span class="flex items-center gap-1.5 text-slate-600">
                        <span class="w-2 h-2 rounded-full bg-emerald-900"></span>
                        رقمي
                    </span>
                    <span id="archive-stats-digital-count" class="font-mono font-bold text-slate-800">{{ number_format($filteredDigitalCount) }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="flex items-center gap-1.5 text-slate-600">
                        <span class="w-2 h-2 rounded-full bg-slate-400"></span>
                        ورقي
                    </span>
                    <span id="archive-stats-paper-count" class="font-mono font-bold text-slate-800">{{ number_format($filteredPaperCount) }}</span>
                </div>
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
                            <div class="h-full bg-emerald-900 rounded-full" style="width: {{ $w }}%"></div>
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
                            <div class="h-full bg-amber-500 rounded-full" style="width: {{ $w }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

    </div>
</aside>
