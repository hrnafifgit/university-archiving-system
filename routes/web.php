<?php

use App\Http\Controllers\AcademicReferenceController;
use App\Http\Controllers\AccountSecurityController;
use App\Http\Controllers\ActivityNotificationController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\ArchiveReferenceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupMaintenanceController;
use App\Http\Controllers\ChangeRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\EmployeeAssignmentController;
use App\Http\Controllers\EmployeeCareerRecordController;
use App\Http\Controllers\EmployeeContractController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmployeeEvaluationController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\MasterDataController;
use App\Http\Controllers\OrganizationalUnitController;
use App\Http\Controllers\PersonnelReferenceController;
use App\Http\Controllers\QuickAddController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleManagementController;
use App\Http\Controllers\SystemHealthController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureAiInternalSecret;
use App\Http\Middleware\EnsureDesktopAuthenticated;
use App\Http\Middleware\EnsureHasPermission;
use App\Models\AppUser;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/ai-system/identity', function (Request $request) {
    abort_unless((bool) config('services.ai_system.enabled', true), 404);
    /** @var AppUser|null $user */
    $user = $request->attributes->get('ai_user');
    $queryUserId = trim((string) $request->query('user_id', ''));
    abort_unless(
        $user instanceof AppUser
            && $queryUserId !== ''
            && hash_equals((string) $user->user_id, $queryUserId),
        403,
        'AI user identifier mismatch.',
    );

    return response()->json([
        'user_id' => (string) $user->user_id,
        'employee_id' => $user->employee_id ? (string) $user->employee_id : null,
        'username' => (string) $user->username,
        'display_name' => (string) $user->display_name,
        'is_super_admin' => $user->isSuperAdmin(),
        'is_university_scoped' => $user->isUniversityScoped(),
        'scope_level' => $user->resolveAnchoredScopeLevel(),
        'scope_unit_id' => $user->scope_unit_id ? (string) $user->scope_unit_id : null,
        'data_domain' => (string) ($user->data_domain ?? 'all'),
        'allowed_staff_types' => array_values($user->effectiveStaffTypes()),
        'permissions' => $user->isSuperAdmin() ? ['*'] : array_values($user->effectivePermissions()),
    ]);
})->withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    ValidateCsrfToken::class,
    PreventRequestForgery::class,
])->middleware([EnsureAiInternalSecret::class, 'throttle:ai-internal'])->name('ai.system.identity');

// مسارات المصادقة وتسجيل الدخول وإنشاء الحساب مع حماية Throttling
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.post');
Route::post('/login/quick-role', [AuthController::class, 'quickLogin'])->middleware('throttle:login')->name('login.quick_role');
Route::get('/login/pending/{token}', [AuthController::class, 'showPendingApproval'])->middleware('throttle:30,1')->name('login.pending');
Route::get('/login/pending/{token}/status', [AuthController::class, 'checkPendingApprovalStatus'])->middleware('throttle:60,1')->name('login.pending.status');
Route::post('/login/pending/{token}/cancel', [AuthController::class, 'cancelPendingApproval'])->middleware('throttle:20,1')->name('login.pending.cancel');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// كافة مسارات النظام محمية بواسطة جلسة المصادقة المباشرة
Route::middleware([EnsureDesktopAuthenticated::class])->group(function () {
    Route::get('/login/approval/pending', [AuthController::class, 'pendingLoginApproval'])->name('login.approval.pending');
    Route::post('/login/approval/respond', [AuthController::class, 'respondToLoginApproval'])->name('login.approval.respond');

    Route::get('/ai-system', function (Request $request) {
        abort_unless((bool) config('services.ai_system.enabled', true), 404);
        $user = AppUser::current($request);
        abort_unless($user && $user->hasPermission('ai_assistant.view'), 403);

        $aiSystemUrl = trim((string) config('services.ai_system.url', ''));
        $secret = (string) config('services.ai_system.sso_secret', '');
        if ($aiSystemUrl === '') {
            return response(
                'The external AI service URL is not configured yet. Please contact an administrator.',
                503,
            )->header('Content-Type', 'text/plain; charset=UTF-8');
        }
        abort_if(
            $secret === '',
            503,
            'AI system authentication is not configured yet. Please contact an administrator.',
        );

        $urlParts = parse_url($aiSystemUrl);
        abort_unless(
            filter_var($aiSystemUrl, FILTER_VALIDATE_URL) !== false
                && is_array($urlParts)
                && in_array(strtolower((string) ($urlParts['scheme'] ?? '')), ['http', 'https'], true)
                && in_array((string) ($urlParts['path'] ?? ''), ['', '/'], true)
                && ! isset($urlParts['query'], $urlParts['fragment']),
            503,
            'AI_SYSTEM_URL must be configured as an HTTP(S) base URL without a path or query.',
        );

        abort_unless(
            ! app()->environment('production') || strtolower((string) ($urlParts['scheme'] ?? '')) === 'https',
            503,
            'AI_SYSTEM_URL must use HTTPS in production.',
        );

        $resolvedBaseUrl = rtrim($aiSystemUrl, '/');
        $configuredHost = strtolower((string) ($urlParts['host'] ?? ''));
        $requestHost = $request->getHost();
        if (
            ! app()->environment('production')
            && in_array($configuredHost, ['127.0.0.1', 'localhost', '::1', '0.0.0.0'], true)
            && $requestHost !== ''
            && ! in_array(strtolower($requestHost), ['127.0.0.1', 'localhost', '::1'], true)
        ) {
            $scheme = strtolower((string) ($urlParts['scheme'] ?? 'http'));
            $portPart = isset($urlParts['port']) ? ':'.(int) $urlParts['port'] : '';
            $hostPart = str_contains($requestHost, ':') ? "[{$requestHost}]" : $requestHost;
            $resolvedBaseUrl = "{$scheme}://{$hostPart}{$portPart}";
        }

        $userId = (string) $user->user_id;
        $expires = time() + 90;
        $nonce = bin2hex(random_bytes(16));
        $signature = hash_hmac('sha256', $userId.'|'.$expires.'|'.$nonce.'|/handoff', $secret);
        $handoffUrl = $resolvedBaseUrl.'/handoff?'.http_build_query([
            'user_id' => $userId,
            'expires' => $expires,
            'nonce' => $nonce,
            'signature' => $signature,
        ]);

        return redirect()->away($handoffUrl);
    })->name('ai.system.redirect');

    Route::get('/erd-diagram', function (Request $request) {
        $user = AppUser::current($request);
        abort_unless($user && $user->isSuperAdmin(), 403, 'عرض مخطط قاعدة البيانات محصور بمدير النظام فقط.');

        $path = base_path('docs/erd_chen_synced.html');
        abort_unless(is_file($path), 404);

        $html = (string) file_get_contents($path);
        $nonce = htmlspecialchars((string) $request->attributes->get('csp_nonce', ''), ENT_QUOTES, 'UTF-8');
        $html = str_replace('<script>', '<script nonce="'.$nonce.'">', $html);

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    })->name('erd.diagram');

    // لوحة العمليات المركزية
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/live-data', [DashboardController::class, 'liveData'])->middleware('throttle:browse-search')->name('dashboard.live_data');
    Route::get('/dashboard/live-audit-stats', [DashboardController::class, 'liveAuditStats'])->middleware('throttle:browse-search')->name('dashboard.live_audit_stats');
    Route::get('/search/global', GlobalSearchController::class)->middleware('throttle:browse-search')->name('search.global');

    // بوابة الحساب الذاتي والأمان والملف الشخصي للموظف
    Route::get('/my-profile', [EmployeeController::class, 'myProfile'])->name('profile.self');
    Route::get('/account', [AccountSecurityController::class, 'show'])->name('account.show');
    Route::post('/account/password', [AccountSecurityController::class, 'updatePassword'])->middleware('throttle:account-security')->name('account.password.update');

    // دليل وسجلات الكادر (CRUD)
    Route::get('/employees', [EmployeeController::class, 'index'])->middleware([EnsureHasPermission::class.':employees.view', 'throttle:browse-search'])->name('employees.index');
    Route::post('/employees/bulk-status', [EmployeeController::class, 'bulkStatus'])->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.bulk_status');
    Route::get('/employees/search', [EmployeeController::class, 'search'])->middleware([EnsureHasPermission::class.':employees.view|employees.create|decisions.create|decisions.update|archive.create', 'throttle:browse-search'])->name('employees.search');
    Route::get('/employees/check-duplicate', [EmployeeController::class, 'checkDuplicate'])->middleware([EnsureHasPermission::class.':employees.create|employees.update', 'throttle:browse-search'])->name('employees.check_duplicate');
    Route::get('/employees/create', [EmployeeController::class, 'create'])->middleware(EnsureHasPermission::class.':employees.create')->name('employees.create');
    Route::post('/employees/ocr-extract', [EmployeeController::class, 'extractFromDocument'])->middleware([EnsureHasPermission::class.':employees.create', 'throttle:heavy-export'])->name('employees.ocr_extract');
    Route::post('/employees', [EmployeeController::class, 'store'])->middleware(EnsureHasPermission::class.':employees.create')->name('employees.store');
    Route::get('/employees/{id}', [EmployeeController::class, 'show'])->whereUuid('id')->name('employees.show');
    Route::get('/employees/{id}/id-card', [EmployeeController::class, 'idCard'])->whereUuid('id')->name('employees.id_card');
    Route::get('/employees/{id}/edit', [EmployeeController::class, 'edit'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.update')->name('employees.edit');
    Route::put('/employees/{id}', [EmployeeController::class, 'update'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.update')->name('employees.update');
    Route::get('/employees/{id}/live-sections', [EmployeeController::class, 'liveSections'])->whereUuid('id')->name('employees.live_sections');
    Route::post('/employees/{id}/restore', [EmployeeController::class, 'restore'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.restore');
    Route::post('/employees/{id}/toggle-active', [EmployeeController::class, 'toggleActive'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.toggle_active');
    Route::delete('/employees/{id}', [EmployeeController::class, 'destroy'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.destroy');

    // عقود المتعاقدين (contractor_contracts 1:N + طباعة نموذج العقد PDF)
    Route::post('/employees/{id}/contracts', [EmployeeContractController::class, 'storeContract'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.create')->name('employees.contracts.store');
    Route::put('/employees/{id}/contracts/{contractId}', [EmployeeContractController::class, 'updateContract'])->whereUuid(['id', 'contractId'])->middleware(EnsureHasPermission::class.':employees.update')->name('employees.contracts.update');
    Route::delete('/employees/{id}/contracts/{contractId}', [EmployeeContractController::class, 'deleteContract'])->whereUuid(['id', 'contractId'])->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.contracts.destroy');
    Route::get('/employees/{id}/contracts/{contractId}/print', [EmployeeContractController::class, 'printContract'])->whereUuid(['id', 'contractId'])->name('employees.contracts.print');

    // علاقة يعمل_في التاريخية (تنقلات الوحدات التنظيمية)
    Route::post('/employees/{id}/units', [EmployeeAssignmentController::class, 'storeUnitAssignment'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.create')->name('employees.units.store');
    Route::put('/employees/{id}/units/{assignmentId}', [EmployeeAssignmentController::class, 'updateUnitAssignment'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.update')->name('employees.units.update');
    Route::delete('/employees/{id}/units/{assignmentId}', [EmployeeAssignmentController::class, 'deleteUnitAssignment'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.units.destroy');

    // علاقة يتدرج_برتبة التاريخية (تدرج الرتب العلمية للأكاديمي)
    Route::post('/employees/{id}/ranks', [EmployeeCareerRecordController::class, 'storeRankHistory'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.create')->name('employees.ranks.store');
    Route::put('/employees/{id}/ranks/{rankHistoryId}', [EmployeeCareerRecordController::class, 'updateRankHistory'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.update')->name('employees.ranks.update');
    Route::delete('/employees/{id}/ranks/{rankHistoryId}', [EmployeeCareerRecordController::class, 'deleteRankHistory'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.ranks.destroy');

    // التقييم الفصلي لجميع الكوادر (الأداء الوظيفي والانضباط بنسبة مئوية)
    Route::post('/employees/{id}/evaluations', [EmployeeEvaluationController::class, 'store'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.update|employees.create')->name('employees.evaluations.store');
    Route::delete('/employees/{id}/evaluations/{evaluationId}', [EmployeeEvaluationController::class, 'destroy'])->whereUuid(['id', 'evaluationId'])->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.evaluations.destroy');

    // السجل الوظيفي (الحالة والموقف والمسمى والدرجة)
    Route::post('/employees/{id}/assignments', [EmployeeAssignmentController::class, 'storeAssignment'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.create')->name('employees.assignments.store');
    Route::put('/employees/{id}/assignments/{assignmentId}', [EmployeeAssignmentController::class, 'updateAssignment'])->whereUuid(['id', 'assignmentId'])->middleware(EnsureHasPermission::class.':employees.update')->name('employees.assignments.update');
    Route::delete('/employees/{id}/assignments/{assignmentId}', [EmployeeAssignmentController::class, 'deleteAssignment'])->whereUuid(['id', 'assignmentId'])->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.assignments.destroy');

    // المؤهلات والوثائق
    Route::post('/employees/{id}/qualifications', [EmployeeCareerRecordController::class, 'storeQualification'])->whereUuid('id')->middleware(EnsureHasPermission::class.':employees.create')->name('employees.qualifications.store');
    Route::put('/employees/{employeeId}/qualifications/{qualId}', [EmployeeCareerRecordController::class, 'updateQualification'])->whereUuid(['employeeId', 'qualId'])->middleware(EnsureHasPermission::class.':employees.update')->name('employees.qualifications.update');
    Route::delete('/employees/{employeeId}/qualifications/{qualId}', [EmployeeCareerRecordController::class, 'deleteQualification'])->whereUuid(['employeeId', 'qualId'])->middleware(EnsureHasPermission::class.':employees.delete')->name('employees.qualifications.destroy');
    Route::get('/employees/{id}/documents/download-zip', [EmployeeDocumentController::class, 'downloadDocumentsZip'])->whereUuid('id')->middleware(['throttle:heavy-export'])->name('employees.documents.zip');
    Route::post('/employees/{id}/documents', [EmployeeDocumentController::class, 'storeDocument'])->whereUuid('id')->middleware(EnsureHasPermission::class.':archive.create')->name('employees.documents.store');
    Route::delete('/employees/{employeeId}/documents/{docId}', [EmployeeDocumentController::class, 'deleteDocument'])->whereUuid(['employeeId', 'docId'])->middleware(EnsureHasPermission::class.':archive.delete')->name('employees.documents.destroy');

    // منظومة سير العمل وطلبات التعديل والموافقات الرقمية
    Route::get('/change-requests', [ChangeRequestController::class, 'index'])->middleware([EnsureHasPermission::class.':change_requests.view', 'throttle:browse-search'])->name('change_requests.index');
    Route::get('/change-requests/preview-route', [ChangeRequestController::class, 'previewRoute'])->name('change_requests.preview_route');
    Route::get('/change-requests/{id}/details', [ChangeRequestController::class, 'details'])->whereUuid('id')->name('change_requests.details');
    Route::get('/change-requests/{id}/attachment', [ChangeRequestController::class, 'previewAttachment'])->whereUuid('id')->name('change_requests.attachment');
    Route::post('/change-requests', [ChangeRequestController::class, 'store'])->name('change_requests.store');
    Route::post('/change-requests/bulk-process', [ChangeRequestController::class, 'bulkProcess'])->middleware(EnsureHasPermission::class.':change_requests.approve')->name('change_requests.bulk_process');
    Route::post('/change-requests/{id}/process', [ChangeRequestController::class, 'process'])->whereUuid('id')->middleware(EnsureHasPermission::class.':change_requests.approve')->name('change_requests.process');
    Route::get('/change-requests/{id}/print', [ChangeRequestController::class, 'print'])->whereUuid('id')->name('change_requests.print');

    // مركز التقارير وبيان الحالة والمصفوفات الإحصائية
    Route::get('/reports', [ReportController::class, 'index'])->middleware([EnsureHasPermission::class.':reports.view', 'throttle:browse-search'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->middleware([EnsureHasPermission::class.':reports.export|decisions.export', 'throttle:heavy-export'])->name('reports.export');
    Route::get('/reports/decisions', [DecisionController::class, 'report'])->middleware([EnsureHasPermission::class.':decisions.export|reports.view', 'throttle:browse-search'])->name('reports.decisions');
    Route::get('/reports/contractors', [DecisionController::class, 'contractorsReport'])->middleware([EnsureHasPermission::class.':decisions.export|reports.view', 'throttle:browse-search'])->name('reports.contractors');

    // إدارة الهيكل والبيانات المرجعية
    Route::get('/master-data', [MasterDataController::class, 'index'])->middleware(EnsureHasPermission::class.':master_data.view')->name('master_data.index');
    Route::get('/master-data/tree/nodes', [MasterDataController::class, 'treeNodes'])->middleware([EnsureHasPermission::class.':master_data.view', 'throttle:browse-search'])->name('master_data.tree.nodes');

    Route::middleware([EnsureHasPermission::class.':master_data.create'])->group(function () {
        Route::post('/master-data/units', [OrganizationalUnitController::class, 'storeUnit'])->name('master_data.units.store');
        Route::post('/master-data/unit-types', [OrganizationalUnitController::class, 'storeUnitType'])->name('master_data.unit_types.store');
        Route::post('/master-data/ranks', [PersonnelReferenceController::class, 'storeRank'])->name('master_data.ranks.store');
        Route::post('/master-data/doc-types', [ArchiveReferenceController::class, 'storeDocType'])->name('master_data.doctypes.store');
        Route::post('/master-data/grades', [PersonnelReferenceController::class, 'storeGrade'])->name('master_data.grades.store');
        Route::post('/master-data/statuses', [PersonnelReferenceController::class, 'storeStatus'])->name('master_data.statuses.store');
        Route::post('/master-data/positions', [PersonnelReferenceController::class, 'storeJobPosition'])->name('master_data.positions.store');
        Route::post('/master-data/job-titles', [PersonnelReferenceController::class, 'storeJobTitle'])->name('master_data.jobtitles.store');
        Route::post('/master-data/decision-types', [ArchiveReferenceController::class, 'storeDecisionType'])->name('master_data.decisiontypes.store');
        Route::post('/master-data/universities', [AcademicReferenceController::class, 'storeUniversity'])->name('master_data.universities.store');
        Route::post('/master-data/specializations', [AcademicReferenceController::class, 'storeSpecialization'])->name('master_data.specializations.store');
        Route::post('/master-data/qual-levels', [AcademicReferenceController::class, 'storeQualificationLevel'])->name('master_data.quallevels.store');
        Route::post('/master-data/qual-grades', [AcademicReferenceController::class, 'storeQualificationGrade'])->name('master_data.qualgrades.store');
        Route::post('/master-data/countries', [AcademicReferenceController::class, 'storeCountry'])->name('master_data.countries.store');
        Route::post('/master-data/appointing-authorities', [PersonnelReferenceController::class, 'storeAppointingAuthority'])->name('master_data.appointing_authorities.store');
        Route::post('/master-data/governorates', [PersonnelReferenceController::class, 'storeGovernorate'])->name('master_data.governorates.store');
    });

    Route::middleware([EnsureHasPermission::class.':master_data.update'])->group(function () {
        Route::put('/master-data/units/{id}', [OrganizationalUnitController::class, 'updateUnit'])->whereUuid('id')->name('master_data.units.update');
        Route::put('/master-data/unit-types/{id}', [OrganizationalUnitController::class, 'updateUnitType'])->whereNumber('id')->name('master_data.unit_types.update');
        Route::put('/master-data/ranks/{id}', [PersonnelReferenceController::class, 'updateRank'])->whereUuid('id')->name('master_data.ranks.update');
        Route::put('/master-data/doc-types/{id}', [ArchiveReferenceController::class, 'updateDocType'])->whereUuid('id')->name('master_data.doctypes.update');
        Route::put('/master-data/grades/{id}', [PersonnelReferenceController::class, 'updateGrade'])->whereUuid('id')->name('master_data.grades.update');
        Route::put('/master-data/statuses/{id}', [PersonnelReferenceController::class, 'updateStatus'])->whereNumber('id')->name('master_data.statuses.update');
        Route::put('/master-data/positions/{id}', [PersonnelReferenceController::class, 'updateJobPosition'])->whereNumber('id')->name('master_data.positions.update');
        Route::put('/master-data/job-titles/{id}', [PersonnelReferenceController::class, 'updateJobTitle'])->whereUuid('id')->name('master_data.jobtitles.update');
        Route::put('/master-data/decision-types/{id}', [ArchiveReferenceController::class, 'updateDecisionType'])->whereNumber('id')->name('master_data.decisiontypes.update');
        Route::put('/master-data/universities/{id}', [AcademicReferenceController::class, 'updateUniversity'])->whereUuid('id')->name('master_data.universities.update');
        Route::put('/master-data/specializations/{id}', [AcademicReferenceController::class, 'updateSpecialization'])->whereUuid('id')->name('master_data.specializations.update');
        Route::put('/master-data/qual-levels/{id}', [AcademicReferenceController::class, 'updateQualificationLevel'])->whereNumber('id')->name('master_data.quallevels.update');
        Route::put('/master-data/qual-grades/{id}', [AcademicReferenceController::class, 'updateQualificationGrade'])->whereNumber('id')->name('master_data.qualgrades.update');
        Route::put('/master-data/countries/{id}', [AcademicReferenceController::class, 'updateCountry'])->whereNumber('id')->name('master_data.countries.update');
        Route::put('/master-data/appointing-authorities/{id}', [PersonnelReferenceController::class, 'updateAppointingAuthority'])->whereNumber('id')->name('master_data.appointing_authorities.update');
        Route::put('/master-data/governorates/{id}', [PersonnelReferenceController::class, 'updateGovernorate'])->whereNumber('id')->name('master_data.governorates.update');
    });

    Route::middleware([EnsureHasPermission::class.':master_data.delete'])->group(function () {
        Route::delete('/master-data/units/{id}', [OrganizationalUnitController::class, 'destroyUnit'])->whereUuid('id')->name('master_data.units.destroy');
        Route::delete('/master-data/unit-types/{id}', [OrganizationalUnitController::class, 'destroyUnitType'])->whereNumber('id')->name('master_data.unit_types.destroy');
        Route::delete('/master-data/ranks/{id}', [PersonnelReferenceController::class, 'destroyRank'])->whereUuid('id')->name('master_data.ranks.destroy');
        Route::delete('/master-data/doc-types/{id}', [ArchiveReferenceController::class, 'destroyDocType'])->whereUuid('id')->name('master_data.doctypes.destroy');
        Route::delete('/master-data/grades/{id}', [PersonnelReferenceController::class, 'destroyGrade'])->whereUuid('id')->name('master_data.grades.destroy');
        Route::delete('/master-data/statuses/{id}', [PersonnelReferenceController::class, 'destroyStatus'])->whereNumber('id')->name('master_data.statuses.destroy');
        Route::delete('/master-data/positions/{id}', [PersonnelReferenceController::class, 'destroyJobPosition'])->whereNumber('id')->name('master_data.positions.destroy');
        Route::delete('/master-data/job-titles/{id}', [PersonnelReferenceController::class, 'destroyJobTitle'])->whereUuid('id')->name('master_data.jobtitles.destroy');
        Route::delete('/master-data/decision-types/{id}', [ArchiveReferenceController::class, 'destroyDecisionType'])->whereNumber('id')->name('master_data.decisiontypes.destroy');
        Route::delete('/master-data/universities/{id}', [AcademicReferenceController::class, 'destroyUniversity'])->whereUuid('id')->name('master_data.universities.destroy');
        Route::delete('/master-data/specializations/{id}', [AcademicReferenceController::class, 'destroySpecialization'])->whereUuid('id')->name('master_data.specializations.destroy');
        Route::delete('/master-data/qual-levels/{id}', [AcademicReferenceController::class, 'destroyQualificationLevel'])->whereNumber('id')->name('master_data.quallevels.destroy');
        Route::delete('/master-data/qual-grades/{id}', [AcademicReferenceController::class, 'destroyQualificationGrade'])->whereNumber('id')->name('master_data.qualgrades.destroy');
        Route::delete('/master-data/countries/{id}', [AcademicReferenceController::class, 'destroyCountry'])->whereNumber('id')->name('master_data.countries.destroy');
        Route::delete('/master-data/appointing-authorities/{id}', [PersonnelReferenceController::class, 'destroyAppointingAuthority'])->whereNumber('id')->name('master_data.appointing_authorities.destroy');
        Route::delete('/master-data/governorates/{id}', [PersonnelReferenceController::class, 'destroyGovernorate'])->whereNumber('id')->name('master_data.governorates.destroy');
    });

    // القرارات الإدارية
    Route::get('/decisions', [DecisionController::class, 'index'])->middleware([EnsureHasPermission::class.':decisions.view', 'throttle:browse-search'])->name('decisions.index');
    Route::get('/decisions/create', [DecisionController::class, 'create'])->middleware(EnsureHasPermission::class.':decisions.create')->name('decisions.create');
    Route::post('/decisions/ocr-extract', [DecisionController::class, 'extractFromDocument'])->middleware([EnsureHasPermission::class.':decisions.create', 'throttle:heavy-export'])->name('decisions.ocr_extract');
    Route::post('/decisions', [DecisionController::class, 'store'])->middleware(EnsureHasPermission::class.':decisions.create')->name('decisions.store');
    Route::get('/decisions/{id}/edit', [DecisionController::class, 'edit'])->whereUuid('id')->middleware(EnsureHasPermission::class.':decisions.update')->name('decisions.edit');
    Route::put('/decisions/{id}', [DecisionController::class, 'update'])->whereUuid('id')->middleware(EnsureHasPermission::class.':decisions.update')->name('decisions.update');
    Route::delete('/decisions/{id}', [DecisionController::class, 'destroy'])->whereUuid('id')->middleware(EnsureHasPermission::class.':decisions.delete')->name('decisions.destroy');

    // المستودع الرقمي ومحرك بحث الأرشيف الإلكتروني
    Route::middleware([EnsureHasPermission::class.':archive.view', 'throttle:browse-search'])->group(function () {
        Route::get('/archive', [ArchiveController::class, 'index'])->name('archive.index');
        Route::get('/archive/summary', [ArchiveController::class, 'summary'])->name('archive.summary');
        Route::get('/archive/unit/{unitId}/employees', [ArchiveController::class, 'unitEmployees'])->whereUuid('unitId')->name('archive.unit_employees');
        Route::get('/archive/employee/{employeeId}/documents', [ArchiveController::class, 'employeeDocuments'])->whereUuid('employeeId')->name('archive.employee_documents');
    });
    Route::get('/archive/{docId}/viewer-meta', [ArchiveController::class, 'viewerMeta'])->whereUuid('docId')->name('archive.viewer_meta');
    Route::get('/archive/preview/{versionId}', [ArchiveController::class, 'preview'])->whereUuid('versionId')->name('archive.preview');
    Route::get('/archive/download/{versionId}', [ArchiveController::class, 'download'])->whereUuid('versionId')->name('archive.download');
    Route::post('/archive/upload', [ArchiveController::class, 'storeDirect'])->middleware(EnsureHasPermission::class.':archive.create')->name('archive.store');
    Route::post('/archive/{docId}/versions', [ArchiveController::class, 'uploadNewVersion'])->whereUuid('docId')->middleware(EnsureHasPermission::class.':archive.create')->name('archive.versions.store');
    Route::put('/archive/{docId}', [ArchiveController::class, 'updateMetadata'])->whereUuid('docId')->middleware(EnsureHasPermission::class.':archive.update')->name('archive.update_metadata');
    Route::post('/archive/{docId}/versions/{versionId}/activate', [ArchiveController::class, 'activateVersion'])->whereUuid(['docId', 'versionId'])->middleware(EnsureHasPermission::class.':archive.update')->name('archive.versions.activate');
    Route::delete('/archive/{docId}/versions/{versionId}', [ArchiveController::class, 'deleteVersion'])->whereUuid(['docId', 'versionId'])->middleware(EnsureHasPermission::class.':archive.delete')->name('archive.versions.destroy');
    Route::delete('/archive/{docId}', [ArchiveController::class, 'destroyDocument'])->whereUuid('docId')->middleware(EnsureHasPermission::class.':archive.delete')->name('archive.destroy');

    // إدارة الحسابات ومصفوفة الصلاحيات
    Route::get('/users', [UserController::class, 'index'])->middleware([EnsureHasPermission::class.':users.view|roles.view', 'throttle:browse-search'])->name('users.index');
    Route::get('/users/matrix-search', [RoleManagementController::class, 'matrixSearch'])->middleware(EnsureHasPermission::class.':users.view|roles.view')->name('users.matrix_search');
    Route::get('/users/employees-search', [UserController::class, 'employeesSearch'])->middleware(EnsureHasPermission::class.':users.create|users.update')->name('users.employees_search');
    Route::post('/users', [UserController::class, 'store'])->middleware(EnsureHasPermission::class.':users.create')->name('users.store');
    Route::put('/users/{id}', [UserController::class, 'update'])->whereUuid('id')->middleware(EnsureHasPermission::class.':users.update')->name('users.update');
    Route::post('/users/{id}/toggle', [UserController::class, 'toggleStatus'])->whereUuid('id')->middleware(EnsureHasPermission::class.':users.update')->name('users.toggle');
    Route::post('/users/{id}/unlock', [UserController::class, 'unlockAccount'])->whereUuid('id')->middleware(EnsureHasPermission::class.':users.update')->name('users.unlock');
    Route::post('/users/{id}/lock', [UserController::class, 'lockAccount'])->whereUuid('id')->middleware(EnsureHasPermission::class.':users.update')->name('users.lock');
    Route::post('/users/{id}/force-password-change', [UserController::class, 'forcePasswordReset'])->whereUuid('id')->middleware(EnsureHasPermission::class.':users.update')->name('users.force_password_change');
    Route::post('/users/{id}/direct-permissions', [UserController::class, 'updateDirectPermissions'])->whereUuid('id')->middleware(EnsureHasPermission::class.':users.update|roles.update')->name('users.direct_permissions.update');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereUuid('id')->middleware(EnsureHasPermission::class.':users.delete')->name('users.destroy');

    Route::post('/users/role-permissions', [RoleManagementController::class, 'updateRolePermissions'])->middleware(EnsureHasPermission::class.':roles.update')->name('users.role_permissions.update');
    Route::post('/users/roles', [RoleManagementController::class, 'storeRole'])->middleware(EnsureHasPermission::class.':roles.create')->name('users.roles.store');
    Route::put('/users/roles/{roleId}', [RoleManagementController::class, 'updateRole'])->whereUuid('roleId')->middleware(EnsureHasPermission::class.':roles.update')->name('users.roles.update');
    Route::delete('/users/roles/{roleId}', [RoleManagementController::class, 'destroyRole'])->whereUuid('roleId')->middleware(EnsureHasPermission::class.':roles.delete')->name('users.roles.destroy');

    // سجل التدقيق والنسخ الاحتياطي وصحة النظام واستيراد الكادر (محصورة بمدير النظام)
    Route::middleware([EnsureHasPermission::class.':audit_logs.view'])->group(function () {
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('throttle:browse-search')->name('audit_logs.index');
        Route::get('/maintenance/backups', [BackupMaintenanceController::class, 'index'])->name('maintenance.backups.index');
        Route::get('/maintenance/system', [SystemHealthController::class, 'index'])->name('maintenance.system.index');
        Route::get('/employees/import', [EmployeeImportController::class, 'index'])->name('employees.import.index');
        Route::get('/employees/import/template', [EmployeeImportController::class, 'template'])->name('employees.import.template');
        Route::post('/employees/import/preview', [EmployeeImportController::class, 'preview'])->middleware('throttle:heavy-export')->name('employees.import.preview');
        Route::post('/employees/import/commit', [EmployeeImportController::class, 'commit'])->name('employees.import.commit');
    });
    Route::middleware([EnsureHasPermission::class.':audit_logs.create'])->group(function () {
        Route::post('/maintenance/backups', [BackupMaintenanceController::class, 'store'])->name('maintenance.backups.store');
        Route::post('/maintenance/backups/restore', [BackupMaintenanceController::class, 'restoreFromUpload'])->name('maintenance.backups.restore');
        Route::post('/maintenance/backups/{filename}/verify', [BackupMaintenanceController::class, 'verify'])->name('maintenance.backups.verify');
        Route::post('/maintenance/archive-integrity', [BackupMaintenanceController::class, 'verifyArchive'])->name('maintenance.archive.verify');
        Route::post('/maintenance/system/run', [SystemHealthController::class, 'runTask'])->name('maintenance.system.run');
        Route::put('/maintenance/system/policies', [SystemHealthController::class, 'updatePolicies'])->name('maintenance.system.policies.update');
        Route::post('/maintenance/system/failed-jobs/{id}/retry', [SystemHealthController::class, 'retryFailed'])->name('maintenance.system.retry_failed');
    });
    Route::get('/maintenance/backups/{filename}/download', [BackupMaintenanceController::class, 'download'])->middleware(EnsureHasPermission::class.':audit_logs.export')->name('maintenance.backups.download');
    Route::post('/maintenance/backups/recovery-key', [BackupMaintenanceController::class, 'exportRecoveryKey'])->middleware(EnsureHasPermission::class.':audit_logs.export')->name('maintenance.backups.recovery_key');
    Route::delete('/maintenance/backups/{filename}', [BackupMaintenanceController::class, 'destroy'])->middleware(EnsureHasPermission::class.':audit_logs.delete')->name('maintenance.backups.destroy');
    Route::post('/maintenance/system/failed-jobs/flush', [SystemHealthController::class, 'flushFailed'])->middleware(EnsureHasPermission::class.':audit_logs.delete')->name('maintenance.system.flush_failed');

    // واجهات التنبيهات التشغيلية السريعة (القائمة المنسدلة وتنبيهات الموظف)
    Route::get('/alerts/summary', [AlertController::class, 'summary'])->middleware(EnsureHasPermission::class.':dashboard.view|employees.view|archive.view|decisions.view|change_requests.view')->name('alerts.summary');
    Route::post('/alerts/scan', [AlertController::class, 'scan'])
        ->middleware([EnsureHasPermission::class.':dashboard.view', 'throttle:alerts-scan'])
        ->name('alerts.scan');
    Route::post('/alerts/dismiss', [AlertController::class, 'dismiss'])->middleware(EnsureHasPermission::class.':dashboard.view|employees.view|archive.view|decisions.view|change_requests.view')->name('alerts.dismiss');
    Route::post('/alerts/reset', [AlertController::class, 'reset'])->middleware(EnsureHasPermission::class.':dashboard.view|employees.view|archive.view|decisions.view|change_requests.view')->name('alerts.reset');
    Route::get('/employees/{id}/alerts', [AlertController::class, 'forEmployee'])->whereUuid('id')->name('employees.alerts');
    Route::post('/alerts/{id}/status', [AlertController::class, 'updateStatus'])->middleware(EnsureHasPermission::class.':employees.update|change_requests.approve|archive.update|decisions.update|users.update')->name('alerts.status.update');

    // إشعارات التحديثات المخصصة لكل مستخدم وتبويب (Activity Inbox)
    Route::get('/activity-notifications/summary', [ActivityNotificationController::class, 'summary'])->middleware(EnsureHasPermission::class.':dashboard.view|employees.view|archive.view|decisions.view|change_requests.view|reports.view')->name('activity_notifications.summary');
    Route::get('/activity-notifications', [ActivityNotificationController::class, 'index'])->middleware(EnsureHasPermission::class.':dashboard.view|employees.view|archive.view|decisions.view|change_requests.view|reports.view')->name('activity_notifications.index');
    Route::post('/activity-notifications/mark-read', [ActivityNotificationController::class, 'markRead'])->middleware(EnsureHasPermission::class.':dashboard.view|employees.view|archive.view|decisions.view|change_requests.view|reports.view')->name('activity_notifications.mark_read');

    // الإضافة السريعة للتصنيفات
    Route::middleware([EnsureHasPermission::class.':master_data.create'])->group(function () {
        Route::post('/quick-add/unit', [QuickAddController::class, 'storeUnit'])->name('quick.add.unit');
        Route::post('/quick-add/rank', [QuickAddController::class, 'storeRank'])->name('quick.add.rank');
        Route::post('/quick-add/grade', [QuickAddController::class, 'storeGrade'])->name('quick.add.grade');
        Route::post('/quick-add/status', [QuickAddController::class, 'storeStatus'])->name('quick.add.status');
        Route::post('/quick-add/job-position', [QuickAddController::class, 'storeJobPosition'])->name('quick.add.jobposition');
        Route::post('/quick-add/doc-type', [QuickAddController::class, 'storeDocType'])->name('quick.add.doctype');
        Route::post('/quick-add/qual-level', [QuickAddController::class, 'storeQualificationLevel'])->name('quick.add.quallevel');
        Route::post('/quick-add/specialization', [QuickAddController::class, 'storeSpecialization'])->name('quick.add.specialization');
        Route::post('/quick-add/job-title', [QuickAddController::class, 'storeJobTitle'])->name('quick.add.jobtitle');
        Route::post('/quick-add/university', [QuickAddController::class, 'storeUniversity'])->name('quick.add.university');
        Route::post('/quick-add/decision-type', [QuickAddController::class, 'storeDecisionType'])->name('quick.add.decisiontype');
        Route::post('/quick-add/unit-type', [QuickAddController::class, 'storeUnitType'])->name('quick-add.unit-type');
        Route::post('/quick-add/country', [QuickAddController::class, 'storeCountry'])->name('quick-add.country');
        Route::post('/quick-add/appointing-authority', [QuickAddController::class, 'storeAppointingAuthority'])->name('quick.add.appointing_authority');
        Route::post('/quick-add/governorate', [QuickAddController::class, 'storeGovernorate'])->name('quick.add.governorate');
    });

});
