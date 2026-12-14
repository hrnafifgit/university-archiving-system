<?php

use App\Http\Controllers\Api\Internal\AiArchiveAndExportBridgeController;
use App\Http\Controllers\Api\Internal\AiDataBridgeController;
use App\Http\Controllers\Api\Internal\AiDecisionBridgeController;
use App\Http\Controllers\Api\Internal\AiExtendedBridgeController;
use App\Http\Middleware\EnsureAiInternalSecret;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Internal AI Bridge Routes — University Archiving System
|--------------------------------------------------------------------------
|
| جسر البيانات الداخلي لخدمة الذكاء الاصطناعي فقط (قراءة فقط + RBAC).
|
*/

// ─── جسر البيانات الداخلي لخدمة الذكاء الاصطناعي (قراءة فقط + RBAC) ───────
Route::prefix('internal/ai')
    ->middleware([EnsureAiInternalSecret::class, 'throttle:ai-internal'])
    ->group(function () {
        Route::get('/summary', [AiDataBridgeController::class, 'summary']);
        Route::get('/charts/staff-by-unit', [AiDataBridgeController::class, 'staffByUnitChart']);
        Route::get('/charts/qualifications-ranks', [AiDataBridgeController::class, 'qualificationsAndRanksChart']);
        Route::get('/charts/countries-universities', [AiExtendedBridgeController::class, 'countriesAndUniversitiesChart']);
        Route::get('/charts/hiring-timeline', [AiExtendedBridgeController::class, 'hiringTimeline']);
        Route::get('/charts/unit-composition', [AiExtendedBridgeController::class, 'unitCompositionStacked']);
        Route::get('/charts/contract-wages', [AiExtendedBridgeController::class, 'contractWages']);
        Route::get('/analytics/diagnostic', [AiExtendedBridgeController::class, 'executiveDiagnostic']);
        Route::get('/analytics/cross-tab', [AiExtendedBridgeController::class, 'crossTab']);
        Route::get('/experts/match', [AiExtendedBridgeController::class, 'expertMatch']);
        Route::get('/reports/matrix', [AiExtendedBridgeController::class, 'officialMatrix']);
        Route::get('/forecast/retirement', [AiDataBridgeController::class, 'ageAndRetirementForecast']);
        Route::get('/forecast/simulate', [AiExtendedBridgeController::class, 'simulateRetirement']);
        Route::get('/forecast/gaps', [AiExtendedBridgeController::class, 'departmentStaffingGaps']);
        Route::get('/forecast/promotions', [AiExtendedBridgeController::class, 'promotionEligibility']);
        Route::get('/forecast/service-retirees', [AiArchiveAndExportBridgeController::class, 'serviceRetirees']);
        Route::get('/employees/search', [AiDataBridgeController::class, 'searchEmployees']);
        Route::get('/employees/profile', [AiDataBridgeController::class, 'employeeProfile']);
        Route::get('/employees/documents', [AiDataBridgeController::class, 'employeeDocuments']);
        Route::get('/employees/timeline', [AiExtendedBridgeController::class, 'employeeTimeline']);
        Route::get('/employees/successors', [AiExtendedBridgeController::class, 'successors']);
        Route::get('/employees/compare', [AiExtendedBridgeController::class, 'compareUnits']);
        Route::get('/decisions/search', [AiExtendedBridgeController::class, 'searchDecisions']);
        Route::get('/decisions/expiring', [AiExtendedBridgeController::class, 'expiringContractsAndDecisions']);
        Route::get('/archive/completeness', [AiExtendedBridgeController::class, 'archiveCompleteness']);
        Route::get('/archive/documents/search', [AiArchiveAndExportBridgeController::class, 'searchDocuments']);
        Route::get('/archive/document-link', [AiArchiveAndExportBridgeController::class, 'documentLink']);
        Route::get('/archive/document', [AiArchiveAndExportBridgeController::class, 'downloadDocumentBytes']);
        Route::get('/decisions/leaves', [AiArchiveAndExportBridgeController::class, 'leavesAndSecondments']);
        Route::post('/reports/export-link', [AiArchiveAndExportBridgeController::class, 'exportReportLink']);
        Route::post('/reports/export-table', [AiArchiveAndExportBridgeController::class, 'exportTableCsv']);
        Route::get('/quality/scan', [AiExtendedBridgeController::class, 'scanDataQuality']);
        Route::get('/quality/naming', [AiExtendedBridgeController::class, 'findInconsistentNaming']);
        Route::get('/change-requests/pending', [AiExtendedBridgeController::class, 'pendingChangeRequests']);
        Route::get('/audit/summary', [AiExtendedBridgeController::class, 'auditSummary']);
        Route::get('/decisions-support/committee', [AiDecisionBridgeController::class, 'committee']);
        Route::get('/decisions-support/unit-scorecard', [AiDecisionBridgeController::class, 'unitScorecard']);
        Route::get('/decisions-support/recruitment-priorities', [AiDecisionBridgeController::class, 'recruitmentPriorities']);
        Route::get('/decisions-support/impact-simulator', [AiDecisionBridgeController::class, 'impactSimulator']);
        Route::get('/decisions-support/employee-evaluation', [AiDecisionBridgeController::class, 'employeeEvaluation']);
        Route::get('/units', [AiDataBridgeController::class, 'units']);
        Route::get('/alerts', [AiDataBridgeController::class, 'alerts']);
    });
