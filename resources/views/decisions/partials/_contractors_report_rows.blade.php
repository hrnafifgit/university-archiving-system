@forelse($contracts as $idx => $con)
    @php
        $rowSerial = ($startIndex ?? 0) + $loop->iteration;
        $emp = $con->employee;
        $ou = $emp?->current_unit;
        $faculty = $ou?->parent ?? $ou;
        $dept = ($ou && $ou->parent_unit_id) ? $ou : null;
        $statusBadge = match($con->contract_status) {
            'active'   => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'نشط'],
            'expired'  => ['bg-rose-50 text-rose-700 border-rose-200', 'منتهٍ'],
            default    => ['bg-slate-100 text-slate-600 border-slate-200', $con->contract_status === 'upcoming' ? 'قادم' : 'غير محدد'],
        };
    @endphp
    <tr class="hover:bg-slate-50/70 transition {{ $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30' }}"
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
        <td class="py-2 px-2.5 text-center font-mono text-slate-400">{{ $rowSerial }}</td>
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
        <td class="py-2 px-2.5 text-center font-mono">{{ $con->weekly_hours ?? '—' }}</td>
        <td class="py-2 px-2.5 text-center font-mono text-slate-600 whitespace-nowrap">{{ $con->contract_start_date?->format('Y-m-d') ?? '—' }}</td>
        <td class="py-2 px-2.5 text-center font-mono text-slate-600 whitespace-nowrap">{{ $con->contract_end_date?->format('Y-m-d') ?? '—' }}</td>
        <td class="py-2 px-2.5 text-center whitespace-nowrap">
            <span class="px-2 py-0.5 rounded text-2xs-plus font-medium border {{ $statusBadge[0] }}">
                {{ $statusBadge[1] }}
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
    @if(!isset($isAppend) || !$isAppend)
        <tr>
            <td colspan="10" class="py-10 text-center text-slate-400 text-xs">لا توجد عقود مطابقة لمعايير التصفية.</td>
        </tr>
    @endif
@endforelse
