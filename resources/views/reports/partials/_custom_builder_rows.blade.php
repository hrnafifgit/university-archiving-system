@forelse($customReportData as $idx => $row)
    <tr class="hover:bg-slate-50/90 transition-colors divide-x divide-x-reverse divide-slate-100 {{ ($row['serial'] ?? ($idx + 1)) % 2 === 1 ? 'bg-white' : 'bg-slate-50/35' }} whitespace-nowrap">
        @foreach($selectedColumns as $cKey)
            @php
                $isNumericOrCode = in_array($cKey, ['serial', 'employee_number', 'national_id', 'date_of_birth', 'bachelor_date', 'master_date', 'phd_date', 'phone_number', 'first_appointment_date', 'academic_appointment_date', 'decision_date', 'contract_start_date', 'contract_end_date', 'first_contract_date', 'weekly_hours'], true);
                $isCentered = $isNumericOrCode || in_array($cKey, ['gender', 'contract_status', 'decision_status', 'dual_role_conflict'], true);
            @endphp
            <td class="py-2 px-2.5 {{ $isCentered ? 'text-center' : 'text-right' }} {{ $isNumericOrCode ? 'font-mono text-slate-700' : '' }} {{ $cKey === 'serial' ? 'font-bold text-slate-400 w-12 text-center' : '' }} {{ $cKey === 'full_name_ar' ? 'font-bold text-slate-900' : '' }}">
                @if($cKey === 'doc_link' && ! empty($row['doc_name']))
                    <span class="text-primary font-semibold">مرفق</span>
                @else
                    {{ $row[$cKey] ?? '—' }}
                @endif
            </td>
        @endforeach
        <td class="print:hidden w-12 bg-transparent"></td>
    </tr>
@empty
    @if(! isset($isAppend) || ! $isAppend)
        <tr>
            <td colspan="{{ max(1, count($selectedColumns)) + 1 }}" class="py-12 text-center text-slate-400 font-bold">
                <i class="fa-solid fa-inbox text-2xl text-slate-300 mb-2 block"></i>
                لا توجد بيانات مطابقة لمعايير التقرير المحددة.
            </td>
        </tr>
    @endif
@endforelse
