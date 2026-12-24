        {{-- 3. المؤهلات العلمية --}}
        <section id="content-tab-quals" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">المؤهلات العلمية ({{ $employee->qualifications->count() }})</h2>
                @if($canCreateEmp ?? $canManage)
                    <x-button type="button" variant="link-primary" size="inline" onclick="openModal('modal-new-qual')">+ إضافة مؤهل</x-button>
                @endif
            </div>

            @if($employee->qualifications->count() > 0)
                {{-- بطاقات الهاتف للمؤهلات العلمية --}}
                <div class="md:hidden space-y-2.5">
                    @foreach($employee->qualifications as $qual)
                        @php $qualDoc = $employee->documents->firstWhere('qualification_id', $qual->qualification_id); @endphp
                        <div class="border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="font-extrabold text-slate-900 text-xs leading-snug">
                                        {{ collect([$qual->level?->level_name_ar, $qual->specialization?->specialization_name_ar])->filter()->implode(' — ') ?: '—' }}
                                    </div>
                                    <div class="text-compact text-slate-600 mt-0.5">
                                        {{ collect([$qual->university?->university_name_ar, $qual->country?->country_name_ar])->filter()->implode(' • ') ?: '—' }}
                                    </div>
                                </div>
                                @if($qual->is_highest_qualification)
                                    <span class="shrink-0 text-2xs font-bold text-primary bg-primary/5 border border-gold px-1.5 py-0.5 rounded">أعلى مؤهل</span>
                                @endif
                            </div>

                            <div class="grid grid-cols-2 gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                <div>
                                    <span class="text-slate-400 block">التقدير</span>
                                    <span class="font-bold text-slate-800">{{ $qual->grade?->grade_name_ar ?? '—' }}</span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block">تاريخ التخرج</span>
                                    <span class="font-mono font-bold text-slate-700" dir="ltr">{{ $qual->graduation_date ? \Carbon\Carbon::parse($qual->graduation_date)->format('Y-m-d') : '—' }}</span>
                                </div>
                            </div>

                            @if($qualDoc?->currentVersion || ($canUpdateEmp ?? $canManage) || ($canDeleteEmp ?? $canManage))
                                <div class="flex items-center justify-end gap-2 pt-1.5 border-t border-slate-200/70">
                                    @if($qualDoc?->currentVersion)
                                        <a href="{{ route('archive.preview', $qualDoc->currentVersion->document_version_id) }}" target="_blank" class="px-2 py-1 rounded bg-white border border-slate-200 font-bold text-primary hover:bg-primary/5 text-2xs">الوثيقة</a>
                                    @endif
                                    @if($canUpdateEmp ?? $canManage)
                                        <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('employees.qualifications.update', [$employee->employee_id, $qual->qualification_id]) }}" :data-qual="$qual->toJson()" onclick="editQual(this)" title="تعديل"><i class="fa-solid fa-pen"></i></x-button>
                                    @endif
                                    @if($canDeleteEmp ?? $canManage)
                                        <form method="POST" action="{{ route('employees.qualifications.destroy', [$employee->employee_id, $qual->qualification_id]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline">
                                            @csrf @method('DELETE')
                                            <x-button type="submit" variant="icon-danger" size="inline" title="حذف"><i class="fa-solid fa-trash-can"></i></x-button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="bg-slate-200 text-slate-900 font-extrabold border-b-2 border-slate-300 text-compact">
                            <tr>
                                <th class="p-2.5 border-l border-slate-300">المستوى والتخصص</th>
                                <th class="p-2.5 border-l border-slate-300">الجامعة / الدولة</th>
                                <th class="p-2.5 border-l border-slate-300">التقدير</th>
                                <th class="p-2.5 border-l border-slate-300">تاريخ التخرج</th>
                                <th class="p-2.5 text-left w-28">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->qualifications as $qual)
                                @php $qualDoc = $employee->documents->firstWhere('qualification_id', $qual->qualification_id); @endphp
                                <tr class="hover:bg-slate-50/50">
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">
                                        {{ collect([$qual->level?->level_name_ar, $qual->specialization?->specialization_name_ar])->filter()->implode(' — ') ?: '—' }}
                                        @if($qual->is_highest_qualification)
                                            <span class="text-2xs font-bold text-primary border border-gold px-1.5 py-0.5 rounded mr-1">أعلى مؤهل</span>
                                        @endif
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ collect([$qual->university?->university_name_ar, $qual->country?->country_name_ar])->filter()->implode(' • ') ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $qual->grade?->grade_name_ar ?? '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $qual->graduation_date ? \Carbon\Carbon::parse($qual->graduation_date)->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 text-left whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-2">
                                            @if($qualDoc?->currentVersion)
                                                <a href="{{ route('archive.preview', $qualDoc->currentVersion->document_version_id) }}" target="_blank" class="font-bold text-primary hover:underline">الوثيقة</a>
                                            @endif
                                            @if($canUpdateEmp ?? $canManage)
                                                <x-button type="button" variant="icon-ghost" size="inline" class="w-5 text-center" data-update-url="{{ route('employees.qualifications.update', [$employee->employee_id, $qual->qualification_id]) }}" :data-qual="$qual->toJson()" onclick="editQual(this)" title="تعديل"><i class="fa-solid fa-pen"></i></x-button>
                                            @endif
                                            @if($canDeleteEmp ?? $canManage)
                                                <form method="POST" action="{{ route('employees.qualifications.destroy', [$employee->employee_id, $qual->qualification_id]) }}" data-confirm="تأكيد الحذف؟" data-live-form="employees" class="inline-flex">
                                                    @csrf @method('DELETE')
                                                    <x-button type="submit" variant="icon-danger" size="inline" class="w-5 text-center" title="حذف"><i class="fa-solid fa-trash-can"></i></x-button>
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
                <p class="text-slate-400 text-xs">لا توجد مؤهلات علمية مسجلة.</p>
            @endif
        </section>

