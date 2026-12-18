            {{-- التبويب 5: الوثائق --}}
            <div data-step-pane="documents" class="hidden space-y-3">
                {{-- الأرشيف والوثائق المرفقة (متعدد السجلات) --}}
                <div class="{{ $cardCls }}">
                    <div class="{{ $cardHeaderCls }}">
                        <div class="flex items-center gap-2">
                            <i class="fa-solid fa-folder-open text-primary"></i>
                            <h2 class="text-sm font-extrabold text-slate-800">5. الأرشيف والوثائق المرفقة</h2>
                        </div>
                        <x-button type="button" variant="primary-soft" size="sm" class="px-3 rounded-lg border-transparent hover:bg-primary/20 hover:text-primary" onclick="addRepeaterRow('documents-list', 'tpl-document')" icon="fa-solid fa-plus">
                            إضافة وثيقة أخرى
                        </x-button>
                    </div>
                    <div id="documents-list" class="p-3 sm:p-3.5 space-y-2.5" data-next-index="{{ count($oldDocs) }}">
                        @error('document_file')
                            <div class="bg-rose-50 border border-rose-200 border-r-4 border-r-rose-600 text-rose-800 rounded-lg px-3 py-2 text-xs font-bold flex items-center gap-2">
                                <i class="fa-solid fa-triangle-exclamation text-rose-600 shrink-0"></i>
                                <span>{{ $message }}</span>
                            </div>
                        @enderror
                        @if(($isEdit ?? false) && isset($editEmployee) && $editEmployee->documents->isNotEmpty())
                            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-1.5">
                                <div class="text-xs font-extrabold text-slate-700 flex items-center gap-1.5">
                                    <i class="fa-solid fa-folder-tree text-primary"></i>
                                    <span>الوثائق المؤرشفة حالياً ({{ $editEmployee->documents->count() }})</span>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($editEmployee->documents as $existingDoc)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-white border border-slate-200 text-2xs font-semibold text-slate-700">
                                            <i class="fa-regular fa-file-lines text-primary"></i>
                                            <span>{{ $existingDoc->document_title ?: ($existingDoc->documentType?->type_name_ar ?? 'وثيقة') }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                        @foreach($oldDocs as $dIdx => $dRow)
                            <div class="repeater-row bg-slate-50/70 border border-slate-200 rounded-xl p-3 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-slate-600">وثيقة مرفقة</span>
                                    <x-button type="button" variant="ghost-danger" size="xs" onclick="removeRepeaterRow(this)" class="text-xs py-0.5" icon="fa-solid fa-trash-can ml-1">حذف</x-button>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="{{ $labelCls }}">نوع الوثيقة / القرار</label>
                                        <select name="documents[{{ $dIdx }}][document_type_id]" class="{{ $inputCls }}">
                                            <option value="">-- اختر نوع الوثيقة --</option>
                                            @foreach($documentTypes as $dt)
                                                <option value="{{ $dt->document_type_id }}" @selected(($dRow['document_type_id'] ?? '') == $dt->document_type_id)>{{ $dt->type_name_ar }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="{{ $labelCls }}">اسم الملف الإلكتروني</label>
                                        <input type="text" name="documents[{{ $dIdx }}][document_title]" maxlength="250" value="{{ $dRow['document_title'] ?? '' }}" placeholder="مثال: قرار التعيين / الشهادة" class="{{ $inputCls }}">
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="{{ $labelCls }}">ملف الوثيقة الإلكتروني (PDF / صورة)</label>
                                        <input type="file" name="documents[{{ $dIdx }}][document_file]" accept=".pdf,image/jpeg,image/png"
                                               @class(['w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200', 'border-rose-500 ring-1 ring-rose-500' => $errors->has("documents.{$dIdx}.document_file") || $errors->has('document_file')])>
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
