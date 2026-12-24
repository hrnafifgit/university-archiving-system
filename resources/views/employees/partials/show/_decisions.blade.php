        {{-- 5. القرارات الإدارية --}}
        <section id="content-tab-decisions" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">القرارات الإدارية ({{ $empDecisions->count() }})</h2>
                @if($canCreateDecisions)
                    <x-button :href="route('decisions.create', ['employee_id' => $employee->employee_id, 'redirect_to' => 'employee'])" variant="link-primary" size="inline">+ إصدار قرار</x-button>
                @endif
            </div>

            @if($empDecisions->count() > 0)
                {{-- بطاقات الهاتف للقرارات الإدارية --}}
                <div class="md:hidden space-y-2.5">
                    @foreach($empDecisions as $dec)
                        @php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; @endphp
                        <div class="border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="font-extrabold text-primary text-xs">{{ $dec->decision_number ?: '—' }}</div>
                                    <div class="font-semibold text-slate-800 text-compact mt-0.5">{{ $dec->type?->type_name_ar ?? 'قرار إداري' }}</div>
                                </div>
                                <x-status-badge :label="$dec->effective_status_label" :tone="$dec->effective_status_tone" class="shrink-0" />
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                <span class="text-slate-500 font-mono" dir="ltr">{{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}</span>
                                <div class="flex items-center gap-2">
                                    @if($decVerFirst)
                                        <a href="{{ route('archive.preview', $decVerFirst->document_version_id) }}" target="_blank" class="text-primary" title="معاينة"><i class="fa-solid fa-file-pdf"></i></a>
                                    @endif
                                    @if($canUpdateDecisions)
                                        <x-button :href="route('decisions.edit', ['id' => $dec->decision_id, 'redirect_to' => 'employee'])" variant="icon-ghost" size="inline" title="تعديل القرار"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                    @endif
                                    @if($canDeleteDecisions)
                                        <form method="POST" action="{{ route('decisions.destroy', $dec->decision_id) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline">
                                            @csrf @method('DELETE')
                                            <input type="hidden" name="redirect_to" value="employee">
                                            <x-button type="submit" variant="icon-danger" size="inline"><i class="fa-solid fa-trash-can"></i></x-button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 text-compact">
                            <tr>
                                <th class="p-2.5 border-l border-slate-300">رقم القرار</th>
                                <th class="p-2.5 border-l border-slate-300">النوع</th>
                                <th class="p-2.5 border-l border-slate-300">تاريخ الإصدار</th>
                                <th class="p-2.5 border-l border-slate-300">الحالة</th>
                                <th class="p-2.5 text-left w-28">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($empDecisions as $dec)
                                @php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; @endphp
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary">{{ $dec->decision_number ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-semibold text-slate-800">{{ $dec->type?->type_name_ar ?? 'قرار إداري' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700 font-semibold">{{ $dec->effective_status_label }}</td>
                                    <td class="p-2.5 text-left whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-2">
                                            @if($decVerFirst)
                                                <a href="{{ route('archive.preview', $decVerFirst->document_version_id) }}" target="_blank" class="text-primary w-5 text-center" title="معاينة"><i class="fa-solid fa-file-pdf"></i></a>
                                            @endif
                                            @if($canUpdateDecisions)
                                                <x-button :href="route('decisions.edit', ['id' => $dec->decision_id, 'redirect_to' => 'employee'])" variant="icon-ghost" size="inline" class="w-5 text-center" title="تعديل القرار"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                            @endif
                                            @if($canDeleteDecisions)
                                                <form method="POST" action="{{ route('decisions.destroy', $dec->decision_id) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline-flex">
                                                    @csrf @method('DELETE')
                                                    <input type="hidden" name="redirect_to" value="employee">
                                                    <x-button type="submit" variant="icon-danger" size="inline" class="w-5 text-center"><i class="fa-solid fa-trash-can"></i></x-button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-slate-400 text-xs">لا توجد قرارات إدارية مسجلة.</p>
            @endif
        </section>

