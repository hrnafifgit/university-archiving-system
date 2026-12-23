{{-- 4. بيان القرار والمرفق الرسمي --}}
<div class="{{ $cardCls }}">
    <div class="{{ $cardHeaderCls }}">
        <h2 class="text-xs font-extrabold text-slate-800 flex items-center gap-1.5">
            <i class="fa-solid fa-file-signature text-slate-500 text-2xs"></i>
            <span>بيان القرار والمرفق</span>
        </h2>
    </div>

    <div class="p-3 space-y-2.5">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-2.5">
            <div>
                <label for="dec_statement" class="{{ $labelCls }}">منطوق القرار</label>
                <textarea id="dec_statement" name="statement" rows="3" maxlength="5000"
                          placeholder="نص القرار الرسمي..."
                          @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('statement')])>{{ $val('statement') }}</textarea>
            </div>

            <div>
                <label for="dec_notes" class="{{ $labelCls }}">ملاحظات</label>
                <textarea id="dec_notes" name="notes" rows="3" maxlength="2000"
                          placeholder="اختياري..."
                          @class([$inputCls, 'border-rose-500 ring-1 ring-rose-500' => $errors->has('notes')])>{{ $val('notes') }}</textarea>
            </div>
        </div>

        @if($isEdit && isset($existingDocuments) && $existingDocuments->isNotEmpty())
            <div class="bg-slate-50 border border-slate-200 rounded-md px-3 py-2 flex flex-wrap items-center gap-2 text-xs">
                <span class="font-bold text-slate-600">المرفق الحالي ({{ $existingDocuments->count() }}):</span>
                @foreach($existingDocuments as $doc)
                    @php $ver = $doc->currentVersion; @endphp
                    <div class="inline-flex items-center gap-2 px-2 py-1 rounded bg-white border border-slate-200 text-compact">
                        <span class="font-semibold text-slate-800">{{ $doc->document_title ?: ($doc->documentType?->type_name_ar ?? 'وثيقة قرار') }}</span>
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
        @endif

        <div @class(['bg-slate-50 border border-slate-200 rounded-md px-3 py-2 flex flex-wrap items-center justify-between gap-2', 'border-rose-500 ring-1 ring-rose-500' => $errors->has('decision_file')]) data-decision-file-box data-decision-ocr-box>
            <div class="flex flex-wrap items-center gap-2 min-w-0">
                <label for="dec_file_input" class="{{ $labelCls }} mb-0 shrink-0">
                    {{ $isEdit ? 'ملف محدث' : 'وثيقة القرار' }}
                    @if(! $isEdit) <span class="text-rose-600">*</span> @endif
                </label>
                <input type="file"
                       id="dec_file_input"
                       name="decision_file"
                       @if(! $isEdit) required @endif
                       accept="application/pdf,image/jpeg,image/png"
                       class="sr-only"
                       data-decision-file-input>
                <button type="button"
                        data-decision-file-trigger
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-md text-compact font-bold bg-white text-primary hover:bg-slate-100 border border-slate-300 transition cursor-pointer shrink-0">
                    <i class="fa-solid {{ ($canUseDecisionOcr ?? false) ? 'fa-file-waveform' : 'fa-file-arrow-up' }}"></i>
                    <span data-decision-file-label>{{ $isEdit ? 'رفع نسخة' : 'اختيار ملف' }}</span>
                </button>
                <span class="inline-flex items-center gap-1.5 text-compact text-slate-500 bg-white border border-slate-200 rounded px-2 py-1 min-w-0 max-w-xs" data-decision-file-name>
                    <i class="fa-regular fa-file text-slate-400 shrink-0"></i>
                    <span class="truncate" data-decision-file-name-text>لم يُختر ملف</span>
                </span>
                <div class="hidden items-center flex-wrap gap-2 text-2xs font-bold" data-decision-ocr-status></div>
            </div>

            <span class="text-2xs text-slate-500 shrink-0">
                {{ $isEdit ? 'PDF / صورة (اختياري)' : 'PDF / صورة حتى 50MB' }}
                @if($canUseDecisionOcr ?? false)
                    · <span class="text-primary font-semibold">قراءة تلقائية</span>
                @endif
            </span>
        </div>
    </div>
</div>
