<?php

namespace Tests\Feature;

use App\Models\AcademicRank;
use App\Models\ApiToken;
use App\Models\EmployeeDecision;
use App\Models\OrganizationalUnit;
use App\Services\ArabicSearchService;
use App\Services\DocumentStorageService;
use App\Services\ReferenceCacheService;
use App\Services\ReportMatrixService;
use App\Support\StaffConstants;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArabicSearchPgTrgmAndCacheTest extends TestCase
{
    use DatabaseTransactions;

    public function test_postgresql_pgtrgm_extension_function_parity_and_gin_indexes_exist(): void
    {
        $ext = DB::selectOne("SELECT extname FROM pg_extension WHERE extname = 'pg_trgm'");
        $this->assertNotNull($ext, 'pg_trgm extension must be enabled');

        $expectedIndexes = [
            'idx_employees_name_norm_trgm',
            'idx_employees_name_trgm',
            'idx_employees_number_trgm',
            'idx_employees_national_id_trgm',
            'idx_employees_phone_trgm',
            'idx_documents_title_norm_trgm',
            'idx_documents_autolink_trgm',
            'idx_decisions_num_trgm',
            'idx_decisions_notes_norm_trgm',
            'idx_org_units_name_norm_trgm',
        ];

        $existing = collect(DB::select("SELECT indexname FROM pg_indexes WHERE schemaname = 'public'"))
            ->pluck('indexname')
            ->all();

        foreach ($expectedIndexes as $idx) {
            $this->assertContains($idx, $existing, "Missing GIN trigram index: {$idx}");
        }

        // التحقق من التطابق التام بين دالة PHP uas_normalize و PostgreSQL uas_normalize_ar
        $samples = [
            'أحمد إِبْرَاهِيم آدَم الحَدَّاد',
            'فَاطِمَةُ عَلِي مُوسَى  ٱلْأَنْصَارِي',
            'كليـــة الطــب — ١٢٣٤٥٦٧٨٩٠',
            '  EMP-2026-AB   وثيقة أرشفة  ',
        ];

        foreach ($samples as $sample) {
            $pgVal = DB::selectOne('SELECT uas_normalize_ar(?) AS val', [$sample])->val;
            $phpVal = ArabicSearchService::normalize($sample);
            $this->assertSame($pgVal, $phpVal, "Mismatch between PHP and PG Arabic normalization for: {$sample}");
        }
    }

    public function test_normalized_arabic_and_digit_search_across_web_and_api_with_wildcard_escaping(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $user = $this->actingAsSuperAdmin();
        $org = $this->createOrgHierarchy();
        $lookups = $this->ensureLookupFixtures();
        $uniqueCode = Str::upper(Str::random(5));

        $emp = $this->createEmployeeInUnit($org['deptA1']->organizational_unit_id, [
            'full_name_ar'    => "أ.د. إِبرَاهِيم عَلي حَسَن الحَدَّاد {$uniqueCode}",
            'employee_number' => '984512' . random_int(10, 99),
            'national_id'     => '109080' . random_int(100, 999),
        ], 'academic');

        $other = $this->createEmployeeInUnit($org['deptB1']->organizational_unit_id, [
            'full_name_ar'    => "د. سَالم سَعِيد ب {$uniqueCode}",
            'employee_number' => '112233' . random_int(10, 99),
        ], 'administrative');

        DocumentStorageService::storeEmployeeDocument(
            $emp,
            $this->fakePdf('cert.pdf'),
            [
                'document_type_id' => $lookups['docType']->document_type_id,
                'document_title'   => "شَهَادَة مَاجِستِير إِدَارة الأَعمَال — فَاطِمَة {$uniqueCode}",
                'auto_link_number' => "AUTO-7788-{$uniqueCode}",
            ]
        );

        EmployeeDecision::createForAssignment($emp, "DEC-4455-{$uniqueCode}", [
            'notes' => "قَرَار تَرقِية عِلمِيَّة إِلى دَرجة أُستَاذ {$uniqueCode}",
        ]);

        // 1. بحث بدون همزات + كلمات متباعدة + بدون تشكيل على الواجهة والـ API
        $this->get(route('employees.search', ['q' => 'ابراهيم الحداد']))
            ->assertStatus(200)
            ->assertJsonFragment(['employee_id' => $emp->employee_id])
            ->assertJsonMissing(['employee_id' => $other->employee_id]);

        $this->get(route('employees.index', ['search' => 'ابراهيم الحداد']))
            ->assertStatus(200)
            ->assertSee($emp->full_name_ar)
            ->assertDontSee($other->full_name_ar);

        // 2. بحث بأرقام هندية/عربية (٩٨٤٥١٢ -> 984512)
        $this->get(route('employees.search', ['q' => '٩٨٤٥١٢']))
            ->assertStatus(200)
            ->assertJsonFragment(['employee_id' => $emp->employee_id])
            ->assertJsonMissing(['employee_id' => $other->employee_id]);

        // 3. بحث في الأرشيف والقرارات والتقارير مع توحيد ة/ه و أ/إ/ا
        $this->get(route('archive.index', ['search' => "شهاده ماجستير فاطمه {$uniqueCode}"]))
            ->assertStatus(200)
            ->assertSee($emp->full_name_ar);

        $this->get(route('decisions.index', ['search' => "ترقيه استاذ {$uniqueCode}"]))
            ->assertStatus(200)
            ->assertSee("DEC-4455-{$uniqueCode}");

        $this->get(route('reports.index', ['type' => 'roster_19', 'search' => 'ابراهيم الحداد']))
            ->assertStatus(200)
            ->assertSee($emp->full_name_ar)
            ->assertDontSee($other->full_name_ar);

        // 4. بحث عبر REST API v1 بنفس التطبيع العربي وحماية محارف LIKE الخاصة (%, _)
        $rawToken = Str::random(64);
        ApiToken::create([
            'user_id'    => $user->user_id,
            'token_hash' => hash('sha256', $rawToken),
            'token_name' => 'Search Test Token',
            'abilities'  => 'read,write',
        ]);
        $headers = ['Authorization' => 'Bearer ' . $rawToken];

        $this->withHeaders($headers)
            ->getJson('/api/v1/employees/search?q=' . urlencode("ابراهيم الحداد {$uniqueCode}"))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee_id', $emp->employee_id);

        $this->withHeaders($headers)
            ->getJson('/api/v1/documents?search=' . urlencode("ادارة فاطمه {$uniqueCode}"))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // محارف % و _ المهربة يجب ألا تُطابق كل الصفوف!
        $this->withHeaders($headers)
            ->getJson('/api/v1/employees/search?q=' . urlencode('%%__'))
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_reference_cache_and_matrix_cache_invalidate_automatically_on_changes(): void
    {
        ReferenceCacheService::clearCache();
        StaffConstants::clearStatsCache();

        $org = $this->createOrgHierarchy();
        $vBefore = ReferenceCacheService::version();

        // تعبئة الكاش المرجعي والتحقق من استخدامه
        $ranks1 = ReferenceCacheService::academicRanks();
        $units1 = ReferenceCacheService::orgChildrenMap();
        $this->assertTrue(Cache::has('uas_ref_v' . $vBefore . '_academic_ranks_arr'));
        $this->assertArrayHasKey($org['facultyA']->organizational_unit_id, $units1);

        // تعديل عبر Eloquent يبطل إصدار كاش المراجع تلقائياً عبر Trait InvalidatesReferenceCache
        $newRank = AcademicRank::create([
            'rank_code'    => 'TST_RNK_' . Str::upper(Str::random(4)),
            'rank_name_ar' => 'رتبة بحثية اختبارية ' . Str::random(4),
            'rank_order'   => 99,
        ]);

        $vAfter = ReferenceCacheService::version();
        $this->assertGreaterThan($vBefore, $vAfter);

        $ranks2 = ReferenceCacheService::academicRanks();
        $this->assertCount($ranks1->count() + 1, $ranks2);
        $this->assertTrue($ranks2->contains('academic_rank_id', $newRank->academic_rank_id));

        // إضافة وحدة جديدة يبطل خريطة الأطفال تلقائياً (فلا تبقى بيانات قديمة لنطاق المستخدم)
        $deptNew = OrganizationalUnit::create([
            'parent_unit_id' => $org['facultyA']->organizational_unit_id,
            'unit_code'      => 'DEP_NEW_' . Str::upper(Str::random(4)),
            'unit_name_ar'   => 'قسم الذكاء الاصطناعي الاختباري',
            'unit_type'      => 'department',
            'is_active'      => true,
        ]);
        $units2 = ReferenceCacheService::orgChildrenMap();
        $this->assertContains($deptNew->organizational_unit_id, $units2[$org['facultyA']->organizational_unit_id] ?? []);

        // التحقق من تخزين مصفوفات ReportMatrixService في الكاش وإبطالها عبر StaffConstants::clearStatsCache()
        $matrixService = app(ReportMatrixService::class);
        $statsV1 = (int) Cache::get('uas_stats_version', 1);
        $matrixService->getMatrixEh5(null);
        $key = 'uas_v' . $statsV1 . '_matrix_eh5_' . md5(json_encode(null));
        $this->assertTrue(Cache::has($key));

        StaffConstants::clearStatsCache();
        $this->assertGreaterThan($statsV1, (int) Cache::get('uas_stats_version', 1));
    }

    public function test_reference_cache_works_with_database_store_and_serializable_classes_false(): void
    {
        $prevDefault = config('cache.default');
        config(['cache.default' => 'database']);

        try {
            ReferenceCacheService::clearCache();
            $v = ReferenceCacheService::version();

            // كتابة أولى في جدول cache الفعلي في PostgreSQL ثم قراءة ثانية عبر unserialize(allowed_classes=false)
            $ranksFirst = ReferenceCacheService::academicRanks();
            $ranksSecond = ReferenceCacheService::academicRanks();

            $this->assertGreaterThanOrEqual(1, $ranksSecond->count());
            $this->assertInstanceOf(AcademicRank::class, $ranksSecond->first());
            $this->assertSame($ranksFirst->pluck('academic_rank_id')->all(), $ranksSecond->pluck('academic_rank_id')->all());
            $this->assertTrue(Cache::store('database')->has('uas_ref_v' . $v . '_academic_ranks_arr'));

            $units = ReferenceCacheService::activeUnits();
            $this->assertInstanceOf(OrganizationalUnit::class, $units->first());
        } finally {
            config(['cache.default' => $prevDefault]);
        }
    }
}
