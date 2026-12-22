        {{-- 8. سجل طلبات التعديل --}}
        @if($employee->changeRequests->count() > 0 || $canManageChangeRequests)
            <section id="content-tab-change-requests" class="p-5 space-y-3 text-xs">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">سجل طلبات التعديل ({{ $employee->changeRequests->count() }})</h2>
                    @if($canManageChangeRequests)
                        <x-button type="button" variant="link-primary" size="inline" onclick="openModal('modal-new-change-request')">+ طلب تعديل</x-button>
                    @endif
                </div>
                @if($employee->changeRequests->count() === 0)
                    <p class="text-slate-400 text-xs">لا توجد طلبات تعديل مسجلة لهذا الملف حتى الآن.</p>
                @else
                {{-- بطاقات الهاتف لطلبات التعديل --}}
                <div class="md:hidden space-y-2.5">
                    @foreach($employee->changeRequests->sortByDesc('submitted_at') as $cr)
                        <div class="border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="font-extrabold text-slate-800 text-xs">{{ $cr->action_summary }}</div>
                                    <div class="text-compact text-slate-500 font-mono mt-0.5">{{ $cr->reference_code }}</div>
                                </div>
                                <span class="shrink-0 px-2 py-0.5 rounded bg-white border border-slate-200 text-2xs font-bold {{ $cr->status === 'applied' ? 'text-primary' : ($cr->status === 'rejected' ? 'text-rose-700' : 'text-slate-700') }}">
                                    {{ $cr->status_label }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                <span class="text-slate-500 font-mono" dir="ltr">{{ $cr->submitted_at ? $cr->submitted_at->format('Y-m-d') : '—' }}</span>
                                <a href="{{ route('change_requests.print', $cr->request_id) }}" target="_blank" class="text-slate-500 hover:text-primary" title="طباعة"><i class="fa-solid fa-print"></i></a>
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
                @endif
            </section>
        @endif

