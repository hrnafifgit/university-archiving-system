@forelse($customReportData as $idx => $row)
    <tr class="hover:bg-primary-surface transition divide-x divide-x-reverse divide-slate-200 {{ ($row['serial'] ?? ($idx + 1)) % 2 == 1 ? 'bg-white' : 'bg-[#fcfdfd]' }} whitespace-nowrap">
        @foreach($selectedColumns as $cKey)
            @php
                $isNumericOrCode = in_array($cKey, ['serial', 'employee_number', 'national_id', 'date_of_birth', 'bachelor_date', 'master_date', 'phd_date', 'phone_number', 'first_appointment_date', 'academic_appointment_date', 'decision_date']);
                $isCentered = $isNumericOrCode || in_array($cKey, ['gender', 'appointment_basis', 'payroll_status', 'payroll_job_grade', 'initial_rank', 'academic_rank', 'academic_status', 'decision_status']);
            @endphp
            <td class="py-1 px-2 {{ $isCentered ? 'text-center' : 'text-right' }} {{ $isNumericOrCode ? 'font-mono text-slate-700' : '' }} {{ $cKey === 'serial' ? 'font-mono font-bold text-muted w-10 text-center' : '' }} {{ $cKey === 'full_name_ar' ? 'font-bold text-primary' : '' }}">
                @if($cKey === 'doc_link' && !empty($row['doc_name']))
                    <span class="text-primary hover:underline font-bold cursor-pointer">فتح الملف</span>
                @else
                    {{ $row[$cKey] ?? '—' }}
                @endif
            </td>
        @endforeach
    </tr>
@empty
    @if(!isset($isAppend) || !$isAppend)
        <tr>
            <td colspan="{{ count($selectedColumns) }}" class="py-12 text-center text-muted font-bold">
                <i class="fa-solid fa-inbox text-3xl text-slate-300 mb-2 block"></i>
                لا توجد بيانات مطابقة لمعايير التقرير المحددة.
            </td>
        </tr>
    @endif
@endforelse
