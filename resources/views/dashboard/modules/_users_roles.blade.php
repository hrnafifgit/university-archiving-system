@php
    $m = $matrixData['matrices'] ?? [];
    $prefix = $canvasPrefix ?? '';
    $cards = [];

    if (isset($m['gender'])) {
        $cards[] = ['data' => $m['gender'], 'canvas' => $prefix . 'chart-gender', 'circular' => true];
    }
    if (isset($m['position'])) {
        $cards[] = ['data' => $m['position'], 'canvas' => $prefix . 'chart-appointment', 'circular' => true];
    }
    if (isset($m['ranks'])) {
        $cards[] = ['data' => $m['ranks'], 'canvas' => $prefix . 'chart-rank', 'circular' => false];
    }
    if (isset($m['payroll'])) {
        $cards[] = ['data' => $m['payroll'], 'canvas' => null, 'circular' => false];
    }
    if (isset($m['qualifications'])) {
        $cards[] = ['data' => $m['qualifications'], 'canvas' => null, 'circular' => false];
    }
    if (isset($m['academicStatus'])) {
        $cards[] = ['data' => $m['academicStatus'], 'canvas' => null, 'circular' => false];
    }

    $count = count($cards);
    $gridCls = match ($count) {
        1 => 'lg:grid-cols-1 lg:grid-rows-1',
        2 => 'lg:grid-cols-2 lg:grid-rows-1',
        3 => 'lg:grid-cols-3 lg:grid-rows-1',
        4 => 'lg:grid-cols-2 lg:grid-rows-2',
        default => 'lg:grid-cols-3 lg:grid-rows-2',
    };
@endphp

<div id="{{ $containerId ?? 'star1-container-users_roles' }}" class="flex flex-col lg:h-full lg:min-h-0 select-none">
    <div class="grid grid-cols-1 {{ $gridCls }} gap-2.5 lg:flex-1 lg:min-h-0 items-stretch">
        @foreach($cards as $card)
            @php $d = $card['data']; @endphp
            <div class="lg:min-h-0">
                <x-dashboard.matrix-panel-card
                    :title="$d['chart_title'] ?? $d['col_label'] ?? 'إحصائية'"
                    :col-label="$d['col_label'] ?? 'البيان'"
                    :rows="$d['rows'] ?? []"
                    :total="(int) ($d['total'] ?? 0)"
                    :canvas-id="$card['canvas']"
                    :circular="$card['circular']"
                    :max-rows="6"
                />
            </div>
        @endforeach
    </div>
</div>
