        {{-- 6. الوثائق المؤرشفة --}}
        <section id="content-tab-docs" class="p-5 space-y-3 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-xs font-extrabold text-primary border-r-2 border-primary pr-2">الوثائق المؤرشفة ({{ $archivedDocs->count() }})</h2>
                <div class="flex items-center gap-3">
                    @if($archivedDocs->count() > 2)
                        <input type="text" id="docSearchInput" onkeyup="filterDocsTable(this.value)" placeholder="بحث في الوثائق..." class="px-2.5 py-1 text-xs border border-slate-300 rounded focus:border-primary focus:outline-hidden w-44">
                    @endif
                    @if($archivedDocs->count() > 0 && ($canDownloadDocsZip ?? false))
                        <a href="{{ route('employees.documents.zip', $employee->employee_id) }}" class="text-slate-600 hover:text-primary font-bold text-xs">تنزيل ZIP</a>
                    @endif
                    @if($canArchiveCreate)
                        <x-button type="button" variant="link-primary" size="inline" onclick="openModal('modal-new-doc')">+ أرشفة وثيقة</x-button>
                    @endif
                </div>
            </div>

            @if($archivedDocs->count() > 0)
                <div id="cards-all-documents">
                    {{-- بطاقات الهاتف للوثائق المؤرشفة --}}
                    <div class="md:hidden space-y-2.5">
                        @foreach($archivedDocs as $doc)
                            @php
                                $v = $doc->currentVersion;
                                $hasFile = $v && $v->file_size_bytes > 0;
                                $previewUrl = $v ? route('archive.preview', $v->document_version_id ?? $v->version_id) : '#';
                                $downloadUrl = $v ? route('archive.download', $v->document_version_id ?? $v->version_id) : '#';
                            @endphp
                            <div class="doc-row border border-slate-200 rounded-lg bg-slate-50/40 p-3 space-y-2"
                                 data-search="{{ strtolower($doc->document_title . ' ' . ($doc->documentType?->type_name_ar ?? '') . ' ' . ($doc->auto_link_number ?? '')) }}">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0 flex-1">
                                        <div class="font-extrabold text-slate-900 text-xs leading-snug">
                                            {{ $doc->document_title }}
                                            @if($doc->auto_link_number) <span class="text-2xs text-slate-500 font-mono mr-1">#{{ $doc->auto_link_number }}</span> @endif
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1 mt-1">
                                            <span class="text-2xs px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600 font-semibold">{{ $doc->documentType?->type_name_ar ?? 'عام' }}</span>
                                            @if($doc->qualification) <span class="text-2xs px-1.5 py-0.5 rounded border border-slate-300 text-primary">تثبت مؤهلاً: {{ $doc->qualification->level?->level_name_ar ?? 'مؤهل' }}</span> @endif
                                            @if($doc->decision) <span class="text-2xs px-1.5 py-0.5 rounded border border-slate-300 text-slate-700">تثبت قراراً: {{ $doc->decision->decision_number }}</span> @endif
                                            @if($doc->contract) <span class="text-2xs px-1.5 py-0.5 rounded border border-slate-300 text-primary">تثبت عقداً: {{ $doc->contract->contract_number ?: $doc->contract->contract_start_date?->format('Y-m-d') }}</span> @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70 text-compact">
                                    <span class="text-slate-500 font-mono" dir="ltr">{{ $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—') }}</span>
                                    <div class="flex items-center gap-2">
                                        @if($hasFile)
                                            <a href="{{ $previewUrl }}" target="_blank" class="px-2 py-1 rounded bg-white border border-slate-200 font-bold text-primary hover:bg-primary/5 text-2xs">معاينة</a>
                                            <a href="{{ $downloadUrl }}" class="text-slate-500 hover:text-slate-900" title="تنزيل"><i class="fa-solid fa-download"></i></a>
                                        @endif
                                        @if($canArchiveUpdate)
                                            <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('archive.update_metadata', $doc->document_id) }}" :data-doc="$doc->toJson()" onclick="openEditDocMetaModal(this)"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                        @endif
                                        @if($canDeleteDocs)
                                            <form method="POST" action="{{ route('employees.documents.destroy', [$employee->employee_id, $doc->document_id]) }}" class="inline" data-confirm="تأكيد الحذف؟" data-live-form="employees">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="icon-danger" size="inline"><i class="fa-solid fa-trash-can"></i></x-button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="hidden md:block overflow-x-auto border border-slate-300 rounded">
                        <table class="w-full text-right text-xs border-collapse" id="table-all-documents">
                        <thead class="text-slate-700 font-bold border-b border-slate-300 text-compact">
                            <tr>
                                <th class="p-2.5 border-l border-slate-200">الوثيقة</th>
                                <th class="p-2.5 border-l border-slate-200">النوع</th>
                                <th class="p-2.5 border-l border-slate-200">التاريخ</th>
                                <th class="p-2.5 text-center w-28">إجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($archivedDocs as $doc)
                                @php
                                    $v = $doc->currentVersion;
                                    $hasFile = $v && $v->file_size_bytes > 0;
                                    $previewUrl = $v ? route('archive.preview', $v->document_version_id ?? $v->version_id) : '#';
                                    $downloadUrl = $v ? route('archive.download', $v->document_version_id ?? $v->version_id) : '#';
                                @endphp
                                <tr class="doc-row" data-search="{{ strtolower($doc->document_title . ' ' . ($doc->documentType?->type_name_ar ?? '') . ' ' . ($doc->auto_link_number ?? '')) }}">
                                    <td class="p-2.5 border-l border-slate-200 font-bold text-slate-900">
                                        <span>{{ $doc->document_title }}</span>
                                        @if($doc->auto_link_number) <span class="text-2xs text-slate-500 mr-1">#{{ $doc->auto_link_number }}</span> @endif
                                        @if($doc->qualification) <span class="text-2xs px-1.5 py-0.5 rounded border border-slate-300 text-primary mr-1">تثبت مؤهلاً: {{ $doc->qualification->level?->level_name_ar ?? 'مؤهل' }}</span> @endif
                                        @if($doc->decision) <span class="text-2xs px-1.5 py-0.5 rounded border border-slate-300 text-slate-700 mr-1">تثبت قراراً: {{ $doc->decision->decision_number }}</span> @endif
                                        @if($doc->contract) <span class="text-2xs px-1.5 py-0.5 rounded border border-slate-300 text-primary mr-1">تثبت عقداً: {{ $doc->contract->contract_number ?: $doc->contract->contract_start_date?->format('Y-m-d') }}</span> @endif
                                    </td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $doc->documentType?->type_name_ar ?? 'عام' }}</td>
                                    <td class="p-2.5 border-l border-slate-200 text-slate-600">{{ $doc->document_date ? $doc->document_date->format('Y-m-d') : ($doc->created_at ? $doc->created_at->format('Y-m-d') : '—') }}</td>
                                    <td class="p-2.5 text-center whitespace-nowrap">
                                        @if($hasFile)
                                            <a href="{{ $previewUrl }}" target="_blank" class="font-bold text-primary hover:underline ml-1.5">معاينة</a>
                                            <a href="{{ $downloadUrl }}" class="text-slate-500 hover:text-slate-900" title="تنزيل"><i class="fa-solid fa-download"></i></a>
                                        @endif
                                        @if($canArchiveUpdate)
                                            <x-button type="button" variant="icon-ghost" size="inline" data-update-url="{{ route('archive.update_metadata', $doc->document_id) }}" :data-doc="$doc->toJson()" onclick="openEditDocMetaModal(this)" class="mr-1"><i class="fa-solid fa-pen-to-square"></i></x-button>
                                        @endif
                                        @if($canDeleteDocs)
                                            <form method="POST" action="{{ route('employees.documents.destroy', [$employee->employee_id, $doc->document_id]) }}" class="inline" data-confirm="تأكيد الحذف؟" data-live-form="employees">
                                                @csrf @method('DELETE')
                                                <x-button type="submit" variant="icon-danger" size="inline" class="mr-1"><i class="fa-solid fa-trash-can"></i></x-button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                </div>
            @else
                <div id="cards-all-documents"><p class="text-slate-400 text-xs">لا توجد وثائق مؤرشفة.</p></div>
            @endif
        </section>

