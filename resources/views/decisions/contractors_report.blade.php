@extends('layouts.app')

@section('title', 'جامعة إب - تقرير عقود المتعاقدين والمستحقات')

@section('content')
<div id="reports-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-hidden transition-opacity duration-150">

    @include('reports.partials._tabs_bar', ['activeTab' => 'contractors'])

    <div class="flex-1 flex flex-col gap-2.5 pb-6 lg:min-h-0 overflow-y-auto print:overflow-visible">

    {{-- ترويسة التقرير للطباعة فقط --}}
    <div class="hidden print:flex items-center justify-between border-b-2 border-primary pb-2 mb-2">
        <div class="text-right">
            <div class="text-[10px] font-bold text-slate-600">الجمهورية اليمنية — جامعة إب</div>
            <h2 class="text-sm font-black text-primary">تقرير عقود المتعاقدين وحالاتها والمستحقات التقديرية</h2>
        </div>
        <x-university-logo class="w-10 h-10" />
        <div class="text-left font-mono text-[10px] text-slate-600">
            <div>التاريخ: <strong>{{ date('Y-m-d') }}م</strong></div>
            <div>العقود المعروضة: <strong>{{ $contracts->count() }}</strong></div>
        </div>
    </div>

    {{-- شريط الفلاتر الشامل --}}
    <div class="bg-white border border-slate-200 rounded-lg p-2.5 shadow-xs print:hidden">
        <form method="GET" action="{{ route('reports.contractors') }}" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2 text-xs">
            <select name="contract_status" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded text-slate-700 font-medium focus:outline-none focus:border-primary">
                <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>كل الحالات</option>
                <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>نشط</option>
                <option value="expiring_soon" {{ $statusFilter === 'expiring_soon' ? 'selected' : '' }}>ينتهي خلال 30 يوماً</option>
                <option value="expired" {{ $statusFilter === 'expired' ? 'selected' : '' }}>منتهٍ</option>
                <option value="upcoming" {{ $statusFilter === 'upcoming' ? 'selected' : '' }}>قادم</option>
            </select>

            <select name="faculty_id" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded text-slate-700 font-medium focus:outline-none focus:border-primary">
                <option value="all">كل الكليات والمراكز</option>
                @foreach($faculties as $fac)
                    <option value="{{ $fac->organizational_unit_id }}" {{ request('faculty_id') === $fac->organizational_unit_id ? 'selected' : '' }}>{{ $fac->unit_name_ar }}</option>
                @endforeach
            </select>

            <select name="job_classification" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded text-slate-700 font-medium focus:outline-none focus:border-primary">
                <option value="all">كل التصنيفات</option>
                <option value="أكاديمي" {{ request('job_classification') === 'أكاديمي' ? 'selected' : '' }}>أكاديمي</option>
                <option value="إداري" {{ request('job_classification') === 'إداري' ? 'selected' : '' }}>إداري</option>
                <option value="فني" {{ request('job_classification') === 'فني' ? 'selected' : '' }}>فني</option>
            </select>

            <select name="wage_system" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded text-slate-700 font-medium focus:outline-none focus:border-primary">
                <option value="all">كل أنظمة الأجر</option>
                <option value="hourly" {{ request('wage_system') === 'hourly' ? 'selected' : '' }}>بالساعة</option>
                <option value="monthly" {{ request('wage_system') === 'monthly' ? 'selected' : '' }}>شهري</option>
            </select>

            <select name="approval_status" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded text-slate-700 font-medium focus:outline-none focus:border-primary">
                <option value="all">كل حالات الاعتماد</option>
                <option value="approved" {{ request('approval_status') === 'approved' ? 'selected' : '' }}>معتمد ومدرج رسمياً</option>
                <option value="pending" {{ request('approval_status') === 'pending' ? 'selected' : '' }}>قيد انتظار الاعتماد</option>
                <option value="under_review" {{ request('approval_status') === 'under_review' ? 'selected' : '' }}>قيد المراجعة</option>
            </select>

            <select name="contract_year" onchange="this.form.requestSubmit()" class="bg-slate-50 border border-slate-300 px-2 py-1.5 rounded font-mono text-slate-700 font-medium focus:outline-none focus:border-primary">
                <option value="">كل السنوات</option>
                @foreach($availableYears as $yr)
                    <option value="{{ $yr }}" {{ (string) request('contract_year') === (string) $yr ? 'selected' : '' }}>{{ $yr }}</option>
                @endforeach
            </select>

            <input type="text" name="search" value="{{ request('search') }}" placeholder="بحث بالاسم أو رقم العقد..."
                   class="bg-slate-50 border border-slate-300 px-2.5 py-1.5 rounded text-slate-700 focus:outline-none focus:border-primary">

            <div class="flex items-center gap-1">
                <button type="submit" class="flex-1 bg-slate-800 hover:bg-slate-900 text-white font-bold px-2.5 py-1.5 rounded cursor-pointer">تطبيق</button>
                @if(request()->anyFilled(['faculty_id', 'job_classification', 'wage_system', 'approval_status', 'contract_year', 'search']) || ($statusFilter !== 'all'))
                    <a href="{{ route('reports.contractors') }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded border border-slate-300 font-bold" title="تصفير">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- بطاقات الملخص --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 print:hidden">
        <a href="{{ route('reports.contractors', ['contract_status' => 'all']) }}"
           class="bg-white border border-slate-200 hover:border-primary rounded-lg p-3 shadow-2xs transition">
            <div class="text-[11px] text-slate-500 font-semibold">إجمالي العقود</div>
            <div class="text-lg font-extrabold text-slate-900 font-mono mt-0.5">{{ number_format($summary['total']) }}</div>
        </a>

        <a href="{{ route('reports.contractors', ['contract_status' => 'active']) }}"
           class="bg-emerald-50/70 border border-emerald-200 hover:border-emerald-400 rounded-lg p-3 shadow-2xs transition">
            <div class="text-[11px] text-emerald-700 font-semibold">عقود نشطة</div>
            <div class="text-lg font-extrabold text-emerald-900 font-mono mt-0.5">{{ number_format($summary['active']) }}</div>
        </a>

        <a href="{{ route('reports.contractors', ['contract_status' => 'expiring_soon']) }}"
           class="bg-amber-50/70 border border-amber-200 hover:border-amber-400 rounded-lg p-3 shadow-2xs transition">
            <div class="text-[11px] text-amber-800 font-semibold">تنتهي خلال 30 يوم</div>
            <div class="text-lg font-extrabold text-amber-900 font-mono mt-0.5">{{ number_format($summary['expiring_soon']) }}</div>
        </a>

        <a href="{{ route('reports.contractors', ['contract_status' => 'expired']) }}"
           class="bg-rose-50/70 border border-rose-200 hover:border-rose-400 rounded-lg p-3 shadow-2xs transition">
            <div class="text-[11px] text-rose-700 font-semibold">عقود منتهية</div>
            <div class="text-lg font-extrabold text-rose-900 font-mono mt-0.5">{{ number_format($summary['expired']) }}</div>
        </a>

        <a href="{{ route('reports.contractors', ['contract_status' => 'upcoming']) }}"
           class="bg-sky-50/70 border border-sky-200 hover:border-sky-400 rounded-lg p-3 shadow-2xs transition">
            <div class="text-[11px] text-sky-800 font-semibold">عقود قادمة</div>
            <div class="text-lg font-extrabold text-sky-900 font-mono mt-0.5">{{ number_format($summary['upcoming']) }}</div>
        </a>

        <div class="bg-indigo-50/70 border border-indigo-200 rounded-lg p-3 shadow-2xs">
            <div class="text-[11px] text-indigo-800 font-semibold">مستحقات نشطة تقديرية/شهر</div>
            <div class="text-base font-extrabold text-indigo-950 font-mono mt-0.5">{{ number_format($financialSummary['active_total_due'], 2) }}</div>
            <div class="text-[10px] text-indigo-700 font-mono">شهري: {{ number_format($financialSummary['active_monthly_due'], 0) }} | ساعة: {{ number_format($financialSummary['active_hourly_due'], 0) }}</div>
        </div>
    </div>

    {{-- جدول العقود --}}
    <div class="bg-white border border-slate-200 rounded-lg shadow-2xs overflow-hidden print:border-slate-400">
        <div class="px-3.5 py-2.5 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-xs font-extrabold text-slate-800">تفاصيل عقود المتعاقدين</h2>
            <div class="flex items-center gap-3 text-[11px] font-mono text-slate-600">
                @if(($summary['pending_approval'] ?? 0) > 0)
                    <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-sans font-bold">
                        بانتظار الاعتماد: {{ $summary['pending_approval'] }}
                    </span>
                @endif
                <span>الإجمالي المعروض: <strong>{{ number_format($contracts->count()) }}</strong></span>
                <span>إجمالي المستحق الشهري التقديري: <strong class="text-primary">{{ number_format($financialSummary['displayed_estimated_due'], 2) }}</strong></span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs border-collapse">
                <thead class="bg-slate-50 text-slate-700 font-bold border-b border-slate-200 text-[11px]">
                    <tr>
                        <th class="py-2 px-2.5">م</th>
                        <th class="py-2 px-2.5">رقم العقد</th>
                        <th class="py-2 px-2.5">اسم المتعاقد</th>
                        <th class="py-2 px-2.5">تصنيف الوظيفة</th>
                        <th class="py-2 px-2.5 text-center">أول تعاقد</th>
                        <th class="py-2 px-2.5">الكلية / القسم</th>
                        <th class="py-2 px-2.5">نظام الأجر</th>
                        <th class="py-2 px-2.5 text-center">الأجر المعتمد</th>
                        <th class="py-2 px-2.5 text-center">ساعات/أسبوع</th>
                        <th class="py-2 px-2.5 text-center">المستحق الشهري</th>
                        <th class="py-2 px-2.5 text-center">البداية</th>
                        <th class="py-2 px-2.5 text-center">الانتهاء</th>
                        <th class="py-2 px-2.5 text-center">الحالة</th>
                        <th class="py-2 px-2.5 text-center">الاعتماد</th>
                        <th class="py-2 px-2.5 text-center print:hidden">العقد</th>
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
                                'upcoming' => ['bg-sky-50 text-sky-700 border-sky-200', 'قادم'],
                                default    => ['bg-slate-100 text-slate-600 border-slate-200', 'غير محدد'],
                            };
                            $apStatus = $emp?->approval_status ?? 'approved';
                            $apBadge = match($apStatus) {
                                'approved' => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'معتمد'],
                                'rejected' => ['bg-rose-50 text-rose-700 border-rose-200', 'مرفوض'],
                                default => ['bg-amber-50 text-amber-800 border-amber-200', \App\Support\StaffConstants::approvalStatusLabel($apStatus)],
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="py-2 px-2.5 font-mono text-slate-500">{{ $idx + 1 }}</td>
                            <td class="py-2 px-2.5 font-mono font-bold text-slate-900">{{ $con->contract_number ?? '—' }}</td>
                            <td class="py-2 px-2.5 font-semibold text-primary">
                                @if($emp)
                                    <a href="{{ route('employees.show', $emp->employee_id) }}" class="hover:underline">{{ $emp->full_name_ar }}</a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="py-2 px-2.5 font-semibold text-slate-700">{{ $emp?->hourlyContractor?->job_classification ?? 'غير محدد' }}</td>
                            <td class="py-2 px-2.5 text-center font-mono text-slate-600">{{ $emp?->hourlyContractor?->first_contract_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="py-2 px-2.5 text-slate-600">
                                <div>{{ $faculty?->unit_name_ar ?? '—' }}</div>
                                @if($dept)
                                    <div class="text-[10px] text-slate-400">{{ $dept->unit_name_ar }}</div>
                                @endif
                            </td>
                            <td class="py-2 px-2.5 font-bold">{{ $con->wage_system_label }}</td>
                            <td class="py-2 px-2.5 text-center font-mono">{{ $con->approved_wage !== null ? number_format((float) $con->approved_wage, 2) : '—' }}</td>
                            <td class="py-2 px-2.5 text-center font-mono">{{ $con->weekly_hours ?? '—' }}</td>
                            <td class="py-2 px-2.5 text-center font-mono font-bold text-slate-800">{{ $con->estimated_monthly_due !== null ? number_format($con->estimated_monthly_due, 2) : '—' }}</td>
                            <td class="py-2 px-2.5 text-center font-mono">{{ $con->contract_start_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="py-2 px-2.5 text-center font-mono">{{ $con->contract_end_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="py-2 px-2.5 text-center">
                                <span class="px-2 py-0.5 rounded text-[10.5px] font-bold border {{ $statusBadge[0] }}">
                                    {{ $statusBadge[1] }}
                                </span>
                            </td>
                            <td class="py-2 px-2.5 text-center">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $apBadge[0] }}">
                                    {{ $apBadge[1] }}
                                </span>
                            </td>
                            <td class="py-2 px-2.5 text-center print:hidden">
                                @if($emp)
                                    <a href="{{ route('employees.contracts.print', [$emp->employee_id, $con->contract_id]) }}" target="_blank" class="text-primary hover:text-primary-dark font-bold" title="طباعة نموذج العقد">
                                        <i class="fa-solid fa-print"></i>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="15" class="py-8 text-center text-slate-400 text-xs">لا توجد عقود مطابقة لمعايير التصفية.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if($contracts->count() > 0)
                    <tfoot class="bg-slate-100 border-t-2 border-slate-300 font-bold text-xs">
                        <tr>
                            <td colspan="9" class="py-2 px-3 text-left text-slate-700">إجمالي المستحق الشهري التقديري للعقود المعروضة:</td>
                            <td class="py-2 px-2.5 text-center font-mono text-primary font-black">{{ number_format($financialSummary['displayed_estimated_due'], 2) }}</td>
                            <td colspan="5"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    </div>

</div>
@endsection

@section('scripts')
@include('reports.partials._workspace_scripts')
@endsection
