        {{-- 8. سجل طلبات التعديل --}}
        @if($employee->changeRequests->count() > 0 || $canManageChangeRequests)
            @php
                $crProfileUser = \App\Models\AppUser::current();
                $profileSortedCrs = $employee->changeRequests->sortByDesc('submitted_at');
                $profileReturnedCount = $profileSortedCrs->filter(fn ($r) => $r->isReturnedForRevision() && $crProfileUser && (string) $r->requested_by_user_id === (string) $crProfileUser->user_id)->count();
            @endphp
            <section id="content-tab-change-requests" class="p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">سجل طلبات التعديل ({{ $employee->changeRequests->count() }})</h2>
                    @if($canManageChangeRequests)
                        <x-button type="button" variant="link-primary" size="inline" onclick="openModal('modal-new-change-request')">+ طلب تعديل</x-button>
                    @endif
                </div>
                @if($profileReturnedCount > 0)
                    <div class="rounded-lg bg-amber-50 border border-amber-300 border-r-4 border-r-amber-500 px-3 py-2 text-xs font-bold text-amber-900 flex items-center gap-2">
                        <i class="fa-solid fa-rotate-left text-amber-600"></i>
                        <span>لديك {{ $profileReturnedCount }} {{ $profileReturnedCount === 1 ? 'طلب مُعاد' : 'طلبات مُعادة' }} للمراجعة والتعديل؛ يرجى التعديل وإعادة الإرسال.</span>
                    </div>
                @endif
                @if($employee->changeRequests->count() === 0)
                    <p class="text-slate-400 text-xs">لا توجد طلبات تعديل مسجلة لهذا الملف حتى الآن.</p>
                @else
                {{-- بطاقات الهاتف لطلبات التعديل --}}
                <div class="md:hidden space-y-2.5">
                    @foreach($profileSortedCrs as $cr)
                        @php
                            $crRev = $cr->latestRevisionApproval();
                            $crReturned = $crRev !== null;
                            $crCanResubmit = $crReturned && $crProfileUser && (string) $cr->requested_by_user_id === (string) $crProfileUser->user_id;
                        @endphp
                        <div class="border {{ $crReturned ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200 bg-slate-50/40' }} rounded-lg p-3 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="font-extrabold text-slate-800 text-xs">{{ $cr->action_summary }}</div>
                                    <div class="text-compact text-slate-500 font-mono mt-0.5">{{ $cr->reference_code }}</div>
                                </div>
                                <span class="shrink-0 px-2 py-0.5 rounded border text-2xs font-bold {{ $crReturned ? 'bg-amber-50 border-amber-300 text-amber-800' : ($cr->status === 'applied' ? 'bg-white border-slate-200 text-primary' : ($cr->status === 'rejected' ? 'bg-white border-slate-200 text-rose-700' : 'bg-white border-slate-200 text-slate-700')) }}">
                                    {{ $crReturned ? 'مُعاد للتعديل' : $cr->status_label }}
                                </span>
                            </div>
                            @if($crReturned && $crRev?->notes)
                                <div class="text-2xs font-semibold text-amber-900 bg-amber-50 border border-amber-200 rounded px-2 py-1">
                                    <i class="fa-solid fa-circle-exclamation text-amber-600 ml-1"></i>ملاحظة المراجع: {{ $crRev->notes }}
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                <span class="text-slate-500 font-mono" dir="ltr">{{ $cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : '—' }}</span>
                                <div class="flex items-center gap-2">
                                    @if($crCanResubmit)
                                        <x-button type="button"
                                                variant="warning"
                                                size="xs"
                                                data-resubmit-url="{{ route('change_requests.resubmit', $cr->request_id) }}"
                                                data-details-url="{{ route('change_requests.details', $cr->request_id) }}"
                                                :data-proposed="json_encode($cr->requested_values ?? [], JSON_UNESCAPED_UNICODE)"
                                                data-notes=""
                                                data-emp-name="{{ $employee->full_name_ar }}"
                                                onclick="openResubmitModal(this)"
                                                class="px-2.5 rounded">
                                            تعديل وإرسال
                                        </x-button>
                                    @endif
                                    <a href="{{ route('change_requests.print', $cr->request_id) }}" target="_blank" class="text-slate-500 hover:text-primary" title="طباعة"><i class="fa-solid fa-print"></i></a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 text-compact">
                            <tr>
                                <th class="p-2.5 border-l border-slate-300">المرجع</th>
                                <th class="p-2.5 border-l border-slate-300">الموضوع</th>
                                <th class="p-2.5 border-l border-slate-300">التاريخ</th>
                                <th class="p-2.5 border-l border-slate-300">الحالة</th>
                                <th class="p-2.5 text-center w-36">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($profileSortedCrs as $cr)
                                @php
                                    $crRev = $cr->latestRevisionApproval();
                                    $crReturned = $crRev !== null;
                                    $crCanResubmit = $crReturned && $crProfileUser && (string) $cr->requested_by_user_id === (string) $crProfileUser->user_id;
                                @endphp
                                <tr class="{{ $crReturned ? 'bg-amber-50/40' : '' }}">
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-800">{{ $cr->reference_code }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">
                                        <div>{{ $cr->action_summary }}</div>
                                        @if($crReturned && $crRev?->notes)
                                            <div class="text-2xs font-semibold text-amber-800 mt-0.5">
                                                <i class="fa-solid fa-circle-exclamation text-amber-600 ml-1"></i>ملاحظة المراجع: {{ $crRev->notes }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600 font-mono" dir="ltr">{{ $cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold {{ $crReturned ? 'text-amber-700' : ($cr->status === 'applied' ? 'text-primary' : ($cr->status === 'rejected' ? 'text-rose-700' : 'text-slate-700')) }}">
                                        {{ $crReturned ? 'مُعاد للتعديل' : $cr->status_label }}
                                    </td>
                                    <td class="p-2.5 text-center">
                                        <div class="inline-flex items-center justify-center gap-1.5">
                                            @if($crCanResubmit)
                                                <x-button type="button"
                                                        variant="warning"
                                                        size="xs"
                                                        data-resubmit-url="{{ route('change_requests.resubmit', $cr->request_id) }}"
                                                        data-details-url="{{ route('change_requests.details', $cr->request_id) }}"
                                                        :data-proposed="json_encode($cr->requested_values ?? [], JSON_UNESCAPED_UNICODE)"
                                                        data-notes=""
                                                        data-emp-name="{{ $employee->full_name_ar }}"
                                                        onclick="openResubmitModal(this)"
                                                        class="px-2.5 rounded">
                                                    تعديل وإرسال
                                                </x-button>
                                            @endif
                                            <a href="{{ route('change_requests.print', $cr->request_id) }}" target="_blank" class="text-slate-500 hover:text-primary" title="طباعة"><i class="fa-solid fa-print"></i></a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </section>
            @include('change_requests.partials._resubmit_modal')
        @endif
