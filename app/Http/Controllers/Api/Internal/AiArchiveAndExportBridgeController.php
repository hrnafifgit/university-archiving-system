<?php

namespace App\Http\Controllers\Api\Internal;

use App\Http\Controllers\Controller;
use App\Models\AppUser;
use App\Models\Document;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Services\ArabicSearchService;
use App\Services\DocumentStorageService;
use App\Services\EncryptionAtRestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * جسر الأرشيف والوثائق والإجازات وتصدير التقارير لخدمة الذكاء الاصطناعي (v5).
 */
class AiArchiveAndExportBridgeController extends Controller
{
    private function aiUser(Request $request): ?AppUser
    {
        $user = $request->attributes->get('ai_user');

        return $user instanceof AppUser ? $user : null;
    }

    private function applyEmployeeScope($employeeQuery, ?AppUser $user): void
    {
        $employeeQuery->visibleTo($user);
    }

    public function searchDocuments(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['nullable', 'string', 'max:160'],
            'document_type' => ['nullable', 'string', 'max:120'],
            'employee_identifier' => ['nullable', 'string', 'max:160'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);

        $limit = (int) ($validated['limit'] ?? 5);
        $q = trim((string) ($validated['query'] ?? ''));
        $docType = trim((string) ($validated['document_type'] ?? ''));
        $empIdent = trim((string) ($validated['employee_identifier'] ?? ''));

        $user = $this->aiUser($request);
        if (! $user->hasPermission('archive.view') && ! $user->isSelfOnly()) {
            return response()->json([
                'ok' => false,
                'attachments' => [],
                'summary' => 'ليس لديك صلاحية البحث في وثائق الأرشيف.',
            ], 403);
        }
        $builder = Document::query()
            ->respectingConfidentiality($user)
            ->with(['documentType:document_type_id,type_name_ar', 'currentVersion', 'employee:employee_id,full_name_ar,employee_number'])
            ->whereHas('employee', fn ($emp) => $this->applyEmployeeScope($emp, $user))
            ->orderByDesc('created_at');

        if ($q !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
            $builder->where(function ($sub) use ($like): void {
                $sub->where('document_title', 'ilike', $like)
                    ->orWhereHas('documentType', fn ($dt) => $dt->where('type_name_ar', 'ilike', $like));
            });
        }

        if ($docType !== '') {
            $likeType = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $docType).'%';
            $builder->whereHas('documentType', fn ($dt) => $dt->where('type_name_ar', 'ilike', $likeType));
        }

        if ($empIdent !== '') {
            if (Str::isUuid($empIdent)) {
                $builder->where('employee_id', $empIdent);
            } else {
                $cleanIdent = ArabicSearchService::stripPersonTitle($empIdent);
                $builder->whereHas('employee', fn ($emp) => $emp->search($cleanIdent, false));
            }
        }

        $documents = $builder->limit($limit)->get();
        $attachments = [];
        $rows = $documents->map(function (Document $doc) use (&$attachments): array {
            $version = $doc->currentVersion;
            $mime = strtolower((string) ($version?->mime_type ?? ''));
            $hasFile = $version && (int) $version->file_size_bytes > 0;
            $isPdf = $hasFile && $mime === 'application/pdf';

            if ($isPdf) {
                $attachments[] = [
                    'name' => (string) ($version->original_file_name ?: $doc->document_title ?: 'document.pdf'),
                    'download_url' => route('ai_assistant.files.download', $version->document_version_id, false),
                    'mime_type' => 'application/pdf',
                    'size_bytes' => (int) $version->file_size_bytes,
                    'kind' => 'archive_document',
                ];
            }

            return [
                'document_id' => (string) $doc->document_id,
                'title' => (string) ($doc->document_title ?: 'وثيقة'),
                'type' => (string) ($doc->documentType?->type_name_ar ?? 'عام'),
                'employee' => (string) ($doc->employee?->full_name_ar ?? '—'),
                'date' => $doc->document_date?->format('Y-m-d') ?? $doc->created_at?->format('Y-m-d'),
                'pdf_available' => $isPdf ? 'نعم' : 'لا',
            ];
        })->values()->all();

        return response()->json([
            'ok' => true,
            'count' => count($rows),
            'attachments' => $attachments,
            'table' => [
                'title' => 'نتائج البحث في وثائق الأرشيف',
                'columns' => ['المعرّف', 'العنوان', 'النوع', 'الموظف', 'التاريخ', 'PDF متاح'],
                'rows' => array_map(fn (array $r): array => array_values($r), $rows),
            ],
            'summary' => count($rows) > 0
                ? 'تم العثور على '.count($rows).' وثيقة مطابقة في الأرشيف.'
                : 'لم يتم العثور على وثائق مطابقة لمعايير البحث.',
        ]);
    }

    public function documentLink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'document_id' => ['required', 'uuid'],
        ]);

        $user = $this->aiUser($request);
        $doc = Document::with('currentVersion')
            ->visibleTo($user)
            ->respectingConfidentiality($user)
            ->find($validated['document_id']);
        $isOwnDoc = $doc && ! empty($user->employee_id) && (string) $user->employee_id === (string) $doc->employee_id;
        if ($doc && ! $isOwnDoc && ! $user->hasPermission('archive.view')) {
            return response()->json([
                'ok' => false,
                'attachments' => [],
                'summary' => 'ليس لديك صلاحية تنزيل وثائق الأرشيف.',
            ], 403);
        }
        $version = $doc?->currentVersion;
        $isPdf = $version && (int) $version->file_size_bytes > 0 && strtolower((string) $version->mime_type) === 'application/pdf';

        if (! $doc || ! $isPdf) {
            return response()->json([
                'ok' => false,
                'attachments' => [],
                'summary' => 'لا يوجد ملف PDF أصلي متاح لهذه الوثيقة.',
            ]);
        }

        return response()->json([
            'ok' => true,
            'attachments' => [[
                'name' => (string) ($version->original_file_name ?: $doc->document_title ?: 'document.pdf'),
                'download_url' => route('ai_assistant.files.download', $version->document_version_id, false),
                'mime_type' => 'application/pdf',
                'size_bytes' => (int) $version->file_size_bytes,
                'kind' => 'archive_document',
            ]],
            'summary' => 'تم تجهيز رابط تنزيل ملف PDF الأصلي للوثيقة.',
        ]);
    }

    public function downloadDocumentBytes(Request $request): Response
    {
        $validated = $request->validate([
            'document_id' => ['required', 'uuid'],
        ]);

        $user = $this->aiUser($request);
        $doc = Document::with('currentVersion')
            ->visibleTo($user)
            ->respectingConfidentiality($user)
            ->findOrFail($validated['document_id']);
        $isOwnDoc = ! empty($user->employee_id) && (string) $user->employee_id === (string) $doc->employee_id;
        if (! $isOwnDoc && ! $user->hasPermission('archive.view')) {
            abort(403, 'لا تملك صلاحية عرض أو تحميل وثائق الأرشيف.');
        }
        $version = $doc->currentVersion;
        if (! $version) {
            abort(404, 'لا يوجد إصدار رقمي لهذه الوثيقة.');
        }

        $path = DocumentStorageService::resolvePhysicalPath($version);
        if (! $path || ! is_file($path)) {
            abort(404, 'ملف الوثيقة غير موجود في التخزين.');
        }

        $bytes = EncryptionAtRestService::decryptFileContents(
            $path,
            'document',
            $version->checksum_sha256
        );
        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'application/octet-stream';
        $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
        $mimeType = in_array($detectedMime, $allowedMimes, true) ? $detectedMime : 'application/octet-stream';

        return response($bytes, 200, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function leavesAndSecondments(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['sometimes', 'integer', 'min:1', 'max:3650'],
            'employee_id' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'in:active,all'],
        ]);

        $days = (int) ($validated['days'] ?? 365);
        $status = (string) ($validated['status'] ?? 'active');
        $employeeId = trim((string) ($validated['employee_id'] ?? ''));

        $user = $this->aiUser($request);
        $query = EmployeeDecision::query()
            ->with([
                'type:decision_type_id,type_name_ar',
                'employees' => fn ($emp) => $this->applyEmployeeScope($emp->select('employees.employee_id', 'employees.full_name_ar'), $user),
            ])
            ->whereHas('employees', fn ($emp) => $this->applyEmployeeScope($emp, $user))
            ->whereHas('type', function ($q): void {
                $q->where('type_name_ar', 'ilike', '%إجاز%')
                    ->orWhere('type_name_ar', 'ilike', '%اجاز%')
                    ->orWhere('type_name_ar', 'ilike', '%تفرغ%')
                    ->orWhere('type_name_ar', 'ilike', '%ابتعاث%')
                    ->orWhere('type_name_ar', 'ilike', '%إعار%')
                    ->orWhere('type_name_ar', 'ilike', '%اعار%');
            })
            ->orderByDesc('issue_date');

        if ($employeeId !== '' && Str::isUuid($employeeId)) {
            $query->whereHas('employees', fn ($m) => $m->where('employees.employee_id', $employeeId));
        }

        if ($status === 'active') {
            $query->where(function ($q): void {
                $q->whereNull('effective_end_date')->orWhere('effective_end_date', '>=', now()->toDateString());
            });
        } else {
            $query->where('issue_date', '>=', now()->subDays($days)->toDateString());
        }

        $decisions = $query->limit(50)->get();
        $rows = $decisions->map(function (EmployeeDecision $dec): array {
            $names = $dec->employees->pluck('full_name_ar')->filter()->implode('، ');

            return [
                (string) ($dec->decision_number ?: '—'),
                (string) ($dec->type?->type_name_ar ?? 'قرار'),
                $names ?: '—',
                $dec->issue_date?->format('Y-m-d') ?? '—',
                $dec->effective_end_date?->format('Y-m-d') ?? 'مفتوح',
            ];
        })->values()->all();

        return response()->json([
            'ok' => true,
            'count' => count($rows),
            'kpis' => [[
                'label' => 'قرارات الإجازات والإعارات والتفرغ',
                'value' => count($rows),
                'tone' => 'blue',
            ]],
            'table' => [
                'title' => 'سجل الإجازات والتفرغ العلمي والإعارات',
                'columns' => ['رقم القرار', 'النوع', 'الموظفون', 'تاريخ القرار', 'تاريخ الانتهاء'],
                'rows' => $rows,
            ],
            'summary' => count($rows) > 0
                ? 'تم العثور على '.count($rows).' قراراً في سجل الإجازات والتفرغ والإعارة.'
                : 'لا توجد قرارات إجازات أو تفرغ أو إعارة مطابقة للمعايير.',
        ]);
    }

    public function exportReportLink(Request $request): JsonResponse
    {
        $user = $this->aiUser($request);
        if (! $user || ! $user->hasPermission('reports.export')) {
            return response()->json([
                'ok' => false,
                'attachments' => [],
                'summary' => 'ليس لديك صلاحية تصدير التقارير.',
            ], 403);
        }

        $validated = $request->validate([
            'report_type' => ['required', 'string', 'max:64'],
            'format' => ['required', 'string', 'in:xlsx,csv,pdf'],
            'filters' => ['nullable', 'array'],
        ]);

        $flatParams = array_merge(
            is_array($validated['filters'] ?? null) ? $validated['filters'] : [],
            [
                'type' => $validated['report_type'],
                'format' => $validated['format'],
            ]
        );
        $query = http_build_query($flatParams);
        $exportUrl = route('ai_assistant.files.report', [], false).($query ? ('?'.$query) : '');
        $attachments = $validated['format'] === 'pdf'
            ? [[
                'name' => $validated['report_type'].'.pdf',
                'download_url' => $exportUrl,
                'mime_type' => 'application/pdf',
                'kind' => 'generated_report',
            ]]
            : [];

        return response()->json([
            'ok' => true,
            'report_type' => $validated['report_type'],
            'format' => $validated['format'],
            'export_url' => $exportUrl,
            'attachments' => $attachments,
            'summary' => "تم تجهيز رابط تنزيل التقرير ({$validated['report_type']}) بصيغة {$validated['format']}: {$exportUrl}",
        ]);
    }

    public function exportTableCsv(Request $request): Response
    {
        $user = $this->aiUser($request);
        if (! $user || ! $user->hasPermission('reports.export')) {
            return response()->json([
                'ok' => false,
                'message' => 'ليس لديك صلاحية تصدير التقارير أو الجداول.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:160'],
            'columns' => ['required', 'array', 'min:1'],
            'rows' => ['required', 'array'],
        ]);

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_map(
            static fn ($c): string => \App\Services\XlsxSpreadsheetService::sanitizeSpreadsheetCell((string) $c),
            $validated['columns']
        ));
        foreach ($validated['rows'] as $row) {
            if (is_array($row)) {
                fputcsv($handle, array_map(
                    static fn ($cell): string => \App\Services\XlsxSpreadsheetService::sanitizeSpreadsheetCell(
                        is_scalar($cell) ? (string) $cell : (json_encode($cell, JSON_UNESCAPED_UNICODE) ?: '')
                    ),
                    $row
                ));
            }
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="uas-ai-export.csv"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function serviceRetirees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'min_service_years' => ['sometimes', 'integer', 'min:10', 'max:60'],
            'unit_name' => ['nullable', 'string', 'max:160'],
            'include_near_retirement' => ['sometimes', 'nullable'],
        ]);

        $minYears = (int) ($validated['min_service_years'] ?? 35);
        $unitFilter = trim((string) ($validated['unit_name'] ?? ''));
        $includeNear = filter_var($validated['include_near_retirement'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $user = $this->aiUser($request);

        $query = Employee::query()
            ->active()
            ->whereNotNull('first_appointment_date')
            ->with(['currentUnitAssignment.organizationalUnit', 'latestUnitAssignment.organizationalUnit']);

        $this->applyEmployeeScope($query, $user);

        if ($unitFilter !== '') {
            $likeUnit = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $unitFilter).'%';
            $query->whereHas('unitAssignments', function ($ua) use ($likeUnit): void {
                $ua->where('is_primary_unit', true)
                    ->whereRaw('NOT EXISTS (SELECT 1 FROM employee_organizational_units eou_o WHERE eou_o.employee_id = employee_organizational_units.employee_id AND eou_o.is_primary_unit = true AND eou_o.start_date > employee_organizational_units.start_date)')
                    ->whereHas('organizationalUnit', fn ($u) => $u->where('unit_name_ar', 'ilike', $likeUnit));
            });
        }

        $employees = $query->get();
        $now = now();
        $retirees = [];
        $nearRetirees = [];
        $byUnit = [];

        foreach ($employees as $emp) {
            if (! $emp->first_appointment_date) {
                continue;
            }
            $serviceYears = (int) floor($emp->first_appointment_date->diffInDays($now) / 365.25);
            $unitName = $emp->current_unit?->unit_name_ar ?? 'غير محدد';
            $ageStr = $emp->date_of_birth ? (string) $emp->date_of_birth->age : '—';

            if ($serviceYears >= $minYears) {
                $retirees[] = [
                    'employee_number' => (string) ($emp->employee_number ?: '—'),
                    'full_name_ar' => (string) $emp->full_name_ar,
                    'unit' => $unitName,
                    'appointment_date' => $emp->first_appointment_date->format('Y-m-d'),
                    'service_years' => $serviceYears,
                    'age' => $ageStr,
                    'status' => 'متقاعد نظاماً (≥ '.$minYears.' سنة خدمة)',
                ];
                $byUnit[$unitName] = ($byUnit[$unitName] ?? 0) + 1;
            } elseif ($includeNear && $serviceYears >= max(1, $minYears - 2)) {
                $nearRetirees[] = [
                    'employee_number' => (string) ($emp->employee_number ?: '—'),
                    'full_name_ar' => (string) $emp->full_name_ar,
                    'unit' => $unitName,
                    'appointment_date' => $emp->first_appointment_date->format('Y-m-d'),
                    'service_years' => $serviceYears,
                    'age' => $ageStr,
                    'status' => 'قريب من التقاعد ('.$serviceYears.' سنة خدمة)',
                ];
            }
        }

        usort($retirees, fn (array $a, array $b): int => $b['service_years'] <=> $a['service_years']);
        $combined = array_slice(array_merge($retirees, $nearRetirees), 0, 50);
        arsort($byUnit);
        $topUnits = array_slice($byUnit, 0, 12, true);

        return response()->json([
            'ok' => true,
            'min_service_years' => $minYears,
            'retirees_count' => count($retirees),
            'near_retirement_count' => count($nearRetirees),
            'kpis' => [
                ['label' => 'المتقاعدون (≥ '.$minYears.' سنة خدمة)', 'value' => count($retirees), 'tone' => 'amber'],
                ['label' => 'إجمالي الموظفين المفحوصين', 'value' => $employees->count(), 'tone' => 'teal'],
            ],
            'table' => [
                'title' => 'الموظفون البالغون '.$minYears.' سنة خدمة فأكثر من تاريخ التعيين',
                'columns' => ['الرقم الوظيفي', 'الاسم', 'الوحدة التنظيمية', 'تاريخ التعيين', 'سنوات الخدمة', 'العمر', 'الحالة'],
                'rows' => array_map(fn (array $r): array => array_values($r), $combined),
            ],
            'charts' => count($topUnits) > 0 ? [[
                'type' => 'column',
                'title' => 'توزيع المتقاعدين (≥ '.$minYears.' سنة خدمة) حسب الوحدات',
                'labels' => array_keys($topUnits),
                'values' => array_values($topUnits),
            ]] : [],
            'summary' => 'تم رصد '.count($retirees).' موظفاً بلغوا '.$minYears.' سنة خدمة فأكثر من تاريخ التعيين'
                .($includeNear ? ('، بالإضافة إلى '.count($nearRetirees).' موظفاً قريباً من إتمامها.') : '.'),
        ]);
    }
}
