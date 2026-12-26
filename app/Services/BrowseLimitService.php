<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class BrowseLimitService
{
    /**
     * أُزيل سقف الـ 100 سجل بناءً على طلب المستخدم — القيمة 0 تعني تصفح كامل البيانات بدون حصر.
     */
    public const MAX_BROWSE_RECORDS = 0;

    /**
     * الحجم الافتراضي الموحّد للتحميل التدريجي عبر جميع القوائم والجداول (10 عناصر لكل دفعة).
     */
    public const DEFAULT_PER_PAGE = 10;

    /**
     * ترقيم نتائج الاستعلام بدون أي سقف أقصى لعدد السجلات المسموح بتصفحها.
     *
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     actualTotal: int,
     *     loadedCount: int,
     *     hasMore: bool,
     *     capReached: bool,
     *     cap: ?int,
     *     startIndex: int
     * }
     */
    public static function paginate(
        EloquentBuilder|QueryBuilder $query,
        Request $request,
        int $perPage,
        string $pageName = 'page',
        ?int $cap = null
    ): array {
        $perPage = max(1, $perPage);
        $requestedPage = max(1, (int) $request->input($pageName, 1));

        $countQuery = clone $query;
        $actualTotal = $countQuery instanceof EloquentBuilder
            ? (int) $countQuery->toBase()->getCountForPagination()
            : (int) $countQuery->getCountForPagination();

        $offset = ($requestedPage - 1) * $perPage;
        $items = $offset >= $actualTotal
            ? collect()
            : (clone $query)->offset($offset)->limit($perPage)->get();

        $paginator = new LengthAwarePaginator(
            $items,
            $actualTotal,
            $perPage,
            $requestedPage,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
            ]
        );
        $paginator->appends($request->except([$pageName, 'ajax']));

        $loadedCount = min($actualTotal, $offset + $items->count());
        $hasMore = ($offset + $items->count()) < $actualTotal;

        return [
            'paginator' => $paginator,
            'actualTotal' => $actualTotal,
            'loadedCount' => $loadedCount,
            'hasMore' => $hasMore,
            'capReached' => false,
            'cap' => null,
            'startIndex' => $offset,
        ];
    }

    /**
     * ترقيم تدريجي بحجم دفعة أولى مختلف عن دفعات التمرير التالية (مثلاً 30 ثم 20 لكل سكرول).
     *
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     actualTotal: int,
     *     loadedCount: int,
     *     hasMore: bool,
     *     capReached: bool,
     *     cap: ?int,
     *     startIndex: int
     * }
     */
    public static function paginateBatch(
        EloquentBuilder|QueryBuilder $query,
        Request $request,
        int $initialPerPage,
        int $perPage,
        string $pageName = 'page'
    ): array {
        $initialPerPage = max(1, $initialPerPage);
        $perPage = max(1, $perPage);
        $requestedPage = max(1, (int) $request->input($pageName, 1));

        $countQuery = clone $query;
        $actualTotal = $countQuery instanceof EloquentBuilder
            ? (int) $countQuery->toBase()->getCountForPagination()
            : (int) $countQuery->getCountForPagination();

        $limit = $requestedPage === 1 ? $initialPerPage : $perPage;
        $offset = $requestedPage === 1 ? 0 : $initialPerPage + (($requestedPage - 2) * $perPage);

        $items = $offset >= $actualTotal
            ? collect()
            : (clone $query)->offset($offset)->limit($limit)->get();

        $paginator = new LengthAwarePaginator(
            $items,
            $actualTotal,
            $limit,
            $requestedPage,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
            ]
        );
        $paginator->appends($request->except([$pageName, 'ajax']));

        $loadedCount = min($actualTotal, $offset + $items->count());
        $hasMore = ($offset + $items->count()) < $actualTotal;

        return [
            'paginator' => $paginator,
            'actualTotal' => $actualTotal,
            'loadedCount' => $loadedCount,
            'hasMore' => $hasMore,
            'capReached' => false,
            'cap' => null,
            'startIndex' => $offset,
        ];
    }

    /**
     * حساب حدود الإزاحة والكمية لاستعلامات الشجرة بدون أي سقف أقصى.
     *
     * @return array{skip: bool, offset: int, limit: int, capReached: bool, cap: ?int}
     */
    public static function clampOffsetLimit(int $offset, int $limit, ?int $cap = null): array
    {
        return [
            'skip' => false,
            'offset' => max(0, $offset),
            'limit' => max(1, $limit),
            'capReached' => false,
            'cap' => null,
        ];
    }

    public static function capNoticeMessage(int $actualTotal, ?int $cap = null): string
    {
        return '';
    }

    /**
     * بناء الحقول القياسية المضافة إلى استجابات JSON الخاصة بالتمرير اللانهائي.
     *
     * @param  array{paginator: LengthAwarePaginator, actualTotal: int, loadedCount: int, hasMore: bool, capReached: bool, cap: ?int, startIndex: int}  $paged
     * @return array<string, mixed>
     */
    public static function jsonPaginationMeta(array $paged): array
    {
        return [
            'nextPage' => $paged['paginator']->currentPage() + 1,
            'hasMore' => $paged['hasMore'],
            'loadedCount' => $paged['loadedCount'],
            'total' => $paged['actualTotal'],
            'totalCount' => $paged['actualTotal'],
            'browseCap' => null,
            'browseCapReached' => false,
            'browseCapMessage' => null,
        ];
    }
}
