<?php

namespace App\Support;

/**
 * مولّد باركود قياسي Code 128B بصيغة SVG بدون أي مكتبات خارجية.
 * متوافق تماماً مع سياسة CSP وجميع قارئات الباركود المكتبية وتطبيقات الهواتف.
 */
final class Code128Svg
{
    /**
     * أنماط Code 128 القياسية (ISO/IEC 15417) لكل قيمة من 0 إلى 106 (مجموع العروض = 11 عدا STOP = 13).
     *
     * @var array<int, string>
     */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];

    private const START_CODE_B = 104;

    private const STOP_CODE = 106;

    /**
     * تنظيف النص إلى محارف ASCII القابلة للترميز في Code 128B.
     */
    public static function sanitize(string $value): string
    {
        $clean = trim((string) (preg_replace('/[^\x20-\x7E]/', '', trim($value)) ?? ''));

        return $clean !== '' ? substr($clean, 0, 48) : 'IBB-UNIV';
    }

    /**
     * إرجاع كود SVG خام لباركود Code 128B قابل للمسح.
     */
    public static function renderSvg(string $value, int $height = 38, int $quietZone = 8): string
    {
        $text = self::sanitize($value);
        $codes = [self::START_CODE_B];
        $checksum = self::START_CODE_B;

        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $code = ord($text[$i]) - 32;
            $codes[] = $code;
            $checksum += $code * ($i + 1);
        }

        $codes[] = $checksum % 103;
        $codes[] = self::STOP_CODE;

        $cursor = $quietZone;
        $rects = '';
        foreach ($codes as $code) {
            $pattern = self::PATTERNS[$code] ?? '';
            $pLen = strlen($pattern);
            for ($j = 0; $j < $pLen; $j++) {
                $width = (int) $pattern[$j];
                if ($j % 2 === 0) {
                    $rects .= '<rect x="'.$cursor.'" y="0" width="'.$width.'" height="'.$height.'" />';
                }
                $cursor += $width;
            }
        }

        $totalWidth = $cursor + $quietZone;

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="Barcode %s" fill="#0f172a">%s</svg>',
            $totalWidth,
            $height,
            htmlspecialchars($text, ENT_QUOTES, 'UTF-8'),
            $rects
        );
    }
}
