@php
    $activeUnitId = (string) request('unit_id', '');
    $allUnitsUrl = route('archive.index', request()->except(['unit_id', 'page', 'view']));

    $sumArchiveDocs = function ($u) use (&$sumArchiveDocs, $archiveUnitsByParent, $docCountsByUnit): int {
        $total = (int) ($docCountsByUnit[$u->organizational_unit_id] ?? 0);
        foreach ($archiveUnitsByParent[$u->organizational_unit_id] ?? [] as $child) {
            $total += $sumArchiveDocs($child);
        }
        return $total;
    };

    $unitCompletion = $unitCompletion ?? [];
    $completionTone = fn (int $pct): string => $pct >= 80 ? 'arx-tone-ok' : ($pct >= 50 ? 'arx-tone-mid' : 'arx-tone-low');

    $activeRootId = '';
    if ($activeUnitId !== '') {
        $findRootForUnit = function ($node, string $targetId) use (&$findRootForUnit, $archiveUnitsByParent): bool {
            if ((string) $node->organizational_unit_id === $targetId) {
                return true;
            }
            foreach ($archiveUnitsByParent[$node->organizational_unit_id] ?? [] as $child) {
                if ($findRootForUnit($child, $targetId)) {
                    return true;
                }
            }
            return false;
        };
        foreach ($faculties as $fac) {
            if ($findRootForUnit($fac, $activeUnitId)) {
                $activeRootId = (string) $fac->organizational_unit_id;
                break;
            }
        }
    }
@endphp
<aside id="archive-folder-explorer"
       data-summary-url="{{ route('archive.summary') }}"
       data-index-url="{{ route('archive.index') }}"
       data-active-root-id="{{ $activeRootId }}"
       class="hidden lg:flex w-full lg:w-64 shrink-0 bg-white rounded-2xl border border-slate-200 shadow-xs p-2 lg:h-full flex-col select-none">

    {{-- قائمة الكمبيوتر الجانبية: الوحدات الرئيسية فقط (مطابقة لقائمة واجهة الهيكل #md-sidebar-list) --}}
    <div class="flex items-center justify-between gap-2 px-2 pt-1 pb-2 mb-1 border-b border-slate-100 shrink-0">
        <span class="text-2xs font-extrabold text-slate-500 inline-flex items-center gap-1.5"><i class="fa-solid fa-folder-tree text-gold"></i> الجهات والوحدات</span>
    </div>
    <div id="archive-tree-list" class="flex flex-col gap-1 flex-1 overflow-y-auto no-scrollbar">
        <a href="{{ $allUnitsUrl }}"
           data-archive-all-units
           data-archive-unit-id=""
           data-archive-root-id=""
           data-archive-unit-name="الأرشيف"
           data-archive-unit-row
           data-unit-id=""
           class="w-full shrink-0 whitespace-nowrap text-right px-2.5 py-2 rounded-xl text-xs font-semibold flex items-center justify-between gap-2 transition-colors {{ $activeUnitId === '' ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}">
            <span class="flex flex-1 items-center gap-2 min-w-0">
                <i class="fa-solid fa-layer-group text-compact w-4 text-center shrink-0 opacity-80"></i>
                <span class="flex-1 min-w-0 text-right">
                    <span class="block truncate">كافة الجهات</span>
                    @if(! empty($overallCompletion))
                        <span class="arx-meter" title="متوسط اكتمال الأرشيف: {{ $overallCompletion['pct'] }}% ({{ number_format($overallCompletion['employees']) }} كادر)"><i class="{{ $completionTone($overallCompletion['pct']) }}" style="width: {{ $overallCompletion['pct'] }}%"></i></span>
                    @endif
                </span>
            </span>
            <span class="archive-unit-count min-w-8 px-1.5 py-0.5 rounded-full text-2xs font-mono text-center shrink-0 {{ $activeUnitId === '' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                {{ number_format($totalDocsCount) }}
            </span>
        </a>

        @forelse($faculties as $fac)
            @php
                $facId = (string) $fac->organizational_unit_id;
                $facDocs = $sumArchiveDocs($fac);
                $facActive = ($activeRootId === $facId);
                $facUrl = route('archive.index', array_merge(request()->except(['unit_id', 'page']), ['unit_id' => $facId]));
            @endphp
            <a href="{{ $facUrl }}"
               data-archive-unit-link
               data-archive-unit-row
               data-archive-unit-id="{{ $facId }}"
               data-archive-root-id="{{ $facId }}"
               data-unit-id="{{ $facId }}"
               data-archive-unit-name="{{ $fac->unit_name_ar }}"
               class="w-full shrink-0 whitespace-nowrap text-right px-2.5 py-2 rounded-xl text-xs font-semibold flex items-center justify-between gap-2 transition-colors {{ $facActive ? 'bg-primary text-white' : 'text-slate-700 hover:bg-slate-50' }}"
               title="{{ $fac->unit_name_ar }}{{ isset($unitCompletion[$facId]) ? ' · اكتمال الأرشيف '.$unitCompletion[$facId]['pct'].'%' : '' }}">
                <span class="flex flex-1 items-center gap-2 min-w-0">
                    <i class="fa-solid fa-building-columns text-compact w-4 text-center shrink-0 opacity-80"></i>
                    <span class="flex-1 min-w-0 text-right">
                        <span class="block truncate">{{ $fac->unit_name_ar }}</span>
                        @if(isset($unitCompletion[$facId]))
                            <span class="arx-meter" title="اكتمال الأرشيف: {{ $unitCompletion[$facId]['pct'] }}%"><i class="{{ $completionTone($unitCompletion[$facId]['pct']) }}" style="width: {{ $unitCompletion[$facId]['pct'] }}%"></i></span>
                        @endif
                    </span>
                </span>
                <span class="archive-unit-count min-w-8 px-1.5 py-0.5 rounded-full text-2xs font-mono text-center shrink-0 {{ $facActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                    {{ number_format($facDocs) }}
                </span>
            </a>
        @empty
            <x-empty-state title="لا توجد كليات أو وحدات تنظيمية مسجلة" />
        @endforelse
    </div>
</aside>
