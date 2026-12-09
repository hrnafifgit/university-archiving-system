@props([
    'title',
    'rows' => [],
    'total' => 0,
    'barClass' => 'bg-[#285642]',
    'badgeClass' => 'bg-emerald-50 text-emerald-900 border border-emerald-200/70',
    'icon' => 'fa-solid fa-list',
    'maxRows' => 6,
])

@php
    $items = collect($rows)->take($maxRows);
    $maxCount = max(1, (int) ($items->max('count') ?? 1));
    $safeTotal = max(1, (int) $total);
@endphp

<div {{ $attributes->merge(['class' => 'dashboard-unified-card border border-[#dbe3ea] rounded-xl bg-white p-3 flex flex-col justify-between gap-2 h-full min-h-0']) }}>
    <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-1.5 shrink-0">
        <h3 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5 truncate">
            <i class="{{ $icon }} text-primary text-[11px]"></i>
            <span class="truncate">{{ $title }}</span>
        </h3>
        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold font-mono {{ $badgeClass }}">{{ number_format((int) $total) }}</span>
    </div>

    <div class="space-y-1.5 flex-1 flex flex-col justify-center min-h-0">
        @forelse($items as $row)
            @php
                $count = (int) ($row['count'] ?? 0);
                $widthPct = $count > 0 ? max(4, (int) round(($count / $maxCount) * 100)) : 0;
                $sharePct = $total > 0 ? round(($count / $safeTotal) * 100, 1) : 0;
            @endphp
            <div class="space-y-0.5">
                <div class="flex items-center justify-between gap-2 text-[11px]">
                    <span class="font-semibold text-slate-700 truncate" title="{{ $row['name'] ?? '' }}">{{ $row['name'] ?? '—' }}</span>
                    <span class="font-mono font-bold text-slate-800 shrink-0">
                        {{ number_format($count) }}
                        <span class="text-[10px] font-normal text-slate-400">({{ $sharePct }}%)</span>
                    </span>
                </div>
                <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full rounded-full {{ $barClass }}" style="width: {{ $widthPct }}%"></div>
                </div>
            </div>
        @empty
            <div class="text-center text-xs text-slate-400 py-4">لا توجد بيانات متاحة ضمن النطاق</div>
        @endforelse
    </div>
</div>
