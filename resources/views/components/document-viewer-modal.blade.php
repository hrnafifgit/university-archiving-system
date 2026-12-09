{{-- عارض الوثائق الرقمي المدمج (Stage 3: PDF, Zoomable/Rotatable Image, Checksum, Version Switcher) --}}
<div id="globalDocViewerModal"
     class="hidden fixed inset-0 z-[9990] bg-slate-900/60 flex items-center justify-center p-2 sm:p-4 select-none"
     role="dialog"
     aria-modal="true"
     aria-labelledby="doc-viewer-title">
    <div class="bg-white border border-slate-300 w-full max-w-5xl h-[92dvh] sm:h-[90dvh] flex flex-col rounded-xl shadow-2xl overflow-hidden">

        {{-- شريط الترويسة --}}
        <div class="bg-slate-900 text-white px-3 sm:px-4 py-2.5 flex items-center justify-between gap-2 shrink-0">
            <div class="min-w-0 flex-1 flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-lg bg-primary/80 text-gold flex items-center justify-center shrink-0 border border-white/15">
                    <i class="fa-solid fa-file-shield text-sm"></i>
                </span>
                <div class="min-w-0">
                    <h3 id="doc-viewer-title" class="text-xs sm:text-sm font-bold text-white truncate">معاينة الوثيقة</h3>
                    <div id="doc-viewer-meta" class="text-compact text-slate-300 truncate flex items-center gap-2"></div>
                </div>
            </div>

            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                <select id="doc-viewer-version-select"
                        class="hidden bg-slate-800 border border-slate-600 text-white text-compact font-mono px-2 py-1 rounded focus:outline-none focus:border-gold cursor-pointer"
                        title="التبديل بين إصدارات الوثيقة">
                </select>

                <x-button type="button"
                        id="doc-viewer-close"
                        variant="dark"
                        size="icon-md"
                        onclick="window.closeDocumentViewer()"
                        class="hover:bg-rose-600 text-slate-200 hover:text-white"
                        title="إغلاق (Esc)">
                    <i class="fa-solid fa-xmark text-sm"></i>
                </x-button>
            </div>
        </div>

        {{-- شريط الأدوات والتحقق الرقمي --}}
        <div class="bg-slate-50 border-b border-slate-200 px-3 sm:px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-xs shrink-0">
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 min-w-0">
                <span id="doc-viewer-checksum-wrap"
                      class="hidden items-center gap-1.5 bg-emerald-50 text-emerald-800 border border-emerald-200 px-2 py-0.5 rounded font-mono text-2xs-plus"
                      title="بصمة التحقق من سلامة الملف SHA-256">
                    <i class="fa-solid fa-fingerprint text-emerald-600"></i>
                    <span>SHA-256: <strong id="doc-viewer-checksum"></strong></span>
                    <x-button type="button" id="doc-viewer-copy-sha" variant="plain" size="none" class="hover:text-emerald-950" title="نسخ البصمة">
                        <i class="fa-regular fa-copy"></i>
                    </x-button>
                </span>
                <span id="doc-viewer-size"
                      class="hidden items-center gap-1 bg-white text-slate-700 border border-slate-200 px-2 py-0.5 rounded font-mono text-2xs-plus"></span>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                {{-- أدوات التحكم للصور --}}
                <div id="doc-viewer-image-controls" class="hidden items-center gap-1 bg-white border border-slate-300 rounded px-1.5 py-0.5">
                    <x-button type="button" variant="icon-ghost" size="2xs" onclick="window.docViewerZoom(0.2)" class="text-slate-700" title="تكبير الصورة">
                        <i class="fa-solid fa-magnifying-glass-plus"></i>
                    </x-button>
                    <x-button type="button" variant="icon-ghost" size="2xs" onclick="window.docViewerZoom(-0.2)" class="text-slate-700" title="تصغير الصورة">
                        <i class="fa-solid fa-magnifying-glass-minus"></i>
                    </x-button>
                    <x-button type="button" variant="icon-ghost" size="2xs" onclick="window.docViewerRotate(90)" class="text-slate-700" title="تدوير 90 درجة">
                        <i class="fa-solid fa-rotate-right"></i>
                    </x-button>
                    <x-button type="button" variant="ghost" size="2xs" onclick="window.docViewerResetTransform()" class="text-2xs-plus" title="إعادة الضبط">
                        100%
                    </x-button>
                </div>

                <a id="doc-viewer-newtab"
                   href="#"
                   target="_blank"
                   rel="noopener"
                   class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-compact transition">
                    <i class="fa-solid fa-arrow-up-right-from-square text-2xs"></i>
                    <span>نافذة مستقلة</span>
                </a>

                <a id="doc-viewer-download"
                   href="#"
                   class="hidden items-center gap-1 px-2.5 py-1 rounded bg-primary hover:bg-primary-dark text-white font-bold text-compact transition shadow-2xs">
                    <i class="fa-solid fa-download text-2xs"></i>
                    <span>تنزيل</span>
                </a>
            </div>
        </div>

        {{-- منطقة العرض الرئيسية --}}
        <div id="doc-viewer-stage"
             data-allow-zoom="true"
             class="flex-1 min-h-0 bg-slate-800 relative flex items-center justify-center overflow-auto allow-zoom">

            <iframe id="doc-viewer-iframe"
                    title="معاينة الملف"
                    class="hidden w-full h-full border-0 bg-white"></iframe>

            <div id="doc-viewer-img-wrap"
                 class="hidden w-full h-full overflow-auto flex items-center justify-center p-4">
                <img id="doc-viewer-img"
                     src=""
                     alt="صورة الوثيقة"
                     class="max-w-full max-h-full object-contain transition-transform duration-150 shadow-2xl rounded bg-white" />
            </div>

            <div id="doc-viewer-placeholder"
                 class="hidden max-w-md mx-auto bg-white border border-slate-200 rounded-xl p-6 text-center shadow-xl m-4 space-y-3">
                <div class="w-12 h-12 rounded-full bg-amber-50 border border-amber-200 text-amber-700 mx-auto flex items-center justify-center">
                    <i class="fa-solid fa-file-circle-question text-xl"></i>
                </div>
                <h4 class="text-sm font-extrabold text-slate-900">قيد ورقي / بانتظار المسح الضوئي</h4>
                <p id="doc-viewer-placeholder-desc" class="text-xs text-slate-600 leading-relaxed">
                    هذه الوثيقة مقيدة مرجعياً في الأرشيف بدون نسخة إلكترونية مرفقة على القرص حالياً.
                </p>
                <div id="doc-viewer-placeholder-link-wrap" class="pt-1 hidden">
                    <a id="doc-viewer-placeholder-emp-link"
                       href="#"
                       class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-primary text-white text-xs font-bold hover:bg-primary-dark transition">
                        <i class="fa-solid fa-cloud-arrow-up"></i> الانتقال لملف الكادر لاستكمال الرفع
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
