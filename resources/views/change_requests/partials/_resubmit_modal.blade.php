{{-- نافذة تعديل وإعادة إرسال الطلب المعاد للمراجعة (مشتركة بين شاشة الاعتمادات والملف الشخصي) --}}
<x-modal id="resubmitModal" title="تعديل وإعادة إرسال الطلب" icon="fa-solid fa-rotate-right" iconClass="text-primary" headerClass="bg-slate-50 border-b border-slate-200 text-slate-800" closeBtnClass="text-slate-400 hover:text-slate-700" maxWidth="max-w-2xl">
        <form id="resubmitForm" method="POST" action="" enctype="multipart/form-data" onsubmit="return prepareResubmitForm(event)" data-live-form="change-requests" data-live-modal="resubmitModal" class="p-4 space-y-3 text-xs">
            @csrf
            @method('PUT')
            <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 border border-slate-200 rounded-md px-3 py-2">
                <div><span class="text-slate-500">الكادر:</span> <strong id="resubmitEmpName" class="text-slate-900"></strong></div>
                <span id="resubmitCategoryBadge" class="inline-flex items-center px-2 py-0.5 rounded bg-white border border-slate-200 text-2xs-plus font-bold text-primary"></span>
            </div>

            {{-- سبب الإعادة / ملاحظة المراجع ومرحلته --}}
            <div id="resubmitReasonBox" class="hidden bg-amber-50 border border-amber-200 border-r-4 border-r-amber-500 rounded-md px-3 py-2.5 space-y-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-extrabold text-amber-900 flex items-center gap-1.5">
                        <i class="fa-solid fa-circle-exclamation text-amber-600"></i>
                        <span id="resubmitReasonTitle">سبب إعادة الطلب للتعديل</span>
                    </span>
                    <span id="resubmitReasonMeta" class="text-2xs-plus text-amber-800 font-medium"></span>
                </div>
                <p id="resubmitReasonText" class="text-xs font-bold text-slate-800 leading-relaxed whitespace-pre-line"></p>
            </div>

            <div>
                <div class="font-bold text-slate-700 mb-1.5">البيانات المطلوب تعديلها:</div>
                <div id="resubmitDynamicFields" class="grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-[45vh] overflow-y-auto pl-1"></div>
            </div>

            <div id="resubmitDocFileWrap" class="hidden">
                <label class="block font-bold text-slate-700 mb-1">استبدال ملف الوثيقة (اختياري - PDF أو صورة):</label>
                <input type="file" name="document_file" id="resubmitDocFile" accept="application/pdf,image/*" class="w-full text-2xs file:py-1 file:px-2.5 file:bg-primary file:text-white file:border-0 file:rounded">
                <div id="resubmitExistingFileHint" class="text-2xs text-slate-500 mt-1"></div>
            </div>

            <input type="hidden" id="resubmitProposedRaw" name="proposed_changes_raw" value="">

            <div>
                <label class="block font-bold text-slate-700 mb-1">ملاحظتك عند إعادة الإرسال (اختياري):</label>
                <textarea id="resubmitNotes" name="notes" rows="2" placeholder="وضّح ما تم تعديله استجابةً لملاحظة المراجع..." class="w-full bg-white border border-slate-300 rounded-md p-2 text-xs focus:outline-none focus:border-primary"></textarea>
            </div>
            <x-modal-footer cancelOnclick="closeResubmitModal()" submitLabel="إعادة إرسال للمراجعة" submitClass="bg-primary hover:bg-primary-dark text-white" submitIcon="fa-solid fa-paper-plane" />
        </form>
</x-modal>
