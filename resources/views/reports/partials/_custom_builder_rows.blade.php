@php
    $columnKeys = isset($availableColumns) ? array_keys($availableColumns) : ($selectedColumns ?? []);
    $selectedSet = array_flip($selectedColumns ?? $columnKeys);
@endphp
@forelse($customReportData as $idx => $row)
    @php $rowSerial = (int) ($row['serial'] ?? ($idx + 1)); @endphp
    <tr class="hover:bg-slate-50 {{ $rowSerial % 2 === 0 ? 'bg-slate-50/60' : 'bg-white' }}">
        @foreach($columnKeys as $cKey)
            @php
                $isNumericOrCode = in_array($cKey, ['serial', 'employee_number', 'national_id', 'date_of_birth', 'bachelor_date', 'master_date', 'phd_date', 'phone_number', 'first_appointment_date', 'academic_appointment_date', 'decision_date', 'contract_start_date', 'contract_end_date', 'first_contract_date', 'weekly_hours'], true);
                $isCentered = $isNumericOrCode || in_array($cKey, ['gender', 'contract_status', 'decision_status', 'dual_role_conflict'], true);
                $isVisible = isset($selectedSet[$cKey]);
            @endphp
            <td data-col-key="{{ $cKey }}"
                class="py-1.5 px-2 border border-slate-300 {{ $isCentered ? 'text-center' : 'text-right' }} {{ $isNumericOrCode ? 'font-mono' : '' }} {{ $cKey === 'serial' ? 'font-mono font-bold text-center' : '' }} {{ $cKey === 'employee_number' ? 'font-bold' : '' }} {{ $cKey === 'full_name_ar' ? 'font-bold text-primary' : '' }} {{ $cKey === 'academic_rank' ? 'font-bold text-primary' : '' }} {{ $cKey === 'academic_status' ? 'font-bold text-emerald-800' : '' }} {{ $isVisible ? '' : 'hidden' }}">
                @if($cKey === 'doc_link' && ! empty($row['doc_name']))
                    <span class="text-primary font-semibold">مرفق</span>
                @else
                    {{ $row[$cKey] ?? '—' }}
                @endif
            </td>
        @endforeach
    </tr>
@empty
    @if(! isset($isAppend) || ! $isAppend)
        <tr>
            <td colspan="{{ max(1, count($selectedColumns ?? $columnKeys)) }}" class="p-8 text-center text-slate-400 font-bold">
                لا توجد بيانات مطابقة لمعايير التقرير المحددة.
            </td>
        </tr>
    @endif
@endforelse
