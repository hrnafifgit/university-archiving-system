<?php

namespace App\Support;

use Com\Tecnick\Barcode\Barcode;

/**
 * مولّد رمز QR قياسي (ISO/IEC 18004) بصيغة SVG خفيفة بمسار <path> واحد.
 */
final class QrCodeSvg
{
    public static function renderSvg(string $data, string $errorCorrectionLevel = 'M'): string
    {
        $ecl = in_array(strtoupper($errorCorrectionLevel), ['L', 'M', 'Q', 'H'], true)
            ? strtoupper($errorCorrectionLevel)
            : 'M';

        $barcode = new Barcode;
        $obj = $barcode->getBarcodeObj(
            type: 'QRCODE,'.$ecl,
            code: $data,
            width: -1,
            height: -1,
            color: '#0f172a',
            padding: [0, 0, 0, 0]
        );

        $bars = $obj->getBarsArrayXYWH();
        $maxX = 1.0;
        $maxY = 1.0;

        $path = '';
        foreach ($bars as $bar) {
            $bx = (float) $bar[0];
            $by = (float) $bar[1];
            $bw = (float) $bar[2];
            $bh = (float) $bar[3];
            if (($bx + $bw) > $maxX) {
                $maxX = $bx + $bw;
            }
            if (($by + $bh) > $maxY) {
                $maxY = $by + $bh;
            }

            $x = rtrim(rtrim(sprintf('%.2F', $bx), '0'), '.');
            $y = rtrim(rtrim(sprintf('%.2F', $by), '0'), '.');
            $w = rtrim(rtrim(sprintf('%.2F', $bw), '0'), '.');
            $h = rtrim(rtrim(sprintf('%.2F', $bh), '0'), '.');
            $path .= "M{$x} {$y}h{$w}v{$h}h-{$w}z";
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" preserveAspectRatio="xMidYMid meet" shape-rendering="crispEdges" role="img" aria-label="QR Code" fill="#0f172a"><path d="%s"/></svg>',
            (int) ceil($maxX),
            (int) ceil($maxY),
            $path
        );
    }
}
