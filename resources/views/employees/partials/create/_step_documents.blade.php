            {{-- التبويب 5: الوثائق --}}
            <div data-step-pane="documents" class="hidden space-y-2.5">
                <div class="{{ $cardCls }}">
                    <div class="{{ $cardHeaderCls }}">
                        <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
                            <i class="fa-solid fa-folder-open text-slate-500 text-2xs"></i>
                            <span>الوثائق المرفقة</span>
                        </h2>
                        <x-button type="button" variant="secondary" size="xs" class="px-2.5 py-1 rounded-md text-primary border-slate-200 hover:border-primary/40" onclick="addRepeaterRow('documents-list', 'tpl-document')" icon="fa-solid fa-plus text-2xs">
                            إضافة وثيقة
                        </x-button>
                    </div>
                    <div id="documents-list" class="p-3 space-y-2.5" data-next-index="{{ count($oldDocs) }}">
                        @error('document_file')
                            <div class="bg-rose-50 border border-rose-200 border-r-4 border-r-rose-600 text-rose-800 rounded-md px-3 py-2 text-xs font-bold flex items-center gap-2">
                                <i class="fa-solid fa-triangle-exclamation text-rose-600 shrink-0"></i>
                                <span>{{ $message }}</span>
                            </div>
                        @enderror
                        @if(($isEdit ?? false) && isset($editEmployee) && $editEmployee->documents->isNotEmpty())
                            <div class="bg-slate-50 border border-slate-200 rounded-md px-3 py-2 flex flex-wrap items-center gap-1.5">
                                <span class="text-compact font-bold text-slate-600 ml-1">المؤرشفة ({{ $editEmployee->documents->count() }}):</span>
                                @foreach($editEmployee->documents as $existingDoc)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-white border border-slate-200 text-2xs font-medium text-slate-700">
                                        {{ $existingDoc->document_title ?: ($existingDoc->documentType?->type_name_ar ?? 'وثيقة') }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                        @foreach($oldDocs as $dIdx => $dRow)
                            <div class="repeater-row bg-slate-50/50 border border-slate-200 rounded-md p-3 space-y-2">
                                <div class="flex items-center justify-between border-b border-slate-200/80 pb-1.5">
                                    <span class="text-compact font-bold text-slate-600">وثيقة</span>
                                    <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-2xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <div>
                                        <label class="{{ $labelCls }}">النوع</label>
                                        <select name="documents[{{ $dIdx }}][document_type_id]" class="{{ $inputCls }}">
                                            <option value="">-- اختر النوع --</option>
                                            @foreach($documentTypes as $dt)
                                                <option value="{{ $dt->document_type_id }}" @selected(($dRow['document_type_id'] ?? '') == $dt->document_type_id)>{{ $dt->type_name_ar }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="{{ $labelCls }}">العنوان</label>
                                        <input type="text" name="documents[{{ $dIdx }}][document_title]" maxlength="250" value="{{ $dRow['document_title'] ?? '' }}" placeholder="عنوان الوثيقة" class="{{ $inputCls }}">
                                    </div>
                                    <div>
                                        <label class="{{ $labelCls }}">الملف (PDF / صورة)</label>
                                        <input type="file" name="documents[{{ $dIdx }}][document_file]" accept=".pdf,image/jpeg,image/png"
                                               @class(['w-full bg-white border border-slate-300 rounded-md px-2 py-1 text-2xs text-slate-700 file:py-0.5 file:px-2.5 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded file:font-bold hover:file:bg-slate-200', 'border-rose-500 ring-1 ring-rose-500' => $errors->has("documents.{$dIdx}.document_file") || $errors->has('document_file')])>
                                        @error("documents.{$dIdx}.document_file")
                                            <p class="mt-1 text-2xs font-bold text-rose-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
