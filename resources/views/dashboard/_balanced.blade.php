@php
    $panels = $modulePanels ?? [];
@endphp

<div class="lg:flex-1 lg:min-h-0 lg:h-full lg:overflow-hidden select-none" data-dashboard-balanced-root data-dashboard-density="balanced">
    <div class="grid grid-cols-1 lg:grid-rows-2 gap-2.5 lg:h-full lg:min-h-0">
        @foreach($panels as $idx => $panel)
            @php
                $key = $panel['key'];
                $prefix = $key . '-';
                $panelLabel = match ($key) {
                    'employees' => 'الكادر',
                    'archive' => 'الأرشيف',
                    default => null,
                };
                $m = $panel['matrixData']['matrices'] ?? [];
                $firstKey = array_key_exists('gender', $m) ? 'gender' : array_key_first($m);
                $secondKey = array_key_exists('ranks', $m) ? 'ranks' : (array_key_exists('position', $m) ? 'position' : null);
                $thirdKey = match ($key) {
                    'employees', 'reports' => 'payroll',
                    'archive' => 'payroll',
                    'decisions' => 'position',
                    'change_requests' => 'payroll',
                    'users_roles' => array_key_exists('position', $m) && $secondKey !== 'position' ? 'position' : null,
                    'audit_logs' => 'position',
                    default => null,
                };
                if ($thirdKey && ! array_key_exists($thirdKey, $m)) {
                    $thirdKey = null;
                }
                $fourthKey = match ($key) {
                    'employees', 'reports' => 'academicStatus',
                    'archive' => 'qualifications',
                    'decisions' => 'qualifications',
                    'change_requests' => 'position',
                    'users_roles' => array_key_exists('payroll', $m) ? 'payroll' : (array_key_exists('qualifications', $m) ? 'qualifications' : 'position'),
                    default => 'payroll',
                };
                if ($fourthKey && ! array_key_exists($fourthKey, $m)) {
                    $fourthKey = array_key_last($m);
                }

                $firstData = $firstKey ? ($m[$firstKey] ?? []) : [];
                $secondData = $secondKey ? ($m[$secondKey] ?? []) : [];
                $thirdData = $thirdKey ? ($m[$thirdKey] ?? []) : [];
                $fourthData = $fourthKey ? ($m[$fourthKey] ?? []) : [];
                $hasThird = $thirdKey !== null;
                $colCls = $hasThird ? 'lg:col-span-3' : 'lg:col-span-4';
            @endphp

            <section data-dashboard-panel="{{ $key }}"
                     class="grid grid-cols-1 lg:grid-cols-12 gap-2.5 lg:min-h-0 items-stretch {{ $idx > 0 ? 'pt-2.5 lg:pt-0 border-t lg:border-t-0 border-slate-200' : '' }}">
                <div class="{{ $colCls }} lg:min-h-0">
                    <x-dashboard.matrix-panel-card
                        :title="$panelLabel ?? ($panel['label'] . ' — ' . ($firstData['col_label'] ?? 'الملخص'))"
                        :col-label="$firstData['col_label'] ?? 'البيان'"
                        :rows="$firstData['rows'] ?? []"
                        :total="(int) ($firstData['total'] ?? $panel['matrixData']['totalStaff'] ?? 0)"
                        :canvas-id="$prefix . 'chart-gender'"
                        :circular="true"
                        :max-rows="4"
                    />
                </div>

                <div class="{{ $colCls }} lg:min-h-0">
                    <x-dashboard.matrix-panel-card
                        :title="$secondData['chart_title'] ?? $secondData['col_label'] ?? 'التوزيع'"
                        :col-label="$secondData['col_label'] ?? 'البيان'"
                        :rows="$secondData['rows'] ?? []"
                        :total="(int) ($secondData['total'] ?? 0)"
                        :canvas-id="$prefix . 'chart-rank'"
                        :max-rows="5"
                    />
                </div>

                @if($hasThird)
                    <div class="lg:col-span-3 lg:min-h-0">
                        <x-dashboard.matrix-panel-card
                            :title="$thirdData['chart_title'] ?? $thirdData['col_label'] ?? 'تفصيل إضافي'"
                            :col-label="$thirdData['col_label'] ?? 'البيان'"
                            :rows="$thirdData['rows'] ?? []"
                            :total="(int) ($thirdData['total'] ?? 0)"
                            :canvas-id="$prefix . 'chart-third'"
                            :max-rows="5"
                        />
                    </div>
                @endif

                <div class="{{ $colCls }} lg:min-h-0">
                    <x-dashboard.matrix-panel-card
                        :title="$fourthData['chart_title'] ?? $fourthData['col_label'] ?? 'التفاصيل'"
                        :col-label="$fourthData['col_label'] ?? 'البيان'"
                        :rows="$fourthData['rows'] ?? []"
                        :total="(int) ($fourthData['total'] ?? 0)"
                        :max-rows="5"
                    />
                </div>
            </section>
        @endforeach
    </div>
</div>
