@php
    $panels = $modulePanels ?? [];
    $totalPanels = count($panels);

    $resolveExecSpan = static function (int $idx, int $count): string {
        return match ($count) {
            3 => 'lg:col-span-4',
            4 => 'lg:col-span-6',
            5 => $idx < 2 ? 'lg:col-span-6' : 'lg:col-span-4',
            6 => 'lg:col-span-4',
            7 => $idx < 3 ? 'lg:col-span-4' : 'lg:col-span-3',
            default => 'lg:col-span-3',
        };
    };
    $rowCls = $totalPanels <= 3 ? 'lg:grid-rows-1' : 'lg:grid-rows-2';

@endphp

<div class="lg:flex-1 lg:min-h-0 lg:h-full lg:overflow-hidden select-none" data-dashboard-executive-root data-dashboard-density="executive">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 {{ $rowCls }} gap-2.5 lg:h-full lg:min-h-0 items-stretch">
        @foreach($panels as $idx => $panel)
            @php
                $key = $panel['key'];
                $m = $panel['matrixData']['matrices'] ?? [];
                $spanCls = $resolveExecSpan($idx, $totalPanels);
                $primaryHref = $panel['summaryCards'][0]['href'] ?? null;
                $totalVal = (int) ($panel['matrixData']['totalStaff'] ?? 0);
                $panelLabel = match ($key) {
                    'employees' => 'الكادر',
                    'archive' => 'الأرشيف',
                    default => $panel['label'],
                };
            @endphp

            <section data-dashboard-panel="{{ $key }}"
                     class="{{ $spanCls }} dashboard-unified-card border border-[#dbe3ea] rounded-xl bg-white p-2.5 flex flex-col justify-between gap-2 min-h-[165px] lg:min-h-0 lg:h-full star1-print-sheet">
                <div class="flex items-center justify-between gap-2 shrink-0">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <i class="{{ $panel['icon'] }} text-primary text-xs shrink-0"></i>
                        <h3 class="text-xs font-extrabold text-slate-800 truncate">{{ $panelLabel }}</h3>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <span class="text-[11px] font-bold font-mono text-primary">{{ number_format($totalVal) }}</span>
                        @if($primaryHref)
                            <a href="{{ $primaryHref }}" class="text-slate-400 hover:text-primary transition" title="عرض التفاصيل الكاملة">
                                <i class="fa-solid fa-arrow-up-left-from-square text-[10px]"></i>
                            </a>
                        @endif
                    </div>
                </div>

                @if($key === 'employees')
                    @php
                        $counts = $panel['staffCounts'] ?? [];
                        $types = $dashboardStaffTypes ?? ['all'];
                        $allTypes = in_array('all', $types, true);
                        $staffRows = [];
                        if ($allTypes || in_array('academic', $types, true)) {
                            $staffRows[] = ['key' => 'academic', 'name' => 'أكاديمي', 'count' => (int) ($counts['academic'] ?? 0)];
                        }
                        if ($allTypes || in_array('administrative', $types, true)) {
                            $staffRows[] = ['key' => 'administrative', 'name' => 'إداري', 'count' => (int) ($counts['admin'] ?? 0)];
                        }
                        if ($allTypes || (int) ($counts['contract'] ?? 0) > 0) {
                            $contractLabel = match (true) {
                                ! $allTypes && in_array('academic', $types, true) && ! in_array('administrative', $types, true) => 'متعاقد أكاديمي',
                                ! $allTypes && in_array('administrative', $types, true) && ! in_array('academic', $types, true) => 'متعاقد إداري',
                                default => 'متعاقد',
                            };
                            $staffRows[] = ['key' => 'contract', 'name' => $contractLabel, 'count' => (int) ($counts['contract'] ?? 0)];
                        }
                        $maxStaffCount = max(1, (int) collect($staffRows)->max('count'));
                    @endphp
                    @php
                        $totalEmployees = (int) ($counts['total'] ?? $totalVal);
                        $inactiveEmployees = (int) ($counts['inactive'] ?? 0);
                        $activeEmployees = max(0, $totalEmployees - $inactiveEmployees);
                        $activePercentage = $totalEmployees > 0 ? round(($activeEmployees / $totalEmployees) * 100, 1) : 0;
                    @endphp
                    <div class="flex flex-col gap-2 flex-1 min-h-0">
                        <h4 class="text-[11px] font-bold text-primary">توزيع الكادر حسب الفئة</h4>
                        <div class="grid grid-cols-3 gap-2 shrink-0">
                            <div class="rounded-xl border border-[#dcfce7] bg-[#f0fdf4] px-2.5 py-1.5 text-center">
                                <div class="text-[11px] font-semibold text-slate-600">نشط بالخدمة</div>
                                <div class="mt-0.5 text-base font-extrabold font-mono text-primary">{{ number_format($activeEmployees) }}</div>
                            </div>
                            <div class="rounded-xl border border-[#e5e7eb] bg-[#f7f8fa] px-2.5 py-1.5 text-center">
                                <div class="text-[11px] font-semibold text-slate-600">غير نشط / متقاعد</div>
                                <div class="mt-0.5 text-base font-extrabold font-mono text-slate-800">{{ number_format($inactiveEmployees) }}</div>
                            </div>
                            <div class="rounded-xl border border-[#dcfce7] bg-[#f0fdf4] px-2.5 py-1.5 text-center">
                                <div class="text-[11px] font-semibold text-slate-600">نسبة النشاط</div>
                                <div class="mt-0.5 text-base font-extrabold font-mono text-primary">{{ number_format($activePercentage, 1) }}%</div>
                            </div>
                        </div>
                        <div data-staff-distribution-bars class="flex flex-col justify-center gap-3 flex-1 min-h-[100px] py-1">
                            @foreach($staffRows as $staffRow)
                                @php
                                    $barWidth = round(((int) $staffRow['count'] / $maxStaffCount) * 100, 1);
                                @endphp
                                <div data-staff-category="{{ $staffRow['key'] }}" dir="ltr" class="grid grid-cols-[72px_minmax(0,1fr)_54px] items-center gap-2.5 text-[11px]">
                                    <span dir="rtl" class="truncate text-right text-slate-600">{{ $staffRow['name'] }}</span>
                                    <div class="h-[18px] overflow-hidden rounded-full bg-[#edf3fb]">
                                        <div class="h-full rounded-full bg-gradient-to-r from-[#86efac] to-[#15803d]" style="width: {{ $barWidth }}%"></div>
                                    </div>
                                    <span class="text-right font-bold font-mono tabular-nums text-slate-800">{{ number_format((int) $staffRow['count']) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                @elseif($key === 'archive')
                    @php
                        $archiveRows = collect($m['academicStatus']['rows'] ?? [])->take(4)->values();
                        $documentTypeRows = collect($m['ranks']['rows'] ?? [])->filter(fn ($row) => (int) ($row['count'] ?? 0) > 0)->take(4)->values();
                        $documentTypeMax = max(1, (int) $documentTypeRows->max('count'));
                        $archivePalette = ['#14532d', '#15803d', '#4ade80', '#a3e635', '#64748b'];
                    @endphp
                    <div class="flex flex-col gap-2 flex-1 min-h-0">
                        <div class="grid grid-cols-12 gap-2 items-center">
                            <div class="col-span-6 flex items-center justify-center">
                                <div class="relative h-32 w-32 lg:h-36 lg:w-36">
                                    <canvas id="exec-archive-chart"></canvas>
                                    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                        <strong class="font-mono text-lg font-extrabold text-slate-800">{{ number_format($totalVal) }}</strong>
                                        <span class="text-[9px] text-slate-500">إجمالي الوثائق</span>
                                    </div>
                                </div>
                            </div>
                            <div data-archive-staff-list class="col-span-6 flex flex-col gap-2">
                                <h4 class="text-[10px] font-bold text-primary">حسب فئة الكادر</h4>
                                @forelse($archiveRows as $row)
                                    <div class="grid grid-cols-[8px_minmax(0,1fr)_auto] items-center gap-1.5 text-[9px]">
                                        <span class="h-2 w-2 rounded-full" style="background-color: {{ $archivePalette[$loop->index % count($archivePalette)] }}"></span>
                                        <span class="truncate text-slate-600" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                        <strong class="font-mono text-slate-700">{{ number_format((int) ($row['count'] ?? 0)) }}</strong>
                                    </div>
                                @empty
                                    <span class="text-[10px] text-slate-400">لا توجد بيانات</span>
                                @endforelse
                            </div>
                        </div>
                        <div data-archive-document-types class="grid grid-cols-2 gap-x-3 gap-y-1.5 border-t border-slate-100 pt-2">
                            @forelse($documentTypeRows as $row)
                                @php
                                    $documentTypeWidth = round(((int) $row['count'] / $documentTypeMax) * 100, 1);
                                @endphp
                                <div class="min-w-0">
                                    <div class="mb-0.5 flex items-center justify-between gap-1 text-[9px]">
                                        <span class="truncate text-slate-500" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                        <strong class="shrink-0 font-mono text-slate-700">{{ number_format((int) $row['count']) }}</strong>
                                    </div>
                                    <div class="h-1 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-primary" style="width: {{ $documentTypeWidth }}%"></div>
                                    </div>
                                </div>
                            @empty
                                <span class="col-span-2 text-[10px] text-slate-400">لا توجد أنواع وثائق</span>
                            @endforelse
                        </div>
                    </div>

                @elseif($key === 'decisions')
                    @php
                        $validityRows = collect($m['gender']['rows'] ?? [])->keyBy('name');
                        $documentRows = collect($m['payroll']['rows'] ?? [])->keyBy('name');
                        $legalRows = [
                            ['name' => 'سارٍ ونافذ', 'count' => (int) ($validityRows->get('سارٍ ونافذ')['count'] ?? 0), 'color' => '#15803d'],
                            ['name' => 'غير سارٍ', 'count' => (int) ($validityRows->get('غير سارٍ / منتهٍ')['count'] ?? 0), 'color' => '#dc2626'],
                            ['name' => 'موثق بوثيقة', 'count' => (int) ($documentRows->get('موثق بوثيقة')['count'] ?? 0), 'color' => '#94a3b8'],
                        ];
                    @endphp
                    <div class="grid grid-cols-12 gap-2 items-center flex-1 min-h-0">
                        <div class="col-span-6 flex items-center justify-center">
                            <div class="relative h-32 w-full max-w-[220px] lg:h-36">
                                <canvas id="exec-decisions-chart"></canvas>
                                <div class="pointer-events-none absolute inset-x-0 bottom-0 flex flex-col items-center">
                                    <strong class="font-mono text-lg font-extrabold text-slate-800">{{ number_format($legalRows[1]['count']) }}</strong>
                                    <span class="text-[9px] text-slate-500">غير سارٍ</span>
                                </div>
                            </div>
                        </div>
                        <div data-legal-status-list class="col-span-6 flex flex-col gap-3">
                            @foreach($legalRows as $row)
                                <div class="grid grid-cols-[8px_minmax(0,1fr)_auto] items-center gap-2 text-[10px]">
                                    <span class="h-2 w-2 rounded-full" style="background-color: {{ $row['color'] }}"></span>
                                    <span class="truncate text-slate-600">{{ $row['name'] }}</span>
                                    <strong class="font-mono text-slate-800">{{ number_format($row['count']) }}</strong>
                                </div>
                            @endforeach
                        </div>
                    </div>

                @elseif($key === 'change_requests')
                    @php
                        $requestRows = collect($m['gender']['rows'] ?? [])->take(4)->values();
                        $requestPalette = ['#d97706', '#0284c7', '#15803d', '#dc2626'];
                    @endphp
                    <div class="grid grid-cols-12 items-center gap-2 flex-1 min-h-0">
                        <div class="col-span-6 flex items-center justify-center">
                            <div class="relative h-32 w-32 lg:h-36 lg:w-36">
                                <canvas id="exec-change_requests-chart"></canvas>
                                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                    <strong class="font-mono text-lg font-extrabold text-slate-800">{{ number_format($totalVal) }}</strong>
                                    <span class="text-[9px] text-slate-500">إجمالي الطلبات</span>
                                </div>
                            </div>
                        </div>
                        <div data-change-request-status-list class="col-span-6 flex flex-col gap-3">
                            @forelse($requestRows as $row)
                                <div class="grid grid-cols-[8px_minmax(0,1fr)_auto] items-center gap-1.5 text-[10px]">
                                    <span class="h-2 w-2 rounded-full" style="background-color: {{ $requestPalette[$loop->index % count($requestPalette)] }}"></span>
                                    <span class="truncate text-slate-600" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                    <strong class="font-mono text-slate-800">{{ number_format((int) ($row['count'] ?? 0)) }}</strong>
                                </div>
                            @empty
                                <span class="text-[10px] text-slate-400">لا توجد طلبات</span>
                            @endforelse
                        </div>
                    </div>

                @elseif($key === 'reports')
                    @php
                        $genderRows = collect($m['gender']['rows'] ?? [])->take(4)->values();
                        $statusRows = collect($m['academicStatus']['rows'] ?? [])->sortByDesc('count')->take(3)->values();
                        $statusMax = max(1, (int) $statusRows->max('count'));
                        $reportPalette = ['#14532d', '#15803d', '#94a3b8'];
                    @endphp
                    <div class="flex flex-col gap-2 flex-1 min-h-0">
                        <div class="grid grid-cols-12 items-center gap-2">
                            <div class="col-span-6 flex items-center justify-center">
                                <div class="relative h-28 w-28 lg:h-32 lg:w-32">
                                    <canvas id="exec-reports-chart"></canvas>
                                    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                        <strong class="font-mono text-base font-extrabold text-slate-800">{{ number_format($totalVal) }}</strong>
                                        <span class="text-[9px] text-slate-500">إجمالي الكادر</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-span-6 flex flex-col gap-2">
                                @forelse($genderRows as $row)
                                    <div class="grid grid-cols-[8px_minmax(0,1fr)_auto] items-center gap-1.5 text-[9px]">
                                        <span class="h-2 w-2 rounded-full" style="background-color: {{ $reportPalette[$loop->index % count($reportPalette)] }}"></span>
                                        <span class="truncate text-slate-600" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                        <strong class="font-mono text-slate-700">{{ number_format((int) ($row['count'] ?? 0)) }}</strong>
                                    </div>
                                @empty
                                    <span class="text-[10px] text-slate-400">لا توجد بيانات</span>
                                @endforelse
                            </div>
                        </div>
                        <div data-report-status-bars class="grid grid-cols-1 gap-1.5 border-t border-slate-100 pt-2">
                            @forelse($statusRows as $row)
                                @php
                                    $statusWidth = round(((int) $row['count'] / $statusMax) * 100, 1);
                                @endphp
                                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 text-[9px]">
                                    <span class="truncate text-slate-500" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                    <strong class="font-mono text-slate-700">{{ number_format((int) $row['count']) }}</strong>
                                    <div class="col-span-2 h-1 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-primary" style="width: {{ $statusWidth }}%"></div>
                                    </div>
                                </div>
                            @empty
                                <span class="text-[10px] text-slate-400">لا توجد حالات</span>
                            @endforelse
                        </div>
                    </div>

                @elseif(in_array($key, ['users_roles', 'master_data', 'audit_logs'], true))
                    @php
                        $rows = match ($key) {
                            'users_roles' => collect($m['ranks']['rows'] ?? [])->filter(fn ($row) => (int) ($row['count'] ?? 0) > 0)->take(4)->values(),
                            'master_data', 'audit_logs' => collect($m['ranks']['rows'] ?? [])->take(4)->values(),
                        };
                        $rowMax = max(1, (int) $rows->max('count'));
                    @endphp
                    @if($key === 'users_roles')
                        <div data-user-role-mini-bars dir="ltr" class="flex flex-1 flex-col justify-center gap-3">
                            @forelse($rows as $row)
                                @php
                                    $barWidth = round(((int) $row['count'] / $rowMax) * 100, 1);
                                @endphp
                                <div class="grid grid-cols-[minmax(0,94px)_30px_minmax(0,1fr)] items-center gap-2 text-[10px]">
                                    <span dir="rtl" class="truncate text-right text-slate-600" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                    <strong class="text-center font-mono text-slate-800">{{ number_format((int) $row['count']) }}</strong>
                                    <div class="h-3 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-gradient-to-r from-[#86efac] to-primary" style="width: {{ $barWidth }}%"></div>
                                    </div>
                                </div>
                            @empty
                                <span dir="rtl" class="text-center text-[10px] text-slate-400">لا توجد أدوار</span>
                            @endforelse
                        </div>
                    @elseif($key === 'master_data')
                        <div data-master-data-vbars class="grid flex-1 grid-cols-4 items-end gap-2 border-b border-slate-200 pb-1">
                            @forelse($rows as $row)
                                @php
                                    $barHeight = (int) $row['count'] > 0 ? max(10, round(((int) $row['count'] / $rowMax) * 100)) : 0;
                                @endphp
                                <div class="flex h-full min-w-0 flex-col items-center justify-end gap-1">
                                    <strong class="font-mono text-[10px] text-slate-700">{{ number_format((int) $row['count']) }}</strong>
                                    <div class="flex w-full flex-1 items-end justify-center">
                                        <div class="w-7 max-w-[70%] rounded-t-md bg-gradient-to-t from-primary to-[#4ade80]" style="height: {{ $barHeight }}%"></div>
                                    </div>
                                    <span class="max-w-full truncate text-center text-[9px] text-slate-500" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                </div>
                            @empty
                                <span class="col-span-4 text-center text-[10px] text-slate-400">لا توجد بيانات</span>
                            @endforelse
                        </div>
                    @else
                        <div data-audit-progress-list class="flex flex-1 flex-col justify-center gap-2.5">
                            @forelse($rows as $row)
                                @php
                                    $progressWidth = round(((int) $row['count'] / $rowMax) * 100, 1);
                                @endphp
                                <div>
                                    <div class="mb-1 flex items-center justify-between gap-2 text-[9px]">
                                        <span class="truncate text-slate-600" title="{{ $row['name'] }}">{{ $row['name'] }}</span>
                                        <strong class="shrink-0 font-mono text-slate-800">{{ number_format((int) $row['count']) }}</strong>
                                    </div>
                                    <div class="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div class="h-full rounded-full bg-primary" style="width: {{ $progressWidth }}%"></div>
                                    </div>
                                </div>
                            @empty
                                <span class="text-center text-[10px] text-slate-400">لا توجد أحداث مسجلة</span>
                            @endforelse
                        </div>
                    @endif
                @endif
            </section>
        @endforeach
    </div>
</div>
