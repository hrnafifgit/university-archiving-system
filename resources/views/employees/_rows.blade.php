@forelse($employees as $index => $emp)
    @php
        $rowNum = isset($startIndex) ? ($startIndex + $loop->iteration) : ($loop->iteration);
        $unit = $emp->current_unit;
        $branchUnit = $unit?->rootBranchUnit();
        $subDeptUnit = $unit?->subUnitOrDepartment();
        $collegeName = $branchUnit?->unit_name_ar ?? $unit?->unit_name_ar ?? '—';
        $deptName = $subDeptUnit?->unit_name_ar ?? ($unit?->unit_name_ar ?? '—');
        $empRec = $emp->active_employment;
        $acadRank = $emp->current_academic_rank;
        $canSwipeEditEmp = \App\Models\AppUser::canCurrent('employees.update');
    @endphp
    <tr class="employee-row hover:bg-slate-50/80 transition cursor-pointer select-none {{ $rowNum % 2 == 0 ? 'bg-slate-50/30' : 'bg-white' }} {{ ! $emp->is_active ? 'opacity-65' : '' }}"
        onclick="selectEmployeeRow(this, event)"
        ondblclick="openSelectedEmployeeRow(this, event)"
        data-swipe-row
        data-swipe-right-url="{{ route('employees.show', $emp->employee_id) }}"
        data-swipe-right-label="التفاصيل"
        data-swipe-right-icon="fa-solid fa-id-card"
        data-swipe-right-tone="emerald"
        @if($canSwipeEditEmp)
        data-swipe-left-url="{{ route('employees.edit', $emp->employee_id) }}"
        data-swipe-left-label="تعديل"
        data-swipe-left-icon="fa-solid fa-pen-to-square"
        data-swipe-left-tone="amber"
        @endif
        data-emp-id="{{ $emp->employee_id }}"
        data-show-url="{{ route('employees.show', $emp->employee_id) }}"
        data-edit-url="{{ route('employees.edit', $emp->employee_id) }}"
        data-toggle-url="{{ route('employees.toggle_active', $emp->employee_id) }}"
        data-is-active="{{ $emp->is_active ? '1' : '0' }}">
        <td class="py-2.5 px-2.5 text-center text-slate-400 font-mono text-xs">{{ $rowNum }}</td>
        <td class="py-2.5 px-2.5 font-mono font-bold text-slate-800 text-center text-xs whitespace-nowrap">
            {{ $emp->employee_number ?? '—' }}
        </td>
        <td class="py-2.5 px-2.5 font-bold text-slate-900 hover:text-primary transition">
            <div class="flex items-center gap-2 min-w-0">
                @if($emp->photoDocument?->currentVersion)
                    <img src="{{ route('archive.preview', $emp->photoDocument->currentVersion->document_version_id) }}" width="24" height="24" loading="lazy" decoding="async" class="w-6 h-6 rounded-full object-cover shrink-0 border border-slate-200" alt="">
                @else
                    <span class="w-6 h-6 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-2xs shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                @endif
                <a href="{{ route('employees.show', $emp->employee_id) }}"
                   class="truncate max-w-[220px] hover:text-primary hover:underline focus:outline-none"
                   title="{{ $emp->full_name_ar }}">{{ $emp->full_name_ar }}</a>
                @if($emp->hasDualRoleConflict())
                    <span class="px-1.5 py-0.5 rounded text-2xs font-semibold border shrink-0 bg-white text-rose-700 border-rose-200" title="{{ $emp->dual_role_conflict_note }}">
                        تضارب مسار
                    </span>
                @endif
            </div>
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            <x-staff-type-badge :employee="$emp" variant="compact" />
        </td>
        <td class="py-2.5 px-2.5 text-slate-700 truncate max-w-[200px]" title="{{ $collegeName }}{{ $deptName !== '—' && $deptName !== $collegeName ? ' — ' . $deptName : '' }}">
            {{ $deptName !== '—' && $deptName !== $collegeName ? $deptName : $collegeName }}
        </td>
        <td class="py-2.5 px-2.5 text-slate-800 font-medium truncate max-w-[150px]">
            @if($emp->isAcademic())
                <span class="text-slate-800 font-semibold">{{ $acadRank?->rank_name_ar ?? 'عضو هيئة تدريس' }}</span>
            @elseif($emp->isAdministrative())
                <span class="text-slate-800 font-semibold">{{ $empRec?->jobTitle?->title_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'كادر إداري' }}</span>
            @elseif($emp->isHourly())
                <span class="text-slate-700 font-medium text-compact">{{ $emp->hourlyContractor?->weekly_hours ? $emp->hourlyContractor->weekly_hours . ' ساعة/أسبوع' : 'متعاقد تدريس' }}</span>
            @else
                <span class="text-slate-400">—</span>
            @endif
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            @if(! $emp->is_active)
                <x-status-badge label="معطّل (0)" tone="danger" class="select-none" />
            @else
                @php
                    $statusName = $empRec?->employmentStatus?->status_name_ar;
                    $isEmpActive = $statusName !== null
                        ? in_array($statusName, ['موجود', 'على رأس العمل'], true)
                        : (bool) $emp->is_active_record;
                @endphp
                <x-status-badge
                    :label="$statusName ?? ($emp->is_active_record ? 'موجود' : 'مؤرشف')"
                    :tone="$isEmpActive ? 'success' : 'neutral'"
                    class="select-none" />
            @endif
        </td>
    </tr>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <x-empty-state id="empty-records-row" colspan="7" icon="fa-solid fa-folder-open" title="لا توجد نتائج مطابقة لمعايير البحث." />
    @endif
@endforelse
