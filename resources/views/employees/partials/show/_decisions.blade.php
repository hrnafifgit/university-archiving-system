        {{-- 5. القرارات الإدارية --}}
        <section id="content-tab-decisions" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">القرارات الإدارية ({{ $empDecisions->count() }})</h2>
                @if($canCreateDecisions)
                    <x-button type="button" variant="link-primary" size="inline" onclick="openEmployeeDecisionModal()">+ إصدار قرار</x-button>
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
                                <span class="shrink-0 px-2 py-0.5 rounded text-2xs font-bold border {{ $dec->is_valid ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                    {{ $dec->is_valid ? 'سارٍ' : 'غير سارٍ' }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                <span class="text-slate-500 font-mono" dir="ltr">{{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}</span>
                                <div class="flex items-center gap-2">
                                    @if($decVerFirst)
                                        <a href="{{ route('archive.preview', $decVerFirst->document_version_id) }}" target="_blank" class="text-primary" title="معاينة"><i class="fa-solid fa-file-pdf"></i></a>
                                    @endif
                                    @if($canUpdateDecisions)
                                        <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('decisions.update', $dec->decision_id) }}" :data-dec="$dec->toJson()" onclick="openEmployeeDecisionModal(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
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
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-compact">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">رقم القرار</th>
                                <th class="p-2.5 border-l border-slate-200">النوع</th>
                                <th class="p-2.5 border-l border-slate-200">تاريخ الإصدار</th>
                                <th class="p-2.5 border-l border-slate-200">الحالة</th>
                                <th class="p-2.5 text-center w-24">إجراء</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($empDecisions as $dec)
                                @php $decDocFirst = $dec->documents->first(); $decVerFirst = $decDocFirst?->currentVersion; @endphp
                                <tr>
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-primary">{{ $dec->decision_number ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 font-semibold text-slate-800">{{ $dec->type?->type_name_ar ?? 'قرار إداري' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $dec->issue_date ? $dec->issue_date->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700 font-semibold">{{ $dec->is_valid ? 'سارٍ' : 'غير سارٍ' }}</td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        @if($decVerFirst)
                                            <a href="{{ route('archive.preview', $decVerFirst->document_version_id) }}" target="_blank" class="text-primary" title="معاينة"><i class="fa-solid fa-file-pdf"></i></a>
                                        @endif
                                        @if($canUpdateDecisions)
                                            <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('decisions.update', $dec->decision_id) }}" :data-dec="$dec->toJson()" onclick="openEmployeeDecisionModal(this)" class="mr-1"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                        @endif
                                        @if($canDeleteDecisions)
                                            <form method="POST" action="{{ route('decisions.destroy', $dec->decision_id) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline">
                                                @csrf @method('DELETE')
                                                <input type="hidden" name="redirect_to" value="employee">
                                                <x-button type="submit" variant="icon-danger" size="inline" class="mr-1"><i class="fa-solid fa-trash-can"></i></x-button>
                                            </form>
                                        @endif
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

