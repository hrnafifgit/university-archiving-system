@forelse($rosterEmployees as $idx => $emp)
    @php
        $rowSerial = isset($startIndex) ? ($startIndex + $loop->iteration) : ((method_exists($rosterEmployees, 'firstItem') && $rosterEmployees->firstItem()) ? ($rosterEmployees->firstItem() + $idx) : ($idx + 1));
        $empRec = $emp->active_employment;
        $ou = $emp->current_unit;
        $faculty = $ou?->rootBranchUnit() ?? $ou;
        $dept = $ou?->subUnitOrDepartment();
        $earliestRankHistory = $emp->academicStaff?->rankHistories->sortBy('start_date')->first();
        $firstAppDate = $emp->first_appointment_date
            ?? $emp->academicStaff?->academic_appointment_date
            ?? $emp->administrativeStaff?->admin_appointment_date
            ?? $empRec?->start_date;
        $canSwipeEditRosterEmp = \App\Models\AppUser::canCurrent('employees.update');
    @endphp
    <tr class="hover:bg-slate-50 {{ $rowSerial % 2 == 0 ? 'bg-slate-50/60' : '' }}"
        data-swipe-row
        data-swipe-right-url="{{ route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]) }}"
        data-swipe-right-label="بيان الحالة"
        data-swipe-right-icon="fa-solid fa-file-contract"
        data-swipe-right-tone="emerald"
        @if($canSwipeEditRosterEmp)
        data-swipe-left-url="{{ route('employees.edit', $emp->employee_id) }}"
        data-swipe-left-label="تعديل"
        data-swipe-left-icon="fa-solid fa-pen-to-square"
        data-swipe-left-tone="amber"
        @endif>
        <td class="p-1 border border-slate-300 text-center font-mono font-bold">{{ $rowSerial }}</td>
        <td class="p-1 border border-slate-300 font-bold text-primary">
            <a href="{{ route('reports.index', ['type' => 'individual', 'employee_id' => $emp->employee_id]) }}" class="hover:underline">
                {{ $emp->full_name_ar }}
            </a>
        </td>
        <td class="p-1 border border-slate-300 text-center">{{ \App\Support\StaffConstants::genderLabel($emp->gender) }}</td>
        <td class="p-1 border border-slate-300 text-center font-mono">{{ $emp->date_of_birth ? $emp->date_of_birth->format('Y') : '-' }}</td>
        <td class="p-1 border border-slate-300 text-center font-semibold">{{ $empRec?->jobPosition?->position_name_ar ?? 'غير محدد' }}</td>
        <td class="p-1 border border-slate-300 text-center font-mono">{{ $emp->national_id ?? '-' }}</td>
        <td class="p-1 border border-slate-300 text-center font-mono font-bold">{{ $emp->employee_number ?? '-' }}</td>
        <td class="p-1 border border-slate-300">{{ $empRec?->jobTitle?->title_name_ar ?? 'غير محدد' }}</td>
        <td class="p-1 border border-slate-300 text-center">{{ $emp->current_job_grade?->grade_name_ar ?? 'غير محدد' }}</td>
        <td class="p-1 border border-slate-300 text-center font-mono">{{ $firstAppDate ? $firstAppDate->format('Y-m-d') : '-' }}</td>
        <td class="p-1 border border-slate-300 text-slate-600">{{ $emp->appointingAuthority?->name_ar ?? ($faculty?->unit_name_ar ?? '-') }}</td>
        <td class="p-1 border border-slate-300 text-center font-mono">{{ $emp->academicStaff?->academic_appointment_date ? $emp->academicStaff->academic_appointment_date->format('Y-m-d') : '-' }}</td>
        <td class="p-1 border border-slate-300 font-medium">{{ $emp->appointmentQualLevel?->level_name_ar ?? 'غير محدد' }}</td>
        <td class="p-1 border border-slate-300 text-center">{{ $earliestRankHistory?->academicRank?->rank_name_ar ?? '-' }}</td>
        <td class="p-1 border border-slate-300 font-bold">{{ $faculty?->unit_name_ar ?? 'غير محدد' }}</td>
        <td class="p-1 border border-slate-300">{{ $dept?->unit_name_ar ?? '-' }}</td>
        <td class="p-1 border border-slate-300 text-center font-bold text-primary">{{ $emp->current_academic_rank?->rank_name_ar ?? ($empRec?->jobTitle?->title_name_ar ?? '-') }}</td>
        <td class="p-1 border border-slate-300 text-center font-bold text-emerald-800">{{ $empRec?->employmentStatus?->status_name_ar ?? 'غير محدد' }}</td>
    </tr>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <tr>
            <td colspan="18" class="p-8 text-center text-slate-400 font-bold">
                لا توجد سجلات مطابقة للفلترة الحالية.
            </td>
        </tr>
    @endif
@endforelse
