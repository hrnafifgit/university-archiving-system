@forelse ($requests as $idx => $req)
    @php
        $isOpenRow = in_array($req->status, ['pending', 'in_review']);
        $slaHoursRow = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
        $isSlaOverdueRow = $isOpenRow && $slaHoursRow > 48;
        $currentStage = $stageByRequestId[$req->request_id] ?? null;
        $stageLabel = $currentStage === null ? null : \App\Services\WorkflowService::levelLabel($currentStage, $req->competent_authority);
        $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
        $canProcessThisRow = $isOpenRow && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
        $rejectionNote = $req->status === 'rejected' ? (string) ($req->rejection_reason ?? '') : '';
        $rowStatusClass = $statusClasses[$req->status] ?? 'bg-white text-slate-700 border-slate-200';
        $rowStatusDot = $statusDots[$req->status] ?? 'bg-slate-400';
        $rowStatusLabel = $statusLabels[$req->status] ?? $req->status;
        $formattedChanges = $req->formatted_changes;
        $hasDetails = count($formattedChanges) > 0 || $rejectionNote !== '';
        $reqEmpName = $req->employee?->full_name_ar ?? ($req->requested_values['full_name_ar'] ?? 'كادر جديد قيد الاعتماد');
        $requesterName = $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—';
    @endphp
    <tr class="hover:bg-slate-50/80 transition {{ $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30' }}"
        data-swipe-row
        @if($req->employee_id)
        data-swipe-right-url="{{ route('employees.show', $req->employee_id) }}"
        data-swipe-right-label="ملف الكادر"
        data-swipe-right-icon="fa-solid fa-id-card"
        data-swipe-right-tone="emerald"
        @endif
        @if($canProcessThisRow)
        data-swipe-left-action="cr-review"
        data-swipe-left-label="مراجعة"
        data-swipe-left-icon="fa-solid fa-file-circle-check"
        data-swipe-left-tone="amber"
        @endif>
        <td class="py-2.5 px-3 truncate">
            @if($req->employee_id)
                <a href="{{ route('employees.show', $req->employee_id) }}" class="font-bold text-primary hover:underline block truncate" title="{{ $reqEmpName }}">
                    {{ $reqEmpName }}
                </a>
            @else
                <span class="font-bold text-slate-800 block truncate" title="{{ $reqEmpName }}">
                    {{ $reqEmpName }}
                </span>
            @endif
        </td>
        <td class="py-2.5 px-2.5 truncate">
            <span class="text-slate-800 font-semibold block truncate" title="{{ $req->request_type_label }}">
                {{ $req->request_type_label }}
            </span>
        </td>
        <td class="py-2.5 px-2.5 truncate text-slate-700">
            <span class="font-medium text-slate-700 block truncate" title="{{ $requesterName }}">
                {{ $requesterName }}
            </span>
        </td>
        <td class="py-2.5 px-2 text-center font-mono whitespace-nowrap font-normal {{ $isSlaOverdueRow ? 'text-rose-700 font-semibold' : 'text-slate-600' }}" title="{{ $isSlaOverdueRow ? 'متأخر ' . $slaHoursRow . ' ساعة' : '' }}">
            {{ $req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d') : '—' }}
        </td>
        <td class="py-2.5 px-2 text-center">
            <div class="inline-flex flex-col items-center gap-0.5 max-w-full">
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-2xs font-bold border whitespace-nowrap {{ $rowStatusClass }}"
                      @if($rejectionNote !== '') title="{{ $rejectionNote }}" @endif>
                    <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $rowStatusDot }}"></span>
                    <span>{{ $rowStatusLabel }}</span>
                </span>
                @if($isOpenRow && $stageLabel)
                    <span class="text-2xs font-normal truncate max-w-full {{ $isMyTurn ? 'text-primary font-semibold' : 'text-slate-500' }}" title="بانتظار: {{ $stageLabel }}">
                        {{ $stageLabel }}
                    </span>
                @endif
            </div>
        </td>
        <td class="py-2.5 px-2.5 text-center">
            <div class="inline-flex items-center justify-center gap-1 whitespace-nowrap">
                @if($hasDetails)
                    <button type="button"
                            data-cr-details-toggle="cr-details-{{ $req->request_id }}"
                            aria-expanded="false"
                            aria-controls="cr-details-{{ $req->request_id }}"
                            onclick="toggleCrDetailsRow(this)"
                            title="عرض التفاصيل"
                            class="inline-flex items-center gap-1 h-7 px-2 rounded border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-2xs font-bold cursor-pointer transition">
                        <span>تفاصيل</span>
                        <i class="fa-solid fa-chevron-down text-[9px] transition-transform duration-150" data-cr-chevron></i>
                    </button>
                @endif
                <x-button :href="route('change_requests.print', $req->request_id)" target="_blank"
                          variant="bordered-icon"
                          size="icon-xs"
                          class="w-7 h-7 hover:text-slate-900"
                          title="طباعة"
                          icon="fa-solid fa-print text-2xs" />
                @if($canProcessThisRow)
                    <x-button type="button"
                              variant="primary"
                              size="xs"
                              data-process-url="{{ route('change_requests.process', $req->request_id) }}"
                              data-details-url="{{ route('change_requests.details', $req->request_id) }}"
                              onclick="openApprovalModal(this)"
                              class="h-7 px-2.5 rounded text-2xs font-bold">
                        مراجعة
                    </x-button>
                @endif
            </div>
        </td>
    </tr>
    @if($hasDetails)
        <tr id="cr-details-{{ $req->request_id }}" data-cr-details-row class="hidden bg-slate-50/70">
            <td colspan="6" class="px-4 py-3 border-b border-slate-200 space-y-2">
                @if($rejectionNote !== '')
                    <div class="rounded-md border border-rose-200 bg-rose-50/70 px-3 py-1.5 text-compact text-rose-900 flex items-start gap-2">
                        <i class="fa-solid fa-circle-xmark text-rose-600 mt-0.5 shrink-0"></i>
                        <span><strong class="font-bold">سبب الرفض:</strong> {{ $rejectionNote }}</span>
                    </div>
                @endif
                @if(count($formattedChanges) > 0)
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-1.5 text-compact">
                        @foreach($formattedChanges as $chg)
                            <div class="flex items-start justify-between gap-3 py-1 border-b border-slate-200/70 min-w-0">
                                <span class="text-slate-500 font-bold shrink-0">{{ $chg['label'] }}</span>
                                <span class="text-left text-slate-900 break-words min-w-0">
                                    @if($chg['old'] !== '—')
                                        <span class="text-slate-400 line-through ml-1">{{ $chg['old'] }}</span>
                                        <span class="text-slate-400 ml-1">←</span>
                                    @endif
                                    <span class="font-bold text-primary">{{ $chg['new'] }}</span>
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </td>
        </tr>
    @endif
@empty
    <tr>
        <td colspan="6" class="py-12 text-center text-slate-400 font-medium bg-white">
            لا توجد طلبات مطابقة لمعايير البحث.
        </td>
    </tr>
@endforelse
