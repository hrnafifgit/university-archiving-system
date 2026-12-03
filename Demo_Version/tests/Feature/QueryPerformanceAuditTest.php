<?php

namespace Tests\Feature;

use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\EmployeeDecision;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueryPerformanceAuditTest extends TestCase
{
    use DatabaseTransactions;

    public function test_core_endpoints_do_not_exhibit_n_plus_one_query_growth(): void
    {
        $org = $this->createOrgHierarchy();
        $marker = 'N1_'.Str::upper(Str::random(5));

        $docType = DocumentType::firstOrCreate(
            ['type_code' => 'PERSONAL_ID'],
            ['document_type_id' => Str::uuid()->toString(), 'type_name_ar' => 'الهوية', 'applies_to' => 'employee', 'is_required_by_default' => true, 'is_active' => true]
        );
        $decType = DecisionType::firstOrCreate(
            ['type_code' => 'APPOINTMENT'],
            ['type_name_ar' => 'تعيين', 'is_active' => true]
        );

        $seedBatch = function (int $start, int $end) use ($org, $marker, $docType, $decType): void {
            for ($i = $start; $i <= $end; $i++) {
                $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
                    'full_name_ar' => "كادر اختبار الأداء {$marker} رقم {$i}",
                ], $i % 2 === 0 ? 'academic' : 'administrative');

                $doc = Document::create([
                    'employee_id' => $emp->employee_id,
                    'document_type_id' => $docType->document_type_id,
                    'document_title' => "وثيقة {$marker} {$i}",
                ]);
                DocumentVersion::create([
                    'document_id' => $doc->document_id,
                    'version_number' => 1,
                    'storage_key' => "perf/{$i}.pdf",
                    'original_file_name' => "f{$i}.pdf",
                    'mime_type' => 'application/pdf',
                    'file_size_bytes' => 2048,
                    'is_current' => true,
                ]);

                EmployeeDecision::create([
                    'employee_id' => $emp->employee_id,
                    'decision_type_id' => $decType->decision_type_id,
                    'decision_number' => "N1-{$marker}-{$i}",
                    'issue_date' => now()->toDateString(),
                    'effective_start_date' => now()->toDateString(),
                    'is_valid' => true,
                    'created_at' => now(),
                ]);
            }
        };

        $facultyAdmin = $this->createScopedUser('faculty', 'FACULTY_ADMIN', $org['facultyA']->organizational_unit_id);
        $this->actingAsAppUser($facultyAdmin);

        $countQueries = function (callable $fn): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $resp = $fn();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();
            $resp->assertStatus(200);

            return $queries;
        };

        // 1. قياس الأساس مع سجلّين فقط + تسخين الكاش
        $seedBatch(1, 2);
        $this->get(route('employees.index', ['search' => $marker]))->assertStatus(200);

        $baseEmployees = $countQueries(fn () => $this->get(route('employees.index', ['search' => $marker])));
        $baseArchive = $countQueries(fn () => $this->get(route('archive.index', ['search' => $marker])));
        $baseCompliance = $countQueries(fn () => $this->get(route('archive.compliance', ['search' => $marker])));
        $baseDecisions = $countQueries(fn () => $this->get(route('decisions.index', ['search' => $marker])));
        $baseSearch = $countQueries(fn () => $this->getJson(route('search.global', ['q' => $marker])));

        // 2. إضافة 10 كوادر إضافية مرتبطة بوثائق وقرارات دون أي زيادة خطية N+1 في عدد الاستعلامات
        $seedBatch(3, 12);

        $scaledEmployees = $countQueries(fn () => $this->get(route('employees.index', ['search' => $marker])));
        $scaledArchive = $countQueries(fn () => $this->get(route('archive.index', ['search' => $marker])));
        $scaledCompliance = $countQueries(fn () => $this->get(route('archive.compliance', ['search' => $marker])));
        $scaledDecisions = $countQueries(fn () => $this->get(route('decisions.index', ['search' => $marker])));
        $scaledSearch = $countQueries(fn () => $this->getJson(route('search.global', ['q' => $marker])));

        $this->assertLessThanOrEqual(3, $scaledEmployees - $baseEmployees, "Employees index N+1 detected ({$baseEmployees} -> {$scaledEmployees})");
        $this->assertLessThanOrEqual(3, $scaledArchive - $baseArchive, "Archive index N+1 detected ({$baseArchive} -> {$scaledArchive})");
        $this->assertLessThanOrEqual(3, $scaledCompliance - $baseCompliance, "Compliance matrix N+1 detected ({$baseCompliance} -> {$scaledCompliance})");
        $this->assertLessThanOrEqual(3, $scaledDecisions - $baseDecisions, "Decisions index N+1 detected ({$baseDecisions} -> {$scaledDecisions})");
        $this->assertLessThanOrEqual(3, $scaledSearch - $baseSearch, "Global search N+1 detected ({$baseSearch} -> {$scaledSearch})");
    }
}
