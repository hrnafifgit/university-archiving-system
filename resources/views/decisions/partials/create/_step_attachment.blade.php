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

        <div @class(['bg-slate-50/70 border border-slate-200 rounded-xl p-3.5 space-y-2.5', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('decision_file')]) data-decision-file-box data-decision-ocr-box>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label for="dec_file_input" class="{{ $labelCls }} mb-0">
                    {{ $isEdit ? 'إرفاق نسخة جديدة أو محدثة من القرار (اختياري)' : 'وثيقة القرار الموقّعة (PDF / صورة)' }}
                    @if(! $isEdit) <span class="text-rose-600">*</span> @endif
                </label>
                <span class="text-2xs text-slate-500">
                    {{ $isEdit
                        ? 'اختياري عند التعديل: في حال رفع ملف جديد سيتم حفظه كإصدار محدث للقرار.'
                        : 'إلزامي عند الإصدار (PDF أو صورة حتى 50 ميجابايت)' }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <input type="file"
                       id="dec_file_input"
                       name="decision_file"
                       @if(! $isEdit) required @endif
                       accept="application/pdf,image/jpeg,image/png"
                       class="sr-only"
                       data-decision-file-input>
                <button type="button"
                        data-decision-file-trigger
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 border border-primary/25 transition cursor-pointer shrink-0">
                    <i class="fa-solid {{ ($canUseDecisionOcr ?? false) ? 'fa-file-waveform' : 'fa-file-arrow-up' }}"></i>
                    <span data-decision-file-label>{{ $isEdit ? 'إرفاق نسخة محدثة' : 'إدراج وثيقة القرار' }}</span>
                </button>
                <span class="inline-flex items-center gap-1.5 text-xs text-slate-500 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 min-w-0 max-w-full" data-decision-file-name>
                    <i class="fa-regular fa-file text-slate-400 shrink-0"></i>
                    <span class="truncate" data-decision-file-name-text>لم يتم اختيار ملف</span>
                </span>
                <div class="hidden items-center flex-wrap gap-2 text-2xs font-bold" data-decision-ocr-status></div>
            </div>

            @if($canUseDecisionOcr ?? false)
                <div class="flex items-center gap-1.5 text-2xs font-bold text-primary">
                    <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
                    <span>تعبئة تلقائية عبر خدمة الذكاء الاصطناعي</span>
                    <x-hint text="عند توفر خدمة الذكاء الاصطناعي يتم تحليل الوثيقة وتعبئة النوع والتواريخ والبيان والكوادر تلقائياً، وإلا تُرفق الوثيقة مباشرةً دون تحليل." />
                </div>
            @endif
        </div>
    </div>
</div>
