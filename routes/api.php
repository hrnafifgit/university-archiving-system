<?php

use App\Http\Controllers\Api\V1\ApiAuthController;
use App\Http\Controllers\Api\V1\ApiChangeRequestController;
use App\Http\Controllers\Api\V1\ApiDecisionController;
use App\Http\Controllers\Api\V1\ApiDocumentController;
use App\Http\Controllers\Api\V1\ApiEmployeeController;
use App\Http\Controllers\Api\V1\ApiStatsController;
use App\Http\Controllers\Api\V1\OpenApiController;
use App\Http\Middleware\EnsureApiBearerToken;
use App\Http\Middleware\EnsureApiHasPermission;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — University Archiving System v1
|--------------------------------------------------------------------------
|
| ترقيم الإصدار: api/v1/...
| المصادقة: Bearer Token عبر جدول api_tokens
| الاستجابة: JSON دائماً
|
*/

// ─── مسارات مفتوحة (لا تستلزم Bearer) ─────────────────────────────────────
Route::prefix('v1')->group(function () {
    Route::post('/auth/token', [ApiAuthController::class, 'createToken'])->middleware('throttle:api-token');

    Route::get('/ping', fn () => response()->json([
        'success' => true,
        'service' => 'UAS API',
        'version' => 'v1',
        'server_time' => now()->toIso8601String(),
    ]));
    Route::get('/openapi.json', OpenApiController::class)->name('api.v1.openapi');
});

// ─── مسارات محمية (تستلزم Bearer Token) ────────────────────────────────────
Route::prefix('v1')
    ->middleware([EnsureApiBearerToken::class, 'throttle:api'])
    ->group(function () {

        // ── المصادقة وإدارة الرموز ──────────────────────────────────────
        Route::get('/me', [ApiAuthController::class, 'me']);
        Route::get('/auth/tokens', [ApiAuthController::class, 'listTokens']);
        Route::delete('/auth/token', [ApiAuthController::class, 'revokeToken']);
        Route::delete('/auth/tokens/{tokenId}', [ApiAuthController::class, 'revokeTokenById']);

        // ── الكادر الوظيفي (مقيد بنطاق المستخدم عبر Employee::visibleTo) ─
        Route::get('/employees', [ApiEmployeeController::class, 'index']);
        Route::get('/employees/search', [ApiEmployeeController::class, 'search']);
        Route::get('/employees/{id}', [ApiEmployeeController::class, 'show']);
        Route::get('/employees/{id}/documents', [ApiEmployeeController::class, 'documents']);
        Route::get('/employees/{id}/contracts', [ApiEmployeeController::class, 'contracts']);
        Route::post('/employees/{id}/contracts', [ApiEmployeeController::class, 'storeContract'])
            ->middleware([EnsureApiHasPermission::class.':manage_employees']);

        // ── الوثائق والأرشيف (مسار versions/{versionId} قبل /{documentId}/versions) ─
        Route::get('/documents', [ApiDocumentController::class, 'index']);
        Route::post('/documents', [ApiDocumentController::class, 'store'])
            ->middleware([EnsureApiHasPermission::class.':manage_archive']);
        Route::get('/documents/versions/{versionId}', [ApiDocumentController::class, 'versionInfo']);
        Route::get('/documents/versions/{versionId}/download', [ApiDocumentController::class, 'download']);
        Route::get('/documents/{documentId}/versions', [ApiDocumentController::class, 'versions']);
        Route::post('/documents/{documentId}/versions', [ApiDocumentController::class, 'storeVersion'])
            ->middleware([EnsureApiHasPermission::class.':manage_archive']);

        // ── الإحصاءات والتقارير (تستلزم view_reports) ───────────────────
        Route::middleware([EnsureApiHasPermission::class.':view_reports'])->group(function () {
            Route::get('/stats/dashboard', [ApiStatsController::class, 'dashboard']);
            Route::get('/stats/staff-by-unit', [ApiStatsController::class, 'staffByUnit']);
            Route::get('/stats/staff-by-type', [ApiStatsController::class, 'staffByType']);
            Route::get('/stats/staff-by-rank', [ApiStatsController::class, 'staffByRank']);
            Route::get('/stats/matrices/{matrix}', [ApiStatsController::class, 'matrix']);
        });

        // ── القرارات الإدارية (تستلزم manage_decisions) ──────────────────
        Route::middleware([EnsureApiHasPermission::class.':manage_decisions'])->group(function () {
            Route::get('/decisions', [ApiDecisionController::class, 'index']);
            Route::post('/decisions', [ApiDecisionController::class, 'store']);
            Route::get('/decisions/{id}', [ApiDecisionController::class, 'show']);
        });

        // ── طلبات التعديل وسير العمل ─────────────────────────────────────
        Route::get('/change-requests', [ApiChangeRequestController::class, 'index']);
        Route::post('/change-requests', [ApiChangeRequestController::class, 'store'])
            ->middleware([EnsureApiHasPermission::class.':manage_change_requests']);
        Route::post('/change-requests/{id}/process', [ApiChangeRequestController::class, 'process'])
            ->middleware([EnsureApiHasPermission::class.':approve_change_requests']);
    });

// ─── JSON 404 موحد لأي مسار غير موجود تحت /api/* ────────────────────────────
Route::any('/{any}', fn () => response()->json([
    'success' => false,
    'message' => 'نقطة النهاية غير موجودة. راجع توثيق API v1.',
    'docs' => url('/api/v1/ping'),
], 404))->where('any', '.*');
