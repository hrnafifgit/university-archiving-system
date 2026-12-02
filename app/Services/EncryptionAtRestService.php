<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * خدمة التشفير الساكن للملفات والنسخ الاحتياطية (Encryption at Rest).
 * تعتمد خوارزمية XChaCha20-Poly1305 المصادقة (AEAD) عبر libsodium مع اشتقاق مفاتيح HKDF-SHA256.
 */
class EncryptionAtRestService
{
    public const MAGIC_HEADER = "UASENC1\x01";

    public const STRING_PREFIX = 'enc:v1:';

    public const CIPHER_NAME = 'XChaCha20-Poly1305';

    public static function encryptString(?string $value, string $context = 'pii'): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (str_starts_with($value, self::STRING_PREFIX)) {
            return $value;
        }

        return self::STRING_PREFIX.base64_encode(self::encryptBytes($value, $context));
    }

    /**
     * فك تشفير نصي مع الإبقاء على تمرير القيم النصية غير المرمّزة ببادئة enc:v1: لأغراض التوافق مع البيانات التاريخية.
     */
    public static function decryptString(?string $value, string $context = 'pii'): ?string
    {
        if ($value === null || $value === '' || ! str_starts_with($value, self::STRING_PREFIX)) {
            return $value;
        }

        $decoded = base64_decode(substr($value, strlen(self::STRING_PREFIX)), true);
        if ($decoded === false || ! self::isEncryptedBlob($decoded)) {
            throw new \RuntimeException('حزمة النص المشفر تالفة أو غير صالحة.');
        }

        return self::decryptBytes($decoded, $context);
    }

    public static function maskIdentifier(?string $value, int $visibleTail = 3): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            $plain = trim((string) self::decryptString($value, 'pii'));
        } catch (\Throwable) {
            return '****';
        }

        if ($plain === '') {
            return null;
        }

        $len = mb_strlen($plain);
        if ($len <= $visibleTail + 1) {
            return str_repeat('*', max(4, $len));
        }

        return str_repeat('*', min(12, $len - $visibleTail)).mb_substr($plain, -$visibleTail);
    }

    public static function blindIndex(?string $value, string $context = 'pii'): ?string
    {
        $normalized = mb_strtolower(trim((string) $value));
        if ($normalized === '') {
            return null;
        }

        $key = self::deriveKey('blind:'.$context);
        $hash = hash_hmac('sha256', $normalized, $key);
        sodium_memzero($key);

        return $hash;
    }

    public static function isEncryptedBlob(string $bytes): bool
    {
        return str_starts_with($bytes, self::MAGIC_HEADER);
    }

    public static function isEncryptedFile(string $path): bool
    {
        if (! is_file($path) || ! is_readable($path)) {
            return false;
        }

        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return false;
        }
        $header = fread($fh, strlen(self::MAGIC_HEADER));
        fclose($fh);

        return $header === self::MAGIC_HEADER;
    }

    public static function encryptBytes(string $plaintext, string $context = 'document'): string
    {
        $key = self::deriveKey($context);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $aad = self::MAGIC_HEADER.$context;

        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $aad, $nonce, $key);
        sodium_memzero($key);

        return self::MAGIC_HEADER.$nonce.$ciphertext;
    }

    /**
     * فك تشفير بايتات ملف مشفر؛ تُمرّر الملفات غير المسبوقة بترويسة UASENC1 حفاظاً على التوافق مع الملفات المبدئية غير المشفرة.
     */
    public static function decryptBytes(string $blob, string $context = 'document'): string
    {
        if (! self::isEncryptedBlob($blob)) {
            return $blob;
        }

        $headerLen = strlen(self::MAGIC_HEADER);
        $nonceLen = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

        if (strlen($blob) <= $headerLen + $nonceLen + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) {
            throw new \RuntimeException('حزمة البيانات المشفرة تالفة أو مبتورة.');
        }

        $nonce = substr($blob, $headerLen, $nonceLen);
        $ciphertext = substr($blob, $headerLen + $nonceLen);
        $aad = self::MAGIC_HEADER.$context;

        foreach (self::allCandidateSecrets() as $secret) {
            $key = self::deriveKeyForSecret($secret, $context);
            $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, $aad, $nonce, $key);
            sodium_memzero($key);
            if ($plaintext !== false) {
                return $plaintext;
            }
        }

        throw new \RuntimeException('فشل التحقق من سلامة أو فك تشفير الملف المشفر.');
    }

    public static function encryptUploadedFileToDisk(UploadedFile $file, string $disk, string $storageKey, string $context = 'document'): void
    {
        $realPath = $file->getRealPath();
        $raw = ($realPath && is_file($realPath)) ? file_get_contents($realPath) : $file->getContent();
        if ($raw === false) {
            throw new \RuntimeException('تعذر قراءة محتوى الملف المرفوع للتشفير.');
        }

        $encrypted = self::encryptBytes($raw, $context);
        Storage::disk($disk)->put($storageKey, $encrypted);
    }

    public static function decryptFileContents(string $path, string $context = 'document'): string
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException('تعذر قراءة الملف من القرص.');
        }

        return self::decryptBytes($raw, $context);
    }

    public static function computePlaintextSha256(string $path, string $context = 'document'): string
    {
        if (! self::isEncryptedFile($path)) {
            return (string) hash_file('sha256', $path);
        }

        $plaintext = self::decryptFileContents($path, $context);

        return hash('sha256', $plaintext);
    }

    public static function encryptFileInPlace(string $path, string $context = 'backup'): void
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException('تعذر قراءة الملف للتشفير.');
        }

        $encrypted = self::encryptBytes($raw, $context);
        file_put_contents($path, $encrypted, LOCK_EX);
    }

    public static function decryptToTempFile(string $path, string $context = 'backup'): string
    {
        self::cleanupExpiredTempFiles();
        $plaintext = self::decryptFileContents($path, $context);
        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }

        $tmpFile = $tmpDir.DIRECTORY_SEPARATOR.'dec_'.bin2hex(random_bytes(8)).'.zip';
        file_put_contents($tmpFile, $plaintext, LOCK_EX);

        return $tmpFile;
    }

    public static function cleanupExpiredTempFiles(int $maxAgeSeconds = 900): int
    {
        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            return 0;
        }

        $deleted = 0;
        $threshold = time() - $maxAgeSeconds;
        foreach (glob($tmpDir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            if (is_file($file) && (filemtime($file) ?: time()) < $threshold) {
                if (@unlink($file)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    public static function computeFileHmac(string $path, string $context = 'backup'): string
    {
        $key = self::deriveKey('hmac:'.$context);
        $hmac = (string) hash_hmac_file('sha256', $path, $key);
        sodium_memzero($key);

        return $hmac;
    }

    private static function deriveKey(string $context): string
    {
        return self::deriveKeyForSecret((string) config('app.key'), $context);
    }

    private static function deriveKeyForSecret(string $rawKey, string $context): string
    {
        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            throw new \RuntimeException('مفتاح التشفير الرئيسي للتطبيق (APP_KEY) غير مضبوط أو فارغ.');
        }

        if (str_starts_with($trimmed, 'base64:')) {
            $decoded = base64_decode(substr($trimmed, 7), true);
            if ($decoded === false || $decoded === '') {
                throw new \RuntimeException('مفتاح التشفير الرئيسي للتطبيق (APP_KEY) بصيغة base64 غير صالحة.');
            }
            $rawKey = $decoded;
        } else {
            $rawKey = $trimmed;
        }

        return hash_hkdf('sha256', $rawKey, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, 'uas-at-rest-v1:'.$context);
    }

    /**
     * @return list<string>
     */
    private static function allCandidateSecrets(): array
    {
        $primaryKey = trim((string) config('app.key'));
        if ($primaryKey === '') {
            throw new \RuntimeException('مفتاح التشفير الرئيسي للتطبيق (APP_KEY) غير مضبوط أو فارغ.');
        }

        $secrets = [$primaryKey];
        foreach ((array) config('app.previous_keys', []) as $prev) {
            $prevStr = trim((string) $prev);
            if ($prevStr !== '') {
                $secrets[] = $prevStr;
            }
        }

        return array_values(array_unique($secrets));
    }
}
