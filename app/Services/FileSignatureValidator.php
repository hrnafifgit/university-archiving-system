<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * مدقق البصمة الثنائية (Magic Bytes) لحماية المستودع الرقمي وبوابة الاستيراد
 * من انتحال الامتدادات أو رفع ملفات تنفيذية أو نصوص HTML/JS مموهة.
 */
final class FileSignatureValidator
{
    private const DANGEROUS_EMBEDDED_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
        'exe', 'dll', 'com', 'bat', 'cmd', 'sh', 'bash', 'ps1', 'vbs', 'js', 'mjs', 'cjs',
        'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'jsp', 'asp', 'aspx', 'cgi', 'pl', 'py',
        'htaccess', 'htpasswd', 'ini', 'docm', 'xlsm', 'hta', 'jar',
    ];

    public const CANONICAL_MIMES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv',
        'txt' => 'text/plain',
    ];

    /**
     * التحقق الكامل من البصمة الثنائية لملف مرفوع أو مسار فعلي.
     *
     * @param  list<string>  $allowedExtensions
     * @return array{valid: bool, reason: ?string, detected_mime: ?string, extension: string}
     */
    public static function validate(
        UploadedFile|string $fileOrPath,
        ?string $expectedExtension = null,
        array $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png']
    ): array {
        if ($fileOrPath instanceof UploadedFile) {
            $path = $fileOrPath->getRealPath();
            $originalName = $fileOrPath->getClientOriginalName();
            $ext = strtolower($expectedExtension ?: $fileOrPath->getClientOriginalExtension());
        } else {
            $path = $fileOrPath;
            $originalName = basename($fileOrPath);
            $ext = strtolower($expectedExtension ?: pathinfo($fileOrPath, PATHINFO_EXTENSION));
        }

        if ($originalName !== '' && self::hasDangerousDoubleExtension($originalName)) {
            return [
                'valid' => false,
                'reason' => 'اسم الملف يحتوي على امتداد مزدوج محظور لأسباب أمنية.',
                'detected_mime' => null,
                'extension' => $ext,
            ];
        }

        if (! in_array($ext, $allowedExtensions, true)) {
            return [
                'valid' => false,
                'reason' => 'امتداد الملف غير مسموح به: '.($ext ?: 'غير محدد').'.',
                'detected_mime' => null,
                'extension' => $ext,
            ];
        }

        if (! $path || ! is_file($path) || ! is_readable($path)) {
            return [
                'valid' => false,
                'reason' => 'تعذر قراءة محتوى الملف للتحقق من بصمته الثنائية.',
                'detected_mime' => null,
                'extension' => $ext,
            ];
        }

        $size = filesize($path);
        if ($size === false || $size <= 0) {
            return [
                'valid' => false,
                'reason' => 'الملف المرفوع فارغ أو تالف ولا يحمل بصمة صالحة.',
                'detected_mime' => null,
                'extension' => $ext,
            ];
        }

        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return [
                'valid' => false,
                'reason' => 'تعذر فتح الملف لفحص التوقيع الثنائي.',
                'detected_mime' => null,
                'extension' => $ext,
            ];
        }
        $sample = fread($fh, 4096) ?: '';
        fclose($fh);

        $matches = match ($ext) {
            'pdf' => self::isPdfSignature($sample) && ! self::containsActiveScriptPayload($path, true),
            'jpg', 'jpeg' => self::isJpegSignature($sample) && self::isValidImageStructure($path, IMAGETYPE_JPEG) && ! self::containsActiveScriptPayload($path, false),
            'png' => self::isPngSignature($sample) && self::isValidImageStructure($path, IMAGETYPE_PNG) && ! self::containsActiveScriptPayload($path, false),
            'webp' => self::isWebpSignature($sample) && self::isValidImageStructure($path, IMAGETYPE_WEBP) && ! self::containsActiveScriptPayload($path, false),
            'xlsx' => self::isZipOfficeSignature($path, $sample),
            'csv', 'txt' => self::isSafeTextSpreadsheet($path, $sample),
            default => false,
        };

        if (! $matches) {
            return [
                'valid' => false,
                'reason' => "محتوى الملف لا يطابق البصمة الثنائية المعتمدة لصيغة (.{$ext})؛ تم رفض الملف لاحتمال التمويه أو التلف.",
                'detected_mime' => null,
                'extension' => $ext,
            ];
        }

        return [
            'valid' => true,
            'reason' => null,
            'detected_mime' => self::CANONICAL_MIMES[$ext] ?? 'application/octet-stream',
            'extension' => $ext,
        ];
    }

    /**
     * التحقق وإطلاق ValidationException عند فشل مطابقة البصمة.
     */
    public static function assertValidOrFail(
        UploadedFile $file,
        array $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'],
        string $attribute = 'document_file'
    ): string {
        $result = self::validate($file, null, $allowedExtensions);
        if (! $result['valid']) {
            throw ValidationException::withMessages([
                $attribute => [$result['reason'] ?? 'صيغة الملف غير موثوقة.'],
            ]);
        }

        return $result['detected_mime'] ?? 'application/octet-stream';
    }

    public static function canonicalMimeFor(UploadedFile $file, array $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png']): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: '');

        return self::CANONICAL_MIMES[$ext]
            ?? ($file->getMimeType() ?: 'application/octet-stream');
    }

    private static function hasDangerousDoubleExtension(string $filename): bool
    {
        $parts = explode('.', strtolower($filename));
        if (count($parts) <= 2) {
            return false;
        }

        // فحص الأجزاء الوسطى والأخيرة (عدا الاسم الأول)
        for ($i = 1; $i < count($parts); $i++) {
            if (in_array($parts[$i], self::DANGEROUS_EMBEDDED_EXTENSIONS, true)) {
                return true;
            }
        }

        return false;
    }

    private static function isPdfSignature(string $bytes): bool
    {
        $trimmed = ltrim($bytes, "\xEF\xBB\xBF \t\r\n\0");

        return str_starts_with(substr($trimmed, 0, 16), '%PDF-');
    }

    private static function isJpegSignature(string $bytes): bool
    {
        return strlen($bytes) >= 3 && substr($bytes, 0, 3) === "\xFF\xD8\xFF";
    }

    private static function isPngSignature(string $bytes): bool
    {
        return strlen($bytes) >= 8 && substr($bytes, 0, 8) === "\x89PNG\r\n\x1A\n";
    }

    private static function isWebpSignature(string $bytes): bool
    {
        return strlen($bytes) >= 12
            && substr($bytes, 0, 4) === 'RIFF'
            && substr($bytes, 8, 4) === 'WEBP';
    }

    private static function isValidImageStructure(string $path, int $expectedImageType): bool
    {
        $info = @getimagesize($path);
        if (! is_array($info)) {
            return false;
        }

        return ($info[0] ?? 0) > 0
            && ($info[1] ?? 0) > 0
            && ($info[2] ?? 0) === $expectedImageType;
    }

    private static function containsActiveScriptPayload(string $path, bool $isPdf): bool
    {
        $size = @filesize($path);
        if ($size === false || $size <= 0) {
            return false;
        }

        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return true;
        }

        try {
            $overlap = '';
            while (! feof($fh)) {
                $chunk = fread($fh, 131072);
                if ($chunk === false) {
                    return true;
                }
                if ($chunk === '') {
                    break;
                }

                $window = $overlap.$chunk;
                if (preg_match('/<\s*script\b|<\?\s*php\b/i', $window) === 1) {
                    return true;
                }

                if ($isPdf && preg_match('/\/(?:JavaScript|JS|Launch|OpenAction|AA|EmbeddedFile|RichMedia|XFA|SubmitForm)\b/i', $window) === 1) {
                    return true;
                }

                $overlap = strlen($window) > 64 ? substr($window, -64) : $window;
            }
        } finally {
            fclose($fh);
        }

        return false;
    }

    private static function isZipOfficeSignature(string $path, string $headerBytes): bool
    {
        if (strlen($headerBytes) < 4 || substr($headerBytes, 0, 4) !== "PK\x03\x04") {
            return false;
        }

        if (! class_exists(\ZipArchive::class)) {
            return false;
        }

        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
                return false;
            }

            $ctStream = $zip->getStream('[Content_Types].xml');
            if ($ctStream === false) {
                return false;
            }

            try {
                $ctSample = stream_get_contents($ctStream, 262144);
            } finally {
                fclose($ctStream);
            }

            if ($ctSample === false || stripos($ctSample, 'macroEnabled') !== false || stripos($ctSample, 'vbaProject') !== false) {
                return false;
            }

            $hasWorksheet = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string) ($zip->getNameIndex($i) ?: '');
                $normalized = str_replace('\\', '/', $entryName);
                if (str_contains($normalized, '..')) {
                    return false;
                }
                $lowerEntry = strtolower($normalized);
                if (str_contains($lowerEntry, 'vbaproject.bin')) {
                    return false;
                }
                if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $lowerEntry)) {
                    $hasWorksheet = true;
                }
            }

            return $hasWorksheet;
        } finally {
            $zip->close();
        }
    }

    private static function isSafeTextSpreadsheet(string $path, string $initialSample): bool
    {
        // رفض الترويسات التنفيذية أو الثنائية المموهة كـ CSV
        foreach (['MZ', "\x7FELF", "\xCA\xFE\xBA\xBE", '%PDF-', "\xFF\xD8\xFF", "\x89PNG", "PK\x03\x04"] as $sig) {
            if (str_starts_with($initialSample, $sig)) {
                return false;
            }
        }

        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return false;
        }

        try {
            $overlap = '';
            while (! feof($fh)) {
                $chunk = fread($fh, 65536);
                if ($chunk === false) {
                    return false;
                }
                if ($chunk === '') {
                    break;
                }
                if (str_contains($chunk, "\x00")) {
                    return false;
                }

                $window = $overlap.$chunk;
                $lower = strtolower($window);
                if (str_contains($lower, '<?php') || str_contains($lower, '<?=') || str_contains($lower, '<script')) {
                    return false;
                }

                $overlap = strlen($window) > 32 ? substr($window, -32) : $window;
            }
        } finally {
            fclose($fh);
        }

        return true;
    }
}
