@forelse ($requests as $idx => $req)
    @php
        $isOpenRow = in_array($req->status, ['pending', 'in_review']);
        $slaHoursRow = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
        $isSlaOverdueRow = $isOpenRow && $slaHoursRow > 48;
        $currentStage = $stageByRequestId[$req->request_id] ?? null;
        $latestRev = $req->approvals->sortByDesc('acted_at')->first();
        $alreadyResubmitted = $latestRev
            && $req->submitted_at
            && $latestRev->acted_at
            && $req->submitted_at->gt($latestRev->acted_at);
        $isReturnedForRevision = $isOpenRow && $latestRev && $latestRev->action === 'revision_requested' && ! $alreadyResubmitted;
        $stageLabel = $isReturnedForRevision
            ? 'مُعاد للتعديل'
            : ($currentStage === null ? $req->status_label : \App\Services\WorkflowService::levelLabel($currentStage));
        $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
        $canProcessThisRow = $isOpenRow && ! $isReturnedForRevision && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
        $canResubmitThisRow = $isReturnedForRevision
            && ($req->requested_by_user_id === $user->user_id || $user->isSuperAdmin())
            && $user->hasPermission('change_requests.create');
    @endphp
    <tr class="hover:bg-slate-50/80 transition {{ $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/30' }}">
        @if($canApproveCr)
            <td class="py-2.5 px-2 text-center">
                @if($canProcessThisRow)
                    <input type="checkbox" value="{{ $req->request_id }}" class="cr-bulk-checkbox rounded border-slate-300 text-primary cursor-pointer">
                @else
                    <span class="text-slate-300">—</span>
                @endif
            </td>
        @endif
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
            <div class="flex items-center justify-between gap-2 min-w-0">
                <span class="text-xs font-medium text-slate-800 truncate" title="{{ $req->action_summary }}">
                    {{ $req->action_summary }}
                </span>
                @if(count($formattedChanges) > 1)
                    <details class="text-compact font-normal shrink-0">
                        <summary class="text-primary hover:underline font-semibold cursor-pointer select-none">التفاصيل ({{ count($formattedChanges) }})</summary>
                        <div class="bg-slate-50 border border-slate-200 rounded p-2 mt-1 text-compact space-y-1 max-h-40 overflow-y-auto">
                            @foreach($formattedChanges as $chg)
                                <div class="flex items-start justify-between gap-2 border-b border-slate-200/60 last:border-b-0 pb-0.5 last:pb-0">
                                    <span class="text-slate-600 shrink-0 font-semibold">{{ $chg['label'] }}:</span>
                                    <span class="font-mono text-slate-900 break-all">
                                        @if($chg['old'] !== '—')
                                            <span class="text-slate-400 line-through ml-1">{{ $chg['old'] }}</span>
                                            <span class="text-slate-400 ml-1">←</span>
                                        @endif
                                        <span class="font-bold text-primary">{{ $chg['new'] }}</span>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>
        </td>
        <td class="py-2.5 px-3 text-center text-slate-600 font-normal truncate">
            @if($isOpenRow)
                <span class="text-compact {{ $isMyTurn ? 'font-bold text-primary' : 'text-slate-600' }}" title="بانتظار: {{ $stageLabel }}">
                    {{ $stageLabel }}
                </span>
            @else
                <span class="text-slate-400">—</span>
            @endif
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-compact font-medium border {{ $statusClasses[$req->status] ?? 'bg-white text-slate-700 border-slate-200' }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $statusDots[$req->status] ?? 'bg-slate-400' }}"></span>
                {{ $statusLabels[$req->status] ?? $req->status }}
            </span>
        </td>
        <td class="py-2.5 px-2.5 text-center whitespace-nowrap">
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
                            data-emp-name="{{ $req->employee->full_name_ar ?? '' }}"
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
@empty
    <tr>
        <td colspan="{{ $canApproveCr ? 10 : 9 }}" class="py-12 text-center text-slate-400 font-medium bg-white">
            لا توجد طلبات مطابقة لمعايير البحث.
        </td>
    </tr>
@endforelse
