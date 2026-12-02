<?php

namespace App\Http\Controllers;

use App\Jobs\ScanOperationalAlertsJob;
use App\Models\AppUser;
use App\Services\OperationalAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    public function __construct(
        private readonly OperationalAlertService $alertService
    ) {}

    /**
     * إرجاع ملخص التنبيهات التشغيلية المخزنة مؤقتاً للمستخدم الحالي بشكل غير متزامن.
     */
    public function summary(Request $request): JsonResponse
    {
        $user = AppUser::current($request);
        if (! $user) {
            return response()->json(['message' => 'غير مصرح لك بعرض التنبيهات.'], 403);
        }

        return response()->json($this->alertService->alertsForUser($user));
    }

    /**
     * تحديث وفحص التنبيهات التشغيلية فوراً
     */
    public function scan(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user || $user->isSelfOnly() || ! $user->hasPermission('dashboard.view')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'غير مصرح لك بتشغيل فحص التنبيهات العام.'], 403);
            }

            abort(403, 'غير مصرح لك بتشغيل فحص التنبيهات العام.');
        }

        if ($request->boolean('async')) {
            ScanOperationalAlertsJob::dispatch();
        } else {
            $this->alertService->scanAndCache(true);
        }

        if ($request->expectsJson()) {
            return response()->json($this->alertService->alertsForUser($user));
        }

        return back()->with('success', 'تم تحديث فحص التنبيهات التشغيلية.');
    }

    /**
     * إخفاء تنبيه محدد أو كافة التنبيهات الحالية للمستخدم
     */
    public function dismiss(Request $request)
    {
        $request->validate([
            'alert_key' => 'required|string|max:160',
        ]);

        $user = AppUser::current($request);
        if (! $user) {
            abort(403);
        }

        $this->alertService->dismissForUser($user, (string) $request->input('alert_key'));

        if ($request->expectsJson()) {
            return response()->json($this->alertService->alertsForUser($user));
        }

        return back();
    }

    /**
     * استعادة عرض التنبيهات المخفية للمستخدم
     */
    public function reset(Request $request)
    {
        $user = AppUser::current($request);
        if (! $user) {
            abort(403);
        }

        $this->alertService->resetDismissedForUser($user);

        if ($request->expectsJson()) {
            return response()->json($this->alertService->alertsForUser($user));
        }

        return back()->with('success', 'تمت استعادة كافة التنبيهات المتاحة.');
    }
}
