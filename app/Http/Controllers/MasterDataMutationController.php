<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use App\Services\ReferenceCacheService;
use App\Services\ReferenceLookupService;
use App\Support\StaffConstants;
use Illuminate\Http\JsonResponse;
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
     * إنهاء أي عملية تعديل أو حذف مرجعية عبر تسجيل التدقيق وتحديث الذاكرة وإعادة التوجيه أو الرد الفوري.
     */
    protected function finishLookupMutation(
        string $tab,
        string $auditAction,
        string $table,
        ?string $entityId,
        ?array $old,
        ?array $new,
        string $message,
        bool $clearRefCache = false,
        array $extra = []
    ): JsonResponse|RedirectResponse {
        AuditLogService::log($auditAction, $table, $entityId, $old, $new);
        ReferenceCacheService::clearCache(true, $tab);
        StaffConstants::clearStatsCache();

        return $this->masterLiveSuccess($tab, $message, broadcast: false, extra: $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function masterLiveSuccess(
        string $tab,
        string $message,
        bool $broadcast = true,
        array $extra = []
    ): JsonResponse|RedirectResponse {
        if ($broadcast) {
            ReferenceCacheService::clearCache(true, $tab);
            StaffConstants::clearStatsCache();
        }

        if (request()->expectsJson()) {
            return response()->json(array_merge([
                'ok' => true,
                'tab' => $tab,
                'message' => $message,
            ], $extra));
        }

        return redirect()->route('master_data.index', ['tab' => $tab])->with('success', $message);
    }

    /**
     * @param  array<string, string|list<string>>|null  $errors
     */
    protected function masterLiveError(
        string $message,
        ?array $errors = null,
        int $status = 422
    ): JsonResponse|RedirectResponse {
        if (request()->expectsJson()) {
            return response()->json(array_filter([
                'ok' => false,
                'message' => $message,
                'errors' => $errors,
            ], static fn ($v) => $v !== null), $status);
        }

        $redirect = back()->withInput();

        return $errors !== null
            ? $redirect->withErrors($errors)
            : $redirect->with('error', $message);
    }

    /**
     * نمط موحد لتعطيل/تفعيل الوحدات التنظيمية (is_active) أو الحذف الآمن للكيانات المرجعية غير المرتبطة.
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
    ): JsonResponse|RedirectResponse {
        $this->authorizeSystemOwner();
        $record = $modelClass::findOrFail($id);
        $name = (string) $record->{$nameColumn};

        if ($table === 'organizational_units') {
            $oldActive = (bool) ($record->is_active ?? true);
            $targetActive = ! $oldActive;

            if (! $targetActive && $inUseCheck($record, $id)) {
                return $this->masterLiveError($inUseMessage);
            }

            $record->forceFill(['is_active' => $targetActive])->save();

            $old = ['name' => $name, 'is_active' => $oldActive];
            $new = ['name' => $name, 'is_active' => $targetActive];
            $defaultMsg = $targetActive
                ? 'تم إعادة تفعيل السجل (نشط = 1) بنجاح.'
                : 'تم تعطيل السجل (نشط = 0) بنجاح.';

            return $this->finishLookupMutation(
                $tab,
                $auditAction,
                $table,
                $logUuidColumn ? (string) $id : null,
                $old,
                $new,
                $targetActive ? $defaultMsg : ($successMessage ? str_replace('حذف', 'تعطيل', $successMessage) : $defaultMsg),
                $clearRefCache,
                ['is_active' => $targetActive]
            );
        }

        if ($inUseCheck($record, $id)) {
            return $this->masterLiveError($inUseMessage);
        }

        $old = ['name' => $name];
        if (! $logUuidColumn) {
            $old['id'] = $id;
        }
        $record->delete();

        return $this->finishLookupMutation(
            $tab,
            $auditAction,
            $table,
            $logUuidColumn ? (string) $id : null,
            $old,
            null,
            $successMessage ?? 'تم حذف السجل المرجعي بنجاح.',
            $clearRefCache
        );
    }
}
