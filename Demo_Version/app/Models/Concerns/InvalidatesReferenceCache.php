<?php

namespace App\Models\Concerns;

use App\Services\ReferenceCacheService;

/**
 * يُبطِل الذاكرة المؤقتة للمراجع تلقائياً عند إنشاء/تعديل/حذف أي كيان مرجعي.
 */
trait InvalidatesReferenceCache
{
    protected static function bootInvalidatesReferenceCache(): void
    {
        static::saved(fn () => ReferenceCacheService::clearCache());
        static::deleted(fn () => ReferenceCacheService::clearCache());
    }
}
