@forelse($employeeList as $emp)
    @php
        $isSelected = $employee && $employee->employee_id === $emp->employee_id;
        $isEmpAcademic = method_exists($emp, 'primaryCategory') && $emp->primaryCategory() === 'academic';
        $linkParams = ['type' => 'individual', 'employee_id' => $emp->employee_id];
        if (($previewMode ?? request('view')) === 'id_card') {
            $linkParams['view'] = 'id_card';
        }
    @endphp
    <a href="{{ route('reports.index', $linkParams) }}"
       data-emp-link
       data-emp-id="{{ $emp->employee_id }}"
       class="p-1.5 px-2 block transition hover:bg-slate-50 {{ $isSelected ? 'bg-primary-surface border-r-3 border-primary font-bold' : '' }}">
        <div class="text-xs text-dark truncate">{{ $emp->full_name_ar }}</div>
        <div class="flex items-center justify-between gap-1 text-2xs text-muted font-mono">
            <span class="truncate">{{ $emp->employee_number ?? '-' }}</span>
            <span class="font-sans px-1 py-px rounded text-[9px] font-bold shrink-0 {{ $isEmpAcademic ? 'bg-[#d6e8f0] text-[#0b3d6d]' : 'bg-slate-100 text-slate-600' }}">
                {{ $isEmpAcademic ? 'أكاديمي' : 'إداري' }}
            </span>
        </div>
    </a>
@empty
    <div class="p-4 text-center text-slate-400 text-xs">لا يوجد كادر مطابق</div>
@endforelse
