@forelse($contracts as $idx => $con)
    @php
        $emp = $con->employee;
        $ou = $emp?->current_unit;
        $faculty = $ou?->rootBranchUnit() ?? $ou;
        $dept = $ou?->subUnitOrDepartment();
        $statusBadge = match($con->contract_status) {
            'active'   => ['bg-slate-100 text-primary border-primary/20', 'نشط'],
            'expired'  => ['bg-rose-50 text-rose-700 border-rose-200', 'منتهٍ'],
            default    => ['bg-slate-100 text-slate-600 border-slate-200', $con->contract_status === 'upcoming' ? 'قادم' : 'غير محدد'],
        };
    @endphp
    <div class="border border-slate-200 rounded-xl bg-white p-2.5 shadow-2xs text-xs space-y-1.5"
         @if($emp)
         data-swipe-row
         data-swipe-right-url="{{ route('employees.show', $emp->employee_id) }}"
         data-swipe-right-label="التفاصيل"
         data-swipe-right-icon="fa-solid fa-id-card"
         data-swipe-right-tone="emerald"
         data-swipe-left-url="{{ route('employees.contracts.print', [$emp->employee_id, $con->contract_id]) }}"
         data-swipe-left-target="_blank"
         data-swipe-left-label="طباعة العقد"
         data-swipe-left-icon="fa-solid fa-print"
         data-swipe-left-tone="sky"
         @endif>
        <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-1.5">
            <div class="min-w-0 flex-1">
                <div class="font-extrabold text-primary truncate">
                    @if($emp)
                        <a href="{{ route('employees.show', $emp->employee_id) }}" class="hover:underline">{{ $emp->full_name_ar }}</a>
                    @else
                        —
                    @endif
                </div>
                @if($con->contract_number)
                    <div class="font-mono text-2xs-plus font-bold text-slate-500 mt-0.5">{{ $con->contract_number }}</div>
                @endif
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
                <span class="px-2 py-0.5 rounded text-2xs font-bold border {{ $statusBadge[0] }}">{{ $statusBadge[1] }}</span>
                @if($emp)
                    <a href="{{ route('employees.contracts.print', [$emp->employee_id, $con->contract_id]) }}" target="_blank" class="p-1 text-slate-500 hover:text-primary" title="طباعة نموذج العقد">
                        <i class="fa-solid fa-print"></i>
                    </a>
                @endif
            </div>
        </div>
        <div class="grid grid-cols-2 gap-1.5 text-compact">
            <div class="col-span-2 bg-slate-50/80 border border-slate-100 rounded-lg px-2.5 py-1.5 min-w-0">
                <span class="block text-2xs text-slate-400">الكلية / القسم</span>
                <strong class="text-slate-800 break-words">{{ $faculty?->unit_name_ar ?? '—' }}</strong>
                @if($dept)
                    <span class="block text-2xs text-slate-500">{{ $dept->unit_name_ar }}</span>
                @endif
            </div>
            <div class="bg-slate-50/80 border border-slate-100 rounded-lg px-2.5 py-1.5">
                <span class="block text-2xs text-slate-400">التصنيف</span>
                <strong class="text-slate-800">{{ $emp?->hourlyContractor ? \App\Support\StaffConstants::hourlyClassificationLabel($emp->hourlyContractor->job_classification) : 'غير محدد' }}</strong>
            </div>
            <div class="bg-slate-50/80 border border-slate-100 rounded-lg px-2.5 py-1.5">
                <span class="block text-2xs text-slate-400">الساعات الأسبوعية</span>
                <strong class="font-mono text-slate-800">{{ $con->weekly_hours ?? '—' }} ساعة</strong>
            </div>
            <div class="col-span-2 bg-slate-50/80 border border-slate-100 rounded-lg px-2.5 py-1.5">
                <span class="block text-2xs text-slate-400">فترة العقد</span>
                <strong class="font-mono text-2xs-plus text-slate-700">{{ $con->contract_start_date?->format('Y-m-d') ?? '—' }} → {{ $con->contract_end_date?->format('Y-m-d') ?? '—' }}</strong>
            </div>
        </div>
    </div>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <div class="py-10 text-center text-slate-400 text-xs border border-slate-200 rounded-lg bg-white">لا توجد عقود مطابقة لمعايير التصفية.</div>
    @endif
@endforelse
