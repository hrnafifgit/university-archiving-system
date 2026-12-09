@extends('layouts.app')

@section('title', 'جامعة إب - مركز التقارير والإحصائيات الرسمي')

@section('content')
<div id="reports-workspace" class="flex-1 flex flex-col lg:min-h-0 gap-1.5 pb-2 lg:pb-0 w-full max-w-full overflow-x-hidden transition-opacity duration-150">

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

    @media print {
        *, *::before, *::after {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        @if($reportType === 'matrices')
            @if($matrixCode === 'star1')
                @page {
                    size: A4 landscape;
                    margin: 4mm 5mm;
                }
                .star1-print-sheet {
                    width: 100% !important;
                    max-width: 100% !important;
                    height: auto !important;
                    max-height: none !important;
                    overflow: visible !important;
                    padding: 0 !important;
                    margin: 0 auto !important;
                    display: block !important;
                }
                .star1-print-sheet .dashboard-matrix-card {
                    padding: 4px 6px !important;
                    page-break-inside: avoid !important;
                    break-inside: avoid !important;
                }
                .star1-print-sheet .dashboard-matrix-table th,
                .star1-print-sheet .dashboard-matrix-table td {
                    padding: 1.5px 3px !important;
                    font-size: 7.5pt !important;
                    line-height: 1.2 !important;
                }
            @else
                @page {
                    size: A4 landscape;
                    margin: 6mm 8mm;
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
                margin: 5mm 6mm;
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
                padding: 2.5px 4px !important;
                font-size: 8.5px !important;
                line-height: 1.3 !important;
                border: 1px solid #64748b !important;
            }
            #custom-builder-wrapper thead th {
                background-color: #e2e8f0 !important;
                color: #0f172a !important;
                font-weight: 800 !important;
                border-color: #334155 !important;
            }
        @else
            @page {
                size: A4 portrait;
                margin: 6mm 8mm;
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
