@forelse($employees as $index => $emp)
    @php
        $unit = $emp->current_unit;
        $branchUnit = $unit?->rootBranchUnit();
        $subDeptUnit = $unit?->subUnitOrDepartment();
        $collegeName = $branchUnit?->unit_name_ar ?? $unit?->unit_name_ar ?? '—';
        $deptName = $subDeptUnit?->unit_name_ar ?? ($unit?->unit_name_ar ?? '—');
        $unitLabel = ($deptName !== '—' && $deptName !== $collegeName) ? $deptName : $collegeName;
        $empRec = $emp->active_employment;
        $acadRank = $emp->current_academic_rank;
        $roleLabel = $emp->isAcademic()
            ? ($acadRank?->rank_name_ar ?? 'عضو هيئة تدريس')
            : ($emp->isAdministrative()
                ? ($empRec?->jobTitle?->title_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'كادر إداري')
                : ($emp->isHourly()
                    ? ($emp->hourlyContractor?->weekly_hours ? $emp->hourlyContractor->weekly_hours . ' س/أسبوع' : 'متعاقد تدريس')
                    : '—'));
        $canSwipeEditEmp = \App\Models\AppUser::canCurrent('employees.update');
    @endphp
    <div class="employee-row px-3 py-2.5 bg-white hover:bg-slate-50/70 transition cursor-pointer select-none flex items-center gap-2.5 text-xs {{ ! $emp->is_active ? 'opacity-65' : '' }}"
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
        @if($emp->photoDocument?->currentVersion)
            <img src="{{ route('archive.preview', $emp->photoDocument->currentVersion->document_version_id) }}" width="32" height="32" loading="lazy" decoding="async" class="w-8 h-8 rounded-full object-cover shrink-0 border border-slate-200" alt="">
        @else
            <span class="w-8 h-8 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs shrink-0">
                <i class="fa-solid fa-user"></i>
            </span>
        @endif
        <div class="min-w-0 flex-1">
            <div class="flex items-center justify-between gap-2">
                <a href="{{ route('employees.show', $emp->employee_id) }}"
                   class="font-bold text-slate-900 hover:text-primary hover:underline truncate">{{ $emp->full_name_ar }}</a>
                <x-staff-type-badge :employee="$emp" variant="compact" class="shrink-0" />
            </div>
            <div class="text-2xs-plus text-slate-500 truncate mt-0.5 flex items-center gap-1">
                <span class="font-mono text-slate-400">{{ $emp->employee_number ?? '—' }}</span>
                <span>·</span>
                <span class="truncate">{{ $unitLabel }}</span>
                <span>·</span>
                <span class="text-slate-600 truncate">{{ $roleLabel }}</span>
            </div>
        </div>
    </div>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <x-empty-state id="empty-mobile-records" icon="fa-solid fa-folder-open" title="لا توجد نتائج مطابقة لمعايير البحث." class="bg-white" />
    @endif
@endforelse
