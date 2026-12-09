<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrgTreeCumulativeStatsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_org_tree_faculty_node_payload_includes_cumulative_stats_from_child_departments(): void
    {
        $this->actingAsSuperAdmin();
        $hierarchy = $this->createOrgHierarchy();
        $facultyA = $hierarchy['facultyA'];
        $deptA1 = $hierarchy['deptA1'];
        $deptA2 = $hierarchy['deptA2'];

        // 1 direct male employee on facultyA + 1 female in deptA1 + 1 male in deptA2
        $this->createEmployeeInUnit($facultyA->organizational_unit_id, ['gender' => 'male']);
        $empDept1 = $this->createEmployeeInUnit($deptA1->organizational_unit_id, ['gender' => 'female']);
        $empDept2 = $this->createEmployeeInUnit($deptA2->organizational_unit_id, ['gender' => 'male']);

        $docType = DocumentType::first();
        if (! $docType) {
            $docType = DocumentType::create([
                'type_code' => 'DOC_TEST_'.Str::upper(Str::random(4)),
                'type_name_ar' => 'وثيقة اختبارية',
                'is_active' => true,
            ]);
        }

        // 1 document on deptA1 and 1 document on deptA2 (0 directly on facultyA)
        Document::create([
            'employee_id' => $empDept1->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة قسم 1',
            'is_confidential' => false,
        ]);
        Document::create([
            'employee_id' => $empDept2->employee_id,
            'document_type_id' => $docType->document_type_id,
            'document_title' => 'وثيقة قسم 2',
            'is_confidential' => false,
        ]);

        $response = $this->get(route('master_data.index', ['tab' => 'org_units']));
        $response->assertStatus(200);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/data-unit="([^"]*'.preg_quote($facultyA->organizational_unit_id, '/').'[^"]*)"/', $html);

        preg_match('/data-unit="([^"]*'.preg_quote($facultyA->organizational_unit_id, '/').'[^"]*)"/', $html, $matches);
        $payload = json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), true);

        $this->assertIsArray($payload);
        $this->assertSame(3, $payload['members_count']);
        $this->assertSame(2, $payload['docs_count']);
        $this->assertSame(2, $payload['gender_male_count']);
        $this->assertSame(1, $payload['gender_female_count']);
        $this->assertSame(0, $payload['gender_unspecified_count']);
        $this->assertSame(1, $payload['direct_members_count']);
        $this->assertSame(0, $payload['direct_docs_count']);
    }
}
