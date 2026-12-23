@extends('layouts.app')

@section('title', 'جامعة إب - مركز التقارير والإحصائيات الرسمي')

@section('content')
<div id="reports-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-clip transition-opacity duration-150">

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
    #a4-paper, #a4-paper table, #a4-paper td, #a4-paper th, .matrix-table, .matrix-table th, .matrix-table td {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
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
        #a4-paper {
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
        #a4-paper img {
            height: 20mm !important;
            max-height: 20mm !important;
            width: auto !important;
        }
        /* المسافات بين الجداول بالمليمتر لتوزيع الصفحة بالتساوي على كامل الورقة */
        #a4-paper > * + * {
            margin-top: 3.2mm !important;
        }
        #a4-paper table {
            width: 100% !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        #a4-paper tr {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        /* ضبط حشوات الخلايا رأسياً لتملأ صفحة A4 بالكامل بتناسق رصين وإلزام ألوان الخلفية */
        #a4-paper td, #a4-paper th {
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
    }
</style>
</div>
@endsection
