        {{-- 8. سجل طلبات التعديل (إن وجد) --}}
        @if($employee->changeRequests->count() > 0)
            <section id="content-tab-change-requests" class="p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">سجل طلبات التعديل ({{ $employee->changeRequests->count() }})</h2>
                    @if($canManageChangeRequests && !$canManage)
                        <x-button type="button" variant="link-primary" size="inline" onclick="openModal('modal-new-change-request')">+ طلب تعديل</x-button>
                    @endif
                </div>
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-compact">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">المرجع</th>
                                <th class="p-2.5 border-l border-slate-200">الموضوع</th>
                                <th class="p-2.5 border-l border-slate-200">التاريخ</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <th class="p-2.5 text-center w-20">طباعة</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->changeRequests->sortByDesc('submitted_at') as $cr)
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-800">{{ $cr->reference_code }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $cr->action_summary }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-bold {{ $cr->status === 'applied' ? 'text-primary' : ($cr->status === 'rejected' ? 'text-rose-700' : 'text-slate-700') }}">
                                        {{ $cr->status_label }}
                                    </td>
                                    <td class="p-2.5 text-center">
                                        <a href="{{ route('change_requests.print', $cr->request_id) }}" target="_blank" class="text-slate-500 hover:text-primary"><i class="fa-solid fa-print"></i></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

    </div>
</div>

