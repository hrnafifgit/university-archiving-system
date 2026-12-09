<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * خدمة تطبيع وبحث النصوص العربية المتوافقة مع دالة uas_normalize_ar وفهارس pg_trgm.
 */
final class ArabicSearchService
{
    /**
     * تطبيع النص العربي بشكل مطابق تماماً لدالة uas_normalize_ar في PostgreSQL:
     * - تحويل الحروف اللاتينية إلى صغيرة
     * - إزالة التشكيل والمدّة (التطويل)
     * - توحيد الهمزات (أ إ آ ٱ -> ا) والتاء المربوطة (ة -> ه) والألف المقصورة (ى -> ي)
     * - تحويل الأرقام الهندية/العربية (٠-٩ -> 0-9) وتقليص الفراغات
     */
    public static function normalize(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $value = mb_strtolower($text, 'UTF-8');

        // إزالة التطويل والتشكيل وعلامات الضبط القرآنية/العربية (matching CHR(1600), 1611..1631, 1648)
        $value = preg_replace('/[\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', $value) ?? $value;

        $value = strtr($value, [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ٱ' => 'ا',
            'ة' => 'ه',
            'ى' => 'ي',
            '٠' => '0',
            '١' => '1',
            '٢' => '2',
            '٣' => '3',
            '٤' => '4',
            '٥' => '5',
            '٦' => '6',
            '٧' => '7',
            '٨' => '8',
            '٩' => '9',
        ]);

        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

        return $value;
    }

    /**
     * تقسيم مصطلح البحث المُطبَّع إلى كلمات مستقلة (بحد أقصى 6 كلمات لتفادي إرهاق الفهرس).
     *
     * @return list<string>
     */
    public static function tokens(?string $term): array
    {
        $normalized = self::normalize($term);
        if ($normalized === '') {
            return [];
        }

        $parts = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($parts, 0, 6);
    }

    /**
     * بناء نمط LIKE آمن مع تهريب الرموز الخاصة (%, _, \).
     */
    public static function likePattern(string $value): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);

        return '%'.$escaped.'%';
    }

    /**
     * إضافة شرط مطابقة عربية مطبعة (أو عادية غير حساسة لحالة الأحرف) عبر فهارس pg_trgm.
     */
    public static function whereNormalizedMatch(
        EloquentBuilder|QueryBuilder $query,
        string $column,
        string $term,
        bool $splitTokens = false,
        string $boolean = 'and'
    ): void {
        $tokens = $splitTokens ? self::tokens($term) : array_values(array_filter([self::normalize($term)], fn ($t) => $t !== ''));
        if (empty($tokens)) {
            return;
        }

        $isPgsql = DB::getDriverName() === 'pgsql';
        $method = $boolean === 'or' ? 'orWhere' : 'where';

        $query->{$method}(function ($sub) use ($column, $tokens, $isPgsql) {
            foreach ($tokens as $tok) {
                $pattern = self::likePattern($tok);
                if ($isPgsql) {
                    $sub->whereRaw("uas_normalize_ar({$column}) LIKE ?", [$pattern]);
                } else {
                    $sub->where($column, 'like', $pattern);
                }
            }
        });
    }

    /**
     * مطابقة حقول المعرفات/الأكواد (الرقم الوظيفي، الوطني، رقم القرار، التليفون) مع توحيد الأرقام الهندية.
     */
    public static function whereIdentifierMatch(
        EloquentBuilder|QueryBuilder $query,
        string $column,
        string $term,
        string $boolean = 'or'
    ): void {
        $normalizedDigits = strtr(trim($term), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        if ($normalizedDigits === '') {
            return;
        }

        $pattern = self::likePattern($normalizedDigits);
        $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $method = $boolean === 'or' ? 'orWhere' : 'where';

        $query->{$method}($column, $op, $pattern);
    }

    /**
     * إزالة الألقاب العلمية أو الوظيفية البادئة للاسم لتسهيل المطابقة مع أسماء الموظفين في القاعدة.
     */
    public static function stripPersonTitle(?string $term): string
    {
        $clean = trim((string) $term);
        if ($clean === '') {
            return '';
        }

        $stripped = preg_replace(
            '/^(?:أ\.?\s*د\.?|ا\.?\s*د\.?|الدكتور|الدكترور|دكتور|د\.|الأستاذ|الاستاذ|أستاذ|استاذ|أ\.|ا\.|المهندس|مهندس|م\.|الموظف|الموظفة)\s+/u',
            '',
            $clean
        ) ?? $clean;

        return trim($stripped) !== '' ? trim($stripped) : $clean;
    }
}
