{{-- القسم 4: بيان القرار والمرفق الرسمي --}}
<div class="{{ $cardCls }}">
    <div class="{{ $cardHeaderCls }}">
        <div class="flex items-center gap-2">
            <i class="fa-solid fa-file-signature text-primary"></i>
            <h2 class="text-sm font-extrabold text-slate-800">4. بيان القرار والمرفق الرسمي</h2>
        </div>
        <span class="text-xs text-slate-500">{{ $isEdit ? 'يمكن الإبقاء على الوثيقة المؤرشفة حالياً أو إرفاق نسخة محدثة' : 'وثيقة القرار الموقّعة إلزامية لاعتماد الإصدار' }}</span>
    </div>

    <div class="p-3 sm:p-3.5 space-y-3">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            <div>
                <label for="dec_statement" class="{{ $labelCls }}">بيان القرار الرسمي</label>
                <textarea id="dec_statement" name="statement" rows="4" maxlength="5000"
                          placeholder="اكتب نص القرار الإداري الرسمي موجزاً وواضحاً..."
                          @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('statement')])>{{ $val('statement') }}</textarea>
            </div>

            <div>
                <label for="dec_notes" class="{{ $labelCls }}">الملاحظات والتفاصيل الإضافية</label>
                <textarea id="dec_notes" name="notes" rows="4" maxlength="2000"
                          placeholder="ملاحظات إدارية أو قانونية اختيارية..."
                          @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('notes')])>{{ $val('notes') }}</textarea>
            </div>
        </div>

        @if($isEdit && isset($existingDocuments) && $existingDocuments->isNotEmpty())
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-2">
                <div class="text-xs font-extrabold text-slate-700 flex items-center gap-1.5">
                    <i class="fa-solid fa-folder-open text-primary"></i>
                    <span>وثيقة القرار المؤرشفة حالياً ({{ $existingDocuments->count() }})</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach($existingDocuments as $doc)
                        @php $ver = $doc->currentVersion; @endphp
                        <div class="inline-flex items-center gap-2 px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 text-xs">
                            <i class="fa-regular fa-file-pdf text-primary"></i>
                            <span class="font-bold text-slate-800">{{ $doc->document_title ?: ($doc->documentType?->type_name_ar ?? 'وثيقة قرار') }}</span>
                            @if($ver)
                                <a href="{{ route('archive.preview', $ver->document_version_id) }}" target="_blank" rel="noopener"
                                   class="text-primary hover:underline font-bold text-2xs">معاينة</a>
                                @if(! empty($ver->storage_key))
                                    <span class="text-slate-300">|</span>
                                    <a href="{{ route('archive.download', $ver->document_version_id) }}"
                                       class="text-slate-600 hover:text-primary font-bold text-2xs">تنزيل</a>
                                @endif
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="bg-slate-50/70 border border-slate-200 rounded-xl p-3.5 space-y-3" data-decision-ocr-box>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 items-end">
                <div>
                    <label for="dec_file_input" class="{{ $labelCls }}">
                        {{ $isEdit ? 'إرفاق نسخة جديدة أو محدثة من القرار (اختياري)' : 'وثيقة القرار الموقّعة (PDF / صورة)' }}
                        @if(! $isEdit) <span class="text-rose-600">*</span> @endif
                    </label>
                    <input type="file"
                           id="dec_file_input"
                           name="decision_file"
                           @if(! $isEdit) required @endif
                           accept="application/pdf,image/jpeg,image/png"
                           @class(['w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 file:py-1 file:px-3 file:ml-2 file:bg-slate-100 file:text-slate-700 file:border-0 file:rounded-md file:font-bold hover:file:bg-slate-200', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('decision_file')])>
                </div>
                <p class="text-2xs-plus text-slate-500 pb-1">
                    {{ $isEdit
                        ? 'اختياري عند التعديل: في حال رفع ملف جديد سيتم حفظه كوثيقة/إصدار محدث للقرار.'
                        : 'إلزامي عند الإصدار: ملف PDF أو صورة واضحة للقرار الإداري الموقّع (الحد الأقصى 50 ميجابايت).' }}
                </p>
            </div>

            @if($canUseDecisionOcr)
                <div class="pt-2.5 border-t border-slate-200/80 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="file" accept=".pdf,image/*" class="hidden" data-decision-ocr-input>
                        <button type="button" data-decision-ocr-trigger
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/20 transition cursor-pointer">
                            <i class="fa-solid fa-file-waveform"></i>
                            <span>إدراج وتحليل وثيقة القرار (OCR)</span>
                        </button>
                        <span class="text-2xs text-slate-500">يقرأ الوثيقة ويملأ النوع والتواريخ والبيان والكوادر المعنية ويُرفقها تلقائياً</span>
                    </div>
                    <div class="hidden items-center flex-wrap gap-2 text-2xs font-bold" data-decision-ocr-status></div>
                </div>
            @endif
        </div>
    </div>
</div>
