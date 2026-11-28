@forelse($employeeList as $emp)
    @php $isSelected = $employee && $employee->employee_id === $emp->employee_id; @endphp
    <a href="{{ route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]) }}"
       data-emp-link
       data-emp-id="{{ $emp->employee_id }}"
       class="p-1.5 px-2 block transition hover:bg-slate-50 {{ $isSelected ? 'bg-primary-surface border-r-3 border-primary font-bold' : '' }}">
        <div class="text-xs text-dark truncate">{{ $emp->full_name_ar }}</div>
        <div class="text-[10px] text-muted font-mono flex items-center justify-between">
            <span>{{ $emp->employee_number ?? '-' }}</span>
            <span data-emp-active-badge class="text-primary font-bold text-[9px] {{ $isSelected ? '' : 'hidden' }}">معروض الآن</span>
        </div>
    </a>
@empty
    <div class="p-4 text-center text-slate-400 text-xs">لا يوجد كادر مطابق</div>
@endforelse
