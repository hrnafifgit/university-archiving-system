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
        $docsCount = $emp->documents_count ?? $emp->documents->count();
    @endphp
    <div class="p-3 bg-white hover:bg-slate-50/70 transition space-y-2.5 text-xs">
        <div class="flex items-start justify-between gap-2">
            <div class="flex items-start gap-2 min-w-0 flex-1">
                <input type="checkbox" value="{{ $emp->employee_id }}" class="emp-bulk-checkbox mt-2 rounded border-slate-300 text-primary focus:ring-primary cursor-pointer shrink-0 print:hidden" aria-label="تحديد {{ $emp->full_name_ar }}">
                <a href="{{ route('employees.show', $emp->employee_id) }}" class="flex items-center gap-2.5 min-w-0 flex-1 group">
                @if($emp->photoDocument?->currentVersion)
                    <img src="{{ route('archive.preview', $emp->photoDocument->currentVersion->document_version_id) }}" class="w-9 h-9 rounded-full object-cover shrink-0 border border-slate-200" alt="">
                @else
                    <span class="w-9 h-9 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs shrink-0">
                        <i class="fa-solid fa-user"></i>
                    </span>
                @endif
                <div class="min-w-0">
                    <div class="font-extrabold text-slate-900 group-hover:text-primary truncate">{{ $emp->full_name_ar }}</div>
                    <div class="text-compact text-slate-500 font-mono flex items-center gap-1.5 mt-0.5">
                        <span class="text-slate-400">#{{ $rowNum }}</span>
                        <span>•</span>
                        <span>{{ $emp->employee_number ?? 'بدون رقم' }}</span>
                    </div>
                </div>
            </a>
            </div>

            <div class="shrink-0">
                <x-staff-type-badge :employee="$emp" variant="card" />
            </div>
        </div>

        <div class="grid grid-cols-2 gap-1.5 text-compact">
            <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                <span class="text-slate-400 block text-2xs">الجهة / الكلية</span>
                <strong class="text-slate-800 block truncate">{{ $collegeName }}</strong>
            </div>
            <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                <span class="text-slate-400 block text-2xs">القسم / الوحدة</span>
                <strong class="text-slate-700 block truncate">{{ $deptName }}</strong>
            </div>
            <div class="bg-slate-50 rounded px-2 py-1 min-w-0">
                <span class="text-slate-400 block text-2xs">الرتبة / المسمى</span>
                <strong class="text-primary block truncate">
                    @if($emp->isAcademic())
                        {{ $acadRank?->rank_name_ar ?? 'عضو هيئة تدريس' }}
                    @elseif($emp->isAdministrative())
                        {{ $empRec?->jobTitle?->title_name_ar ?? $emp->current_job_grade?->grade_name_ar ?? 'كادر إداري' }}
                    @elseif($emp->isHourly())
                        {{ $emp->hourlyContractor?->weekly_hours ? $emp->hourlyContractor->weekly_hours . ' ساعة/أسبوع' : 'متعاقد تدريس' }}
                    @else
                        —
                    @endif
                </strong>
            </div>
            <div class="bg-slate-50 rounded px-2 py-1 min-w-0 flex items-center justify-between gap-1">
                <div class="min-w-0">
                    <span class="text-slate-400 block text-2xs">الحالة</span>
                    <strong class="block truncate {{ $empRec?->employmentStatus?->is_active_status ? 'text-primary-dark' : 'text-slate-600' }}">
                        {{ $empRec?->employmentStatus?->status_name_ar ?? ($emp->is_active_record ? 'على رأس العمل' : 'مؤرشف') }}
                    </strong>
                </div>
                @if($docsCount > 0)
                    <span class="px-1.5 py-0.5 rounded bg-white border border-primary/20 font-mono text-2xs font-bold text-primary shrink-0">
                        <i class="fa-solid fa-file-pdf text-gold"></i> {{ $docsCount }}
                    </span>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-1.5 pt-1 border-t border-slate-100">
            <x-button :href="route('employees.show', $emp->employee_id)" variant="primary" size="sm" class="flex-1 sm:flex-initial px-3 rounded shadow-2xs" icon="fa-solid fa-id-card text-gold text-2xs">
                ملف 360°
            </x-button>
            <x-button :href="route('reports.index', ['employee_id' => $emp->employee_id])" variant="subtle" size="sm" class="px-3 rounded" icon="fa-solid fa-print text-slate-500 text-2xs">
                بيان حالة
            </x-button>
            @if(!$emp->is_active_record && \App\Models\AppUser::current()?->isSystemOwner() && \App\Models\AppUser::canCurrent('employees.delete'))
                <form method="POST" action="{{ route('employees.restore', $emp->employee_id) }}" data-confirm="هل أنت متأكد من رغبتك في إعادة تنشيط هذا الملف؟" class="inline">
                    @csrf
                    <x-button type="submit" variant="success" size="sm" class="bg-emerald-600 hover:bg-emerald-700 rounded" icon="fa-solid fa-rotate-left text-2xs">
                        تنشيط
                    </x-button>
                </form>
            @endif
        </div>
    </div>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <x-empty-state id="empty-mobile-records" icon="fa-solid fa-folder-open" title="لا توجد نتائج مطابقة لمعايير البحث." class="bg-white" />
    @endif
@endforelse
