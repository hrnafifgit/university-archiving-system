<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * خدمة التشفير الساكن للملفات والنسخ الاحتياطية (Encryption at Rest).
 * تعتمد خوارزمية XChaCha20-Poly1305 المصادقة (AEAD) عبر libsodium مع اشتقاق مفاتيح HKDF-SHA256،
 * ودعم التشفير التدريجي (SecretStream) للملفات الكبيرة دون استهلاك الذاكرة.
 */
class EncryptionAtRestService
{
    public const MAGIC_HEADER = "UASENC1\x01";

    public const STREAM_MAGIC_HEADER = "UASENC2\x01";

    public const STRING_PREFIX = 'enc:v1:';

    public const CIPHER_NAME = 'XChaCha20-Poly1305';

    private const STREAM_THRESHOLD_BYTES = 2097152; // 2 MB

    private const STREAM_CHUNK_BYTES = 65536; // 64 KB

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
        if ($value === null || $value === '') {
            return $value;
        }

        if (! str_starts_with($value, self::STRING_PREFIX)) {
            if ((bool) config('app.strict_at_rest_encryption', false)) {
                throw new \RuntimeException('تم رفض قيمة بيانات حساسة غير مشفّرة في وضع التشفير الصارم.');
            }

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

    /**
     * توليد قائمة البصمات العمياء عبر المفتاح الحالي والمفاتيح السابقة لدعم تدوير APP_KEY.
     *
     * @return list<string>
     */
    public static function blindIndexCandidates(?string $value, string $context = 'pii'): array
    {
        $normalized = mb_strtolower(trim((string) $value));
        if ($normalized === '') {
            return [];
        }

        $hashes = [];
        foreach (self::allCandidateSecrets() as $secret) {
            $key = self::deriveKeyForSecret($secret, 'blind:'.$context);
            $hashes[] = hash_hmac('sha256', $normalized, $key);
            sodium_memzero($key);
        }

        return array_values(array_unique($hashes));
    }

    public static function isEncryptedBlob(string $bytes): bool
    {
        return str_starts_with($bytes, self::MAGIC_HEADER);
    }

    public static function isStreamEncryptedFile(string $path): bool
    {
        if (! is_file($path) || ! is_readable($path)) {
            return false;
        }

        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return false;
        }
        $header = fread($fh, strlen(self::STREAM_MAGIC_HEADER));
        fclose($fh);

        return $header === self::STREAM_MAGIC_HEADER;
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

        return in_array($header, [self::MAGIC_HEADER, self::STREAM_MAGIC_HEADER], true);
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
     * فك تشفير بايتات ملف مشفر؛ يرفض الملفات غير المشفرة لحماية سلامة التحقق AEAD.
     */
    public static function decryptBytes(string $blob, string $context = 'document', bool $allowPlaintextFallback = false): string
    {
        if (! self::isEncryptedBlob($blob)) {
            if ($allowPlaintextFallback) {
                return $blob;
            }

            throw new \RuntimeException('حزمة البيانات غير مشفرة أو تفتقد ترويسة التشفير المعتمدة.');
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

    /**
     * تشفير ملف من المسار المصدر إلى الوجهة عبر SecretStream التدريجي بصيغة UASENC2.
     */
    public static function encryptFileStream(string $sourcePath, string $destPath, string $context = 'document'): void
    {
        $in = @fopen($sourcePath, 'rb');
        if (! $in) {
            throw new \RuntimeException('تعذر فتح الملف المصدر للتشفير التدريجي.');
        }

        $out = @fopen($destPath, 'wb');
        if (! $out) {
            fclose($in);
            throw new \RuntimeException('تعذر إنشاء الملف المشفر على القرص.');
        }

        $key = self::deriveKey($context);
        $aad = self::STREAM_MAGIC_HEADER.$context;

        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            fwrite($out, self::STREAM_MAGIC_HEADER.$header);

            $fileSize = @filesize($sourcePath);
            $bytesRead = 0;

            while (true) {
                $chunk = fread($in, self::STREAM_CHUNK_BYTES);
                if ($chunk === false) {
                    throw new \RuntimeException('تعذر قراءة كتلة بيانات أثناء التشفير التدريجي.');
                }

                $bytesRead += strlen($chunk);
                $isFinal = feof($in) || ($fileSize !== false && $bytesRead >= $fileSize);
                if (! $isFinal) {
                    $peek = fread($in, 1);
                    if ($peek === '' || $peek === false) {
                        $isFinal = true;
                    } else {
                        fseek($in, -1, SEEK_CUR);
                    }
                }

                $tag = $isFinal
                    ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                    : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;

                $cipherChunk = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, $aad, $tag);
                fwrite($out, pack('N', strlen($cipherChunk)).$cipherChunk);

                if ($isFinal) {
                    break;
                }
            }
        } finally {
            sodium_memzero($key);
            fclose($in);
            fclose($out);
            @chmod($destPath, 0600);
        }
    }

    /**
     * فك تشفير ملف مشفر بصيغة UASENC2 تدريجياً إلى مسار وجهة مع التحقق من سلامة كل كتلة ووسم النهاية.
     */
    public static function decryptStreamToFile(string $sourcePath, string $destPath, string $context = 'document'): void
    {
        $in = @fopen($sourcePath, 'rb');
        if (! $in) {
            throw new \RuntimeException('تعذر فتح الملف المشفر للقراءة.');
        }

        $magicLen = strlen(self::STREAM_MAGIC_HEADER);
        $headerLen = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;
        $aad = self::STREAM_MAGIC_HEADER.$context;
        $maxCipherChunk = self::STREAM_CHUNK_BYTES + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES + 16;

        try {
            $magic = fread($in, $magicLen);
            if ($magic !== self::STREAM_MAGIC_HEADER) {
                throw new \RuntimeException('ترويسة التشفير التدريجي غير صالحة.');
            }

            $streamHeader = fread($in, $headerLen);
            if (! is_string($streamHeader) || strlen($streamHeader) !== $headerLen) {
                throw new \RuntimeException('ترويسة دفق التشفير تالفة أو مبتورة.');
            }

            $decryptedOk = false;
            foreach (self::allCandidateSecrets() as $secret) {
                fseek($in, $magicLen + $headerLen);
                $key = self::deriveKeyForSecret($secret, $context);
                $out = @fopen($destPath, 'wb');
                if (! $out) {
                    sodium_memzero($key);
                    throw new \RuntimeException('تعذر إنشاء الملف المؤقت لفك التشفير.');
                }

                $failedThisKey = false;
                try {
                    $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($streamHeader, $key);
                    $sawFinal = false;

                    while (! feof($in)) {
                        $lenBytes = fread($in, 4);
                        if ($lenBytes === '' || $lenBytes === false) {
                            break;
                        }
                        if (strlen($lenBytes) !== 4) {
                            $failedThisKey = true;
                            break;
                        }

                        $unpacked = unpack('Nlen', $lenBytes);
                        $cipherLen = (int) ($unpacked['len'] ?? 0);
                        if ($cipherLen <= SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES || $cipherLen > $maxCipherChunk) {
                            $failedThisKey = true;
                            break;
                        }

                        $cipherChunk = fread($in, $cipherLen);
                        if (! is_string($cipherChunk) || strlen($cipherChunk) !== $cipherLen) {
                            $failedThisKey = true;
                            break;
                        }

                        $pulled = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipherChunk, $aad);
                        if ($pulled === false) {
                            $failedThisKey = true;
                            break;
                        }

                        [$plainChunk, $tag] = $pulled;
                        if ($plainChunk !== '') {
                            fwrite($out, $plainChunk);
                        }

                        if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                            $sawFinal = true;
                            $trailing = fread($in, 1);
                            if ($trailing !== '' && $trailing !== false) {
                                $failedThisKey = true;
                            }
                            break;
                        }
                    }

                    if (! $failedThisKey && $sawFinal) {
                        $decryptedOk = true;
                        break;
                    }
                } finally {
                    sodium_memzero($key);
                    fclose($out);
                }
            }

            if (! $decryptedOk) {
                @unlink($destPath);
                throw new \RuntimeException('فشل التحقق من سلامة أو فك تشفير دفق البيانات المشفر.');
            }

            @chmod($destPath, 0600);
        } finally {
            fclose($in);
        }
    }

    public static function encryptUploadedFileToDisk(UploadedFile $file, string $disk, string $storageKey, string $context = 'document'): void
    {
        $realPath = $file->getRealPath();
        $size = ($realPath && is_file($realPath)) ? (@filesize($realPath) ?: 0) : ($file->getSize() ?: 0);

        if ($realPath && is_file($realPath) && $size > self::STREAM_THRESHOLD_BYTES) {
            $tmpDir = storage_path('app/private/tmp');
            if (! is_dir($tmpDir)) {
                mkdir($tmpDir, 0700, true);
            }
            $tmpEnc = $tmpDir.DIRECTORY_SEPARATOR.'enc_'.bin2hex(random_bytes(8)).'.bin';
            try {
                self::encryptFileStream($realPath, $tmpEnc, $context);
                $stream = fopen($tmpEnc, 'rb');
                if ($stream === false) {
                    throw new \RuntimeException('تعذر فتح دفق الملف المشفر للنقل.');
                }
                try {
                    Storage::disk($disk)->put($storageKey, $stream);
                } finally {
                    fclose($stream);
                }
            } finally {
                if (is_file($tmpEnc)) {
                    @unlink($tmpEnc);
                }
            }

            return;
        }

        $raw = ($realPath && is_file($realPath)) ? file_get_contents($realPath) : $file->getContent();
        if ($raw === false) {
            throw new \RuntimeException('تعذر قراءة محتوى الملف المرفوع للتشفير.');
        }

        $encrypted = self::encryptBytes($raw, $context);
        Storage::disk($disk)->put($storageKey, $encrypted);
    }

    public static function decryptFileContents(string $path, string $context = 'document', ?string $expectedPlaintextSha256 = null): string
    {
        if (self::isStreamEncryptedFile($path)) {
            $tmp = self::decryptToTempFile($path, $context, $expectedPlaintextSha256);
            try {
                $content = file_get_contents($tmp);
                if ($content === false) {
                    throw new \RuntimeException('تعذر قراءة محتوى الملف المفكوك تشفيره.');
                }

                return $content;
            } finally {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException('تعذر قراءة الملف من القرص.');
        }

        // Older document versions may have been stored as plaintext before at-rest
        // encryption was enabled. Accept those only when their recorded checksum
        // proves the bytes are exactly the uploaded original.
        if (! self::isEncryptedBlob($raw) && $expectedPlaintextSha256 !== null && $expectedPlaintextSha256 !== '') {
            $expected = strtolower(trim($expectedPlaintextSha256));
            $actual = hash('sha256', $raw);
            if (preg_match('/^[a-f0-9]{64}$/', $expected) && hash_equals($expected, $actual)) {
                return $raw;
            }
        }

        return self::decryptBytes($raw, $context);
    }

    public static function computePlaintextSha256(string $path, string $context = 'document'): string
    {
        if (! self::isEncryptedFile($path)) {
            return (string) hash_file('sha256', $path);
        }

        if (self::isStreamEncryptedFile($path)) {
            $tmp = self::decryptToTempFile($path, $context);
            try {
                return (string) hash_file('sha256', $tmp);
            } finally {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        $plaintext = self::decryptFileContents($path, $context);

        return hash('sha256', $plaintext);
    }

    public static function encryptFileInPlace(string $path, string $context = 'backup'): void
    {
        $size = is_file($path) ? (@filesize($path) ?: 0) : 0;
        if ($size > self::STREAM_THRESHOLD_BYTES) {
            $tmpPath = $path.'.enc.tmp';
            self::encryptFileStream($path, $tmpPath, $context);
            if (! @rename($tmpPath, $path)) {
                copy($tmpPath, $path);
                @unlink($tmpPath);
            }
            @chmod($path, 0600);

            return;
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException('تعذر قراءة الملف للتشفير.');
        }

        $encrypted = self::encryptBytes($raw, $context);
        file_put_contents($path, $encrypted, LOCK_EX);
        @chmod($path, 0600);
    }

    public static function decryptToTempFile(string $path, string $context = 'backup', ?string $expectedPlaintextSha256 = null): string
    {
        self::cleanupExpiredTempFiles();
        $tmpDir = storage_path('app/private/tmp');
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0700, true);
        }

        $tmpFile = $tmpDir.DIRECTORY_SEPARATOR.'dec_'.bin2hex(random_bytes(8)).'.tmp';

        if (self::isStreamEncryptedFile($path)) {
            self::decryptStreamToFile($path, $tmpFile, $context);

            return $tmpFile;
        }

        $plaintext = self::decryptFileContents($path, $context, $expectedPlaintextSha256);
        file_put_contents($tmpFile, $plaintext, LOCK_EX);
        @chmod($tmpFile, 0600);

        return $tmpFile;
    }

    public static function cleanupExpiredTempFiles(int $maxAgeSeconds = 120): int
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

    public static function verifyFileHmac(string $path, string $expectedHmac, string $context = 'backup'): bool
    {
        $expectedLower = strtolower(trim($expectedHmac));
        if ($expectedLower === '') {
            return false;
        }

        foreach (self::allCandidateSecrets() as $secret) {
            $key = self::deriveKeyForSecret($secret, 'hmac:'.$context);
            $actual = strtolower((string) hash_hmac_file('sha256', $path, $key));
            sodium_memzero($key);
            if (hash_equals($expectedLower, $actual)) {
                return true;
            }
        }

        return false;
    }

    /**
     * بصمة غير قابلة للعكس لمفتاح التشفير الحالي (APP_KEY) للتحقق من توافق المفتاح قبل الاستعادة.
     */
    public static function keyFingerprint(?string $rawKey = null): string
    {
        $secret = $rawKey !== null ? trim($rawKey) : (string) config('app.key');
        $derived = self::deriveKeyForSecret($secret, 'fingerprint');
        $fp = substr(hash_hmac('sha256', 'uas-key-fingerprint-v1', $derived), 0, 16);
        sodium_memzero($derived);

        return strtolower($fp);
    }

    public static function matchesKeyFingerprint(string $fingerprint): bool
    {
        $target = strtolower(trim($fingerprint));
        if ($target === '') {
            return false;
        }

        foreach (self::allCandidateSecrets() as $secret) {
            if (hash_equals($target, self::keyFingerprint($secret))) {
                return true;
            }
        }

        return false;
    }

    /**
     * تصدير حزمة مفتاح الاستعادة (.uas-key) مشفّرة بكلمة مرور عبر Argon2id + XChaCha20-Poly1305.
     * لا يُضمَّن APP_KEY أبداً كنص صريح داخل النسخة الاحتياطية.
     */
    private const MIN_ARGON2_OPSLIMIT = SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE;

    private const MAX_ARGON2_OPSLIMIT = 6;

    private const MIN_ARGON2_MEMLIMIT = SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE;

    private const MAX_ARGON2_MEMLIMIT = 536870912; // 512 MB cap against KDF DoS

    public static function exportRecoveryKeyBundle(string $passphrase): string
    {
        if (mb_strlen($passphrase) < 12) {
            throw new \InvalidArgumentException('يجب أن تتكون كلمة مرور حزمة مفتاح الاستعادة من 12 حرفاً على الأقل.');
        }

        $primaryKey = trim((string) config('app.key'));
        if ($primaryKey === '') {
            throw new \RuntimeException('مفتاح التشفير الرئيسي للتطبيق (APP_KEY) غير مضبوط أو فارغ.');
        }

        $payload = json_encode([
            'app_name' => (string) config('app.name', 'UAS'),
            'app_key' => $primaryKey,
            'previous_keys' => array_values(array_filter(array_map('trim', (array) config('app.previous_keys', [])))),
            'key_fingerprint' => self::keyFingerprint($primaryKey),
            'exported_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            throw new \RuntimeException('تعذر تجهيز بيانات حزمة مفتاح الاستعادة.');
        }

        $salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
        $opsLimit = SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE;
        $memLimit = SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE;

        $derivedKey = sodium_crypto_pwhash(
            SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES,
            $passphrase,
            $salt,
            $opsLimit,
            $memLimit,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13
        );
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $aad = 'uas-recovery-key-v1';
        $ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($payload, $aad, $nonce, $derivedKey);
        sodium_memzero($derivedKey);

        $bundle = [
            'format' => 'uas-recovery-key',
            'version' => 1,
            'kdf' => 'argon2id13',
            'ops_limit' => $opsLimit,
            'mem_limit' => $memLimit,
            'salt' => base64_encode($salt),
            'cipher' => self::CIPHER_NAME,
            'nonce' => base64_encode($nonce),
            'ciphertext' => base64_encode($ciphertext),
            'key_fingerprint' => self::keyFingerprint($primaryKey),
            'exported_at' => now()->toIso8601String(),
        ];

        $json = json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new \RuntimeException('تعذر تشفير حزمة مفتاح الاستعادة.');
        }

        return $json;
    }

    /**
     * فك تشفير حزمة مفتاح الاستعادة (.uas-key) والتحقق من بصمتها.
     *
     * @return array{app_key: string, previous_keys: list<string>, key_fingerprint: string, exported_at: ?string}
     */
    public static function importRecoveryKeyBundle(string $bundleJson, string $passphrase): array
    {
        $bundle = json_decode($bundleJson, true);
        if (! is_array($bundle) || ($bundle['format'] ?? null) !== 'uas-recovery-key' || (int) ($bundle['version'] ?? 0) !== 1) {
            throw new \RuntimeException('صيغة حزمة مفتاح الاستعادة غير صالحة.');
        }

        $salt = base64_decode((string) ($bundle['salt'] ?? ''), true);
        $nonce = base64_decode((string) ($bundle['nonce'] ?? ''), true);
        $ciphertext = base64_decode((string) ($bundle['ciphertext'] ?? ''), true);
        $opsLimit = (int) ($bundle['ops_limit'] ?? 0);
        $memLimit = (int) ($bundle['mem_limit'] ?? 0);

        if ($salt === false || strlen($salt) !== SODIUM_CRYPTO_PWHASH_SALTBYTES
            || $nonce === false || strlen($nonce) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
            || $ciphertext === false || $ciphertext === ''
            || $opsLimit < self::MIN_ARGON2_OPSLIMIT || $opsLimit > self::MAX_ARGON2_OPSLIMIT
            || $memLimit < self::MIN_ARGON2_MEMLIMIT || $memLimit > self::MAX_ARGON2_MEMLIMIT) {
            throw new \RuntimeException('بيانات حزمة مفتاح الاستعادة تالفة أو تتجاوز الحدود الأمنية المسموحة.');
        }

        $derivedKey = sodium_crypto_pwhash(
            SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES,
            $passphrase,
            $salt,
            $opsLimit,
            $memLimit,
            SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13
        );
        $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($ciphertext, 'uas-recovery-key-v1', $nonce, $derivedKey);
        sodium_memzero($derivedKey);

        if ($plaintext === false) {
            throw new \RuntimeException('كلمة المرور غير صحيحة أو أن حزمة مفتاح الاستعادة قد تم العبث بها.');
        }

        $payload = json_decode($plaintext, true);
        if (! is_array($payload) || empty($payload['app_key'])) {
            throw new \RuntimeException('محتوى حزمة مفتاح الاستعادة غير صالح.');
        }

        $appKey = (string) $payload['app_key'];
        $expectedFp = strtolower((string) ($bundle['key_fingerprint'] ?? $payload['key_fingerprint'] ?? ''));
        $actualFp = self::keyFingerprint($appKey);
        if ($expectedFp !== '' && ! hash_equals($expectedFp, $actualFp)) {
            throw new \RuntimeException('بصمة مفتاح الاستعادة غير متطابقة.');
        }

        return [
            'app_key' => $appKey,
            'previous_keys' => array_values(array_filter(array_map('strval', (array) ($payload['previous_keys'] ?? [])))),
            'key_fingerprint' => $actualFp,
            'exported_at' => isset($payload['exported_at']) ? (string) $payload['exported_at'] : null,
        ];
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
