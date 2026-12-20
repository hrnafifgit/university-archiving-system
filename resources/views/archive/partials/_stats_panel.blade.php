@php
    $activeUnitId = (string) request('unit_id', '');
    $digitalPct = $filteredDocsCount > 0 ? round(($filteredDigitalCount / $filteredDocsCount) * 100) : 0;
    $sizeLabel = $filteredTotalBytes >= 1073741824
        ? number_format($filteredTotalBytes / 1073741824, 2).' GB'
        : ($filteredTotalBytes >= 1048576
            ? number_format($filteredTotalBytes / 1048576, 1).' MB'
            : number_format($filteredTotalBytes / 1024, 0).' KB');
    $ringCircumference = 97.4;
    $digitalArc = round(($digitalPct / 100) * $ringCircumference, 2);
    $paperArc = round(max(0, $ringCircumference - $digitalArc), 2);
    $initialUnitTitle = 'ملخص الأرشيف';
    if ($activeUnitId !== '') {
        $initialUnitTitle = $faculties->firstWhere('organizational_unit_id', $activeUnitId)?->unit_name_ar
            ?? collect($archiveUnitsByParent ?? [])->flatten(1)->firstWhere('organizational_unit_id', $activeUnitId)?->unit_name_ar
            ?? 'ملخص الوحدة';
    }
@endphp

<aside id="archive-stats-panel"
       onclick="if (event.target === this && !window.matchMedia('(min-width: 1024px)').matches) toggleArchiveMobileStats(false)"
       class="{{ $activeUnitId !== '' ? 'hidden lg:flex' : 'hidden' }} fixed inset-0 z-[9950] bg-slate-900/45 backdrop-blur-[1px] items-end justify-center lg:static lg:inset-auto lg:z-auto lg:bg-transparent lg:backdrop-blur-none lg:items-stretch lg:justify-start lg:w-80 shrink-0 text-xs">

    <div class="w-full max-h-[82vh] overflow-y-auto no-scrollbar bg-white rounded-t-3xl lg:rounded-2xl border border-slate-200 shadow-2xl lg:shadow-xs p-4 lg:p-3.5 flex flex-col gap-3 lg:h-full lg:max-h-none lg:min-h-0">
        {{-- مقبض السحب للهاتف --}}
        <div class="lg:hidden w-10 h-1 bg-slate-300 rounded-full mx-auto -mt-1 mb-0.5 shrink-0"></div>

        {{-- اسم الوحدة على العرض الكامل (مطابق لصندوق التفاصيل في واجهة الهيكل) --}}
        <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-100">
            <span class="uas-icon-chip w-8 h-8 rounded-xl inline-flex items-center justify-center shrink-0" aria-hidden="true"><i class="fa-solid fa-chart-pie text-[12px]"></i></span>
            <div class="font-extrabold text-slate-900 text-sm leading-snug w-full truncate" id="archive-stats-title">{{ $initialUnitTitle }}</div>
            <button type="button" onclick="toggleArchiveMobileStats(false)" class="lg:hidden w-7 h-7 rounded-lg bg-slate-100 text-slate-500 hover:text-slate-800 inline-flex items-center justify-center shrink-0 cursor-pointer" title="إغلاق">
                <i class="fa-solid fa-xmark text-xs"></i>
            </button>
        </div>

    <div id="archive-stats-body" class="flex flex-col gap-3">
        <div class="grid grid-cols-2 gap-2">
            <div class="uas-stat flex items-center gap-2.5 min-h-20 bg-white border border-slate-200 rounded-2xl p-3 shadow-xs">
                <span class="uas-stat-icon w-10 h-10 shrink-0 rounded-xl text-primary flex items-center justify-center">
                    <i class="fa-solid fa-file-lines"></i>
                </span>
                <div class="min-w-0">
                    <div class="text-compact text-slate-500">وثائق</div>
                    <div id="archive-stats-docs-count" class="text-xl font-extrabold font-mono text-slate-900 leading-tight">{{ number_format($filteredDocsCount) }}</div>
                </div>
            </div>
            <div class="uas-stat flex items-center gap-2.5 min-h-20 bg-white border border-slate-200 rounded-2xl p-3 shadow-xs">
                <span class="w-10 h-10 shrink-0 rounded-xl bg-gradient-to-b from-white to-amber-50 ring-1 ring-amber-200/70 text-gold flex items-center justify-center">
                    <i class="fa-solid fa-hard-drive"></i>
                </span>
                <div class="min-w-0">
                    <div class="text-compact text-slate-500">الحجم</div>
                    <div id="archive-stats-size" class="text-base font-extrabold font-mono text-slate-900 leading-tight" dir="ltr">{{ $sizeLabel }}</div>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-b from-slate-50 to-white border border-slate-200/80 rounded-2xl p-3 flex items-center gap-3">
            <div class="relative w-20 h-20 shrink-0 flex items-center justify-center">
                <svg class="w-20 h-20 -rotate-90" viewBox="0 0 36 36" role="img" aria-label="الأرشفة الرقمية">
                    <circle cx="18" cy="18" r="15.5" fill="none" stroke="#ecece5" stroke-width="3.2"></circle>
                    <circle id="archive-stats-digital-ring" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-primary transition-[stroke-dasharray,stroke-dashoffset] duration-500" stroke-width="3.2"
                            stroke-dasharray="{{ $digitalArc }} {{ $ringCircumference }}" stroke-linecap="butt"></circle>
                    <circle id="archive-stats-paper-ring" cx="18" cy="18" r="15.5" fill="none" stroke="currentColor"
                            class="text-gold-light transition-[stroke-dasharray,stroke-dashoffset] duration-500" stroke-width="3.2"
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
                        <span class="w-2 h-2 rounded-full bg-primary"></span>
                        رقمي
                    </span>
                    <span id="archive-stats-digital-count" class="font-mono font-bold text-slate-800">{{ number_format($filteredDigitalCount) }}</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="flex items-center gap-1.5 text-slate-600">
                        <span class="w-2 h-2 rounded-full bg-gold-light"></span>
                        ورقي
                    </span>
                    <span id="archive-stats-paper-count" class="font-mono font-bold text-slate-800">{{ number_format($filteredPaperCount) }}</span>
                </div>
            </div>
        </div>
    </div>
    </div>
</aside>
