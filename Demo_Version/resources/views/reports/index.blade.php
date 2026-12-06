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

    <!-- أنماط الطباعة الدقيقة لتعبئة ورقة A4 كاملة بالضبط دون زيادة أو نقصان مع إلزام المتصفحات بالحفاظ على ألوان الخلايا والخلفيات -->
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
                    margin: 3mm 4mm;
                }
                html, body {
                    width: 297mm !important;
                    height: 210mm !important;
                    max-height: 210mm !important;
                    overflow: hidden !important;
                    background: #ffffff !important;
                }
                .star1-print-sheet {
                    page-break-inside: avoid !important;
                    break-inside: avoid !important;
                    page-break-after: avoid !important;
                    break-after: avoid !important;
                    page-break-before: avoid !important;
                    break-before: avoid !important;
                    width: 100% !important;
                    max-width: 289mm !important;
                    height: 204mm !important;
                    max-height: 204mm !important;
                    overflow: hidden !important;
                    padding: 0 !important;
                    margin: 0 auto !important;
                    display: flex !important;
                    flex-direction: column !important;
                    justify-content: space-between !important;
                }
            @else
                @page {
                    size: A4 landscape;
                    margin: 6mm 8mm; /* هوامش رسمية أفقية مريحة لتعبئة الصفحة كاملة */
                }
                /* فصل صفحة الجدول عن صفحة الرسم البياني تماماً */
                .print-table-sheet {
                    page-break-after: always !important;
                    break-after: page !important;
                    display: block !important;
                    width: 100% !important;
                }
                .print-chart-sheet {
                    page-break-before: always !important;
                    break-before: page !important;
                    page-break-inside: avoid !important;
                    break-inside: avoid !important;
                    display: block !important;
                    width: 100% !important;
                }
                .hidden.print-table-sheet, .hidden.print-chart-sheet {
                    display: none !important;
                }
                /* ضبط مقاسات الجدول لتملأ الصفحة الأفقية كاملة بجمالية متناسقة */
                .matrix-table {
                    width: 100% !important;
                    border: 1.5px solid #000000 !important;
                }
                .matrix-table th, .matrix-table td {
                    padding-top: 1.5px !important;
                    padding-bottom: 1.5px !important;
                    padding-left: 2.5px !important;
                    padding-right: 2.5px !important;
                    font-size: 8.5pt !important;
                    line-height: 1.25 !important;
                    border: 1px solid #000000 !important;
                }
                /* ضبط الرسم البياني ليمتد بكامل عرض صفحة A4 الأفقية الثانية */
                #chart-matrix-clustered {
                    width: 100% !important;
                    max-height: 135mm !important;
                }
            @endif
        @elseif(in_array($reportType, ['roster_19', 'custom_builder'], true))
            @page {
                size: A4 landscape;
                margin: 5mm 6mm;
            }
            #custom-builder-wrapper table {
                width: 100% !important;
                font-size: 8.5px !important;
                white-space: normal !important;
                border-collapse: collapse !important;
            }
            #custom-builder-wrapper th,
            #custom-builder-wrapper td {
                padding: 2px 3px !important;
                font-size: 8.5px !important;
                line-height: 1.25 !important;
            }
        @else
            @page {
                size: A4 portrait;
                margin: 6mm 8mm; /* هوامش رسمية قياسية متوازنة لطابعات الليزر */
            }
        @endif
        html, body {
            background: #ffffff !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: visible !important;
            display: block !important;
            height: auto !important;
        }
        header, footer, nav, aside, .print\:hidden, #globalQuickAddModal, #globalDocViewerModal, #emp-sidebar, #emp-drawer-backdrop, #individual-mobile-summary {
            display: none !important;
        }
        body > div.flex-1,
        main,
        #report-preview-container,
        #reports-workspace,
        #reports-workspace > div:not(.print\:hidden),
        #reports-workspace .overflow-auto:not(.hidden):not(.print\:hidden),
        #reports-workspace .overflow-hidden:not(.hidden):not(.print\:hidden) {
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

@section('scripts')
@include('reports.partials._workspace_scripts')
@endsection
