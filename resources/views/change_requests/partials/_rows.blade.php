@forelse ($requests as $idx => $req)
    @php
        $isOpenRow = in_array($req->status, ['pending', 'in_review']);
        $slaHoursRow = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
        $isSlaOverdueRow = $isOpenRow && $slaHoursRow > 48;
        $currentStage = $stageByRequestId[$req->request_id] ?? null;
        $latestRev = $req->latestRevisionApproval();
        $isReturnedForRevision = $latestRev !== null;
        $stageLabel = $isReturnedForRevision
            ? 'مُعاد للتعديل'
            : ($currentStage === null ? $req->status_label : \App\Services\WorkflowService::levelLabel($currentStage, $req->competent_authority));
        $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
        $canProcessThisRow = $isOpenRow && ! $isReturnedForRevision && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
        $canResubmitThisRow = $isReturnedForRevision
            && (string) $req->requested_by_user_id === (string) $user->user_id
            && ($user->isSuperAdmin()
                || ($req->employee
                    ? $user->canSubmitChangeRequestFor($req->employee, $req->target_table, $req->change_category)
                    : $user->hasPermission('employees.create|employees.update')));
        $rowStatusClass = $isReturnedForRevision
            ? 'bg-amber-50 text-amber-800 border-amber-300'
            : ($statusClasses[$req->status] ?? 'bg-white text-slate-700 border-slate-200');
        $rowStatusDot = $isReturnedForRevision
            ? 'bg-amber-500'
            : ($statusDots[$req->status] ?? 'bg-slate-400');
        $rowStatusLabel = $isReturnedForRevision
            ? 'مُعاد للتعديل'
            : ($statusLabels[$req->status] ?? $req->status);
    @endphp
    <tr class="hover:bg-slate-50/80 transition {{ $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30' }}">
        <td class="py-2.5 px-2.5 text-center text-slate-400 font-mono">{{ $requests->firstItem() + $idx }}</td>
        <td class="py-2.5 px-3 max-w-0 truncate">
            @php
                $reqEmpName = $req->employee?->full_name_ar ?? ($req->requested_values['full_name_ar'] ?? 'كادر جديد قيد الاعتماد');
            @endphp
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
        <td class="py-2.5 px-2.5 max-w-0 truncate">
            <span class="text-slate-800 font-semibold block truncate" title="{{ $req->request_type_label }}">
                {{ $req->request_type_label }}
            </span>
        </td>
        <td class="py-2.5 px-2.5 max-w-0 truncate text-slate-700">
            <span class="font-medium text-slate-700 block truncate" title="{{ $req->requestedBy?->display_name ?? $req->requestedBy?->username }}">
                {{ $req->requestedBy?->display_name ?? $req->requestedBy?->username ?? '—' }}
            </span>
        </td>
        <td class="py-2.5 px-2 text-center font-mono whitespace-nowrap font-normal {{ $isSlaOverdueRow ? 'text-rose-700 font-semibold' : 'text-slate-600' }}" title="{{ $isSlaOverdueRow ? 'متأخر ' . $slaHoursRow . ' ساعة' : '' }}">
            {{ $req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d') : '—' }}
        </td>
        <td class="py-2.5 px-2.5 max-w-0">
            @php $formattedChanges = $req->formatted_changes; @endphp
            <div class="flex items-center gap-2 min-w-0">
                <span class="text-xs font-medium text-slate-800 truncate flex-1 min-w-0" title="{{ $req->action_summary }}">
                    {{ $req->action_summary }}
                </span>
                @if(count($formattedChanges) > 1)
                    <button type="button"
                            data-cr-details-toggle="cr-details-{{ $req->request_id }}"
                            aria-expanded="false"
                            aria-controls="cr-details-{{ $req->request_id }}"
                            onclick="toggleCrDetailsRow(this)"
                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border border-slate-200 bg-slate-50 hover:bg-primary/5 hover:border-primary/30 text-primary text-2xs-plus font-bold shrink-0 whitespace-nowrap cursor-pointer transition">
                        <span>التفاصيل ({{ count($formattedChanges) }})</span>
                        <i class="fa-solid fa-chevron-down text-[9px] transition-transform duration-150" data-cr-chevron></i>
                    </button>
                @endif
                @if($isReturnedForRevision && $latestRev?->notes)
                    <div class="mt-0.5 text-2xs font-semibold text-amber-800 truncate" title="{{ $latestRev->notes }}">
                        <i class="fa-solid fa-circle-exclamation text-amber-600 ml-1"></i>ملاحظة المراجع: {{ $latestRev->notes }}
                    </div>
                @endif
            </div>
        </td>
        <td class="py-2.5 px-2 text-center text-slate-600 font-normal truncate">
            @if($isOpenRow)
                <span class="text-compact {{ $isReturnedForRevision ? 'font-bold text-amber-700' : ($isMyTurn ? 'font-bold text-primary' : 'text-slate-600') }}" title="بانتظار: {{ $stageLabel }}">
                    {{ $stageLabel }}
                </span>
            @else
                <span class="text-slate-400">—</span>
            @endif
        </td>
        <td class="py-2.5 px-2 text-center whitespace-nowrap">
            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-compact font-bold border {{ $rowStatusClass }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $rowStatusDot }}"></span>
                {{ $rowStatusLabel }}
            </span>
        </td>
        <td class="py-2.5 px-2 text-center whitespace-nowrap">
            <div class="inline-flex items-center justify-center gap-1.5">
                <x-button :href="route('change_requests.print', $req->request_id)" target="_blank"
                   variant="bordered-icon"
                   size="icon-xs"
                   class="hover:text-slate-900"
                   title="طباعة"
                   icon="fa-solid fa-print text-xs" />
                @if($canResubmitThisRow)
                    <x-button type="button"
                            variant="warning"
                            size="xs"
                            data-resubmit-url="{{ route('change_requests.resubmit', $req->request_id) }}"
                            data-details-url="{{ route('change_requests.details', $req->request_id) }}"
                            :data-proposed="json_encode($req->requested_values ?? [], JSON_UNESCAPED_UNICODE)"
                            data-notes="{{ $req->notes ?? '' }}"
                            data-emp-name="{{ $req->employee?->full_name_ar ?? ($req->requested_values['full_name_ar'] ?? '') }}"
                            onclick="openResubmitModal(this)"
                            class="px-2.5 rounded">
                        تعديل وإرسال
                    </x-button>
                @endif
                @if($canProcessThisRow)
                    <x-button type="button"
                            variant="primary"
                            size="xs"
                            data-process-url="{{ route('change_requests.process', $req->request_id) }}"
                            data-details-url="{{ route('change_requests.details', $req->request_id) }}"
                            onclick="openApprovalModal(this)"
                            class="px-2.5 rounded">
                        مراجعة
                    </x-button>
                @endif
            </div>
        </td>
    </tr>
    @if(count($formattedChanges) > 1)
        <tr id="cr-details-{{ $req->request_id }}" data-cr-details-row class="hidden bg-slate-50/70">
            <td colspan="9" class="px-4 py-2.5 border-b border-slate-200">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2 text-compact">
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
            </td>
        </tr>
    @endif
@empty
    <tr>
        <td colspan="9" class="py-12 text-center text-slate-400 font-medium bg-white">
            لا توجد طلبات مطابقة لمعايير البحث.
        </td>
    </tr>
@endforelse
