@forelse ($requests as $req)
    @php
        $isOpenCr = in_array($req->status, ['pending', 'in_review']);
        $slaHours = $req->submitted_at ? (int) \Carbon\Carbon::parse($req->submitted_at)->diffInHours(now()) : 0;
        $isSlaOverdue = $isOpenCr && $slaHours > 48;
        $currentStage = $stageByRequestId[$req->request_id] ?? null;
        $latestRevMobile = $req->latestRevisionApproval();
        $isReturnedForRevisionMobile = $latestRevMobile !== null;
        $stageLabel = $isReturnedForRevisionMobile
            ? 'مُعاد للتعديل'
            : ($currentStage === null ? $req->status_label : \App\Services\WorkflowService::levelLabel($currentStage, $req->competent_authority));
        $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
        $canProcessThisMobile = $isOpenCr && ! $isReturnedForRevisionMobile && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
        $canResubmitThisMobile = $isReturnedForRevisionMobile
            && (string) $req->requested_by_user_id === (string) $user->user_id
            && ($user->isSuperAdmin()
                || ($req->employee
                    ? $user->canSubmitChangeRequestFor($req->employee, $req->target_table, $req->change_category)
                    : $user->hasPermission('employees.create|employees.update')));
        $mobileStatusClass = $isReturnedForRevisionMobile
            ? 'bg-amber-50 text-amber-800 border-amber-300 font-bold'
            : ($statusClasses[$req->status] ?? 'bg-slate-100 text-slate-700 border-slate-200');
        $mobileStatusLabel = $isReturnedForRevisionMobile
            ? 'مُعاد للتعديل'
            : ($statusLabels[$req->status] ?? $req->status);
    @endphp
    <div class="px-3 py-2.5 space-y-1.5 text-xs">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0 flex-1">
                @if($req->employee_id)
                    <a href="{{ route('employees.show', $req->employee_id) }}" class="font-bold text-primary hover:underline truncate">
                        {{ $req->employee->full_name_ar ?? 'غير محدد' }}
                    </a>
                @else
                    <span class="font-bold text-slate-800 truncate">
                        {{ $req->requested_values['full_name_ar'] ?? 'كادر جديد قيد الاعتماد' }}
                    </span>
                @endif
            </div>
            <span class="px-2 py-0.5 rounded text-2xs font-medium border shrink-0 {{ $mobileStatusClass }}">
                {{ $mobileStatusLabel }}
            </span>
        </div>

        <div class="flex items-center justify-between gap-2 text-2xs-plus text-slate-500">
            <span class="truncate">{{ $req->action_summary }}</span>
            <span class="font-mono text-slate-400 shrink-0">{{ $req->submitted_at ? \Carbon\Carbon::parse($req->submitted_at)->format('Y-m-d') : '—' }}</span>
        </div>

        @if($isReturnedForRevisionMobile && $latestRevMobile?->notes)
            <div class="rounded bg-amber-50 border border-amber-200 px-2.5 py-1.5 text-2xs font-semibold text-amber-900">
                <i class="fa-solid fa-circle-exclamation text-amber-600 ml-1"></i>ملاحظة المراجع: {{ $latestRevMobile->notes }}
            </div>
        @endif

        @php $formattedChanges = $req->formatted_changes; @endphp
        @if(count($formattedChanges) > 0 || $canResubmitThisMobile || $canProcessThisMobile)
            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                @if(count($formattedChanges) > 0)
                    <details class="text-2xs-plus">
                        <summary class="text-primary hover:underline font-semibold cursor-pointer select-none">التغييرات ({{ count($formattedChanges) }})</summary>
                        <div class="mt-1 space-y-1 pt-1 border-t border-slate-100">
                            @foreach($formattedChanges as $chg)
                                <div class="flex items-start justify-between gap-2">
                                    <span class="text-slate-600 shrink-0">{{ $chg['label'] }}:</span>
                                    <span class="font-mono font-bold text-primary break-all">{{ $chg['new'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @else
                    <span></span>
                @endif
                <div class="flex items-center gap-1.5 shrink-0">
                    @if($canResubmitThisMobile)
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
                    @if($canProcessThisMobile)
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
            </div>
        @endif
    </div>
@empty
    <div class="py-10 text-center text-slate-400 text-xs">لا توجد طلبات.</div>
@endforelse
