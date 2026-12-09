<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use App\Services\ReferenceCacheService;
use App\Services\ReferenceLookupService;
use App\Support\StaffConstants;
use Illuminate\Http\RedirectResponse;

abstract class MasterDataMutationController extends Controller
{
    public function __construct(protected readonly ReferenceLookupService $lookups) {}

    public function callAction($method, $parameters)
    {
        $user = $this->currentUser();
        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'تعديل البيانات المرجعية والهيكل التنظيمي محصور بمدير النظام فقط.');
        }

        if (str_starts_with($method, 'destroy')) {
            $this->authorizeSystemOwner();
        }

        return $this->{$method}(...array_values($parameters));
    }

    /**
     * إنهاء أي عملية تعديل أو حذف مرجعية عبر تسجيل التدقيق وتحديث الذاكرة وإعادة التوجيه.
     */
    protected function finishLookupMutation(
        string $tab,
        string $auditAction,
        string $table,
        ?string $entityId,
        ?array $old,
        ?array $new,
        string $message,
        bool $clearRefCache = false
    ): RedirectResponse {
        AuditLogService::log($auditAction, $table, $entityId, $old, $new);
        if ($clearRefCache) {
            ReferenceCacheService::clearCache();
        }
        StaffConstants::clearStatsCache();

        return redirect()->route('master_data.index', ['tab' => $tab])->with('success', $message);
    }

    /**
     * نمط موحد لحذف أي كيان مرجعي مع فحص الارتباطات قبل الحذف.
     */
    protected function destroyLookupRecord(
        string $modelClass,
        mixed $id,
        callable $inUseCheck,
        string $inUseMessage,
        string $nameColumn,
        string $tab,
        string $auditAction,
        string $table,
        bool $logUuidColumn = true,
        bool $clearRefCache = false,
        ?string $successMessage = null
    ): RedirectResponse {
        $this->authorizeSystemOwner();
        $record = $modelClass::findOrFail($id);
        if ($inUseCheck($record, $id)) {
            return back()->with('error', $inUseMessage);
        }

        $name = (string) $record->{$nameColumn};
        $record->delete();

        $old = $logUuidColumn ? ['name' => $name] : ['name' => $name, 'id' => $id];

        return $this->finishLookupMutation(
            $tab,
            $auditAction,
            $table,
            $logUuidColumn ? (string) $id : null,
            $old,
            null,
            $successMessage ?? 'تم حذف السجل بنجاح.',
            $clearRefCache
        );
    }
}
