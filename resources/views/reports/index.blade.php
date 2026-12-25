@extends('layouts.app')

@section('title', 'جامعة إب - مركز التقارير والإحصائيات الرسمي')

@section('content')
<div id="reports-workspace" class="flex-1 flex flex-col {{ $reportType === 'individual' ? 'min-h-0 overflow-hidden' : 'lg:min-h-0' }} gap-1.5 pb-0 w-full max-w-full overflow-x-clip transition-opacity duration-150">

    <!-- شريط التبويبات والإجراءات الموحد -->
    @include('reports.partials._tabs_bar', ['activeTab' => $reportType, 'matrixCode' => $matrixCode])

    {{-- ========================================================================= --}}
    {{-- تفريغ النماذج حسب التبويب المحدد عبر قوالب مجزأة ومنظمة --}}
    @if($reportType === 'individual')
        @include('reports.partials.individual')
    @elseif($reportType === 'roster_19')
        @include('reports.partials.roster_19')
    @elseif($reportType === 'custom_builder')
        @include('reports.partials.custom_builder')
    @elseif($reportType === 'matrices')
        @include('reports.partials.matrices')
    @endif

    <!-- أنماط الطباعة الدقيقة لتعبئة ورقة A4 كاملة بالضبط مع إلزام المتصفحات بالحفاظ على ألوان الخلايا والخلفيات -->
    <style>
    /* دعم كروم وفايرفوكس وإيدج الصارم لألوان الخلايا والوثائق الرسمية */
    #a4-paper, #a4-paper table, #a4-paper td, #a4-paper th,
    .academic-a4-page, .academic-a4-page table, .academic-a4-page td, .academic-a4-page th,
    .matrix-table, .matrix-table th, .matrix-table td {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
    }

    /* =========================================================================
       حاوية التقريب والتبعيد المعزولة GPU-accelerated (60/120fps بدون إعادة تخطيط)
    ========================================================================= */
    #report-preview-container {
        -webkit-overflow-scrolling: touch;
        overscroll-behavior: contain;
        touch-action: pan-x pan-y;
    }
    #a4-zoom-sizer {
        position: relative;
        margin: 0 auto;
        flex-shrink: 0;
        direction: ltr;
        text-align: right;
        overflow: hidden;
    }
    #a4-zoom-sizer.is-gesturing {
        overflow: visible;
    }
    #a4-zoom-sizer > #a4-paper {
        position: absolute;
        top: 0;
        left: 0;
        transform-origin: 0 0;
        will-change: transform;
        backface-visibility: hidden;
        margin: 0 !important;
    }
    #a4-zoom-sizer > #a4-paper.is-zoom-animating {
        transition: transform 160ms cubic-bezier(0.22, 1, 0.36, 1);
    }

    /* =========================================================================
       تصميم البطاقة الوظيفية لجامعة إب (حماية أمنية متقدمة — 85.6 × 53.98 مم)
    ========================================================================= */
    .id-card-sheet-root {
        width: 794px;
        min-width: 794px;
        max-width: 794px;
        padding: 36px 24px 26px;
        background: #f8fafc;
        border: 1px solid #cbd5e1;
        box-shadow: 0 10px 28px -8px rgba(15, 23, 42, 0.2);
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 22px;
        font-family: 'Cairo', 'Segoe UI', Tahoma, Arial, sans-serif;
        color: #0f172a;
        box-sizing: border-box;
    }
    .id-card-pair {
        display: flex;
        flex-direction: row;
        flex-wrap: nowrap;
        justify-content: center;
        align-items: flex-start;
        gap: 20px;
        width: 100%;
    }
    .id-card-slot {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 8px;
    }
    .id-card-slot-label {
        font-size: 11px;
        font-weight: 800;
        color: #334155;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        padding: 2px 14px;
        border-radius: 999px;
    }
    .ibb-card {
        --ibb-accent: #0e5638;
        --ibb-accent-dark: #093c27;
        --ibb-gold: #c59a2d;
        width: 85.6mm;
        height: 53.98mm;
        background: #ffffff;
        border: 0.35mm solid #cbd5e1;
        border-radius: 2.8mm;
        overflow: hidden;
        position: relative;
        display: flex;
        flex-direction: column;
        box-shadow: 0 6px 18px -6px rgba(15, 23, 42, 0.24);
        box-sizing: border-box;
    }
    .ibb-card.is-academic {
        --ibb-accent: #0b3d6d;
        --ibb-accent-dark: #082b4d;
    }
    .ibb-card-watermark {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        pointer-events: none;
        z-index: 0;
        padding-top: 7mm;
    }
    .ibb-card-watermark img {
        width: 48mm;
        height: auto;
        opacity: 0.065;
    }
    .ibb-gold-bar {
        height: 0.8mm;
        width: 100%;
        background: var(--ibb-gold);
        position: relative;
        z-index: 2;
        flex-shrink: 0;
    }
    .ibb-front-band {
        position: relative;
        z-index: 2;
        background: linear-gradient(135deg, var(--ibb-accent) 0%, var(--ibb-accent-dark) 100%);
        color: #ffffff;
        padding: 1.6mm 3mm;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 2mm;
        flex-shrink: 0;
    }
    .ibb-brand-group {
        display: flex;
        align-items: center;
        gap: 1.8mm;
        min-width: 0;
    }
    .ibb-logo-badge {
        background: #ffffff;
        border-radius: 1.2mm;
        padding: 0.5mm 1.1mm;
        display: flex;
        align-items: center;
        justify-content: center;
        height: 7.4mm;
        flex-shrink: 0;
    }
    .ibb-logo-badge img {
        height: 6.2mm;
        width: auto;
        object-fit: contain;
        display: block;
    }
    .ibb-brand-text {
        line-height: 1.15;
    }
    .ibb-brand-ar {
        font-size: 8.6pt;
        font-weight: 900;
        color: #ffffff;
    }
    .ibb-brand-en {
        font-size: 4pt;
        font-weight: 700;
        letter-spacing: 0.6pt;
        color: rgba(255, 255, 255, 0.82);
        font-family: ui-sans-serif, system-ui, sans-serif;
    }
    .ibb-type-pill {
        background: rgba(255, 255, 255, 0.14);
        border: 0.25mm solid rgba(255, 255, 255, 0.38);
        color: #ffffff;
        font-size: 5.5pt;
        font-weight: 800;
        padding: 0.7mm 2.4mm;
        border-radius: 999px;
        white-space: nowrap;
        flex-shrink: 0;
    }
    .ibb-front-body {
        position: relative;
        z-index: 2;
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 3mm;
        padding: 2.6mm 3mm 1.4mm;
        min-height: 0;
    }
    .ibb-fields {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        justify-content: center;
        gap: 1.7mm;
    }
    .ibb-field {
        display: flex;
        flex-direction: column;
        line-height: 1.18;
    }
    .ibb-lbl {
        font-size: 4.5pt;
        font-weight: 800;
        color: var(--ibb-accent);
        letter-spacing: 0.1pt;
    }
    .ibb-val {
        font-size: 6.4pt;
        font-weight: 800;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .ibb-val-name {
        font-size: 7.8pt;
        font-weight: 900;
        color: #0f172a;
    }
    .ibb-val-num {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-variant-numeric: tabular-nums;
        text-align: right;
        font-size: 6.8pt;
        font-weight: 900;
        color: #0f172a;
    }
    .ibb-photo-frame {
        width: 19mm;
        height: 24mm;
        border-radius: 1.8mm;
        border: 0.45mm solid var(--ibb-accent);
        background: #f8fafc;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .ibb-photo-frame img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        object-position: top center;
    }
    .ibb-photo-fallback {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #94a3b8;
        font-size: 13pt;
    }
    .ibb-front-signs {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 6mm;
        padding: 0 3.2mm 2mm;
        flex-shrink: 0;
    }
    .ibb-sign {
        flex: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.7mm;
    }
    .ibb-sign-line {
        width: 100%;
        border-top: 0.22mm solid #cbd5e1;
    }
    .ibb-sign-lbl {
        font-size: 4.9pt;
        font-weight: 800;
        color: #334155;
        white-space: nowrap;
    }
    .ibb-back-band {
        position: relative;
        z-index: 2;
        background: linear-gradient(135deg, var(--ibb-accent) 0%, var(--ibb-accent-dark) 100%);
        color: #ffffff;
        padding: 1.35mm 3mm;
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 5.8pt;
        font-weight: 800;
        flex-shrink: 0;
    }
    .ibb-back-band-tag {
        font-size: 5.1pt;
        opacity: 0.88;
    }
    .ibb-back-body {
        position: relative;
        z-index: 2;
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding: 2.2mm 3.2mm 2mm;
        gap: 1.5mm;
        min-height: 0;
    }
    .ibb-meta-strip {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1.5mm;
        background: #f4f6f5;
        border: 0.2mm solid #e2e8f0;
        border-radius: 1.4mm;
        padding: 1.3mm 2mm;
        text-align: center;
    }
    .ibb-meta-cell {
        display: flex;
        flex-direction: column;
        line-height: 1.25;
    }
    .ibb-meta-lbl {
        font-size: 4.3pt;
        font-weight: 700;
        color: #64748b;
    }
    .ibb-meta-val {
        font-size: 5.6pt;
        font-weight: 900;
        color: #0f172a;
    }
    .ibb-mono {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-variant-numeric: tabular-nums;
    }
    .ibb-back-note {
        font-size: 5pt;
        font-weight: 700;
        color: #334155;
        text-align: center;
        line-height: 1.35;
    }
    .ibb-pdf417-frame {
        flex: 1;
        display: flex;
        align-items: stretch;
        justify-content: stretch;
        background: #ffffff;
        border-top: 0.2mm solid #cbd5e1;
        border-bottom: 0.2mm solid #cbd5e1;
        width: calc(100% + 6.4mm);
        margin: 0 -3.2mm;
        padding: 1.4mm 2.8mm;
        min-height: 17mm;
        overflow: hidden;
        box-sizing: border-box;
    }
    .ibb-pdf417-frame svg {
        width: 100%;
        height: 100%;
        min-height: 16mm;
        max-height: 22mm;
        display: block;
    }
    .ibb-back-footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 5.8pt;
        font-weight: 900;
        color: var(--ibb-accent);
        line-height: 1;
        padding: 0 0.6mm;
    }
    .ibb-foot-ver {
        font-size: 5.2pt;
        color: #475569;
        letter-spacing: 0.4pt;
    }
    .id-card-print-hint {
        font-size: 11px;
        color: #475569;
        font-weight: 600;
        text-align: center;
    }

    /* =========================================================================
       تصميم بيان الحالة الوظيفية والأكاديمية (مطابق لنموذج جامعة إب - صفحتان)
    ========================================================================= */
    .academic-statement-root {
        display: flex;
        flex-direction: column;
        gap: 18px;
        width: 794px;
        min-width: 794px;
        max-width: 794px;
        font-family: 'Cairo', 'Amiri', 'Traditional Arabic', Arial, sans-serif;
        color: #0f172a;
        background: transparent;
    }
    .academic-a4-page {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        box-shadow: 0 10px 28px -8px rgba(15, 23, 42, 0.25);
        width: 794px;
        min-height: 1122px;
        padding: 32px 38px 26px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        box-sizing: border-box;
    }
    .academic-page-body {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
    }
    .acad-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        min-height: 76px;
        padding-bottom: 6px;
    }
    .acad-header-right {
        width: 215px;
        display: flex;
        align-items: center;
        justify-content: flex-start;
        flex-shrink: 0;
    }
    .acad-univ-logo {
        height: 62px !important;
        width: auto !important;
        max-width: 215px;
        justify-content: flex-start !important;
    }
    .acad-univ-logo-img {
        height: 62px;
        width: auto;
        max-width: 215px;
        object-fit: contain;
    }
    .acad-header-center {
        flex: 1 1 auto;
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
    }
    .acad-header-left {
        width: 215px;
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        justify-content: center;
        gap: 4px;
        flex-shrink: 0;
        font-size: 12px;
        font-weight: 800;
        color: #0f172a;
    }
    .acad-meta-line {
        display: flex;
        align-items: center;
        gap: 6px;
        white-space: nowrap;
    }
    .acad-header-rule {
        width: 100%;
        height: 0;
        border-bottom: 3px solid #0b3d6d;
        margin-top: 2px;
        margin-bottom: 14px;
    }
    .acad-main-title {
        font-size: 19px;
        font-weight: 900;
        color: #0b3d6d;
        text-align: right;
        margin: 4px 0 12px;
        line-height: 1.3;
    }
    .acad-section {
        margin-bottom: 16px;
    }
    .acad-section-first-p2 {
        margin-top: 4px;
    }
    .acad-section-title {
        font-size: 12.5px;
        font-weight: 800;
        color: #0b3d6d;
        text-align: right;
        margin: 0 0 6px;
        line-height: 1.35;
    }
    .acad-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        border: 1px solid #6f8699;
        font-size: 10.5px;
        line-height: 1.4;
        color: #0f172a;
    }
    .acad-table th,
    .acad-table td {
        border: 1px solid #7f95a6;
        padding: 5px 7px;
        vertical-align: middle;
        word-break: break-word;
        overflow-wrap: break-word;
    }
    .acad-kv-table .acad-label {
        width: 19%;
        background-color: #d6e8f0;
        font-weight: 800;
        text-align: center;
        color: #0f172a;
    }
    .acad-kv-table .acad-value {
        width: 31%;
        background-color: #ffffff;
        font-weight: 600;
        text-align: center;
        color: #0f172a;
    }
    .acad-value-strong {
        font-weight: 800 !important;
        color: #0f172a;
    }
    .acad-mono {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 10px;
    }
    .acad-dots {
        color: #475569;
        letter-spacing: 0.5px;
        font-weight: 500;
        font-size: 9.5px;
    }
    .acad-grid-table thead th {
        background-color: #bddde8;
        font-weight: 800;
        text-align: center;
        color: #0f172a;
        padding: 6px 5px;
        line-height: 1.3;
    }
    .acad-grid-table tbody td {
        background-color: #ffffff;
        text-align: center;
        height: 29px;
        padding: 4px 6px;
        font-weight: 600;
    }
    .acad-grid-table tbody td.acad-row-label {
        background-color: #e6f2f6;
        font-weight: 800;
    }
    .acad-checklist-table tbody td {
        height: 28px;
    }
    .acad-doc-name {
        text-align: right !important;
        padding-right: 10px !important;
        font-weight: 700 !important;
    }
    .acad-note-text {
        font-size: 9.5px;
        font-weight: 600;
        color: #1e293b;
    }
    .acad-preview-link {
        color: #0b3d6d;
        margin-right: 5px;
        font-size: 9px;
    }
    .acad-single-status {
        display: inline-block;
        padding: 1px 10px;
        border-radius: 4px;
        background-color: #e6f2f6;
        border: 1px solid #9cc0cf;
        color: #0b3d6d;
        font-weight: 800;
        font-size: 10.5px;
    }
    .acad-doc-status {
        display: inline-block;
        padding: 1px 10px;
        border-radius: 4px;
        font-weight: 800;
        font-size: 10px;
    }
    .acad-doc-status.is-present {
        background-color: #e6f4ea;
        border: 1px solid #86c79a;
        color: #166534;
    }
    .acad-doc-status.is-absent {
        background-color: #f8fafc;
        border: 1px solid #cbd5e1;
        color: #475569;
    }
    .acad-file-status {
        display: inline-block;
        padding: 1px 10px;
        border-radius: 4px;
        font-weight: 800;
        font-size: 10.5px;
    }
    .acad-file-status.is-complete {
        background-color: #e6f4ea;
        border: 1px solid #86c79a;
        color: #166534;
    }
    .acad-file-status.is-in_progress {
        background-color: #fef3c7;
        border: 1px solid #fcd34d;
        color: #92400e;
    }
    .acad-file-status.is-incomplete {
        background-color: #fee2e2;
        border: 1px solid #fca5a5;
        color: #991b1b;
    }
    .acad-declaration {
        font-size: 10.5px;
        font-weight: 800;
        color: #0f172a;
        text-align: right;
        margin: 0 0 8px;
        line-height: 1.5;
    }
    .acad-sign-table thead th {
        background-color: #dcebf2;
        font-weight: 800;
        text-align: center;
        color: #0f172a;
        padding: 6px 4px;
        font-size: 10.5px;
    }
    .acad-sign-table tbody td {
        height: 54px;
        background-color: #ffffff;
    }
    .acad-footer {
        text-align: center;
        font-size: 9.5px;
        color: #64748b;
        font-weight: 600;
        padding-top: 12px;
        margin-top: auto;
    }

    /* تنسيق خاص فقط بمصفوفة EH1 (الإحصائية بحسب القسم - 42+ عمود) للعرض والطباعة */
    .matrix-table-eh1 {
        width: 100%;
        min-width: 1280px;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .matrix-table-eh1 .eh1-corner-th {
        width: 165px;
        vertical-align: middle;
        padding: 4px 6px;
    }
    .matrix-table-eh1 .eh1-col-th {
        width: auto;
        min-width: 24px;
        vertical-align: bottom;
        text-align: center;
        padding: 6px 1px;
        height: 185px;
    }
    .matrix-table-eh1 .eh1-vlabel {
        display: inline-block;
        writing-mode: vertical-rl;
        transform: rotate(180deg);
        white-space: nowrap;
        font-size: 10.5px;
        font-weight: 800;
        line-height: 1.15;
        text-align: right;
    }
    .matrix-table-eh1 .eh1-total-th {
        width: 40px;
        height: 185px;
        vertical-align: bottom;
        text-align: center;
        padding: 6px 1px;
        white-space: nowrap;
    }
    .matrix-table-eh1 tbody td:first-child {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .matrix-table-eh1 tbody td:not(:first-child) {
        padding: 4px 1px;
        text-align: center;
        white-space: nowrap;
    }

    @media print {
        *, *::before, *::after {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        #reports-workspace .print-chart-img {
            display: block !important;
            visibility: visible !important;
            opacity: 1 !important;
            max-width: 100% !important;
            max-height: 100% !important;
            object-fit: contain !important;
        }
        #reports-workspace canvas.print-chart-replaced,
        #reports-workspace canvas:has(+ .print-chart-img) {
            display: none !important;
        }
        @if($reportType === 'matrices')
            @if($matrixCode === 'star1')
                @page {
                    size: A4 landscape;
                    margin: 0;
                }
                body.uas-app-shell {
                    padding: 4.5mm 5.5mm !important;
                    box-sizing: border-box !important;
                }
                #reports-workspace .star1-print-sheet {
                    width: 100% !important;
                    max-width: 100% !important;
                    height: 199mm !important;
                    max-height: 199mm !important;
                    overflow: hidden !important;
                    padding: 0 !important;
                    margin: 0 !important;
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 2.5mm !important;
                    box-sizing: border-box !important;
                    page-break-inside: avoid !important;
                    break-inside: avoid !important;
                    page-break-after: avoid !important;
                    break-after: avoid !important;
                }
                #reports-workspace .star1-print-sheet > div:first-child {
                    flex: 0 0 auto !important;
                    display: flex !important;
                    flex-direction: row !important;
                    align-items: center !important;
                    justify-content: space-between !important;
                    padding: 0 0 1.8mm 0 !important;
                    margin: 0 !important;
                    border-bottom: 1.5px solid #334155 !important;
                }
                #reports-workspace .star1-print-sheet > div:first-child img {
                    width: 10.5mm !important;
                    height: 10.5mm !important;
                    max-height: 10.5mm !important;
                }
                #reports-workspace .star1-print-sheet > div:first-child h1 {
                    font-size: 12pt !important;
                    line-height: 1.2 !important;
                }
                #reports-workspace .star1-print-sheet > div:first-child p {
                    font-size: 7pt !important;
                    margin-top: 0.5mm !important;
                }
                #reports-workspace .star1-print-sheet > div:nth-child(2) {
                    flex: 1 1 0% !important;
                    min-height: 0 !important;
                    height: auto !important;
                    display: grid !important;
                    grid-template-columns: repeat(12, minmax(0, 1fr)) !important;
                    gap: 2.5mm !important;
                    align-items: stretch !important;
                }
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 2.5mm !important;
                    height: 100% !important;
                    min-height: 0 !important;
                }
                /* موازنة ارتفاع البطاقات الثلاث في العمود الأول (الجنس، الرتبة، الموقف) */
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div:nth-child(1) > .dashboard-matrix-card:nth-child(1) {
                    flex: 0.72 1 0% !important;
                }
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div:nth-child(1) > .dashboard-matrix-card:nth-child(2) {
                    flex: 1 1 0% !important;
                }
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div:nth-child(1) > .dashboard-matrix-card:nth-child(3) {
                    flex: 1.06 1 0% !important;
                }
                /* موازنة ارتفاع البطاقتين في العمود الثاني حسب عدد الصفوف (18 مقابل 13 صفاً) */
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div:nth-child(2) > .dashboard-matrix-card:nth-child(1) {
                    flex: 1.35 1 0% !important;
                }
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div:nth-child(2) > .dashboard-matrix-card:nth-child(2) {
                    flex: 1 1 0% !important;
                }
                /* العمود الثالث: بطاقة الحالة الوظيفية تملأ كامل الارتفاع */
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div:nth-child(3) > .dashboard-matrix-card {
                    flex: 1 1 0% !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-card {
                    padding: 2mm !important;
                    margin: 0 !important;
                    min-height: 0 !important;
                    overflow: hidden !important;
                    display: flex !important;
                    flex-direction: column !important;
                    border: 0.75px solid #cbd5e1 !important;
                    border-radius: 2mm !important;
                    background: #ffffff !important;
                    page-break-inside: avoid !important;
                    break-inside: avoid !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-card > div {
                    display: flex !important;
                    flex-direction: row !important;
                    align-items: stretch !important;
                    justify-content: space-between !important;
                    gap: 2mm !important;
                    flex: 1 1 0% !important;
                    min-height: 0 !important;
                    height: 100% !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-card > div > div:first-child {
                    width: 46% !important;
                    flex: 0 0 46% !important;
                    min-width: 0 !important;
                    min-height: 0 !important;
                    display: flex !important;
                    flex-direction: column !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-table {
                    width: 100% !important;
                    height: 100% !important;
                    table-layout: fixed !important;
                    border-collapse: separate !important;
                    border-spacing: 0 !important;
                    font-size: 6.4pt !important;
                    line-height: 1.12 !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-table th:first-child,
                #reports-workspace .star1-print-sheet .dashboard-matrix-table td:first-child {
                    width: 8.5mm !important;
                    text-align: center !important;
                    padding-left: 0.5mm !important;
                    padding-right: 0.5mm !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-table th:last-child,
                #reports-workspace .star1-print-sheet .dashboard-matrix-table td:last-child {
                    width: auto !important;
                    text-align: right !important;
                    white-space: normal !important;
                    overflow-wrap: break-word !important;
                    text-overflow: clip !important;
                    padding-right: 1.2mm !important;
                    padding-left: 1mm !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-table th {
                    padding: 0.9mm 1mm !important;
                    font-size: 6.4pt !important;
                    font-weight: 800 !important;
                    line-height: 1.12 !important;
                    vertical-align: middle !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-table td {
                    padding: 0.5mm 0.8mm !important;
                    font-size: 6.3pt !important;
                    line-height: 1.12 !important;
                    vertical-align: middle !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-table tbody tr:last-child td {
                    padding: 0.8mm 0.8mm !important;
                    font-size: 6.5pt !important;
                    font-weight: 800 !important;
                }
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div:nth-child(3) .dashboard-matrix-table th,
                #reports-workspace .star1-print-sheet > div:nth-child(2) > div:nth-child(3) .dashboard-matrix-table td {
                    font-size: 7pt !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-card > div > div:last-child {
                    flex: 1 1 0% !important;
                    min-width: 0 !important;
                    min-height: 0 !important;
                    height: 100% !important;
                    display: flex !important;
                    flex-direction: column !important;
                    align-items: center !important;
                    justify-content: flex-start !important;
                    padding: 1.2mm 1mm !important;
                    gap: 1mm !important;
                    border-radius: 1.5mm !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-card > div > div:last-child > span {
                    flex: 0 0 auto !important;
                    font-size: 6.8pt !important;
                    font-weight: 800 !important;
                    line-height: 1.15 !important;
                    text-align: center !important;
                    margin: 0 !important;
                }
                #reports-workspace .star1-print-sheet .dashboard-matrix-card > div > div:last-child > .relative {
                    flex: 1 1 0% !important;
                    min-height: 0 !important;
                    height: auto !important;
                    width: 100% !important;
                    position: relative !important;
                    overflow: hidden !important;
                }
                #reports-workspace .star1-print-sheet .print-chart-img {
                    position: absolute !important;
                    inset: 0 !important;
                    width: 100% !important;
                    height: 100% !important;
                    max-width: 100% !important;
                    max-height: 100% !important;
                    object-fit: contain !important;
                    display: block !important;
                }
            @elseif($matrixCode === 'star2')
                @page {
                    size: A4 portrait;
                    margin: 0;
                }
                body.uas-app-shell {
                    padding: 6mm 7mm !important;
                    box-sizing: border-box !important;
                }
                #reports-workspace .star2-print-sheet {
                    width: 100% !important;
                    max-width: 100% !important;
                    padding: 0 !important;
                    margin: 0 !important;
                }
                #reports-workspace .star2-page {
                    page-break-inside: avoid !important;
                    break-inside: avoid !important;
                }
                #reports-workspace .star2-print-sheet canvas {
                    width: 100% !important;
                    height: 100% !important;
                    max-width: 100% !important;
                    max-height: 100% !important;
                }
            @elseif($matrixCode === 'eh1')
                @page {
                    size: A4 landscape;
                    margin: 0;
                }
                body.uas-app-shell {
                    padding: 4.5mm 5mm !important;
                }
                /* فصل صفحة الجدول عن صفحة الرسم البياني تماماً */
                .print-table-sheet {
                    page-break-after: always !important;
                    break-after: page !important;
                    display: block !important;
                    width: 100% !important;
                }
                .print-chart-sheet {
                    page-break-inside: avoid !important;
                    break-inside: avoid !important;
                    display: block !important;
                    width: 100% !important;
                }
                .hidden.print-table-sheet, .hidden.print-chart-sheet {
                    display: none !important;
                }
                /* تقليص الهوامش العمودية للترويسة والتوقيعات في EH1 فقط ليتسع الجدول كاملاً في صفحة واحدة */
                .eh1-print-sheet > div:first-child {
                    margin-bottom: 2.5mm !important;
                    padding-bottom: 1.5mm !important;
                }
                .eh1-print-sheet > div:last-child {
                    margin-top: 2.5mm !important;
                    padding-top: 1.5mm !important;
                }
                .eh1-print-sheet > div:last-child .space-y-4,
                .eh1-print-sheet > div:last-child .print\:space-y-3 {
                    margin-top: 0 !important;
                }
                .matrix-table-eh1 {
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    table-layout: fixed !important;
                    border: 1.5px solid #000000 !important;
                    border-collapse: collapse !important;
                }
                .matrix-table-eh1 th,
                .matrix-table-eh1 td {
                    border: 0.75px solid #000000 !important;
                    line-height: 1.15 !important;
                }
                .matrix-table-eh1 .eh1-corner-th {
                    width: 42mm !important;
                    min-width: 42mm !important;
                    padding: 2mm 1.5mm !important;
                    vertical-align: middle !important;
                    white-space: nowrap !important;
                }
                .matrix-table-eh1 .eh1-corner-th > div {
                    font-size: 7pt !important;
                }
                .matrix-table-eh1 .eh1-col-th {
                    width: auto !important;
                    min-width: 0 !important;
                    height: 50mm !important;
                    max-height: 52mm !important;
                    padding: 1.8mm 0.4mm !important;
                    vertical-align: bottom !important;
                    text-align: center !important;
                    overflow: hidden !important;
                }
                .matrix-table-eh1 .eh1-vlabel {
                    display: inline-block !important;
                    writing-mode: vertical-rl !important;
                    transform: rotate(180deg) !important;
                    white-space: nowrap !important;
                    font-size: 6pt !important;
                    font-weight: 800 !important;
                    line-height: 1.05 !important;
                    color: #000000 !important;
                }
                .matrix-table-eh1 .eh1-total-th {
                    width: 9.5mm !important;
                    min-width: 9.5mm !important;
                    height: 50mm !important;
                    max-height: 52mm !important;
                    padding: 1.8mm 0.4mm !important;
                    vertical-align: bottom !important;
                    text-align: center !important;
                    overflow: hidden !important;
                    white-space: nowrap !important;
                }
                .matrix-table-eh1 tbody td {
                    padding: 1.6mm 0.4mm !important;
                    font-size: 6.2pt !important;
                    vertical-align: middle !important;
                    white-space: nowrap !important;
                }
                .matrix-table-eh1 tbody td:first-child {
                    padding: 1.4mm 1.5mm !important;
                    font-size: 6.6pt !important;
                    font-weight: 700 !important;
                    text-align: right !important;
                    white-space: normal !important;
                    overflow-wrap: normal !important;
                    word-break: normal !important;
                }
                .matrix-table-eh1 tbody td:last-child {
                    font-size: 6.8pt !important;
                    font-weight: 900 !important;
                    text-align: center !important;
                }
                .matrix-table-eh1 tbody tr:last-child td {
                    padding-top: 1.8mm !important;
                    padding-bottom: 1.8mm !important;
                    font-weight: 900 !important;
                }
                .matrix-table-eh1 tbody tr:last-child td:first-child {
                    text-align: center !important;
                    font-size: 7pt !important;
                }
                .matrix-table-eh1 tbody tr:last-child td:last-child {
                    font-size: 7.5pt !important;
                }
                #chart-matrix-clustered,
                #matrix-chart-container .print-chart-img {
                    width: 100% !important;
                    max-height: 135mm !important;
                    height: auto !important;
                    object-fit: contain !important;
                }
            @else
                @page {
                    size: A4 landscape;
                    margin: 0;
                }
                body.uas-app-shell {
                    padding: 6mm 8mm !important;
                }
                /* فصل صفحة الجدول عن صفحة الرسم البياني تماماً */
                .print-table-sheet {
                    page-break-after: always !important;
                    break-after: page !important;
                    display: block !important;
                    width: 100% !important;
                }
                .print-chart-sheet {
                    page-break-inside: avoid !important;
                    break-inside: avoid !important;
                    display: block !important;
                    width: 100% !important;
                }
                .hidden.print-table-sheet, .hidden.print-chart-sheet {
                    display: none !important;
                }
                .matrix-table {
                    width: 100% !important;
                    max-width: 100% !important;
                    border: 1.5px solid #000000 !important;
                    border-collapse: collapse !important;
                }
                .matrix-table th, .matrix-table td {
                    padding: 2px 3px !important;
                    font-size: 8pt !important;
                    line-height: 1.25 !important;
                    border: 1px solid #000000 !important;
                    white-space: normal !important;
                    overflow-wrap: break-word !important;
                    word-break: break-word !important;
                }
                #chart-matrix-clustered,
                #matrix-chart-container .print-chart-img {
                    width: 100% !important;
                    max-height: 135mm !important;
                    height: auto !important;
                    object-fit: contain !important;
                }
            @endif
        @elseif(in_array($reportType, ['roster_19', 'custom_builder'], true))
            @page {
                size: A4 landscape;
                margin: 0;
            }
            body.uas-app-shell {
                padding: 5mm 6mm !important;
            }
            #roster-19-wrapper,
            #roster-19-wrapper > div,
            #roster-scroll-container,
            #custom-builder-wrapper,
            #custom-builder-wrapper > div,
            #custom-scroll-container {
                width: 100% !important;
                max-width: 100% !important;
                overflow: visible !important;
                max-height: none !important;
                height: auto !important;
                display: block !important;
                border: none !important;
                box-shadow: none !important;
            }
            #roster-19-wrapper table {
                width: 100% !important;
                max-width: 100% !important;
                table-layout: fixed !important;
                white-space: normal !important;
                border-collapse: collapse !important;
            }
            #custom-builder-wrapper table {
                width: 100% !important;
                max-width: 100% !important;
                table-layout: auto !important;
                white-space: normal !important;
                border-collapse: collapse !important;
            }
            #roster-19-wrapper thead,
            #custom-builder-wrapper thead {
                position: static !important;
                display: table-header-group !important;
            }
            #custom-builder-wrapper thead tr {
                white-space: normal !important;
            }
            #custom-builder-wrapper tfoot {
                display: table-row-group !important;
            }
            #roster-19-wrapper th:nth-child(1), #roster-19-wrapper td:nth-child(1) { width: 2.2% !important; }
            #roster-19-wrapper th:nth-child(2), #roster-19-wrapper td:nth-child(2) { width: 8.8% !important; }
            #roster-19-wrapper th:nth-child(3), #roster-19-wrapper td:nth-child(3) { width: 2.8% !important; }
            #roster-19-wrapper th:nth-child(4), #roster-19-wrapper td:nth-child(4) { width: 3.5% !important; }
            #roster-19-wrapper th:nth-child(5), #roster-19-wrapper td:nth-child(5) { width: 5.0% !important; }
            #roster-19-wrapper th:nth-child(6), #roster-19-wrapper td:nth-child(6) { width: 5.5% !important; }
            #roster-19-wrapper th:nth-child(7), #roster-19-wrapper td:nth-child(7) { width: 4.5% !important; }
            #roster-19-wrapper th:nth-child(8), #roster-19-wrapper td:nth-child(8) { width: 5.0% !important; }
            #roster-19-wrapper th:nth-child(9), #roster-19-wrapper td:nth-child(9) { width: 6.2% !important; }
            #roster-19-wrapper th:nth-child(10), #roster-19-wrapper td:nth-child(10) { width: 4.5% !important; }
            #roster-19-wrapper th:nth-child(11), #roster-19-wrapper td:nth-child(11) { width: 5.2% !important; }
            #roster-19-wrapper th:nth-child(12), #roster-19-wrapper td:nth-child(12) { width: 6.5% !important; }
            #roster-19-wrapper th:nth-child(13), #roster-19-wrapper td:nth-child(13) { width: 5.2% !important; }
            #roster-19-wrapper th:nth-child(14), #roster-19-wrapper td:nth-child(14) { width: 6.0% !important; }
            #roster-19-wrapper th:nth-child(15), #roster-19-wrapper td:nth-child(15) { width: 5.0% !important; }
            #roster-19-wrapper th:nth-child(16), #roster-19-wrapper td:nth-child(16) { width: 7.0% !important; }
            #roster-19-wrapper th:nth-child(17), #roster-19-wrapper td:nth-child(17) { width: 6.5% !important; }
            #roster-19-wrapper th:nth-child(18), #roster-19-wrapper td:nth-child(18) { width: 5.3% !important; }
            #roster-19-wrapper th:nth-child(19), #roster-19-wrapper td:nth-child(19) { width: 5.3% !important; }
            #roster-19-wrapper tr,
            #roster-19-wrapper th,
            #roster-19-wrapper td,
            #custom-builder-wrapper tr,
            #custom-builder-wrapper th,
            #custom-builder-wrapper td {
                white-space: normal !important;
                overflow-wrap: break-word !important;
                word-break: break-word !important;
            }
            #roster-19-wrapper th,
            #roster-19-wrapper td {
                padding: 2px 2px !important;
                font-size: 7.5px !important;
                line-height: 1.25 !important;
                border: 1px solid #64748b !important;
            }
            #roster-19-wrapper thead th {
                background-color: #e2e8f0 !important;
                color: #0f172a !important;
                font-weight: 800 !important;
                border-color: #334155 !important;
            }
            #custom-builder-wrapper th,
            #custom-builder-wrapper td {
                padding: 3px 5px !important;
                font-size: 8.5px !important;
                line-height: 1.3 !important;
                border: 1px solid #94a3b8 !important;
                color: #0f172a !important;
            }
            #custom-builder-wrapper thead th {
                background-color: #f1f5f9 !important;
                color: #0f172a !important;
                font-weight: 800 !important;
                border-color: #475569 !important;
            }
            #custom-builder-wrapper .print\:grid {
                display: grid !important;
            }
        @else
            @page {
                size: A4 portrait;
                margin: 0;
            }
            body.uas-app-shell {
                padding: 6mm 8mm !important;
            }
        @endif
        #report-preview-container,
        #reports-workspace,
        #reports-workspace > div:not(.print\:hidden),
        #individual-preview-pane,
        #reports-workspace .overflow-auto:not(.hidden):not(.print\:hidden),
        #reports-workspace .overflow-x-auto:not(.hidden):not(.print\:hidden),
        #reports-workspace .overflow-y-auto:not(.hidden):not(.print\:hidden) {
            width: 100% !important;
            max-width: 100% !important;
            padding: 0 !important;
            margin: 0 !important;
            background: transparent !important;
            overflow: visible !important;
            height: auto !important;
            max-height: none !important;
            display: block !important;
            border: none !important;
            box-shadow: none !important;
        }
        #a4-zoom-sizer {
            width: 100% !important;
            height: auto !important;
            min-height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            display: block !important;
            position: static !important;
            overflow: visible !important;
        }
        #a4-zoom-sizer > #a4-paper,
        #a4-paper {
            position: static !important;
            top: auto !important;
            left: auto !important;
            will-change: auto !important;
            backface-visibility: visible !important;
            transition: none !important;
            transform: none !important;
            zoom: 1 !important;
        }
        #a4-paper:not(.academic-statement-root):not(.id-card-sheet-root) {
            zoom: 1 !important;
            transform: none !important;
            margin: 0 auto !important;
            width: 100% !important;
            max-width: 100% !important;
            min-width: 0 !important;
            box-shadow: none !important;
            border: none !important;
            padding: 0 !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        #a4-paper:not(.academic-statement-root):not(.id-card-sheet-root) img {
            height: 20mm !important;
            max-height: 20mm !important;
            width: auto !important;
        }
        /* المسافات بين الجداول بالمليمتر لتوزيع الصفحة بالتساوي على كامل الورقة */
        #a4-paper:not(.academic-statement-root):not(.id-card-sheet-root) > * + * {
            margin-top: 3.2mm !important;
        }
        #a4-paper:not(.academic-statement-root):not(.id-card-sheet-root) table {
            width: 100% !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        #a4-paper:not(.academic-statement-root):not(.id-card-sheet-root) tr {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        /* ضبط حشوات الخلايا رأسياً لتملأ صفحة A4 بالكامل بتناسق رصين وإلزام ألوان الخلفية */
        #a4-paper:not(.academic-statement-root):not(.id-card-sheet-root) td, #a4-paper:not(.academic-statement-root):not(.id-card-sheet-root) th {
            padding-top: 2.8px !important;
            padding-bottom: 2.8px !important;
            padding-left: 4px !important;
            padding-right: 4px !important;
            font-size: 10pt !important;
            line-height: 1.35 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        /* طباعة البطاقة الوظيفية (وجه + ظهر بالحجم الفيزيائي الدقيق 85.6 × 53.98 مم) */
        #a4-paper.id-card-sheet-root {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            border: none !important;
            box-shadow: none !important;
            padding: 12mm 0 0 !important;
            margin: 0 !important;
            background: #ffffff !important;
            display: block !important;
        }
        .id-card-pair {
            display: flex !important;
            flex-direction: row !important;
            flex-wrap: nowrap !important;
            justify-content: center !important;
            align-items: flex-start !important;
            gap: 8mm !important;
        }
        .id-card-slot {
            padding: 2mm !important;
            border: 0.25mm dashed #94a3b8 !important;
            border-radius: 2mm !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        .ibb-card {
            width: 85.6mm !important;
            height: 53.98mm !important;
            border: 0.35mm solid #94a3b8 !important;
            box-shadow: none !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        /* طباعة بيان الحالة الأكاديمي (صفحتان A4 مستقلتان مطابقتان تماماً للشاشة) */
        #a4-paper.academic-statement-root {
            display: block !important;
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            gap: 0 !important;
        }
        .academic-a4-page {
            width: 100% !important;
            min-height: 280mm !important;
            height: auto !important;
            padding: 2mm 2mm !important;
            margin: 0 !important;
            border: none !important;
            box-shadow: none !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: space-between !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
            background: #ffffff !important;
        }
        .academic-a4-page.academic-page-break {
            page-break-after: always !important;
            break-after: page !important;
        }
        .academic-a4-page:last-child {
            page-break-after: auto !important;
            break-after: auto !important;
        }
        .acad-header {
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 12px !important;
            min-height: 20mm !important;
            padding-bottom: 2mm !important;
        }
        .acad-header-right,
        .acad-header-left {
            width: 56mm !important;
            display: flex !important;
        }
        .acad-header-center {
            flex: 1 1 auto !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
        }
        .acad-header-rule {
            display: block !important;
            width: 100% !important;
            border-bottom: 3px solid #0b3d6d !important;
            margin-top: 1mm !important;
            margin-bottom: 4mm !important;
        }
        .acad-univ-logo,
        .acad-univ-logo-img {
            height: 16mm !important;
            max-height: 16mm !important;
            width: auto !important;
        }
        .acad-main-title {
            font-size: 14.5pt !important;
            color: #0b3d6d !important;
            margin: 1mm 0 3.5mm !important;
        }
        .acad-section {
            margin-bottom: 4.5mm !important;
        }
        .acad-section-title {
            font-size: 9.8pt !important;
            color: #0b3d6d !important;
            margin: 0 0 1.8mm !important;
        }
        .acad-table {
            width: 100% !important;
            font-size: 8.2pt !important;
            line-height: 1.35 !important;
            border: 1px solid #6f8699 !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        .acad-table th,
        .acad-table td {
            border: 1px solid #7f95a6 !important;
            padding: 4px 6px !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        .acad-grid-table tbody td {
            height: 27px !important;
        }
        .acad-checklist-table tbody td {
            height: 26px !important;
        }
        .acad-sign-table tbody td {
            height: 15mm !important;
        }
        .acad-footer {
            display: block !important;
            text-align: center !important;
            font-size: 7.5pt !important;
            color: #64748b !important;
            padding-top: 3mm !important;
            margin-top: auto !important;
        }
    }
</style>
</div>
@endsection
