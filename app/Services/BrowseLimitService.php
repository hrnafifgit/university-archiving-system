<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class BrowseLimitService
{
    public const MAX_BROWSE_RECORDS = 100;

    /**
     * ترقيم نتائج الاستعلام مع سقف أقصى صارم لعدد السجلات المسموح بتصفحها (100 سجل).
     *
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     actualTotal: int,
     *     loadedCount: int,
     *     hasMore: bool,
     *     capReached: bool,
     *     cap: int,
     *     startIndex: int
     * }
     */
    public static function paginate(
        EloquentBuilder|QueryBuilder $query,
        Request $request,
        int $perPage,
        string $pageName = 'page',
        int $cap = self::MAX_BROWSE_RECORDS
    ): array {
        $perPage = max(1, $perPage);
        $cap = max($perPage, $cap);
        $requestedPage = max(1, (int) $request->input($pageName, 1));
        $maxPage = (int) ceil($cap / $perPage);

        $countQuery = clone $query;
        $actualTotal = $countQuery instanceof EloquentBuilder
            ? (int) $countQuery->toBase()->getCountForPagination()
            : (int) $countQuery->getCountForPagination();

        $effectiveTotal = min($actualTotal, $cap);
        $offset = ($requestedPage - 1) * $perPage;
        $remaining = max(0, $cap - $offset);

        if ($requestedPage > $maxPage || $remaining === 0) {
            $items = collect();
        } else {
            $take = min($perPage, $remaining);
            $items = (clone $query)->offset($offset)->limit($take)->get();
        }

        $paginator = new LengthAwarePaginator(
            $items,
            $effectiveTotal,
            $perPage,
            $requestedPage,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
            ]
        );
        $paginator->appends($request->except([$pageName, 'ajax']));

        $loadedCount = min($effectiveTotal, $offset + $items->count());
        $hasMore = $requestedPage < $maxPage && ($offset + $items->count()) < $effectiveTotal;
        $capReached = $actualTotal > $cap && (! $hasMore || $requestedPage >= $maxPage);

        return [
            'paginator' => $paginator,
            'actualTotal' => $actualTotal,
            'loadedCount' => $loadedCount,
            'hasMore' => $hasMore,
            'capReached' => $capReached,
            'cap' => $cap,
            'startIndex' => $offset,
        ];
    }

    /**
     * حساب حدود الإزاحة والكمية لاستعلامات الشجرة المعتمدة على offset/limit.
     *
     * @return array{skip: bool, offset: int, limit: int, capReached: bool, cap: int}
     */
    public static function clampOffsetLimit(int $offset, int $limit, int $cap = self::MAX_BROWSE_RECORDS): array
    {
        $offset = max(0, $offset);
        $limit = max(1, $limit);

        if ($offset >= $cap) {
            return [
                'skip' => true,
                'offset' => $cap,
                'limit' => 0,
                'capReached' => true,
                'cap' => $cap,
            ];
        }

        $remaining = $cap - $offset;

        return [
            'skip' => false,
            'offset' => $offset,
            'limit' => min($limit, $remaining),
            'capReached' => false,
            'cap' => $cap,
        ];
    }

    public static function capNoticeMessage(int $actualTotal, int $cap = self::MAX_BROWSE_RECORDS): string
    {
        return "عرض أول {$cap} من ".number_format($actualTotal).' سجل — يرجى استخدام صندوق البحث من أجل البحث عن المطلوب';
    }

    /**
     * بناء الحقول القياسية المضافة إلى استجابات JSON الخاصة بالتمرير اللانهائي.
     *
     * @param  array{paginator: LengthAwarePaginator, actualTotal: int, loadedCount: int, hasMore: bool, capReached: bool, cap: int, startIndex: int}  $paged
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
            'browseCap' => $paged['cap'],
            'browseCapReached' => $paged['capReached'],
            'browseCapMessage' => $paged['capReached']
                ? self::capNoticeMessage($paged['actualTotal'], $paged['cap'])
                : null,
        ];
    }
}
