@props([
    'title',
    'colLabel' => 'البيان',
    'rows' => [],
    'total' => 0,
    'canvasId' => null,
    'maxRows' => 6,
    'chartBoxCls' => 'w-full h-40 lg:h-auto lg:flex-1 lg:min-h-0',
    'circular' => false,
])

@php
    $displayRows = collect($rows)->take($maxRows);
@endphp

<div {{ $attributes->merge(['class' => 'dashboard-unified-card border border-[#dbe3ea] rounded-xl bg-white p-2.5 flex flex-col justify-between gap-2 h-full min-h-0 star1-print-sheet']) }}>
    <div class="flex items-center justify-between gap-2 shrink-0">
        <span class="text-xs font-extrabold text-slate-800 truncate">{{ $title }}</span>
        <span class="text-[11px] font-mono font-bold text-primary shrink-0">{{ number_format((int) $total) }}</span>
    </div>

    <div class="flex flex-col sm:flex-row items-stretch justify-between gap-2.5 flex-1 min-h-0">
        <div class="w-full {{ $canvasId ? 'sm:w-[44%]' : '' }} shrink-0 min-w-0 flex flex-col justify-center">
            <table class="dashboard-matrix-table w-full table-fixed text-center text-[11px] border-collapse">
                <thead class="font-bold">
                    <tr>
                        <th class="py-1 px-1.5 w-12">العدد</th>
                        <th class="py-1 px-1.5 truncate">{{ $colLabel }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($displayRows as $row)
                        <tr class="font-semibold text-slate-700">
                            <td class="py-0.5 px-1 font-mono">{{ number_format((int) ($row['count'] ?? 0)) }}</td>
                            <td class="py-0.5 px-1.5 truncate text-right" title="{{ $row['name'] ?? '' }}">{{ $row['name'] ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="py-2 text-slate-400">لا توجد بيانات</td>
                        </tr>
                    @endforelse
                    <tr>
                        <td class="py-1 px-1 font-mono">{{ number_format((int) $total) }}</td>
                        <td class="py-1 px-1.5 text-right">الإجمالي</td>
                    </tr>
                </tbody>
            </table>
        </div>

        @if($canvasId)
            <div class="w-full sm:flex-1 min-w-0 flex items-center justify-center min-h-0">
                <div class="{{ $circular ? 'w-32 h-32 lg:w-full lg:h-full lg:max-w-[145px] lg:max-h-[145px]' : $chartBoxCls }} relative">
                    <canvas id="{{ $canvasId }}"></canvas>
                </div>
            </div>
        @endif
    </div>
</div>
