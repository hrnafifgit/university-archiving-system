<?php

namespace App\Support;

use Com\Tecnick\Barcode\Barcode;

/**
 * مولّد باركود PDF417 قياسي (ISO/IEC 15438) مع تشفير فعلي AES-256-GCM ومصادقة رقمية.
 * يطابق نمط الباركود ثنائي الأبعاد على ظهر البطاقة الشخصية اليمنية.
 */
final class Pdf417Svg
{
    private const CIPHER = 'aes-256-gcm';

    private const PREFIX = 'IBB1.';

    private static function deriveKey(): string
    {
        $appKey = (string) config('app.key', '');
        if (str_starts_with($appKey, 'base64:')) {
            $decoded = base64_decode(substr($appKey, 7), true);
            $appKey = $decoded !== false ? $decoded : $appKey;
        }

        return hash('sha256', 'uas-id-card-pdf417|'.$appKey, true);
    }

    /**
     * تشفير بيانات البطاقة بصيغة AES-256-GCM وإرجاع سلسلة ASCII آمنة ومضغوطة لـ PDF417.
     *
     * @param  array<string, scalar|null>  $payload
     */
    public static function encryptPayload(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('تعذر ترميز بيانات البطاقة للتشفير.');
        }

        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($json, self::CIPHER, self::deriveKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new \RuntimeException('تعذر تشفير بيانات البطاقة.');
        }

        // ترميز Base64URL مضغوط بدون حشو ليكون متوافقاً تماماً مع نمط النص في PDF417
        $blob = rtrim(strtr(base64_encode($iv.$tag.$ciphertext), '+/', '-_'), '=');

        return self::PREFIX.$blob;
    }

    /**
     * فك تشفير وتحقق من صحة الحمولة المقروءة من باركود PDF417.
     *
     * @return array<string, mixed>|null
     */
    public static function decryptPayload(string $token): ?array
    {
        $token = trim($token);
        if (! str_starts_with($token, self::PREFIX)) {
            return null;
        }

        $b64 = substr($token, strlen(self::PREFIX));
        $padLen = (4 - (strlen($b64) % 4)) % 4;
        $raw = base64_decode(strtr($b64, '-_', '+/').str_repeat('=', $padLen), true);
        if ($raw === false || strlen($raw) <= 28) {
            return null;
        }

        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);

        $json = openssl_decrypt($ciphertext, self::CIPHER, self::deriveKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($json === false) {
            return null;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * إنشاء كود SVG متجهي فائق الخفة وحاد لباركود PDF417 بمواصفات ISO/IEC 15438.
     */
    public static function renderSvg(string $data, float $aspectRatio = 4.5, int $errorCorrectionLevel = 2): string
    {
        $aspectRatio = max(1.0, min(8.0, $aspectRatio));
        $errorCorrectionLevel = max(0, min(8, $errorCorrectionLevel));
        $type = sprintf('PDF417,%.2F,%d', $aspectRatio, $errorCorrectionLevel);

        $barcode = new Barcode;
        $obj = $barcode->getBarcodeObj(
            type: $type,
            code: $data,
            width: -1,
            height: -2,
            color: '#000000',
            padding: [0, 0, 0, 0]
        );

        $bars = $obj->getBarsArrayXYWH();
        $maxX = 1.0;
        $maxY = 1.0;

        // دمج كافة الوحدات في عنصر <path> واحد لتقليص الحجم ~10x وتسريع العرض على الهاتف والطباعة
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
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="PDF417 Encrypted Barcode" fill="#000000"><path d="%s"/></svg>',
            (int) ceil($maxX),
            (int) ceil($maxY),
            $path
        );
    }
}
