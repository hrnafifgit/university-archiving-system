@extends('layouts.app')

@section('title', 'جامعة إب - تقرير عقود المتعاقدين والمستحقات')

@section('content')
<div id="reports-workspace" class="contractors-report-scrollbars-hidden flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-hidden transition-opacity duration-150">

    @include('reports.partials._tabs_bar', ['activeTab' => 'contractors'])

    <div class="flex-1 flex flex-col gap-1.5 pb-12 lg:pb-0 lg:min-h-0">

        {{-- ترويسة التقرير للطباعة فقط --}}
        <div class="hidden print:flex items-center justify-between border-b-2 border-primary pb-2 mb-2">
            <div class="text-right">
                <div class="text-2xs font-bold text-slate-600">الجمهورية اليمنية — جامعة إب</div>
                <h2 class="text-sm font-black text-primary">تقرير عقود المتعاقدين وحالاتها والمستحقات التقديرية</h2>
            </div>
            <x-university-logo class="w-10 h-10" />
            <div class="text-left font-mono text-2xs text-slate-600">
                <div>التاريخ: <strong>{{ date('Y-m-d') }}م</strong></div>
                <div>العقود المعروضة: <strong>{{ $contracts->count() }}</strong></div>
            </div>
        </div>

        {{-- شريط التصفية المدمج والملخص --}}
        @php
            $quickStatuses = [
                'all'           => ['label' => 'الكل',           'count' => $summary['total']],
                'active'        => ['label' => 'نشط',            'count' => $summary['active']],
                'expiring_soon' => ['label' => 'ينتهي قريباً',  'count' => $summary['expiring_soon']],
                'expired'       => ['label' => 'منتهي',          'count' => $summary['expired']],
                'upcoming'      => ['label' => 'قادم',           'count' => $summary['upcoming']],
            ];
            $activeSecondaryCount = collect(['faculty_id', 'job_classification', 'wage_system', 'approval_status', 'contract_year'])
                ->filter(fn ($k) => request()->filled($k) && request($k) !== 'all')
                ->count();
            $hasAnyFilter = $activeSecondaryCount > 0 || request()->filled('search') || $statusFilter !== 'all';
        @endphp

        <div class="bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 shadow-xs shrink-0 print:hidden">
            <form id="contractors-filter-form" method="GET" action="{{ route('reports.contractors') }}" class="m-0 flex flex-wrap items-center justify-between gap-2 text-xs">
                <input type="hidden" name="contract_status" value="{{ $statusFilter }}">

                {{-- الجانب الأيمن: البحث + أزرار الحالة السريعة + زر التصفية --}}
                <div class="flex flex-wrap items-center gap-1.5 min-w-0 w-full sm:w-auto">
                    <div class="relative w-44 sm:w-52 shrink-0">
                        <input type="text" name="search" value="{{ request('search') }}" data-auto-filter
                               placeholder="بحث بالاسم أو رقم العقد..."
                               class="w-full bg-slate-50 border border-slate-300 pr-7 pl-2 py-1 text-xs text-slate-800 placeholder-slate-400 focus:outline-none focus:border-primary focus:bg-white font-medium rounded-md">
                        <i class="fa-solid fa-magnifying-glass absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 text-compact pointer-events-none"></i>
                    </div>
                    <div class="inline-flex flex-wrap items-center bg-slate-100/80 border border-slate-200 rounded-md p-0.5 gap-0.5">
                        @foreach($quickStatuses as $qsKey => $qs)
                            <a href="{{ route('reports.contractors', array_merge(request()->except('contract_status'), ['contract_status' => $qsKey])) }}"
                               class="px-2 py-0.5 rounded font-bold transition text-compact whitespace-nowrap {{ $statusFilter === $qsKey ? 'bg-primary text-white shadow-2xs' : 'text-slate-600 hover:text-primary hover:bg-white' }}">
                                {{ $qs['label'] }}
                                <span class="font-mono text-2xs opacity-80 mr-0.5">{{ number_format($qs['count']) }}</span>
                            </a>
                        @endforeach
                    </div>

                    <x-button type="button"
                            :variant="$activeSecondaryCount > 0 ? 'primary-soft' : 'secondary'"
                            size="xs"
                            onclick="document.getElementById('contractors-adv-filters').classList.toggle('hidden')"
                            class="px-2.5 text-xs gap-1.5 rounded-md {{ $activeSecondaryCount > 0 ? 'border-primary/40 hover:bg-primary/15 hover:text-primary' : '' }}">
                        <i class="fa-solid fa-sliders text-compact"></i>
                        <span>تصفية</span>
                        @if($activeSecondaryCount > 0)
                            <span class="px-1.5 py-0.2 rounded-full bg-primary text-white font-mono text-2xs">{{ $activeSecondaryCount }}</span>
                        @endif
                    </x-button>

                    @if($hasAnyFilter)
                        <x-button :href="route('reports.contractors')" variant="subtle" size="xs" class="rounded-md text-slate-600" icon="fa-solid fa-rotate-left" title="إعادة ضبط التصفية" />
                    @endif
                </div>

                {{-- الجانب الأيسر: ملخص الإحصاء السريع --}}
                <div class="flex flex-wrap items-center gap-1.5 font-mono text-compact text-slate-600">
                    @if(($summary['pending_approval'] ?? 0) > 0)
                        <span class="bg-amber-50 border border-amber-200 text-amber-800 px-2 py-1 rounded font-sans font-bold">
                            بانتظار الاعتماد: {{ $summary['pending_approval'] }}
                        </span>
                    @endif
                    <span class="bg-slate-50 border border-slate-200 text-slate-700 px-2 py-1 rounded">
                        المعروض: <strong>{{ number_format($contracts->count()) }}</strong>
                    </span>
                    <span class="bg-slate-50 border border-slate-200 text-slate-700 px-2 py-1 rounded">
                        المستحق الشهري: <strong class="text-slate-900">{{ number_format($financialSummary['displayed_estimated_due'], 2) }}</strong>
                    </span>
                </div>

                {{-- لوحة التصفية المتقدمة القابلة للطي --}}
                <div id="contractors-adv-filters" class="{{ $activeSecondaryCount > 0 ? '' : 'hidden ' }}w-full pt-2 mt-1 border-t border-slate-100 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                    <div>
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">الكلية / الجهة</label>
                        <select name="faculty_id" onchange="this.form.requestSubmit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                            <option value="all">كل الكليات</option>
                            @foreach($faculties as $fac)
                                <option value="{{ $fac->organizational_unit_id }}" {{ request('faculty_id') === $fac->organizational_unit_id ? 'selected' : '' }}>{{ $fac->unit_name_ar }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">التصنيف الوظيفي</label>
                        <select name="job_classification" onchange="this.form.requestSubmit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                            <option value="all">كل التصنيفات</option>
                            <option value="academic" {{ in_array(request('job_classification'), ['academic', 'أكاديمي'], true) ? 'selected' : '' }}>متعاقد أكاديمي</option>
                            <option value="administrative" {{ in_array(request('job_classification'), ['administrative', 'إداري'], true) ? 'selected' : '' }}>متعاقد إداري</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">نظام الأجر</label>
                        <select name="wage_system" onchange="this.form.requestSubmit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                            <option value="all">كل أنظمة الأجر</option>
                            <option value="hourly" {{ request('wage_system') === 'hourly' ? 'selected' : '' }}>بالساعة</option>
                            <option value="monthly" {{ request('wage_system') === 'monthly' ? 'selected' : '' }}>شهري</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">حالة الاعتماد</label>
                        <select name="approval_status" onchange="this.form.requestSubmit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1 rounded-md text-slate-700 font-medium focus:outline-none focus:border-primary">
                            <option value="all">كل الاعتماد</option>
                            <option value="approved" {{ request('approval_status') === 'approved' ? 'selected' : '' }}>معتمد</option>
                            <option value="pending" {{ request('approval_status') === 'pending' ? 'selected' : '' }}>بانتظار الاعتماد</option>
                            <option value="under_review" {{ request('approval_status') === 'under_review' ? 'selected' : '' }}>قيد المراجعة</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-2xs-plus font-bold text-slate-500 mb-1">سنة العقد</label>
                        <select name="contract_year" onchange="this.form.requestSubmit()" class="w-full bg-slate-50 border border-slate-300 px-2 py-1 rounded-md font-mono text-slate-700 font-medium focus:outline-none focus:border-primary">
                            <option value="">كل السنوات</option>
                            @foreach($availableYears as $yr)
                                <option value="{{ $yr }}" {{ (string) request('contract_year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>
        </div>

        {{-- جدول العقود (بطاقات للهاتف + جدول للديسكتوب والطباعة) --}}
        <div class="flex-1 bg-white border border-slate-200 rounded-lg shadow-xs flex flex-col lg:min-h-0 overflow-hidden print:border-slate-400">
            {{-- هيكلية الهاتف: بطاقات بدون تمرير أفقي --}}
            <div class="md:hidden print:hidden flex-1 overflow-y-auto overflow-x-hidden no-scrollbar p-2.5 space-y-2.5">
                @forelse($contracts as $idx => $con)
                    @php
                        $emp = $con->employee;
                        $ou = $emp?->current_unit;
                        $faculty = $ou?->rootBranchUnit() ?? $ou;
                        $dept = $ou?->subUnitOrDepartment();
                        $statusBadge = match($con->contract_status) {
                            'active'   => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'نشط'],
                            'expired'  => ['bg-rose-50 text-rose-700 border-rose-200', 'منتهٍ'],
                            default    => ['bg-slate-100 text-slate-600 border-slate-200', $con->contract_status === 'upcoming' ? 'قادم' : 'غير محدد'],
                        };
                        $apStatus = $emp?->approval_status ?? 'approved';
                        $apBadge = match($apStatus) {
                            'approved' => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'معتمد'],
                            'rejected' => ['bg-rose-50 text-rose-700 border-rose-200', 'مرفوض'],
                            default    => ['bg-slate-100 text-slate-600 border-slate-200', \App\Support\StaffConstants::approvalStatusLabel($apStatus)],
                        };
                    @endphp
                    <div class="border border-slate-200 rounded-lg bg-white p-2.5 shadow-2xs text-xs space-y-2">
                        <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-1.5">
                            <div class="min-w-0">
                                <div class="font-extrabold text-primary truncate">
                                    @if($emp)
                                        <a href="{{ route('employees.show', $emp->employee_id) }}" class="hover:underline">{{ $emp->full_name_ar }}</a>
                                    @else
                                        —
                                    @endif
                                </div>
                                <div class="font-mono text-2xs-plus font-bold text-slate-600 mt-0.5">{{ $con->contract_number ?? '—' }}</div>
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <span class="px-1.5 py-0.5 rounded text-2xs font-medium border {{ $statusBadge[0] }}">{{ $statusBadge[1] }}</span>
                                <span class="px-1.5 py-0.5 rounded text-2xs font-medium border {{ $apBadge[0] }}">{{ $apBadge[1] }}</span>
                                @if($emp)
                                    <a href="{{ route('employees.contracts.print', [$emp->employee_id, $con->contract_id]) }}" target="_blank" class="p-1 text-slate-500 hover:text-primary" title="طباعة نموذج العقد">
                                        <i class="fa-solid fa-print"></i>
                                    </a>
                                @endif
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-1.5 text-compact">
                            <div class="col-span-2 bg-slate-50 rounded px-2 py-1 min-w-0">
                                <span class="block text-2xs text-slate-500">الكلية / القسم</span>
                                <strong class="text-slate-800 break-words">{{ $faculty?->unit_name_ar ?? '—' }}</strong>
                                @if($dept)
                                    <span class="block text-2xs text-slate-500">{{ $dept->unit_name_ar }}</span>
                                @endif
                            </div>
                            <div class="bg-slate-50 rounded px-2 py-1">
                                <span class="block text-2xs text-slate-500">التصنيف / نظام الأجر</span>
                                <strong class="text-slate-800">{{ $emp?->hourlyContractor ? \App\Support\StaffConstants::hourlyClassificationLabel($emp->hourlyContractor->job_classification) : 'غير محدد' }} · {{ $con->wage_system_label }}</strong>
                            </div>
                            <div class="bg-slate-50 rounded px-2 py-1">
                                <span class="block text-2xs text-slate-500">الأجر / الساعات</span>
                                <strong class="font-mono text-slate-800">{{ $con->approved_wage !== null ? number_format((float) $con->approved_wage, 2) : '—' }} ({{ $con->weekly_hours ?? '—' }} س)</strong>
                            </div>
                            <div class="bg-primary/5 border border-primary/15 rounded px-2 py-1">
                                <span class="block text-2xs text-primary">المستحق الشهري</span>
                                <strong class="font-mono text-slate-900">{{ $con->estimated_monthly_due !== null ? number_format($con->estimated_monthly_due, 2) : '—' }}</strong>
                            </div>
                            <div class="bg-slate-50 rounded px-2 py-1">
                                <span class="block text-2xs text-slate-500">فترة العقد</span>
                                <strong class="font-mono text-2xs-plus text-slate-700">{{ $con->contract_start_date?->format('Y-m-d') ?? '—' }} → {{ $con->contract_end_date?->format('Y-m-d') ?? '—' }}</strong>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="py-10 text-center text-slate-400 text-xs border border-slate-200 rounded-lg bg-white">لا توجد عقود مطابقة لمعايير التصفية.</div>
                @endforelse
            </div>

            {{-- جدول الديسكتوب والطباعة --}}
            <div class="hidden md:block print:block flex-1 overflow-y-auto overflow-x-auto no-scrollbar min-h-0">
                <table class="w-full text-right text-xs border-collapse">
                    <thead class="bg-white text-slate-800 font-bold sticky top-0 z-20 border-b border-slate-200 shadow-2xs select-none">
                        <tr>
                            <th class="py-2.5 px-2.5 w-10 text-center text-slate-500">#</th>
                            <th class="py-2.5 px-2.5">رقم العقد</th>
                            <th class="py-2.5 px-2.5">اسم المتعاقد</th>
                            <th class="py-2.5 px-2.5">التصنيف</th>
                            <th class="py-2.5 px-2.5">الكلية / القسم</th>
                            <th class="py-2.5 px-2.5">نظام الأجر</th>
                            <th class="py-2.5 px-2.5 text-center">الأجر</th>
                            <th class="py-2.5 px-2.5 text-center">ساعات</th>
                            <th class="py-2.5 px-2.5 text-center">المستحق الشهري</th>
                            <th class="py-2.5 px-2.5 text-center">البداية</th>
                            <th class="py-2.5 px-2.5 text-center">الانتهاء</th>
                            <th class="py-2.5 px-2.5 text-center">الحالة</th>
                            <th class="py-2.5 px-2.5 text-center">الاعتماد</th>
                            <th class="py-2.5 px-2.5 text-center print:hidden">طباعة</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($contracts as $idx => $con)
                            @php
                                $emp = $con->employee;
                                $ou = $emp?->current_unit;
                                $faculty = $ou?->parent ?? $ou;
                                $dept = ($ou && $ou->parent_unit_id) ? $ou : null;
                                $statusBadge = match($con->contract_status) {
                                    'active'   => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'نشط'],
                                    'expired'  => ['bg-rose-50 text-rose-700 border-rose-200', 'منتهٍ'],
                                    default    => ['bg-slate-100 text-slate-600 border-slate-200', $con->contract_status === 'upcoming' ? 'قادم' : 'غير محدد'],
                                };
                                $apStatus = $emp?->approval_status ?? 'approved';
                                $apBadge = match($apStatus) {
                                    'approved' => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'معتمد'],
                                    'rejected' => ['bg-rose-50 text-rose-700 border-rose-200', 'مرفوض'],
                                    default    => ['bg-slate-100 text-slate-600 border-slate-200', \App\Support\StaffConstants::approvalStatusLabel($apStatus)],
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition {{ $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30' }}">
                                <td class="py-2 px-2.5 text-center font-mono text-slate-400">{{ $idx + 1 }}</td>
                                <td class="py-2 px-2.5 font-mono font-bold text-slate-900 whitespace-nowrap">{{ $con->contract_number ?? '—' }}</td>
                                <td class="py-2 px-2.5 font-semibold text-primary">
                                    @if($emp)
                                        <a href="{{ route('employees.show', $emp->employee_id) }}" class="hover:underline">{{ $emp->full_name_ar }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="py-2 px-2.5 text-slate-700 whitespace-nowrap">{{ $emp?->hourlyContractor ? \App\Support\StaffConstants::hourlyClassificationLabel($emp->hourlyContractor->job_classification) : 'غير محدد' }}</td>
                                <td class="py-2 px-2.5 text-slate-600">
                                    <div>{{ $faculty?->unit_name_ar ?? '—' }}</div>
                                    @if($dept)
                                        <div class="text-2xs-plus text-slate-400">{{ $dept->unit_name_ar }}</div>
                                    @endif
                                </td>
                                <td class="py-2 px-2.5 font-semibold text-slate-700 whitespace-nowrap">{{ $con->wage_system_label }}</td>
                                <td class="py-2 px-2.5 text-center font-mono whitespace-nowrap">{{ $con->approved_wage !== null ? number_format((float) $con->approved_wage, 2) : '—' }}</td>
                                <td class="py-2 px-2.5 text-center font-mono">{{ $con->weekly_hours ?? '—' }}</td>
                                <td class="py-2 px-2.5 text-center font-mono font-bold text-slate-800 whitespace-nowrap">{{ $con->estimated_monthly_due !== null ? number_format($con->estimated_monthly_due, 2) : '—' }}</td>
                                <td class="py-2 px-2.5 text-center font-mono text-slate-600 whitespace-nowrap">{{ $con->contract_start_date?->format('Y-m-d') ?? '—' }}</td>
                                <td class="py-2 px-2.5 text-center font-mono text-slate-600 whitespace-nowrap">{{ $con->contract_end_date?->format('Y-m-d') ?? '—' }}</td>
                                <td class="py-2 px-2.5 text-center whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-2xs-plus font-medium border {{ $statusBadge[0] }}">
                                        {{ $statusBadge[1] }}
                                    </span>
                                </td>
                                <td class="py-2 px-2.5 text-center whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-2xs-plus font-medium border {{ $apBadge[0] }}">
                                        {{ $apBadge[1] }}
                                    </span>
                                </td>
                                <td class="py-2 px-2.5 text-center print:hidden">
                                    @if($emp)
                                        <a href="{{ route('employees.contracts.print', [$emp->employee_id, $con->contract_id]) }}" target="_blank" class="text-slate-500 hover:text-primary font-bold" title="طباعة نموذج العقد">
                                            <i class="fa-solid fa-print"></i>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="14" class="py-10 text-center text-slate-400 text-xs">لا توجد عقود مطابقة لمعايير التصفية.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($contracts->count() > 0)
                <div class="shrink-0 bg-slate-50 border-t border-slate-200 px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
                    <span class="text-slate-700">إجمالي المستحق الشهري التقديري للعقود المعروضة:</span>
                    <span class="font-mono text-slate-900 font-extrabold text-sm">{{ number_format($financialSummary['displayed_estimated_due'], 2) }}</span>
                </div>
            @endif

            @if($contracts instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $contracts->hasPages())
                <div class="p-2.5 border-t border-slate-200 bg-slate-50 text-xs print:hidden">
                    {{ $contracts->links() }}
                </div>
            @endif
            <x-browse-cap-banner
                :capReached="$contractsCapReached ?? false"
                :actualTotal="$contractsActualTotal ?? 0"
                searchTarget="#contractors-filter-form input[name='search']" />
        </div>

    </div>

    <style>
        @media print {
            @page {
                size: A4 landscape;
                margin: 5mm 6mm;
            }
            #reports-workspace,
            #reports-workspace > div:not(.print\:hidden),
            #reports-workspace .overflow-auto:not(.hidden):not(.print\:hidden),
            #reports-workspace .overflow-x-auto:not(.hidden):not(.print\:hidden),
            #reports-workspace .overflow-y-auto:not(.hidden):not(.print\:hidden) {
                width: 100% !important;
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
                background: transparent !important;
                overflow: visible !important;
                height: auto !important;
                max-height: none !important;
                display: block !important;
                border: none !important;
                box-shadow: none !important;
            }
            #reports-workspace thead {
                position: static !important;
                display: table-header-group !important;
            }
            #reports-workspace table {
                width: 100% !important;
                max-width: 100% !important;
                table-layout: fixed !important;
                border-collapse: collapse !important;
                white-space: normal !important;
            }
            #reports-workspace tr,
            #reports-workspace th,
            #reports-workspace td {
                white-space: normal !important;
                overflow-wrap: break-word !important;
                word-break: break-word !important;
                padding: 2px 3px !important;
                font-size: 8px !important;
                line-height: 1.25 !important;
                border: 1px solid #64748b !important;
            }
            #reports-workspace thead th {
                background-color: #e2e8f0 !important;
                color: #0f172a !important;
                font-weight: 800 !important;
                border-color: #334155 !important;
            }
            #reports-workspace th:first-child,
            #reports-workspace td:first-child {
                width: 24px !important;
            }
        }
    </style>

</div>
@endsection
