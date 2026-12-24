<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * محرك توليد وقراءة ملفات Excel (.xlsx) و CSV باللغة العربية (RTL) دون تبعيات خارجية.
 */
class XlsxSpreadsheetService
{
    private const MAX_XML_ENTRY_BYTES = 15728640; // 15 MB

    private const MAX_TOTAL_XML_BYTES = 31457280; // 30 MB

    private const MAX_WORKBOOK_ROWS = 50000;

    private const MAX_WORKBOOK_COLUMNS = 256;

    private const MAX_COLUMN_LETTERS = 3;

    /**
     * تصدير جدول بيانات كملف CSV بترميز UTF-8 BOM مع منع حقن المعادلات.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public function streamCsv(string $filename, array $headers, iterable $rows, ?array $footerRow = null): StreamedResponse
    {
        $responseHeaders = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $safeHeaders = array_map(fn ($v) => (string) self::sanitizeSpreadsheetCell($v), $headers);

        return response()->stream(function () use ($safeHeaders, $rows, $footerRow) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, $safeHeaders);

            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn ($v) => $v === null ? '' : (string) self::sanitizeSpreadsheetCell($v), $row));
            }

            if ($footerRow !== null) {
                fputcsv($handle, array_map(fn ($v) => $v === null ? '' : (string) self::sanitizeSpreadsheetCell($v), $footerRow));
            }

            fclose($handle);
        }, 200, $responseHeaders);
    }

    /**
     * توليد وتحميل مصنف Excel (.xlsx) حقيقي بتنسيق عربي RTL وترويسة مجمدة وأعمدة تلقائية العرض.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public function downloadXlsx(
        string $filename,
        array $headers,
        iterable $rows,
        string $sheetTitle = 'Report',
        ?array $footerRow = null
    ): BinaryFileResponse {
        EncryptionAtRestService::cleanupExpiredTempFiles();
        $xlsxPath = $this->generateXlsx($headers, $rows, $sheetTitle, $footerRow);

        return response()->download($xlsxPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }

    /**
     * تعقيم الخلايا لمنع حقن المعادلات (Formula Injection) عند فتح CSV أو XLSX في Excel.
     */
    public static function sanitizeSpreadsheetCell(mixed $value): mixed
    {
        if ($value === null || is_int($value) || is_float($value)) {
            return $value;
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        if (preg_match('/^(?:[\x00-\x20]*[=+@\t\r]|[\x00-\x20]*-(?!\d+(?:\.\d+)?$))/u', $str)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * بناء ملف OOXML .xlsx فعلي على القرص وإرجاع مساره المؤقت.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public function generateXlsx(
        array $headers,
        iterable $rows,
        string $sheetTitle = 'Report',
        ?array $footerRow = null
    ): string {
        $normalizedRows = [];
        foreach ($rows as $row) {
            $normalizedRows[] = array_values(array_map(fn ($v) => $v === null ? '' : $v, $row));
        }

        $safeSheetTitle = preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', trim($sheetTitle)) ?: 'Sheet1';
        $safeSheetTitle = mb_substr($safeSheetTitle, 0, 31);

        $colCount = max(1, count($headers));
        $colWidths = array_fill(0, $colCount, 14);
        foreach ($headers as $cIdx => $h) {
            $colWidths[$cIdx] = max($colWidths[$cIdx], min(48, mb_strlen((string) $h) + 6));
        }
        foreach ($normalizedRows as $r) {
            foreach ($r as $cIdx => $val) {
                if ($cIdx < $colCount) {
                    $colWidths[$cIdx] = max($colWidths[$cIdx], min(52, mb_strlen((string) $val) + 4));
                }
            }
        }
        if ($footerRow !== null) {
            foreach (array_values($footerRow) as $cIdx => $val) {
                if ($cIdx < $colCount) {
                    $colWidths[$cIdx] = max($colWidths[$cIdx], min(48, mb_strlen((string) $val) + 5));
                }
            }
        }

        $sharedStrings = [];
        $sharedStringIndex = [];
        $internString = function (string $text) use (&$sharedStrings, &$sharedStringIndex): int {
            $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '';
            if (array_key_exists($clean, $sharedStringIndex)) {
                return $sharedStringIndex[$clean];
            }
            $idx = count($sharedStrings);
            $sharedStrings[] = $clean;
            $sharedStringIndex[$clean] = $idx;

            return $idx;
        };

        $sheetXml = $this->buildWorksheetXml($headers, $normalizedRows, $footerRow, $colWidths, $internString);
        $sharedStringsXml = $this->buildSharedStringsXml($sharedStrings);

        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0700, true);
        }

        $xlsxPath = $tmpDir.DIRECTORY_SEPARATOR.'export_'.Str::uuid().'.xlsx';
        $zip = new ZipArchive;
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('تعذر إنشاء ملف Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($safeSheetTitle));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());
        $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $xlsxPath;
    }

    /**
     * توليد وتحميل مصنف Excel (.xlsx) حقيقي بتنسيق عربي RTL مع صفوف ترويسة مجمعة (Merged Group Headers).
     *
     * @param  list<array<int, array{label: string, start: int, end: int, style?: int}>>  $groupRows
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public function downloadGroupedXlsx(
        string $filename,
        array $groupRows,
        array $headers,
        iterable $rows,
        string $sheetTitle = 'Report'
    ): BinaryFileResponse {
        EncryptionAtRestService::cleanupExpiredTempFiles();
        $xlsxPath = $this->generateGroupedXlsx($groupRows, $headers, $rows, $sheetTitle);

        return response()->download($xlsxPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }

    /**
     * بناء ملف OOXML .xlsx فعلي بصفوف ترويسة مجمعة وإرجاع مساره المؤقت.
     *
     * @param  list<array<int, array{label: string, start: int, end: int, style?: int}>>  $groupRows
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public function generateGroupedXlsx(
        array $groupRows,
        array $headers,
        iterable $rows,
        string $sheetTitle = 'Report'
    ): string {
        $normalizedRows = [];
        foreach ($rows as $row) {
            $normalizedRows[] = array_values(array_map(fn ($v) => $v === null ? '' : $v, $row));
        }

        $safeSheetTitle = preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', trim($sheetTitle)) ?: 'Sheet1';
        $safeSheetTitle = mb_substr($safeSheetTitle, 0, 31);

        $colCount = max(1, count($headers));
        $colWidths = array_fill(0, $colCount, 14);
        foreach ($headers as $cIdx => $h) {
            $colWidths[$cIdx] = max($colWidths[$cIdx], min(48, mb_strlen((string) $h) + 6));
        }
        foreach ($normalizedRows as $r) {
            foreach ($r as $cIdx => $val) {
                if ($cIdx < $colCount) {
                    $colWidths[$cIdx] = max($colWidths[$cIdx], min(52, mb_strlen((string) $val) + 4));
                }
            }
        }

        $sharedStrings = [];
        $sharedStringIndex = [];
        $internString = function (string $text) use (&$sharedStrings, &$sharedStringIndex): int {
            $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '';
            if (array_key_exists($clean, $sharedStringIndex)) {
                return $sharedStringIndex[$clean];
            }
            $idx = count($sharedStrings);
            $sharedStrings[] = $clean;
            $sharedStringIndex[$clean] = $idx;

            return $idx;
        };

        $sheetXml = $this->buildWorksheetXml($headers, $normalizedRows, null, $colWidths, $internString, $groupRows);
        $sharedStringsXml = $this->buildSharedStringsXml($sharedStrings);

        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0700, true);
        }

        $xlsxPath = $tmpDir.DIRECTORY_SEPARATOR.'export_'.Str::uuid().'.xlsx';
        $zip = new ZipArchive;
        if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('تعذر إنشاء ملف Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($safeSheetTitle));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());
        $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $xlsxPath;
    }

    /**
     * قراءة ملف جدول بيانات (.xlsx أو .csv) وإرجاع الترويسات والصفوف.
     *
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>}
     */
    public function parseSpreadsheet(string $filePath, string $extension): array
    {
        $rows = $this->parseSpreadsheetRows($filePath, $extension);
        $headers = array_shift($rows) ?? [];

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * قراءة كافة الصفوف غير الفارغة كما هي (مع الحفاظ على صفوف العناوين المدمجة المتعددة).
     *
     * @return array<int, array<int, string>>
     */
    public function parseSpreadsheetRows(string $filePath, string $extension): array
    {
        $ext = strtolower($extension);
        if ($ext === 'xlsm') {
            throw new \RuntimeException('ملفات Excel التي تحتوي على وحدات ماكرو (.xlsm) غير مسموح باستيرادها لأسباب أمنية.');
        }

        if ($ext === 'csv' || $ext === 'txt') {
            return $this->parseCsvRows($filePath);
        }

        return $this->parseOpenXmlRows($filePath);
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseCsvRows(string $filePath): array
    {
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('تعذر فتح ملف CSV للقراءة.');
        }

        try {
            $firstLine = '';
            while (($line = fgets($handle)) !== false) {
                $stripped = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
                if (trim($stripped) !== '') {
                    $firstLine = $stripped;
                    break;
                }
            }

            if ($firstLine === '') {
                return [];
            }

            $tabCount = substr_count($firstLine, "\t");
            $semiCount = substr_count($firstLine, ';');
            $commaCount = substr_count($firstLine, ',');
            $delimiter = ($tabCount > $semiCount && $tabCount > $commaCount)
                ? "\t"
                : ($semiCount > $commaCount ? ';' : ',');
            rewind($handle);

            $rows = [];
            $isFirstChunk = true;
            while (($data = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($isFirstChunk && isset($data[0])) {
                    $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]) ?? (string) $data[0];
                    $isFirstChunk = false;
                }
                $cleaned = array_map(fn ($v) => trim((string) $v), $data);
                if (implode('', $cleaned) === '') {
                    continue;
                }
                $rows[] = $cleaned;
                if (count($rows) > (self::MAX_WORKBOOK_ROWS + 10)) {
                    throw new \RuntimeException('عدد صفوف ملف CSV يتجاوز الحد الأقصى المسموح به (50,000 صف).');
                }
            }
        } finally {
            fclose($handle);
        }

        return $rows;
    }

    private function readSafeZipXmlEntry(ZipArchive $zip, string $entryName, int &$runningTotalBytes): ?string
    {
        $stat = $zip->statName($entryName);
        if (! is_array($stat)) {
            return null;
        }

        $uncompressedSize = (int) ($stat['size'] ?? 0);
        if ($uncompressedSize < 0 || $uncompressedSize > self::MAX_XML_ENTRY_BYTES) {
            throw new \RuntimeException('حجم ملف بيانات Excel غير مضغوط يتجاوز الحد المسموح به للأمان.');
        }

        if (($runningTotalBytes + $uncompressedSize) > self::MAX_TOTAL_XML_BYTES) {
            throw new \RuntimeException('إجمالي حجم بيانات Excel بعد فك الضغط يتجاوز الحد الأمني المسموح.');
        }

        $stream = $zip->getStream($entryName);
        if ($stream === false) {
            return null;
        }

        try {
            $content = stream_get_contents($stream, self::MAX_XML_ENTRY_BYTES + 1);
        } finally {
            fclose($stream);
        }

        if ($content === false) {
            return null;
        }

        $actualBytes = strlen($content);
        if ($actualBytes > self::MAX_XML_ENTRY_BYTES) {
            throw new \RuntimeException('حجم ملف بيانات Excel غير مضغوط يتجاوز الحد المسموح به للأمان.');
        }

        $runningTotalBytes += $actualBytes;
        if ($runningTotalBytes > self::MAX_TOTAL_XML_BYTES) {
            throw new \RuntimeException('إجمالي حجم بيانات Excel بعد فك الضغط يتجاوز الحد الأمني المسموح.');
        }

        return $content;
    }

    private function loadSafeXml(string $xmlContent, bool $throwOnParseFailure = false): ?\SimpleXMLElement
    {
        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $xmlContent)) {
            throw new \RuntimeException('تم رفض ملف Excel لاحتوائه على تعريفات XML غير آمنة (DOCTYPE/ENTITY).');
        }

        $previousErrors = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string(
                $xmlContent,
                'SimpleXMLElement',
                LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        if ($xml === false) {
            if ($throwOnParseFailure) {
                throw new \RuntimeException('تعذر قراءة بنية XML لورقة العمل داخل الملف.');
            }

            return null;
        }

        return $xml;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function parseOpenXmlRows(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('تعذر فتح ملف Excel؛ تأكد أن الملف بصيغة .xlsx أو .csv صالحة.');
        }

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string) ($zip->getNameIndex($i) ?: '');
                if (str_contains(strtolower($entryName), 'vbaproject.bin')) {
                    throw new \RuntimeException('ملفات Excel التي تحتوي على وحدات ماكرو غير مسموح باستيرادها لأسباب أمنية.');
                }
            }

            $totalXmlBytes = 0;
            $sharedStrings = [];
            $ssContent = $this->readSafeZipXmlEntry($zip, 'xl/sharedStrings.xml', $totalXmlBytes);
            if ($ssContent !== null) {
                $ssXml = $this->loadSafeXml($ssContent);
                if ($ssXml) {
                    foreach ($ssXml->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = trim((string) $si->t);
                        } else {
                            $buf = '';
                            foreach ($si->r as $run) {
                                $buf .= (string) ($run->t ?? '');
                            }
                            $sharedStrings[] = trim($buf);
                        }
                    }
                }
            }

            $stylesContent = $this->readSafeZipXmlEntry($zip, 'xl/styles.xml', $totalXmlBytes) ?? '';
            $dateStyleIds = $this->extractDateStyleIndexes($stylesContent);
            $sheetEntry = $this->resolveFirstWorksheetEntry($zip, $totalXmlBytes);
            $sheetContent = $this->readSafeZipXmlEntry($zip, $sheetEntry, $totalXmlBytes);
        } finally {
            $zip->close();
        }

        if ($sheetContent === null) {
            throw new \RuntimeException('تعذر العثور على ورقة البيانات الأولى داخل ملف Excel.');
        }

        $xml = $this->loadSafeXml($sheetContent, true);

        $parsedRows = [];
        $maxCols = 0;

        if (isset($xml->sheetData->row)) {
            $rowCount = 0;
            foreach ($xml->sheetData->row as $rowNode) {
                $rowCount++;
                if ($rowCount > self::MAX_WORKBOOK_ROWS) {
                    throw new \RuntimeException('عدد صفوف ملف Excel يتجاوز الحد الأقصى المسموح به (50,000 صف).');
                }
                $rowArr = [];
                foreach ($rowNode->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    $colIdx = $this->columnLettersToIndex($ref);
                    $type = (string) ($cell['t'] ?? '');
                    $styleIdx = isset($cell['s']) ? (int) $cell['s'] : -1;

                    $val = '';
                    if ($type === 's') {
                        $idx = (int) ((string) ($cell->v ?? 0));
                        $val = $sharedStrings[$idx] ?? '';
                    } elseif ($type === 'inlineStr') {
                        if (isset($cell->is->t)) {
                            $val = (string) $cell->is->t;
                        } else {
                            foreach ($cell->is->r as $run) {
                                $val .= (string) ($run->t ?? '');
                            }
                        }
                    } elseif ($type === 'b') {
                        $val = ((string) ($cell->v ?? '0')) === '1' ? 'نعم' : 'لا';
                    } elseif ($type === 'str') {
                        $val = (string) ($cell->v ?? '');
                    } else {
                        $rawVal = (string) ($cell->v ?? '');
                        if ($rawVal !== '' && is_numeric($rawVal) && in_array($styleIdx, $dateStyleIds, true)) {
                            $val = $this->excelSerialToDate((float) $rawVal) ?? $rawVal;
                        } else {
                            $val = $rawVal;
                        }
                    }

                    $rowArr[$colIdx] = trim($val);
                    $maxCols = max($maxCols, $colIdx + 1);
                }

                if (! empty($rowArr)) {
                    $parsedRows[] = $rowArr;
                }
            }
        }

        $denseRows = [];
        foreach ($parsedRows as $rowMap) {
            $dense = [];
            for ($i = 0; $i < $maxCols; $i++) {
                $dense[] = $rowMap[$i] ?? '';
            }
            if (implode('', $dense) !== '') {
                $denseRows[] = $dense;
            }
        }

        return $denseRows;
    }

    private function resolveFirstWorksheetEntry(ZipArchive $zip, int &$runningTotalBytes): string
    {
        $workbookXml = $this->readSafeZipXmlEntry($zip, 'xl/workbook.xml', $runningTotalBytes);
        $relsXml = $this->readSafeZipXmlEntry($zip, 'xl/_rels/workbook.xml.rels', $runningTotalBytes);

        if ($workbookXml !== null && $relsXml !== null) {
            $wb = $this->loadSafeXml($workbookXml);
            $rels = $this->loadSafeXml($relsXml);
            if ($wb && $rels) {
                $relMap = [];
                foreach ($rels->Relationship as $rel) {
                    $relMap[(string) $rel['Id']] = (string) $rel['Target'];
                }

                $sheets = $wb->sheets->sheet ?? [];
                foreach ($sheets as $sheet) {
                    $attrs = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rid = (string) ($attrs['id'] ?? '');
                    if ($rid !== '' && isset($relMap[$rid])) {
                        $rawTarget = str_replace('\\', '/', $relMap[$rid]);
                        $target = ltrim($rawTarget, '/');
                        if (! str_starts_with($target, 'xl/')) {
                            $target = 'xl/'.$target;
                        }
                        if (! str_contains($target, '..') && $zip->locateName($target) !== false) {
                            return $target;
                        }
                    }
                    break;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return array<int, int>
     */
    private function extractDateStyleIndexes(string $stylesContent): array
    {
        if ($stylesContent === '') {
            return [];
        }

        $xml = $this->loadSafeXml($stylesContent);
        if (! $xml) {
            return [];
        }

        $customDateNumFmts = [];
        if (isset($xml->numFmts->numFmt)) {
            foreach ($xml->numFmts->numFmt as $fmt) {
                $code = strtolower((string) ($fmt['formatCode'] ?? ''));
                if (preg_match('/[ymd]{2,}/', $code)) {
                    $customDateNumFmts[(int) $fmt['numFmtId']] = true;
                }
            }
        }

        $builtInDateIds = range(14, 22);
        $styleIds = [];
        $idx = 0;

        if (isset($xml->cellXfs->xf)) {
            foreach ($xml->cellXfs->xf as $xf) {
                $numFmtId = (int) ($xf['numFmtId'] ?? 0);
                if (in_array($numFmtId, $builtInDateIds, true) || isset($customDateNumFmts[$numFmtId])) {
                    $styleIds[] = $idx;
                }
                $idx++;
            }
        }

        return $styleIds;
    }

    private function excelSerialToDate(float $serial): ?string
    {
        if ($serial < 1 || $serial > 2958465) {
            return null;
        }

        $unix = (int) round(($serial - 25569) * 86400);

        return Carbon::createFromTimestampUTC($unix)->toDateString();
    }

    private function columnLettersToIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
            return 0;
        }

        $letters = strtoupper($m[1]);
        $len = strlen($letters);
        if ($len > self::MAX_COLUMN_LETTERS) {
            throw new \RuntimeException('مرجع العمود في ملف Excel يتجاوز الحد الأقصى المسموح به (256 عموداً).');
        }

        $index = 0;
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }

        $colIndex = max(0, $index - 1);
        if ($colIndex >= self::MAX_WORKBOOK_COLUMNS) {
            throw new \RuntimeException('عدد أعمدة ملف Excel يتجاوز الحد الأقصى المسموح به (256 عموداً).');
        }

        return $colIndex;
    }

    private function indexToColumnLetters(int $index): string
    {
        $n = $index + 1;
        $letters = '';
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letters = chr(65 + $rem).$letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, int>  $colWidths
     * @param  list<array<int, array{label: string, start: int, end: int, style?: int}>>  $groupRows
     */
    private function buildWorksheetXml(
        array $headers,
        array $rows,
        ?array $footerRow,
        array $colWidths,
        callable $internString,
        array $groupRows = []
    ): string {
        $headerRowNum = count($groupRows) + 1;
        $writer = new \XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('worksheet');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $writer->startElement('sheetViews');
        $writer->startElement('sheetView');
        $writer->writeAttribute('workbookViewId', '0');
        $writer->writeAttribute('rightToLeft', '1');
        $writer->startElement('pane');
        $writer->writeAttribute('ySplit', (string) $headerRowNum);
        $writer->writeAttribute('topLeftCell', 'A'.($headerRowNum + 1));
        $writer->writeAttribute('activePane', 'bottomLeft');
        $writer->writeAttribute('state', 'frozen');
        $writer->endElement();
        $writer->endElement();
        $writer->endElement();

        $writer->startElement('cols');
        foreach ($colWidths as $cIdx => $width) {
            $writer->startElement('col');
            $writer->writeAttribute('min', (string) ($cIdx + 1));
            $writer->writeAttribute('max', (string) ($cIdx + 1));
            $writer->writeAttribute('width', (string) $width);
            $writer->writeAttribute('customWidth', '1');
            $writer->endElement();
        }
        $writer->endElement();

        $writer->startElement('sheetData');

        $mergeRefs = [];
        $colCount = count($headers);
        $currentRowNum = 1;
        foreach ($groupRows as $gRow) {
            $rowVals = array_fill(0, $colCount, '');
            $rowStyles = array_fill(0, $colCount, 4);
            foreach ($gRow as $span) {
                $start = max(0, (int) $span['start']);
                $end = min($colCount - 1, (int) $span['end']);
                $style = (int) ($span['style'] ?? 4);
                if ($start <= $end) {
                    $rowVals[$start] = (string) $span['label'];
                    for ($c = $start; $c <= $end; $c++) {
                        $rowStyles[$c] = $style;
                    }
                    if ($end > $start) {
                        $mergeRefs[] = $this->indexToColumnLetters($start).$currentRowNum.':'.$this->indexToColumnLetters($end).$currentRowNum;
                    }
                }
            }
            $this->writeStyledXmlRow($writer, $currentRowNum, $rowVals, $rowStyles, $internString, 22);
            $currentRowNum++;
        }

        // صف الترويسة (Style 1)
        $this->writeXmlRow($writer, $headerRowNum, $headers, 1, $internString);

        $rowNum = $headerRowNum + 1;
        foreach ($rows as $row) {
            $this->writeXmlRow($writer, $rowNum, $row, 2, $internString);
            $rowNum++;
        }

        if ($footerRow !== null) {
            $this->writeXmlRow($writer, $rowNum, array_values($footerRow), 3, $internString);
        }

        $writer->endElement();

        if (! empty($mergeRefs)) {
            $writer->startElement('mergeCells');
            $writer->writeAttribute('count', (string) count($mergeRefs));
            foreach ($mergeRefs as $ref) {
                $writer->startElement('mergeCell');
                $writer->writeAttribute('ref', $ref);
                $writer->endElement();
            }
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * @param  array<int, mixed>  $values
     * @param  array<int, int>  $styles
     */
    private function writeStyledXmlRow(
        \XMLWriter $writer,
        int $rowNum,
        array $values,
        array $styles,
        callable $internString,
        int $height = 22
    ): void {
        $writer->startElement('row');
        $writer->writeAttribute('r', (string) $rowNum);
        $writer->writeAttribute('ht', (string) $height);
        $writer->writeAttribute('customHeight', '1');

        foreach (array_values($values) as $cIdx => $val) {
            $ref = $this->indexToColumnLetters($cIdx).$rowNum;
            $styleId = (int) ($styles[$cIdx] ?? 4);
            $writer->startElement('c');
            $writer->writeAttribute('r', $ref);
            $writer->writeAttribute('s', (string) $styleId);

            $strVal = (string) self::sanitizeSpreadsheetCell($val);
            if ($strVal !== '') {
                $ssIdx = $internString($strVal);
                $writer->writeAttribute('t', 's');
                $writer->writeElement('v', (string) $ssIdx);
            }

            $writer->endElement();
        }

        $writer->endElement();
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function writeXmlRow(
        \XMLWriter $writer,
        int $rowNum,
        array $values,
        int $styleId,
        callable $internString
    ): void {
        $writer->startElement('row');
        $writer->writeAttribute('r', (string) $rowNum);
        if ($rowNum === 1) {
            $writer->writeAttribute('ht', '24');
            $writer->writeAttribute('customHeight', '1');
        }

        foreach (array_values($values) as $cIdx => $val) {
            $ref = $this->indexToColumnLetters($cIdx).$rowNum;
            $writer->startElement('c');
            $writer->writeAttribute('r', $ref);
            $writer->writeAttribute('s', (string) $styleId);

            if ((is_int($val) || is_float($val)) && $styleId !== 1) {
                $writer->writeElement('v', (string) $val);
            } else {
                $strVal = (string) self::sanitizeSpreadsheetCell($val);
                $ssIdx = $internString($strVal);
                $writer->writeAttribute('t', 's');
                $writer->writeElement('v', (string) $ssIdx);
            }

            $writer->endElement();
        }

        $writer->endElement();
    }

    /**
     * @param  array<int, string>  $strings
     */
    private function buildSharedStringsXml(array $strings): string
    {
        $writer = new \XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('sst');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $writer->writeAttribute('count', (string) count($strings));
        $writer->writeAttribute('uniqueCount', (string) count($strings));

        foreach ($strings as $s) {
            $writer->startElement('si');
            $writer->startElement('t');
            if ($s !== trim($s)) {
                $writer->writeAttribute('xml:space', 'preserve');
            }
            $writer->text($s);
            $writer->endElement();
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private function buildContentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            .'</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function buildWorkbookXml(string $sheetTitle): string
    {
        $escaped = htmlspecialchars($sheetTitle, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$escaped.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function buildWorkbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            .'</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="11"/><name val="Cairo"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Cairo"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF064247"/><name val="Cairo"/></font>'
            .'<font><b/><sz val="12"/><color rgb="FF0B281B"/><name val="Cairo"/></font>'
            .'</fonts>'
            .'<fills count="6">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF0A6168"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFD9EEE2"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEFEFE9"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="6">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1" readingOrder="2"/></xf>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
