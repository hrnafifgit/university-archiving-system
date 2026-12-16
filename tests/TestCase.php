<?php

namespace Tests;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\AppointingAuthority;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ContractorContract;
use App\Models\DecisionType;
use App\Models\DocumentType;
use App\Models\Employee;
use App\Models\EmployeeUnitAssignment;
use App\Models\EmploymentRecord;
use App\Models\EmploymentStatus;
use App\Models\HourlyContractor;
use App\Models\JobGrade;
use App\Models\JobPosition;
use App\Models\JobTitle;
use App\Models\OrganizationalUnit;
use App\Models\PayrollRecord;
use App\Models\PayrollStatus;
use App\Models\QualificationLevel;
use App\Models\Specialization;
use App\Models\SystemCriticalOwner;
use App\Models\UnitType;
use App\Support\StaffConstants;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SystemAuthSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    private static bool $baseSeeded = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->ensureBaseSeeded();
    }

    private function ensureBaseSeeded(): void
    {
        if (self::$baseSeeded) {
            return;
        }

        if (
            AppRole::count() < 8
            || ! AppPermission::where('permission_code', 'employees.update')->exists()
            || ! AppRole::where('role_code', 'EMPLOYEE_SELF')->where('default_scope_level', 'self')->exists()
            || JobGrade::count() < 15
            || UnitType::count() === 0
            || OrganizationalUnit::count() === 0
            || DecisionType::count() === 0
        ) {
            $this->seed(DatabaseSeeder::class);
        }

        self::$baseSeeded = true;
    }

    protected function actingAsSuperAdmin(): AppUser
    {
        return $this->actingAsSystemOwner();
    }

    protected function actingAsSystemOwner(): AppUser
    {
        $this->seed(SystemAuthSeeder::class);

        $admin = AppUser::where('username', 'admin')->first();
        if (! $admin) {
            $admin = $this->createScopedUser('system', 'SUPER_ADMIN');
        }

        SystemCriticalOwner::query()->updateOrCreate(
            ['owner_key' => SystemCriticalOwner::PRIMARY_OWNER_KEY],
            [
                'user_id' => $admin->user_id,
                'assigned_by_user_id' => null,
                'reason' => 'Automated test fixture owner assignment.',
                'assigned_at' => now(),
            ]
        );

        return $this->actingAsAppUser($admin);
    }

    protected function actingAsAppUser(AppUser $user): AppUser
    {
        $user->load(['roles.permissions', 'directPermissions']);
        $sessionToken = $user->enforcesSingleActiveSession() ? bin2hex(random_bytes(16)) : null;
        session([
            'logged_user_id' => $user->user_id,
            'logged_session_token' => $sessionToken,
            'logged_session_issued_at' => ((int) round(microtime(true) * 1000)) + 10,
            'logged_username' => $user->username,
            'logged_role_code' => $user->roles->first()?->role_code ?? 'EMPLOYEE_SELF',
            'logged_role_codes' => $user->roles->pluck('role_code')->values()->all(),
            'logged_is_super_admin' => $user->isSuperAdmin(),
            'logged_is_self' => $user->isSelfOnly(),
            'logged_scope_level' => $user->scope_level,
            'logged_scope_unit_id' => $user->scope_unit_id,
            'logged_employee_id' => $user->employee_id,
            'logged_permissions' => $user->effectivePermissions(),
            'logged_last_activity_at' => now()->timestamp,
        ]);

        if ($sessionToken) {
            $user->forceFill(['active_session_id' => hash('sha256', $sessionToken)])->save();
        }

        return $user;
    }

    protected function createScopedUser(
        string $scopeLevel,
        string $roleCode,
        ?string $scopeUnitId = null,
        ?Employee $employee = null,
        string $dataDomain = 'all',
        array $directPermissionCodes = []
    ): AppUser {
        $this->seed(SystemAuthSeeder::class);

        $role = AppRole::where('role_code', $roleCode)->firstOrFail();
        $profile = StaffConstants::ROLE_PROFILES[$roleCode] ?? null;
        $resolvedDomain = $dataDomain !== 'all' ? $dataDomain : ($profile['data_domain'] ?? 'all');
        $resolvedScope = $scopeLevel === 'system' ? 'university' : $scopeLevel;
        $resolvedUnitId = $scopeUnitId;
        if ($resolvedScope === 'university' && empty($resolvedUnitId)) {
            $resolvedUnitId = OrganizationalUnit::rootUnitId();
        }

        $user = AppUser::create([
            'username' => strtolower($roleCode).'_'.Str::lower(Str::random(6)),
            'password_hash' => Hash::make('secret123'),
            'scope_level' => $resolvedScope,
            'scope_unit_id' => $resolvedUnitId,
            'data_domain' => $resolvedDomain,
            'employee_id' => $employee?->employee_id,
            'is_active' => true,
        ]);
        $user->roles()->sync([$role->role_id]);

        if (! empty($directPermissionCodes)) {
            $permIds = AppPermission::whereIn('permission_code', $directPermissionCodes)
                ->pluck('permission_id')
                ->all();
            $user->directPermissions()->sync($permIds);
        }

        return $user->load(['roles.permissions', 'directPermissions']);
    }

    protected function createOrgHierarchy(): array
    {
        $univTypeId = UnitType::where('scope_level', 'university')->value('unit_type_id') ?? UnitType::value('unit_type_id');
        $facTypeId = UnitType::where('is_top_branch', true)->value('unit_type_id') ?? $univTypeId;
        $deptTypeId = UnitType::where('scope_level', 'department')->value('unit_type_id') ?? $facTypeId;

        $root = OrganizationalUnit::whereNull('parent_unit_id')->first()
            ?? OrganizationalUnit::create([
                'unit_name_ar' => 'جامعة إب الاختبارية',
                'unit_type_id' => $univTypeId,
                'is_active' => true,
            ]);

        $facultyA = OrganizationalUnit::create([
            'parent_unit_id' => $root->organizational_unit_id,
            'unit_name_ar' => 'كلية الهندسة الاختبارية '.Str::random(3),
            'unit_type_id' => $facTypeId,
            'is_active' => true,
        ]);

        $deptA1 = OrganizationalUnit::create([
            'parent_unit_id' => $facultyA->organizational_unit_id,
            'unit_name_ar' => 'قسم الحاسوب '.Str::random(3),
            'unit_type_id' => $deptTypeId,
            'is_active' => true,
        ]);

        $deptA2 = OrganizationalUnit::create([
            'parent_unit_id' => $facultyA->organizational_unit_id,
            'unit_name_ar' => 'قسم المدني '.Str::random(3),
            'unit_type_id' => $deptTypeId,
            'is_active' => true,
        ]);

        $facultyB = OrganizationalUnit::create([
            'parent_unit_id' => $root->organizational_unit_id,
            'unit_name_ar' => 'كلية الطب الاختبارية '.Str::random(3),
            'unit_type_id' => $facTypeId,
            'is_active' => true,
        ]);

        $deptB1 = OrganizationalUnit::create([
            'parent_unit_id' => $facultyB->organizational_unit_id,
            'unit_name_ar' => 'قسم التشريح '.Str::random(3),
            'unit_type_id' => $deptTypeId,
            'is_active' => true,
        ]);

        return compact('root', 'facultyA', 'deptA1', 'deptA2', 'facultyB', 'deptB1');
    }

    protected function ensureLookupFixtures(): array
    {
        $status = EmploymentStatus::where('is_active_status', true)->first()
            ?? EmploymentStatus::create([
                'status_code' => 'ACTIVE',
                'status_name_ar' => 'على رأس العمل',
                'is_active_status' => true,
            ]);

        $jobPosition = JobPosition::first()
            ?? JobPosition::create([
                'position_code' => 'FIXED',
                'position_name_ar' => 'مثبت',
                'is_active' => true,
            ]);

        $payrollStatus = PayrollStatus::first()
            ?? PayrollStatus::create([
                'status_code' => 'CONTINUOUS',
                'status_name_ar' => 'مستمر',
                'scope' => 'all',
                'is_active' => true,
            ]);

        $rank = AcademicRank::where('rank_code', 'ASST_PROF')->first()
            ?? AcademicRank::orderByDesc('rank_order')->first()
            ?? AcademicRank::create([
                'rank_code' => 'ASST_PROF',
                'rank_name_ar' => 'أستاذ مساعد',
                'rank_order' => 3,
            ]);

        $jobTitle = JobTitle::whereNull('allowed_unit_type_ids')
            ->where('is_unique_per_unit', false)
            ->first()
            ?? JobTitle::create([
                'title_name_ar' => 'موظف مختص اختباري',
                'is_active' => true,
                'is_unique_per_unit' => false,
                'allowed_unit_type_ids' => null,
            ]);

        $jobGrade = JobGrade::where('grade_code', 'G5')->first()
            ?? JobGrade::first()
            ?? JobGrade::create([
                'grade_code' => 'G5',
                'grade_name_ar' => 'الدرجة الخامسة',
            ]);

        $spec = Specialization::first()
            ?? Specialization::create([
                'specialization_name_ar' => 'علوم الحاسوب',
                'specialization_type' => 'sub',
                'is_active' => true,
            ]);

        $qualLevelPhd = QualificationLevel::whereIn('level_code', ['DOCTORATE', 'PROF_DOCTORATE', 'PHD'])->first()
            ?? QualificationLevel::first()
            ?? QualificationLevel::create([
                'level_code' => 'PHD',
                'level_name_ar' => 'دكتوراه',
                'level_order' => 3,
            ]);

        $docType = DocumentType::where('type_code', '!=', 'PHOTO')->first()
            ?? DocumentType::create([
                'type_code' => 'TEST_DOC',
                'type_name_ar' => 'وثيقة رسمية اختبارية',
                'applies_to' => 'employee',
                'is_active' => true,
            ]);

        $decType = DecisionType::first()
            ?? DecisionType::create([
                'type_code' => 'APPOINTMENT',
                'type_name_ar' => 'قرار تعيين',
                'is_active' => true,
            ]);

        return compact(
            'status',
            'jobPosition',
            'payrollStatus',
            'rank',
            'jobTitle',
            'jobGrade',
            'spec',
            'qualLevelPhd',
            'docType',
            'decType'
        );
    }

    protected function createEmployeeInUnit(string $unitId, array $overrides = [], string $subtype = 'academic'): Employee
    {
        $lookups = $this->ensureLookupFixtures();
        $hourlyClass = $overrides['job_classification'] ?? 'administrative';
        unset($overrides['job_classification']);

        if ($subtype === 'dual') {
            $overrides['notes'] = Employee::appendDualNoteText($overrides['notes'] ?? null);
        }

        $authority = AppointingAuthority::firstOrCreate(
            ['name_ar' => 'جامعة إب'],
            ['is_active' => true]
        );

        unset(
            $overrides['initial_appointing_entity'],
            $overrides['is_active_record'],
            $overrides['approval_status']
        );

        $employee = Employee::create(array_merge([
            'employee_number' => $subtype === 'hourly' ? null : 'EMP'.random_int(10000, 99999).Str::upper(Str::random(2)),
            'national_id' => 'NAT'.random_int(100000, 999999).Str::upper(Str::random(2)),
            'full_name_ar' => 'د. موظف اختباري '.Str::random(5),
            'gender' => 'male',
            'phone_number' => '777000111',
            'first_appointment_date' => '2020-01-01',
            'appointing_authority_id' => $authority->appointing_authority_id,
            'exact_specialization_id' => $lookups['spec']->specialization_id,
            'appointment_qual_level_id' => $lookups['qualLevelPhd']->qualification_level_id,
        ], $overrides));

        if (in_array($subtype, ['academic', 'dual'], true)) {
            AcademicStaff::create([
                'employee_id' => $employee->employee_id,
                'academic_appointment_date' => '2024-01-01',
            ]);

            AcademicRankHistory::create([
                'employee_id' => $employee->employee_id,
                'academic_rank_id' => $lookups['rank']->academic_rank_id,
                'start_date' => '2024-01-01',
            ]);
        } elseif ($subtype === 'administrative') {
            AdministrativeStaff::create([
                'employee_id' => $employee->employee_id,
                'admin_appointment_date' => '2024-01-01',
            ]);
        } elseif ($subtype === 'hourly') {
            HourlyContractor::create([
                'employee_id' => $employee->employee_id,
                'first_contract_date' => '2024-01-01',
                'job_classification' => StaffConstants::normalizeHourlyClassification($hourlyClass),
            ]);
            ContractorContract::create([
                'employee_id' => $employee->employee_id,
                'contract_number' => 'CNT-'.random_int(10000, 99999),
                'contract_start_date' => '2024-01-01',
                'contract_end_date' => now()->addYear()->toDateString(),
                'weekly_hours' => 8,
            ]);
        }

        EmployeeUnitAssignment::create([
            'employee_id' => $employee->employee_id,
            'organizational_unit_id' => $unitId,
            'start_date' => '2024-01-01',
            'is_primary_unit' => true,
        ]);

        if ($subtype !== 'hourly') {
            EmploymentRecord::create([
                'employee_id' => $employee->employee_id,
                'employment_status_id' => $lookups['status']->employment_status_id,
                'job_position_id' => $lookups['jobPosition']->job_position_id,
                'job_title_id' => $lookups['jobTitle']->job_title_id,
                'start_date' => '2024-01-01',
                'is_primary' => true,
            ]);
        }

        if ($subtype === 'administrative') {
            AdministrativeGradeHistory::create([
                'employee_id' => $employee->employee_id,
                'job_grade_id' => $lookups['jobGrade']->job_grade_id,
                'start_date' => '2024-01-01',
                'is_current' => true,
            ]);
        }

        if ($subtype !== 'hourly') {
            PayrollRecord::create([
                'employee_id' => $employee->employee_id,
                'payroll_month' => '2026-01',
                'payroll_status_id' => $lookups['payrollStatus']->payroll_status_id,
                'job_title_id' => $lookups['jobTitle']->job_title_id,
                'job_grade_id' => $lookups['jobGrade']->job_grade_id,
            ]);
        }

        return $employee;
    }

    protected function fakePdf(string $filename = 'document.pdf', string $body = 'UAS Valid Test PDF'): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj<<>>endobj\n% {$body}\ntrailer<<>>\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($filename, $content);
    }
}
