@forelse ($requests as $req)
    @php
        $isOpenCr = in_array($req->status, ['pending', 'in_review']);
        $isMyTurn = in_array($req->request_id, $myTurnIds ?? [], true);
        $canProcessThisMobile = $isOpenCr && $canApproveCr && ($isMyTurn || $user->isSuperAdmin());
        $rejectionNoteMobile = $req->status === 'rejected' ? (string) ($req->rejection_reason ?? '') : '';
        $mobileStatusClass = $statusClasses[$req->status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
        $mobileStatusLabel = $statusLabels[$req->status] ?? $req->status;
    @endphp
    <div class="px-3 py-2.5 bg-white space-y-1.5 text-xs"
         data-swipe-row
         @if($req->employee_id)
         data-swipe-right-url="{{ route('employees.show', $req->employee_id) }}"
         data-swipe-right-label="ملف الكادر"
         data-swipe-right-icon="fa-solid fa-id-card"
         data-swipe-right-tone="emerald"
         @endif
         @if($canProcessThisMobile)
         data-swipe-left-action="cr-review"
         data-swipe-left-label="مراجعة"
         data-swipe-left-icon="fa-solid fa-file-circle-check"
         data-swipe-left-tone="amber"
         @endif>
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

        @if($rejectionNoteMobile !== '')
            <div class="rounded bg-rose-50/70 border border-rose-200 px-2.5 py-1.5 text-2xs font-semibold text-rose-900">
                <i class="fa-solid fa-circle-xmark text-rose-600 ml-1"></i>سبب الرفض: {{ $rejectionNoteMobile }}
            </div>
        @endif

        @php $formattedChanges = $req->formatted_changes; @endphp
        @if(count($formattedChanges) > 0 || $canProcessThisMobile)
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
        @endif
    </div>
@empty
    <div class="py-10 text-center text-slate-400 text-xs">لا توجد طلبات.</div>
@endforelse
