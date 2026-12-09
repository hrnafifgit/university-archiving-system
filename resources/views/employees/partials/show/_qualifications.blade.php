        {{-- 3. المؤهلات العلمية --}}
        <section id="content-tab-quals" class="p-5 space-y-3 text-xs">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-gold pr-2">المؤهلات العلمية ({{ $employee->qualifications->count() }})</h2>
                @if($canCreateEmp ?? $canManage)
                    <x-button type="button" variant="link-primary" size="inline" onclick="openModal('modal-new-qual')">+ إضافة مؤهل</x-button>
                @endif
            </div>

            @if($employee->qualifications->count() > 0)
                <div class="overflow-x-auto border border-slate-300 rounded">
                    <table class="w-full text-right text-xs border-collapse">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-compact">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الدرجة العلمية</th>
                                <th class="p-2.5 border-l border-slate-200">المستوى والتخصص</th>
                                <th class="p-2.5 border-l border-slate-200">الجامعة / الدولة</th>
                                <th class="p-2.5 border-l border-slate-200">التقدير</th>
                                <th class="p-2.5 border-l border-slate-200">تاريخ التخرج</th>
                                <th class="p-2.5 text-center w-24">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($employee->qualifications as $qual)
                                @php $qualDoc = $employee->documents->firstWhere('qualification_id', $qual->qualification_id); @endphp
                                <tr class="hover:bg-slate-50/50">
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">
                                        {{ $qual->degree_title }}
                                        @if($qual->is_highest_qualification)
                                            <span class="text-2xs font-bold text-primary border border-gold px-1.5 py-0.5 rounded mr-1">أعلى مؤهل</span>
                                        @endif
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ collect([$qual->level?->level_name_ar, $qual->specialization?->specialization_name_ar])->filter()->implode(' — ') ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ collect([$qual->university?->university_name_ar, $qual->country?->country_name_ar])->filter()->implode(' • ') ?: '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-700">{{ $qual->grade_or_gpa ?? '—' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $qual->graduation_date ? \Carbon\Carbon::parse($qual->graduation_date)->format('Y-m-d') : '—' }}</td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        @if($qualDoc?->currentVersion)
                                            <a href="{{ route('archive.preview', $qualDoc->currentVersion->document_version_id) }}" target="_blank" class="font-bold text-primary hover:underline ml-2">الوثيقة</a>
                                        @endif
                                        @if($canUpdateEmp ?? $canManage)
                                            <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('employees.qualifications.update', [$employee->employee_id, $qual->qualification_id]) }}" :data-qual="$qual->toJson()" onclick="editQual(this)" title="تعديل"><i class="fa-solid fa-pen"></i></x-button>
                                        @endif
                                        @if($canDeleteEmp ?? $canManage)
                                            <form method="POST" action="{{ route('employees.qualifications.destroy', [$employee->employee_id, $qual->qualification_id]) }}" data-confirm="تأكيد الحذف؟" class="inline">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="icon-danger" size="inline" class="mr-1" title="حذف"><i class="fa-solid fa-trash-can"></i></x-button>
                                            </form>
                                        @endif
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

