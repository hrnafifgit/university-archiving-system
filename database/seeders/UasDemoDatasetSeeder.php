<?php

namespace Database\Seeders;

use App\Models\AcademicRank;
use App\Models\AcademicRankHistory;
use App\Models\AcademicStaff;
use App\Models\AdministrativeGradeHistory;
use App\Models\AdministrativeStaff;
use App\Models\AppointingAuthority;
use App\Models\AppPermission;
use App\Models\AppRole;
use App\Models\AppUser;
use App\Models\ChangeRequest;
use App\Models\ChangeRequestApproval;
use App\Models\ContractorContract;
use App\Models\Country;
use App\Models\DecisionType;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\Employee;
use App\Models\EmployeeDecision;
use App\Models\EmployeeQualification;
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
use App\Models\University;
use App\Services\OperationalAlertService;
use App\Support\StaffConstants;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * بذر بيانات افتراضية واقعية ومتكاملة لجامعة إب تغطي كافة حالات الكادر والأدوار الثمانية والوثائق والقرارات وسير العمل.
 */
class UasDemoDatasetSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() && ! filter_var(env('ALLOW_DEMO_SEEDER', false), FILTER_VALIDATE_BOOLEAN)) {
            throw new \RuntimeException('يُمنع تشغيل بذور البيانات التجريبية (UasDemoDatasetSeeder) في بيئة الإنتاج.');
        }

        $this->call([
            PersonnelRecordsMasterSeeder::class,
            SystemAuthSeeder::class,
        ]);

        DB::transaction(function (): void {
            $this->purgeLegacyAndPreviousDemoRecords();

            $lookups = $this->resolveLookups();
            $employees = $this->seedEmployees($lookups);
            $users = $this->seedUsers($employees, $lookups);
            $this->seedDecisionsDocumentsAndWorkflow($employees, $users, $lookups);
        });

        StaffConstants::clearStatsCache();
        app(OperationalAlertService::class)->scanAndCache(true);
    }

    private function purgeLegacyAndPreviousDemoRecords(): void
    {
        $demoUsernames = [
            'amjad',
            'ONE',
            'rector',
            'eng_admin',
            'med_admin',
            'hr_mgr',
            'acad_mgr',
            'archivist',
            'legal_mgr',
            'staff_self',
            'eng_cs_head',
        ];

        $demoEmployeeNumbers = [
            '1515645',
            '54652156',
            'EMP-1001', 'EMP-1002', 'EMP-1003', 'EMP-1004', 'EMP-1005', 'EMP-1006',
            'EMP-2001', 'EMP-2002', 'EMP-2003', 'EMP-2004', 'EMP-2005',
            'EMP-3001', 'EMP-3002',
        ];

        $demoEmployeeNames = [
            'م. حسام الدين عبد الله الجبري',
            'أ. منى غالب مرشد الشميري',
            'م. بلال نجيب ثابت الصبري',
        ];

        $empIds = Employee::whereIn('employee_number', $demoEmployeeNumbers)
            ->orWhereIn('full_name_ar', $demoEmployeeNames)
            ->pluck('employee_id')
            ->all();

        if (! empty($empIds)) {
            DB::table('app_users')
                ->where('username', 'admin')
                ->whereIn('employee_id', $empIds)
                ->update(['employee_id' => null]);
        }

        $userIds = AppUser::where('username', '!=', 'admin')
            ->where(function ($q) use ($demoUsernames, $empIds): void {
                $q->whereIn('username', $demoUsernames);
                if (! empty($empIds)) {
                    $q->orWhereIn('employee_id', $empIds);
                }
            })
            ->pluck('user_id')
            ->all();

        if (! empty($userIds)) {
            DB::table('system_critical_owners')->whereIn('user_id', $userIds)->delete();
            DB::table('user_permissions')->whereIn('user_id', $userIds)->delete();
            DB::table('user_roles')->whereIn('user_id', $userIds)->delete();
            DB::table('change_request_approvals')->whereIn('approver_user_id', $userIds)->delete();

            $userCrIds = DB::table('change_requests')->whereIn('requested_by_user_id', $userIds)->pluck('request_id')->all();
            if (! empty($userCrIds)) {
                DB::table('change_request_approvals')->whereIn('request_id', $userCrIds)->delete();
                DB::table('change_requests')->whereIn('request_id', $userCrIds)->delete();
            }
        }

        if (! empty($empIds)) {
            $crIds = DB::table('change_requests')->whereIn('employee_id', $empIds)->pluck('request_id')->all();
            if (! empty($crIds)) {
                DB::table('change_request_approvals')->whereIn('request_id', $crIds)->delete();
                DB::table('change_requests')->whereIn('request_id', $crIds)->delete();
            }

            $docIds = DB::table('documents')->whereIn('employee_id', $empIds)->pluck('document_id')->all();
            if (! empty($docIds)) {
                $keys = DB::table('document_versions')->whereIn('document_id', $docIds)->pluck('storage_key')->all();
                foreach ($keys as $key) {
                    if ($key && Storage::disk('local')->exists($key)) {
                        Storage::disk('local')->delete($key);
                    }
                }
                DB::table('document_versions')->whereIn('document_id', $docIds)->delete();
                DB::table('documents')->whereIn('document_id', $docIds)->delete();
            }

            $allDecIds = DB::table('employee_decision_members')->whereIn('employee_id', $empIds)->pluck('decision_id')->unique()->values()->all();
            if (! empty($allDecIds)) {
                DB::table('documents')->whereIn('decision_id', $allDecIds)->update(['decision_id' => null]);
                DB::table('employee_qualifications')->whereIn('dispatch_decision_id', $allDecIds)->update(['dispatch_decision_id' => null]);
                DB::table('employee_decision_members')->whereIn('decision_id', $allDecIds)->delete();
                DB::table('employee_decisions')->whereIn('decision_id', $allDecIds)->delete();
            }

            DB::table('employee_qualifications')->whereIn('employee_id', $empIds)->delete();
            DB::table('employment_records')->whereIn('employee_id', $empIds)->delete();
            DB::table('payroll_records')->whereIn('employee_id', $empIds)->delete();
            DB::table('employee_organizational_units')->whereIn('employee_id', $empIds)->delete();
            DB::table('academic_rank_histories')->whereIn('employee_id', $empIds)->delete();
            DB::table('administrative_grade_histories')->whereIn('employee_id', $empIds)->delete();
            DB::table('contractor_contracts')->whereIn('employee_id', $empIds)->delete();
            DB::table('academic_staff')->whereIn('employee_id', $empIds)->delete();
            DB::table('administrative_staff')->whereIn('employee_id', $empIds)->delete();
            DB::table('hourly_contractors')->whereIn('employee_id', $empIds)->delete();
        }

        if (! empty($userIds)) {
            DB::table('app_users')->whereIn('user_id', $userIds)->delete();
        }
        if (! empty($empIds)) {
            DB::table('employees')->whereIn('employee_id', $empIds)->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveLookups(): array
    {
        $ye = Country::where('iso_code', 'YE')->firstOrFail();
        $eg = Country::where('iso_code', 'EG')->first() ?? $ye;
        $my = Country::where('iso_code', 'MY')->first() ?? $ye;

        $ibbUniv = University::firstOrCreate(
            ['university_name_ar' => 'جامعة إب', 'country_id' => $ye->country_id],
            ['university_name_en' => 'Ibb University', 'is_active' => true]
        );
        $cairoUniv = University::firstOrCreate(
            ['university_name_ar' => 'جامعة القاهرة', 'country_id' => $eg->country_id],
            ['university_name_en' => 'Cairo University', 'is_active' => true]
        );
        $utmUniv = University::firstOrCreate(
            ['university_name_ar' => 'الجامعة التكنولوجية الماليزية (UTM)', 'country_id' => $my->country_id],
            ['university_name_en' => 'Universiti Teknologi Malaysia', 'is_active' => true]
        );

        $specGeneralCs = Specialization::firstOrCreate(
            ['specialization_name_ar' => 'علوم الحاسوب وتكنولوجيا المعلومات', 'specialization_type' => 'general'],
            ['specialization_name_en' => 'Computer Science & IT', 'is_active' => true]
        );
        $specSe = Specialization::firstOrCreate(
            ['specialization_name_ar' => 'هندسة البرمجيات والنظم', 'specialization_type' => 'sub'],
            ['parent_specialization_id' => $specGeneralCs->specialization_id, 'specialization_name_en' => 'Software Engineering', 'is_active' => true]
        );
        $specAi = Specialization::firstOrCreate(
            ['specialization_name_ar' => 'الذكاء الاصطناعي وعلوم البيانات', 'specialization_type' => 'sub'],
            ['parent_specialization_id' => $specGeneralCs->specialization_id, 'specialization_name_en' => 'Artificial Intelligence', 'is_active' => true]
        );
        $specMed = Specialization::firstOrCreate(
            ['specialization_name_ar' => 'الطب البشري والجراحة', 'specialization_type' => 'general'],
            ['specialization_name_en' => 'Medicine & Surgery', 'is_active' => true]
        );
        $specAdmin = Specialization::firstOrCreate(
            ['specialization_name_ar' => 'الإدارة العامة والمحاسبة', 'specialization_type' => 'general'],
            ['specialization_name_en' => 'Public Administration & Accounting', 'is_active' => true]
        );
        $specEng = Specialization::firstOrCreate(
            ['specialization_name_ar' => 'اللغة الإنجليزية والترجمة', 'specialization_type' => 'general'],
            ['specialization_name_en' => 'English Language & Translation', 'is_active' => true]
        );

        $unitsByName = OrganizationalUnit::all()->keyBy('unit_name_ar');
        $unitCodeToName = [
            'ENG' => 'كلية الهندسة وتكنولوجيا المعلومات',
            'MED' => 'كلية الطب والعلوم الصحية',
            'ENG_D1' => 'قسم علوم الحاسوب وتقنية المعلومات',
            'ENG_D2' => 'قسم هندسة البرمجيات',
            'ENG_D3' => 'قسم هندسة الشبكات والاتصالات',
            'ENG_D5' => 'قسم الهندسة المدنية',
            'MED_D1' => 'قسم الطب البشري',
            'MED_D2' => 'قسم المختبرات الطبية',
            'ADMIN_SCI_D1' => 'قسم إدارة الأعمال',
            'ADMIN_SCI_D2' => 'قسم المحاسبة',
            'ARTS_D3' => 'قسم اللغة الإنجليزية والترجمة',
            'DENT_D1' => 'قسم جراحة الفم والفكين',
            'EDU_D2' => 'قسم الأصول والإدارة التربوية',
            'COMP_CENTER_D2' => 'قسم شعبة الأنظمة والبرمجيات الأكاديمية',
            'LANG_CENTER_D1' => 'قسم شعبة اللغة الإنجليزية والترجمة',
            'PRESIDENCY_D1' => 'قسم الإدارة العامة للشؤون الأكاديمية',
            'PRESIDENCY_D2' => 'قسم الإدارة العامة للشؤون الإدارية',
        ];
        $units = collect($unitCodeToName)
            ->map(fn (string $name): OrganizationalUnit => $unitsByName->get($name) ?? $unitsByName->first());

        return [
            'countries' => ['YE' => $ye, 'EG' => $eg, 'MY' => $my],
            'universities' => ['ibb' => $ibbUniv, 'cairo' => $cairoUniv, 'utm' => $utmUniv],
            'specs' => ['cs' => $specGeneralCs, 'se' => $specSe, 'ai' => $specAi, 'med' => $specMed, 'admin' => $specAdmin, 'eng' => $specEng],
            'units' => $units,
            'ranks' => AcademicRank::all()->keyBy('rank_code'),
            'grades' => JobGrade::all()->keyBy('grade_code'),
            'titles' => JobTitle::all()->keyBy('title_name_ar'),
            'statuses' => EmploymentStatus::all()->keyBy('status_code'),
            'positions' => JobPosition::all()->keyBy('position_code'),
            'payrollStatuses' => PayrollStatus::all()->keyBy('status_code'),
            'qualLevels' => QualificationLevel::all()->keyBy('level_code'),
            'docTypes' => DocumentType::all()->keyBy('type_code'),
            'decTypes' => DecisionType::all()->keyBy('type_code'),
        ];
    }

    /**
     * @param  array<string, mixed>  $lookups
     * @return array<string, Employee>
     */
    private function seedEmployees(array $lookups): array
    {
        $units = $lookups['units'];
        $ranks = $lookups['ranks'];
        $grades = $lookups['grades'];
        $titles = $lookups['titles'];
        $statuses = $lookups['statuses'];
        $positions = $lookups['positions'];
        $payrollStatuses = $lookups['payrollStatuses'];
        $qualLevels = $lookups['qualLevels'];
        $specs = $lookups['specs'];
        $universities = $lookups['universities'];
        $countries = $lookups['countries'];
        $currMonth = now()->format('Y-m');
        $resolveAuthorityId = static fn (string $name): int => AppointingAuthority::firstOrCreate(
            ['name_ar' => trim($name)],
            ['is_active' => true]
        )->appointing_authority_id;

        $pickUnitTitle = static function (string $unitId, string $preferredTitle, string $fallbackTitle) use ($titles): string {
            $preferred = $titles[$preferredTitle] ?? null;
            if (! $preferred) {
                return $titles[$fallbackTitle]->job_title_id;
            }
            $occupied = DB::table('employment_records as er')
                ->join('employment_statuses as es', 'es.employment_status_id', '=', 'er.employment_status_id')
                ->join('employee_organizational_units as eou', 'eou.employee_id', '=', 'er.employee_id')
                ->where('er.job_title_id', $preferred->job_title_id)
                ->whereNull('er.end_date')
                ->where('es.is_active_status', true)
                ->whereNull('eou.end_date')
                ->where('eou.is_primary_unit', true)
                ->where('eou.organizational_unit_id', $unitId)
                ->exists();

            return $occupied ? $titles[$fallbackTitle]->job_title_id : $preferred->job_title_id;
        };

        $employees = [];

        // 1. أ.د. عبد الرحمن الشامي (أكاديمي مكتمل 100% + رئيس قسم + مدير الشؤون الأكاديمية)
        $emp1001 = Employee::create([
            'employee_number' => 'EMP-1001',
            'national_id' => '0101001001',
            'full_name_ar' => 'أ.د. عبد الرحمن محمد علي الشامي',
            'gender' => 'male',
            'date_of_birth' => '1975-03-14',
            'place_of_birth' => 'إب - المشنة',
            'phone_number' => '777100101',
            'address' => 'إب - شارع الجامعة',
            'email' => 'a.shami@ibb.edu.ye',
            'first_appointment_date' => '2004-09-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['ai']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
            'notes' => 'رئيس قسم علوم الحاسوب وعضو مجلس الكلية',
        ]);
        AcademicStaff::create(['employee_id' => $emp1001->employee_id, 'academic_appointment_date' => '2004-09-01']);
        AcademicRankHistory::create(['employee_id' => $emp1001->employee_id, 'academic_rank_id' => $ranks['ASST_PROF']->academic_rank_id, 'start_date' => '2012-01-01', 'end_date' => '2015-06-01']);
        AcademicRankHistory::create(['employee_id' => $emp1001->employee_id, 'academic_rank_id' => $ranks['ASSOC_PROF']->academic_rank_id, 'start_date' => '2015-06-01', 'end_date' => '2018-06-01']);
        AcademicRankHistory::create(['employee_id' => $emp1001->employee_id, 'academic_rank_id' => $ranks['PROF']->academic_rank_id, 'start_date' => '2018-06-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp1001->employee_id, 'organizational_unit_id' => $units['ENG_D1']->organizational_unit_id, 'start_date' => '2004-09-01', 'is_primary_unit' => true]);
        $emp1001TitleId = $pickUnitTitle($units['ENG_D1']->organizational_unit_id, 'رئيس قسم علمي', 'عضو هيئة تدريس');
        EmploymentRecord::create(['employee_id' => $emp1001->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $emp1001TitleId, 'start_date' => '2020-01-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp1001->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['CONTINUOUS']->payroll_status_id, 'job_title_id' => $emp1001TitleId]);
        EmployeeQualification::create(['employee_id' => $emp1001->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['cs']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'grade_or_gpa' => 'ممتاز مع مرتبة الشرف', 'graduation_date' => '1999-07-01']);
        EmployeeQualification::create(['employee_id' => $emp1001->employee_id, 'qualification_level_id' => $qualLevels['MASTER']->qualification_level_id, 'specialization_id' => $specs['ai']->specialization_id, 'university_id' => $universities['cairo']->university_id, 'grade_or_gpa' => 'ممتاز', 'graduation_date' => '2007-06-15']);
        EmployeeQualification::create(['employee_id' => $emp1001->employee_id, 'qualification_level_id' => $qualLevels['DOCTORATE']->qualification_level_id, 'specialization_id' => $specs['ai']->specialization_id, 'university_id' => $universities['cairo']->university_id, 'grade_or_gpa' => 'امتياز', 'graduation_date' => '2011-11-15']);
        $employees['1001'] = $emp1001;

        // 2. د. أمل المقطري (أكاديمية موفدة بالخارج)
        $emp1002 = Employee::create([
            'employee_number' => 'EMP-1002',
            'national_id' => '0101001002',
            'full_name_ar' => 'د. أمل سعيد يحيى المقطري',
            'gender' => 'female',
            'date_of_birth' => '1984-08-22',
            'place_of_birth' => 'تعز',
            'phone_number' => '777100102',
            'address' => 'إب - حي السبل',
            'email' => 'amal.maqtari@ibb.edu.ye',
            'first_appointment_date' => '2010-10-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['se']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
        ]);
        AcademicStaff::create(['employee_id' => $emp1002->employee_id, 'academic_appointment_date' => '2010-10-01']);
        AcademicRankHistory::create(['employee_id' => $emp1002->employee_id, 'academic_rank_id' => $ranks['ASSOC_PROF']->academic_rank_id, 'start_date' => '2022-03-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp1002->employee_id, 'organizational_unit_id' => $units['ENG_D2']->organizational_unit_id, 'start_date' => '2010-10-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp1002->employee_id, 'employment_status_id' => $statuses['SCHOLARSHIP_OUT']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['عضو هيئة تدريس']->job_title_id, 'start_date' => '2023-09-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp1002->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['SCHOLARSHIP']->payroll_status_id, 'job_title_id' => $titles['عضو هيئة تدريس']->job_title_id]);
        EmployeeQualification::create(['employee_id' => $emp1002->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['se']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2007-07-01']);
        EmployeeQualification::create(['employee_id' => $emp1002->employee_id, 'qualification_level_id' => $qualLevels['MASTER']->qualification_level_id, 'specialization_id' => $specs['se']->specialization_id, 'university_id' => $universities['utm']->university_id, 'graduation_date' => '2016-06-10']);
        $employees['1002'] = $emp1002;

        // 3. د. فؤاد الوصابي (أكاديمي كلية الطب — حساب موظف ذاتي + وثيقة سرية + إصداران)
        $emp1003 = Employee::create([
            'employee_number' => 'EMP-1003',
            'national_id' => '0101001003',
            'full_name_ar' => 'د. فؤاد حسين أحمد الوصابي',
            'gender' => 'male',
            'date_of_birth' => '1980-05-10',
            'place_of_birth' => 'إب - الظهار',
            'phone_number' => '777100103',
            'address' => 'إب - الدائري الغربي',
            'email' => 'f.wasabi@ibb.edu.ye',
            'first_appointment_date' => '2013-02-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['med']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
        ]);
        AcademicStaff::create(['employee_id' => $emp1003->employee_id, 'academic_appointment_date' => '2013-02-01']);
        AcademicRankHistory::create(['employee_id' => $emp1003->employee_id, 'academic_rank_id' => $ranks['ASST_PROF']->academic_rank_id, 'start_date' => '2019-09-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp1003->employee_id, 'organizational_unit_id' => $units['MED_D1']->organizational_unit_id, 'start_date' => '2013-02-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp1003->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['عضو هيئة تدريس']->job_title_id, 'start_date' => '2019-09-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp1003->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['CONTINUOUS']->payroll_status_id, 'job_title_id' => $titles['عضو هيئة تدريس']->job_title_id]);
        EmployeeQualification::create(['employee_id' => $emp1003->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['med']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2004-07-01']);
        EmployeeQualification::create(['employee_id' => $emp1003->employee_id, 'qualification_level_id' => $qualLevels['MASTER']->qualification_level_id, 'specialization_id' => $specs['med']->specialization_id, 'university_id' => $universities['cairo']->university_id, 'graduation_date' => '2012-06-01']);
        EmployeeQualification::create(['employee_id' => $emp1003->employee_id, 'qualification_level_id' => $qualLevels['DOCTORATE']->qualification_level_id, 'specialization_id' => $specs['med']->specialization_id, 'university_id' => $universities['cairo']->university_id, 'graduation_date' => '2019-04-01']);
        $employees['1003'] = $emp1003;

        // 4. أ. طارق الحميري (تفرغ علمي + كلية العلوم الإدارية)
        $emp1004 = Employee::create([
            'employee_number' => 'EMP-1004',
            'national_id' => '0101001004',
            'full_name_ar' => 'أ. طارق ناصر غالب الحميري',
            'gender' => 'male',
            'date_of_birth' => '1986-11-05',
            'place_of_birth' => 'إب',
            'phone_number' => '777100104',
            'address' => 'إب - شارع العدين',
            'email' => 't.himyari@ibb.edu.ye',
            'first_appointment_date' => '2014-09-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['admin']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
        ]);
        AcademicStaff::create(['employee_id' => $emp1004->employee_id, 'academic_appointment_date' => '2014-09-01']);
        AcademicRankHistory::create(['employee_id' => $emp1004->employee_id, 'academic_rank_id' => $ranks['TEACHING_ASST']->academic_rank_id, 'start_date' => '2014-09-01', 'end_date' => '2020-01-01']);
        AcademicRankHistory::create(['employee_id' => $emp1004->employee_id, 'academic_rank_id' => $ranks['LECTURER']->academic_rank_id, 'start_date' => '2020-01-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp1004->employee_id, 'organizational_unit_id' => $units['ADMIN_SCI_D2']->organizational_unit_id, 'start_date' => '2014-09-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp1004->employee_id, 'employment_status_id' => $statuses['SABBATICAL']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['عضو هيئة تدريس']->job_title_id, 'start_date' => '2025-10-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp1004->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['SABBATICAL']->payroll_status_id, 'job_title_id' => $titles['عضو هيئة تدريس']->job_title_id]);
        EmployeeQualification::create(['employee_id' => $emp1004->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['admin']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2009-07-01']);
        EmployeeQualification::create(['employee_id' => $emp1004->employee_id, 'qualification_level_id' => $qualLevels['MASTER']->qualification_level_id, 'specialization_id' => $specs['admin']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2019-11-20']);
        $employees['1004'] = $emp1004;

        // 5. أ. سارة العولقي (معيدة في الآداب — أرشيف ناقص جزئياً لاختبار الامتثال)
        $emp1005 = Employee::create([
            'employee_number' => 'EMP-1005',
            'national_id' => '0101001005',
            'full_name_ar' => 'أ. سارة عبد الله صالح العولقي',
            'gender' => 'female',
            'date_of_birth' => '1995-01-18',
            'place_of_birth' => 'إب',
            'phone_number' => '777100105',
            'first_appointment_date' => '2022-02-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['eng']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
        ]);
        AcademicStaff::create(['employee_id' => $emp1005->employee_id, 'academic_appointment_date' => '2022-02-01']);
        AcademicRankHistory::create(['employee_id' => $emp1005->employee_id, 'academic_rank_id' => $ranks['TEACHING_ASST']->academic_rank_id, 'start_date' => '2022-02-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp1005->employee_id, 'organizational_unit_id' => $units['ARTS_D3']->organizational_unit_id, 'start_date' => '2022-02-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp1005->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['معيد / عضو هيئة تدريس مساعد']->job_title_id, 'start_date' => '2022-02-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp1005->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['CONTINUOUS']->payroll_status_id, 'job_title_id' => $titles['معيد / عضو هيئة تدريس مساعد']->job_title_id]);
        EmployeeQualification::create(['employee_id' => $emp1005->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['eng']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2020-07-01']);
        $employees['1005'] = $emp1005;

        // 6. أ.د. يحيى الزبيري (متقاعد / مؤرشف لاختبار الأرشيف وإعادة التنشيط)
        $emp1006 = Employee::create([
            'employee_number' => 'EMP-1006',
            'national_id' => '0101001006',
            'full_name_ar' => 'أ.د. يحيى محسن قائد الزبيري',
            'gender' => 'male',
            'date_of_birth' => '1958-04-02',
            'place_of_birth' => 'إب - يريم',
            'phone_number' => '777100106',
            'first_appointment_date' => '1996-09-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
        ]);
        AcademicStaff::create(['employee_id' => $emp1006->employee_id, 'academic_appointment_date' => '1996-09-01']);
        AcademicRankHistory::create(['employee_id' => $emp1006->employee_id, 'academic_rank_id' => $ranks['PROF']->academic_rank_id, 'start_date' => '2010-01-01', 'end_date' => '2025-12-31']);
        EmployeeUnitAssignment::create(['employee_id' => $emp1006->employee_id, 'organizational_unit_id' => $units['ENG_D5']->organizational_unit_id, 'start_date' => '1996-09-01', 'end_date' => '2025-12-31', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp1006->employee_id, 'employment_status_id' => $statuses['RETIRED']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['عضو هيئة تدريس']->job_title_id, 'start_date' => '2025-12-31', 'end_date' => '2025-12-31', 'is_primary' => true]);
        $employees['1006'] = $emp1006;

        // 7. أ. خالد الفضلي (إداري - مدير عام الموارد البشرية G3)
        $emp2001 = Employee::create([
            'employee_number' => 'EMP-2001',
            'national_id' => '0202002001',
            'full_name_ar' => 'أ. خالد صالح أحمد الفضلي',
            'gender' => 'male',
            'date_of_birth' => '1979-06-12',
            'place_of_birth' => 'إب',
            'phone_number' => '777200201',
            'address' => 'إب - شارع تعز',
            'email' => 'k.fadli@ibb.edu.ye',
            'first_appointment_date' => '2005-05-01',
            'appointing_authority_id' => $resolveAuthorityId('وزارة الخدمة المدنية'),
            'exact_specialization_id' => $specs['admin']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
        ]);
        AdministrativeStaff::create(['employee_id' => $emp2001->employee_id, 'admin_appointment_date' => '2005-05-01']);
        AdministrativeGradeHistory::create(['employee_id' => $emp2001->employee_id, 'job_grade_id' => $grades['G5']->job_grade_id, 'start_date' => '2014-01-01', 'end_date' => '2021-01-01']);
        AdministrativeGradeHistory::create(['employee_id' => $emp2001->employee_id, 'job_grade_id' => $grades['G3']->job_grade_id, 'start_date' => '2021-01-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp2001->employee_id, 'organizational_unit_id' => $units['PRESIDENCY_D2']->organizational_unit_id, 'start_date' => '2005-05-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp2001->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['مدير عام']->job_title_id, 'start_date' => '2021-01-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp2001->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['CONTINUOUS']->payroll_status_id, 'job_title_id' => $titles['مدير عام']->job_title_id, 'job_grade_id' => $grades['G3']->job_grade_id]);
        EmployeeQualification::create(['employee_id' => $emp2001->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['admin']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2003-07-01']);
        $employees['2001'] = $emp2001;

        // 8. أ. نادية السعيدي (إداري - مدير إدارة G4)
        $emp2002 = Employee::create([
            'employee_number' => 'EMP-2002',
            'national_id' => '0202002002',
            'full_name_ar' => 'أ. نادية محمد حسن السعيدي',
            'gender' => 'female',
            'date_of_birth' => '1983-09-25',
            'place_of_birth' => 'إب',
            'phone_number' => '777200202',
            'address' => 'إب - شارع الدائري',
            'email' => 'n.saidi@ibb.edu.ye',
            'first_appointment_date' => '2009-03-15',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['admin']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
        ]);
        AdministrativeStaff::create(['employee_id' => $emp2002->employee_id, 'admin_appointment_date' => '2009-03-15']);
        AdministrativeGradeHistory::create(['employee_id' => $emp2002->employee_id, 'job_grade_id' => $grades['G4']->job_grade_id, 'start_date' => '2020-07-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp2002->employee_id, 'organizational_unit_id' => $units['PRESIDENCY_D1']->organizational_unit_id, 'start_date' => '2009-03-15', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp2002->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['مدير إدارة']->job_title_id, 'start_date' => '2020-07-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp2002->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['CONTINUOUS']->payroll_status_id, 'job_title_id' => $titles['مدير إدارة']->job_title_id, 'job_grade_id' => $grades['G4']->job_grade_id]);
        EmployeeQualification::create(['employee_id' => $emp2002->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['admin']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2006-07-01']);
        EmployeeQualification::create(['employee_id' => $emp2002->employee_id, 'qualification_level_id' => $qualLevels['MASTER']->qualification_level_id, 'specialization_id' => $specs['admin']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2018-06-01']);
        $employees['2002'] = $emp2002;

        // 9. د. مازن الشرعبي (إداري يحمل دكتوراه — لاختبار تضارب المسار conflict=1)
        $emp2003 = Employee::create([
            'employee_number' => 'EMP-2003',
            'national_id' => '0202002003',
            'full_name_ar' => 'د. مازن عبده سيف الشرعبي',
            'gender' => 'male',
            'date_of_birth' => '1982-12-03',
            'place_of_birth' => 'تعز',
            'phone_number' => '777200203',
            'first_appointment_date' => '2011-04-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['admin']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
            'notes' => 'حاصل على الدكتوراه أثناء الخدمة الإدارية',
        ]);
        AdministrativeStaff::create(['employee_id' => $emp2003->employee_id, 'admin_appointment_date' => '2011-04-01']);
        AdministrativeGradeHistory::create(['employee_id' => $emp2003->employee_id, 'job_grade_id' => $grades['G5']->job_grade_id, 'start_date' => '2021-01-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp2003->employee_id, 'organizational_unit_id' => $units['ADMIN_SCI_D1']->organizational_unit_id, 'start_date' => '2011-04-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp2003->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['أخصائي شؤون إدارية']->job_title_id, 'start_date' => '2021-01-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp2003->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['CONTINUOUS']->payroll_status_id, 'job_title_id' => $titles['أخصائي شؤون إدارية']->job_title_id, 'job_grade_id' => $grades['G5']->job_grade_id]);
        EmployeeQualification::create(['employee_id' => $emp2003->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['admin']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2005-07-01']);
        EmployeeQualification::create(['employee_id' => $emp2003->employee_id, 'qualification_level_id' => $qualLevels['MASTER']->qualification_level_id, 'specialization_id' => $specs['admin']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2015-06-01']);
        EmployeeQualification::create(['employee_id' => $emp2003->employee_id, 'qualification_level_id' => $qualLevels['DOCTORATE']->qualification_level_id, 'specialization_id' => $specs['admin']->specialization_id, 'university_id' => $universities['cairo']->university_id, 'graduation_date' => '2024-05-20']);
        $employees['2003'] = $emp2003;

        // 10. أ. وليد الحداد (إداري - بدون كشف راتب للشهر الحالي وملفه فارغ من الوثائق)
        $emp2004 = Employee::create([
            'employee_number' => 'EMP-2004',
            'national_id' => '0202002004',
            'full_name_ar' => 'أ. وليد علي قاسم الحداد',
            'gender' => 'male',
            'date_of_birth' => '1991-02-14',
            'phone_number' => '777200204',
            'first_appointment_date' => '2019-06-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
        ]);
        AdministrativeStaff::create(['employee_id' => $emp2004->employee_id, 'admin_appointment_date' => '2019-06-01']);
        AdministrativeGradeHistory::create(['employee_id' => $emp2004->employee_id, 'job_grade_id' => $grades['G7']->job_grade_id, 'start_date' => '2019-06-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp2004->employee_id, 'organizational_unit_id' => $units['DENT_D1']->organizational_unit_id, 'start_date' => '2019-06-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp2004->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $titles['أخصائي شؤون إدارية']->job_title_id, 'start_date' => '2019-06-01', 'is_primary' => true]);
        $employees['2004'] = $emp2004;

        // 11. أ. سميرة الأغبري (طلب اعتماد إداري معلق — مُرجأ الإنشاء وفق الهيكلة الجديدة)
        $employees['pending_2005'] = [
            'staff_type' => 'administrative',
            'employee_number' => 'EMP-2005',
            'national_id' => '0202002005',
            'full_name_ar' => 'أ. سميرة لطف عبد القادر الأغبري',
            'gender' => 'female',
            'date_of_birth' => '1993-07-08',
            'phone_number' => '777200205',
            'first_appointment_date' => now()->subDays(3)->toDateString(),
            'appointing_authority_id' => $resolveAuthorityId('كلية التربية - إب'),
            'organizational_unit_id' => $units['EDU_D2']->organizational_unit_id,
            'job_grade_id' => $grades['G6']->job_grade_id,
            'employment_status_id' => $statuses['ACTIVE']->employment_status_id,
            'job_position_id' => $positions['PERMANENT']->job_position_id,
            'job_title_id' => $titles['أخصائي شؤون إدارية']->job_title_id,
        ];

        // 12. د. عادل المخلافي (مزدوج الصفة: أكاديمي + إداري، عميد كلية الهندسة)
        $emp3001 = Employee::create([
            'employee_number' => 'EMP-3001',
            'national_id' => '0303003001',
            'full_name_ar' => 'د. عادل يحيى محمد المخلافي',
            'gender' => 'male',
            'date_of_birth' => '1977-10-19',
            'place_of_birth' => 'إب - جبلة',
            'phone_number' => '777300301',
            'address' => 'إب - حي الجامعة',
            'email' => 'a.makhlafi@ibb.edu.ye',
            'first_appointment_date' => '2007-09-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['cs']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
            'notes' => '[مزدوج: يمارس مهاماً أكاديمية وإدارية]',
        ]);
        AcademicStaff::create(['employee_id' => $emp3001->employee_id, 'academic_appointment_date' => '2007-09-01']);
        AcademicRankHistory::create(['employee_id' => $emp3001->employee_id, 'academic_rank_id' => $ranks['ASSOC_PROF']->academic_rank_id, 'start_date' => '2020-02-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp3001->employee_id, 'organizational_unit_id' => $units['ENG_D3']->organizational_unit_id, 'start_date' => '2007-09-01', 'end_date' => '2022-12-31', 'is_primary_unit' => false]);
        EmployeeUnitAssignment::create(['employee_id' => $emp3001->employee_id, 'organizational_unit_id' => $units['ENG']->organizational_unit_id, 'start_date' => '2023-01-01', 'is_primary_unit' => true]);
        $emp3001TitleId = $pickUnitTitle($units['ENG']->organizational_unit_id, 'عميد كلية', 'عضو هيئة تدريس');
        EmploymentRecord::create(['employee_id' => $emp3001->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $emp3001TitleId, 'start_date' => '2023-01-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp3001->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['CONTINUOUS']->payroll_status_id, 'job_title_id' => $emp3001TitleId, 'job_grade_id' => $grades['G2']->job_grade_id]);
        EmployeeQualification::create(['employee_id' => $emp3001->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['cs']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2001-07-01']);
        EmployeeQualification::create(['employee_id' => $emp3001->employee_id, 'qualification_level_id' => $qualLevels['MASTER']->qualification_level_id, 'specialization_id' => $specs['cs']->specialization_id, 'university_id' => $universities['utm']->university_id, 'graduation_date' => '2010-06-01']);
        EmployeeQualification::create(['employee_id' => $emp3001->employee_id, 'qualification_level_id' => $qualLevels['DOCTORATE']->qualification_level_id, 'specialization_id' => $specs['cs']->specialization_id, 'university_id' => $universities['utm']->university_id, 'graduation_date' => '2015-08-01']);
        $employees['3001'] = $emp3001;

        // 13. د. ريم السقاف (مزدوجة الصفة: أكاديمية + إدارية، كلية الطب)
        $emp3002 = Employee::create([
            'employee_number' => 'EMP-3002',
            'national_id' => '0303003002',
            'full_name_ar' => 'د. ريم عبد القوي ثابت السقاف',
            'gender' => 'female',
            'date_of_birth' => '1981-04-11',
            'place_of_birth' => 'عدن',
            'phone_number' => '777300302',
            'email' => 'r.alsaggaf@ibb.edu.ye',
            'first_appointment_date' => '2011-10-01',
            'appointing_authority_id' => $resolveAuthorityId('جامعة إب'),
            'exact_specialization_id' => $specs['med']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
            'notes' => '[مزدوج: يمارس مهاماً أكاديمية وإدارية]',
        ]);
        AcademicStaff::create(['employee_id' => $emp3002->employee_id, 'academic_appointment_date' => '2011-10-01']);
        AcademicRankHistory::create(['employee_id' => $emp3002->employee_id, 'academic_rank_id' => $ranks['ASST_PROF']->academic_rank_id, 'start_date' => '2020-01-01']);
        EmployeeUnitAssignment::create(['employee_id' => $emp3002->employee_id, 'organizational_unit_id' => $units['MED_D2']->organizational_unit_id, 'start_date' => '2011-10-01', 'end_date' => '2023-12-31', 'is_primary_unit' => false]);
        EmployeeUnitAssignment::create(['employee_id' => $emp3002->employee_id, 'organizational_unit_id' => $units['MED']->organizational_unit_id, 'start_date' => '2024-01-01', 'is_primary_unit' => true]);
        $emp3002TitleId = $pickUnitTitle($units['MED']->organizational_unit_id, 'نائب عميد', 'عضو هيئة تدريس');
        EmploymentRecord::create(['employee_id' => $emp3002->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['PERMANENT']->job_position_id, 'job_title_id' => $emp3002TitleId, 'start_date' => '2024-01-01', 'is_primary' => true]);
        PayrollRecord::create(['employee_id' => $emp3002->employee_id, 'payroll_month' => $currMonth, 'payroll_status_id' => $payrollStatuses['CONTINUOUS']->payroll_status_id, 'job_title_id' => $emp3002TitleId, 'job_grade_id' => $grades['G4']->job_grade_id]);
        EmployeeQualification::create(['employee_id' => $emp3002->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['med']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2005-07-01']);
        EmployeeQualification::create(['employee_id' => $emp3002->employee_id, 'qualification_level_id' => $qualLevels['MASTER']->qualification_level_id, 'specialization_id' => $specs['med']->specialization_id, 'university_id' => $universities['cairo']->university_id, 'graduation_date' => '2013-06-01']);
        EmployeeQualification::create(['employee_id' => $emp3002->employee_id, 'qualification_level_id' => $qualLevels['DOCTORATE']->qualification_level_id, 'specialization_id' => $specs['med']->specialization_id, 'university_id' => $universities['cairo']->university_id, 'graduation_date' => '2019-11-01']);
        $employees['3002'] = $emp3002;

        // 14. م. حسام الجبري (متعاقد بالساعة — عقدان: قديم منتهٍ + حالي ينتهي خلال 12 يوماً)
        $emp4001 = Employee::create([
            'employee_number' => null,
            'national_id' => '0404004001',
            'full_name_ar' => 'م. حسام الدين عبد الله الجبري',
            'gender' => 'male',
            'date_of_birth' => '1990-08-30',
            'phone_number' => '777400401',
            'email' => 'h.jabri@ibb.edu.ye',
            'first_appointment_date' => '2024-09-01',
            'appointing_authority_id' => $resolveAuthorityId('كلية الهندسة وتكنولوجيا المعلومات'),
            'exact_specialization_id' => $specs['se']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['BACHELOR']->qualification_level_id,
        ]);
        HourlyContractor::create([
            'employee_id' => $emp4001->employee_id,
            'first_contract_date' => '2024-09-01',
            'job_classification' => 'academic',
        ]);
        ContractorContract::create([
            'employee_id' => $emp4001->employee_id,
            'contract_number' => 'CNT-2024-018',
            'weekly_hours' => 12,
            'contract_start_date' => '2024-09-01',
            'contract_end_date' => '2025-06-30',
            'notes' => 'عقد تدريس الفصلين الأول والثاني للعام الجامعي السابق',
        ]);
        $activeContract4001 = ContractorContract::create([
            'employee_id' => $emp4001->employee_id,
            'contract_number' => 'CNT-2026-104',
            'weekly_hours' => 14,
            'contract_start_date' => now()->subMonths(3)->toDateString(),
            'contract_end_date' => now()->addDays(12)->toDateString(),
            'notes' => 'عقد تدريس مقررات برمجة الويب والهندسة العكسية',
        ]);
        EmployeeUnitAssignment::create(['employee_id' => $emp4001->employee_id, 'organizational_unit_id' => $units['ENG_D1']->organizational_unit_id, 'start_date' => '2024-09-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp4001->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['CONTRACT']->job_position_id, 'job_title_id' => $titles['محاضر متعاقد بالساعات']->job_title_id, 'start_date' => '2024-09-01', 'is_primary' => true]);
        EmployeeQualification::create(['employee_id' => $emp4001->employee_id, 'qualification_level_id' => $qualLevels['BACHELOR']->qualification_level_id, 'specialization_id' => $specs['se']->specialization_id, 'university_id' => $universities['ibb']->university_id, 'graduation_date' => '2014-07-01']);
        $employees['4001'] = $emp4001;
        $employees['4001_contract'] = $activeContract4001;

        // 15. أ. منى الشميري (متعاقدة بالساعات — عقد منتهٍ منذ 10 أيام)
        $emp4002 = Employee::create([
            'employee_number' => null,
            'national_id' => '0404004002',
            'full_name_ar' => 'أ. منى غالب مرشد الشميري',
            'gender' => 'female',
            'date_of_birth' => '1989-03-04',
            'phone_number' => '777400402',
            'first_appointment_date' => '2025-01-01',
            'appointing_authority_id' => $resolveAuthorityId('مركز اللغات والترجمة'),
            'exact_specialization_id' => $specs['eng']->specialization_id,
            'appointment_qual_level_id' => $qualLevels['MASTER']->qualification_level_id,
        ]);
        HourlyContractor::create([
            'employee_id' => $emp4002->employee_id,
            'first_contract_date' => '2025-01-01',
            'job_classification' => 'academic',
        ]);
        ContractorContract::create([
            'employee_id' => $emp4002->employee_id,
            'contract_number' => 'CNT-2026-052',
            'weekly_hours' => 20,
            'contract_start_date' => now()->subMonths(6)->toDateString(),
            'contract_end_date' => now()->subDays(10)->toDateString(),
            'notes' => 'عقد تدريس دورات التوفل والترجمة الفورية',
        ]);
        EmployeeUnitAssignment::create(['employee_id' => $emp4002->employee_id, 'organizational_unit_id' => $units['LANG_CENTER_D1']->organizational_unit_id, 'start_date' => '2025-01-01', 'is_primary_unit' => true]);
        EmploymentRecord::create(['employee_id' => $emp4002->employee_id, 'employment_status_id' => $statuses['ACTIVE']->employment_status_id, 'job_position_id' => $positions['CONTRACT']->job_position_id, 'job_title_id' => $titles['محاضر متعاقد بالساعات']->job_title_id, 'start_date' => '2025-01-01', 'is_primary' => true]);
        $employees['4002'] = $emp4002;

        // 16. م. بلال الصبري (طلب اعتماد متعاقد فني معلق — مُرجأ الإنشاء وفق الهيكلة الجديدة)
        $employees['pending_4003'] = [
            'staff_type' => 'contractor',
            'national_id' => '0404004003',
            'full_name_ar' => 'م. بلال نجيب ثابت الصبري',
            'gender' => 'male',
            'date_of_birth' => '1994-11-12',
            'phone_number' => '777400403',
            'first_appointment_date' => now()->subDays(2)->toDateString(),
            'appointing_authority_id' => $resolveAuthorityId('مركز الحاسوب وتقنية المعلومات'),
            'organizational_unit_id' => $units['COMP_CENTER_D2']->organizational_unit_id,
            'job_classification' => 'administrative',
            'contract_number' => 'CNT-2026-211',
            'weekly_hours' => 30,
            'contract_start_date' => now()->toDateString(),
            'contract_end_date' => now()->addMonths(6)->toDateString(),
            'notes' => 'دعم فني وصيانة الشبكات والخوادم',
        ];

        return $employees;
    }

    /**
     * @param  array<string, Employee>  $employees
     * @param  array<string, mixed>  $lookups
     * @return array<string, AppUser>
     */
    private function seedUsers(array $employees, array $lookups): array
    {
        $roles = AppRole::all()->keyBy('role_code');
        $units = $lookups['units'];
        $password = Hash::make((string) env('UAS_DEMO_DEFAULT_PASSWORD', 'Uas@2026'));

        $rootUnitId = OrganizationalUnit::rootUnitId();
        $accountsSpec = [
            'rector' => [
                'role' => 'UNIVERSITY_LEADERSHIP',
                'scope_level' => 'university',
                'data_domain' => 'all',
                'allowed_staff_types' => ['all'],
                'unit_id' => $rootUnitId,
                'employee_id' => null,
            ],
            'eng_admin' => [
                'role' => 'FACULTY_ADMIN',
                'scope_level' => 'faculty',
                'data_domain' => 'all',
                'allowed_staff_types' => ['all'],
                'is_unit_manager' => true,
                'unit_id' => $units['ENG']->organizational_unit_id,
                'employee_id' => $employees['3001']->employee_id,
            ],
            'med_admin' => [
                'role' => 'FACULTY_ADMIN',
                'scope_level' => 'faculty',
                'data_domain' => 'all',
                'allowed_staff_types' => ['all'],
                'is_unit_manager' => true,
                'unit_id' => $units['MED']->organizational_unit_id,
                'employee_id' => $employees['3002']->employee_id,
            ],
            'hr_mgr' => [
                'role' => 'HR_MANAGER',
                'scope_level' => 'university',
                'data_domain' => 'administrative',
                'allowed_staff_types' => ['administrative'],
                'unit_id' => $rootUnitId,
                'employee_id' => $employees['2001']->employee_id,
            ],
            'acad_mgr' => [
                'role' => 'ACADEMIC_AFFAIRS_MANAGER',
                'scope_level' => 'university',
                'data_domain' => 'academic',
                'allowed_staff_types' => ['academic'],
                'unit_id' => $rootUnitId,
                'employee_id' => $employees['1001']->employee_id,
            ],
            'archivist' => [
                'role' => 'ARCHIVE_OFFICER',
                'scope_level' => 'university',
                'data_domain' => 'all',
                'allowed_staff_types' => ['all'],
                'unit_id' => $rootUnitId,
                'employee_id' => $employees['2002']->employee_id,
            ],
            'legal_mgr' => [
                'role' => 'LEGAL_AFFAIRS',
                'scope_level' => 'university',
                'data_domain' => 'legal',
                'allowed_staff_types' => ['all'],
                'unit_id' => $rootUnitId,
                'employee_id' => null,
            ],
            'staff_self' => [
                'role' => 'EMPLOYEE_SELF',
                'scope_level' => 'self',
                'data_domain' => 'self',
                'allowed_staff_types' => [],
                'unit_id' => null,
                'employee_id' => $employees['1003']->employee_id,
            ],
            'eng_cs_head' => [
                'role' => 'FACULTY_ADMIN',
                'scope_level' => 'department',
                'data_domain' => 'all',
                'allowed_staff_types' => ['all'],
                'unit_id' => $units['ENG_D1']->organizational_unit_id,
                'employee_id' => null,
                'direct_permissions' => ['master_data.view', 'master_data.create', 'master_data.update'],
            ],
        ];

        $users = [
            'admin' => AppUser::where('username', 'admin')->firstOrFail(),
        ];

        foreach ($accountsSpec as $username => $spec) {
            $user = AppUser::create([
                'username' => $username,
                'password_hash' => $password,
                'is_active' => true,
                'scope_level' => $spec['scope_level'],
                'scope_unit_id' => $spec['unit_id'],
                'is_unit_manager' => (bool) ($spec['is_unit_manager'] ?? false),
                'data_domain' => $spec['data_domain'],
                'allowed_staff_types' => $spec['allowed_staff_types'],
                'employee_id' => $spec['employee_id'],
            ]);

            $user->roles()->sync([$roles[$spec['role']]->role_id]);

            if (! empty($spec['direct_permissions'])) {
                $permIds = AppPermission::whereIn('permission_code', $spec['direct_permissions'])
                    ->pluck('permission_id')
                    ->all();
                $user->directPermissions()->sync($permIds);
            }

            $users[$username] = $user;
        }

        return $users;
    }

    /**
     * @param  array<string, Employee>  $employees
     * @param  array<string, AppUser>  $users
     * @param  array<string, mixed>  $lookups
     */
    private function seedDecisionsDocumentsAndWorkflow(array $employees, array $users, array $lookups): void
    {
        $decTypes = $lookups['decTypes'];
        $docTypes = $lookups['docTypes'];
        $year = (int) date('Y');

        // 1. قرارات فردية وجماعية مرتبطة بوثائقها (في معاملة واحدة للامتثال لـ trg_require_document_for_decision)
        [$decAppoint1001, $decDispatch1002, $decCommitteeGroup] = DB::transaction(function () use ($decTypes, $docTypes, $employees, $year) {
            $decAppoint1001 = EmployeeDecision::create([
                'decision_type_id' => $decTypes['APPOINTMENT']->decision_type_id,
                'decision_number' => "ق/ر/{$year}/101",
                'annual_number' => '101',
                'decision_year' => $year,
                'issue_date' => '2020-01-01',
                'effective_start_date' => '2020-01-01',
                'is_valid' => true,
                'statement' => 'تكليف أ.د. عبد الرحمن الشامي برئاسة قسم علوم الحاسوب وتقنية المعلومات',
                'created_at' => now(),
            ]);
            $decAppoint1001->employees()->sync([$employees['1001']->employee_id]);
            $this->storeSamplePdfDoc($employees['1001'], $docTypes['APPOINTMENT_DECISION']->document_type_id, 'قرار التعيين الرسمي - '.$employees['1001']->full_name_ar, 'DEC-'.$employees['1001']->employee_number, $decAppoint1001->decision_id);

            $decDispatch1002 = EmployeeDecision::create([
                'decision_type_id' => $decTypes['SCHOLARSHIP']->decision_type_id,
                'decision_number' => "ق/إيفاد/{$year}/102",
                'annual_number' => '102',
                'decision_year' => $year,
                'issue_date' => '2023-08-15',
                'effective_start_date' => '2023-09-01',
                'effective_end_date' => now()->addDays(20)->toDateString(),
                'is_valid' => true,
                'statement' => 'قرار إيفاد د. أمل المقطري بالخارج وتمديد البعثة البحثية',
                'created_at' => now(),
            ]);
            $decDispatch1002->employees()->sync([$employees['1002']->employee_id]);
            $employees['1002']->qualifications()->update(['dispatch_decision_id' => $decDispatch1002->decision_id]);
            $this->storeSamplePdfDoc($employees['1002'], $docTypes['SCHOLARSHIP_DECISION']->document_type_id, 'وثيقة قرار الإيفاد بالخارج', 'DISP-1002', $decDispatch1002->decision_id);

            $decCommitteeGroup = EmployeeDecision::create([
                'decision_type_id' => $decTypes['COMMITTEES']->decision_type_id,
                'decision_number' => "ق/لجنة/{$year}/103",
                'annual_number' => '103',
                'decision_year' => $year,
                'issue_date' => now()->subDays(15)->toDateString(),
                'effective_start_date' => now()->subDays(15)->toDateString(),
                'effective_end_date' => now()->addMonths(4)->toDateString(),
                'is_valid' => true,
                'statement' => 'تشكيل لجنة تطوير المناهج والاعتماد الأكاديمي بكلية الهندسة',
                'notes' => 'قرار جماعي يشمل عميد الكلية ورئيس القسم وأحد الإداريين',
                'created_at' => now(),
            ]);
            $decCommitteeGroup->employees()->sync([
                $employees['1001']->employee_id,
                $employees['3001']->employee_id,
                $employees['2001']->employee_id,
            ]);
            $this->storeSamplePdfDoc($employees['1001'], $docTypes['DECISION_DOC']->document_type_id, 'قرار تشكيل لجنة تطوير المناهج والاعتماد الأكاديمي', "COMM-{$year}-103", $decCommitteeGroup->decision_id);

            return [$decAppoint1001, $decDispatch1002, $decCommitteeGroup];
        });

        // 2. وثائق وصور فعلية صالحة ببصمات SHA-256 حقيقية
        $fullCompleteKeys = ['1001', '1003', '2001', '3001'];
        foreach ($fullCompleteKeys as $key) {
            $emp = $employees[$key];
            $this->storeSamplePhoto($emp);
            $this->storeSamplePdfDoc($emp, $docTypes['PERSONAL_ID']->document_type_id, 'الهوية الشخصية الرسمية - '.$emp->full_name_ar, 'ID-'.$emp->employee_number);
            $this->storeSamplePdfDoc($emp, $docTypes['DOCTORATE_CERT']->document_type_id, 'شهادة المؤهل العلمي الموثقة - '.$emp->full_name_ar, 'QUAL-'.$emp->employee_number);
            if ($key !== '1001') {
                $this->storeSamplePdfDoc($emp, $docTypes['APPOINTMENT_DECISION']->document_type_id, 'قرار التعيين الرسمي - '.$emp->full_name_ar, 'DEC-'.$emp->employee_number);
            }
        }

        // وثيقة سرية بإصدارين (v1 قديم + v2 حالي) للدكتور فؤاد الوصابي
        $this->storeMultiVersionConfidentialDoc($employees['1003'], $docTypes['SERVICE_STATEMENT']->document_type_id);

        // أ.د. أمل المقطري (3 أركان + قرار الإيفاد المرفق أعلاه)
        $this->storeSamplePhoto($employees['1002']);
        $this->storeSamplePdfDoc($employees['1002'], $docTypes['PERSONAL_ID']->document_type_id, 'جواز السفر والهوية - د. أمل المقطري', 'PASS-1002');

        // أ. سارة العولقي (ركن واحد فقط: هوية -> partial 25%)
        $this->storeSamplePdfDoc($employees['1005'], $docTypes['PERSONAL_ID']->document_type_id, 'البطاقة الشخصية - أ. سارة العولقي', 'ID-1005');

        // د. مازن الشرعبي (هوية + شهادة دكتوراه لتوثيق تضارب المسار)
        $this->storeSamplePdfDoc($employees['2003'], $docTypes['PERSONAL_ID']->document_type_id, 'البطاقة الشخصية - د. مازن الشرعبي', 'ID-2003');
        $this->storeSamplePdfDoc($employees['2003'], $docTypes['DOCTORATE_CERT']->document_type_id, 'شهادة الدكتوراه - د. مازن الشرعبي', 'PHD-2003');

        // م. حسام الجبري (وثيقة عقد مرتبطة مباشرة بـ contract_id)
        $contract4001 = $employees['4001_contract'] ?? null;
        $this->storeSamplePdfDoc(
            $employees['4001'],
            $docTypes['CONTRACTOR_CONTRACT']->document_type_id,
            'نسخة العقد الموقعة - م. حسام الجبري',
            'CNT-2026-104',
            null,
            $contract4001?->contract_id
        );

        // 3. طلبات التعديل والاعتماد الرقمي عبر حالات متعددة
        // 3.1 طلب اعتماد إداري معلق (مُرجأ الإنشاء)
        ChangeRequest::create([
            'employee_id' => null,
            'requested_by_user_id' => $users['eng_admin']->user_id,
            'request_type' => 'accreditation',
            'target_table' => 'employees',
            'target_record_id' => null,
            'old_values' => null,
            'requested_values' => $employees['pending_2005'],
            'status' => 'pending',
            'notes' => 'طلب اعتماد إدراج موظفة إدارية جديدة مرفوع للموارد البشرية',
            'submitted_at' => now()->subHours(6),
        ]);

        // 3.2 طلب اعتماد متعاقد معلق (مُرجأ الإنشاء)
        ChangeRequest::create([
            'employee_id' => null,
            'requested_by_user_id' => $users['eng_cs_head']->user_id,
            'request_type' => 'accreditation',
            'target_table' => 'employees',
            'target_record_id' => null,
            'old_values' => null,
            'requested_values' => $employees['pending_4003'],
            'status' => 'pending',
            'notes' => 'طلب اعتماد عقد متعاقد فني بمركز الحاسوب',
            'submitted_at' => now()->subHours(4),
        ]);

        // 3.3 طلب تعديل متأخر > 48 ساعة (SLA Overdue)
        ChangeRequest::create([
            'employee_id' => $employees['1004']->employee_id,
            'requested_by_user_id' => $users['eng_admin']->user_id,
            'request_type' => 'modification',
            'target_table' => 'employees',
            'target_record_id' => $employees['1004']->employee_id,
            'old_values' => ['phone_number' => '777100104'],
            'requested_values' => ['phone_number' => '777999104'],
            'status' => 'pending',
            'notes' => 'طلب تحديث رقم التواصل المتأخر (SLA > 48h)',
            'submitted_at' => now()->subHours(62),
        ]);

        // 3.4 طلب قيد المراجعة على مستوى الكلية (in_review)
        $crInReview = ChangeRequest::create([
            'employee_id' => $employees['1005']->employee_id,
            'requested_by_user_id' => $users['eng_cs_head']->user_id,
            'request_type' => 'modification',
            'target_table' => 'employees',
            'target_record_id' => $employees['1005']->employee_id,
            'old_values' => ['address' => null],
            'requested_values' => ['address' => 'إب - شارع العدين جوار البريد'],
            'status' => 'in_review',
            'notes' => 'تحديث عنوان السكن لعضو هيئة التدريس المساعد',
            'submitted_at' => now()->subDays(2),
        ]);
        ChangeRequestApproval::create([
            'request_id' => $crInReview->request_id,
            'approver_user_id' => $users['eng_admin']->user_id,
            'approval_level' => 'faculty',
            'action' => 'approved',
            'notes' => 'تمت المراجعة الأولية على مستوى الكلية',
            'acted_at' => now()->subDay(),
        ]);

        // 3.5 طلب معتمد ومطبق بالكامل (applied)
        $crApplied = ChangeRequest::create([
            'employee_id' => $employees['2002']->employee_id,
            'requested_by_user_id' => $users['archivist']->user_id,
            'request_type' => 'modification',
            'target_table' => 'employees',
            'target_record_id' => $employees['2002']->employee_id,
            'old_values' => ['address' => 'إب - وسط المدينة'],
            'requested_values' => ['address' => 'إب - شارع الدائري'],
            'status' => 'applied',
            'notes' => 'اعتماد وتحديث العنوان الرسمي',
            'submitted_at' => now()->subDays(5),
        ]);
        ChangeRequestApproval::create([
            'request_id' => $crApplied->request_id,
            'approver_user_id' => $users['hr_mgr']->user_id,
            'approval_level' => 'university',
            'action' => 'approved',
            'notes' => 'اعتماد وتنفيذ التعديل عبر الموارد البشرية',
            'acted_at' => now()->subDays(4),
        ]);

        // 3.6 طلب مرفوض (rejected)
        $crRejected = ChangeRequest::create([
            'employee_id' => $employees['1003']->employee_id,
            'requested_by_user_id' => $users['med_admin']->user_id,
            'request_type' => 'modification',
            'target_table' => 'employees',
            'target_record_id' => $employees['1003']->employee_id,
            'old_values' => ['phone_number' => '777100103'],
            'requested_values' => ['phone_number' => '700000000'],
            'status' => 'rejected',
            'notes' => 'إحالة ورقية غير مكتملة التوقيع: يرجى إرفاق طلب خطي موقع من صاحب العلاقة لتغيير الرقم المعتمد.',
            'submitted_at' => now()->subDays(7),
        ]);
        ChangeRequestApproval::create([
            'request_id' => $crRejected->request_id,
            'approver_user_id' => $users['acad_mgr']->user_id,
            'approval_level' => 'university',
            'action' => 'rejected',
            'notes' => 'رفض لعدم استيفاء المسوغات',
            'acted_at' => now()->subDays(6),
        ]);
    }

    private function storeSamplePhoto(Employee $employee): void
    {
        $photoDocType = DocumentType::firstOrCreate(
            ['type_code' => 'PHOTO'],
            ['type_name_ar' => 'الصورة الشخصية الرسمية', 'applies_to' => 'employee', 'is_active' => true]
        );

        $pngBytes = $this->generateSamplePngBytes($employee->gender === 'female' ? [18, 92, 92] : [20, 62, 112]);
        $folder = 'photos/'.($employee->employee_number ?? $employee->employee_id);
        $storageKey = $folder.'/'.Str::uuid().'.png';
        Storage::disk('local')->put($storageKey, $pngBytes);

        $doc = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => $photoDocType->document_type_id,
            'document_title' => 'الصورة الشخصية الرسمية',
            'auto_link_number' => $employee->employee_number,
            'document_date' => now()->toDateString(),
            'is_confidential' => false,
        ]);

        DocumentVersion::create([
            'document_id' => $doc->document_id,
            'version_number' => 1,
            'storage_key' => $storageKey,
            'original_file_name' => 'avatar_'.($employee->employee_number ?? 'staff').'.png',
            'checksum_sha256' => hash('sha256', $pngBytes),
            'uploaded_at' => now(),
        ]);
    }

    private function storeSamplePdfDoc(
        Employee $employee,
        string $docTypeId,
        string $title,
        string $autoLink,
        ?string $decisionId = null,
        ?string $contractId = null
    ): Document {
        $pdfBytes = $this->generateSamplePdfBytes($title, $autoLink);
        $folder = 'archives/'.($employee->employee_number ?? $employee->employee_id);
        $storageKey = $folder.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($storageKey, $pdfBytes);

        $doc = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => $docTypeId,
            'decision_id' => $decisionId,
            'contract_id' => $contractId,
            'document_title' => $title,
            'auto_link_number' => $autoLink,
            'document_date' => now()->subDays(10)->toDateString(),
            'is_confidential' => false,
        ]);

        DocumentVersion::create([
            'document_id' => $doc->document_id,
            'version_number' => 1,
            'storage_key' => $storageKey,
            'original_file_name' => Str::slug($autoLink ?: 'document').'.pdf',
            'checksum_sha256' => hash('sha256', $pdfBytes),
            'uploaded_at' => now(),
        ]);

        return $doc;
    }

    private function storeMultiVersionConfidentialDoc(Employee $employee, string $docTypeId): void
    {
        $doc = Document::create([
            'employee_id' => $employee->employee_id,
            'document_type_id' => $docTypeId,
            'document_title' => 'تقرير تقييم وأداء سري - د. فؤاد الوصابي',
            'auto_link_number' => 'CONF-1003',
            'document_date' => now()->toDateString(),
            'is_confidential' => true,
        ]);

        $folder = 'archives/'.($employee->employee_number ?? $employee->employee_id);
        $v1Bytes = $this->generateSamplePdfBytes('Confidential Assessment v1', 'CONF-1003-V1');
        $v1Key = $folder.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($v1Key, $v1Bytes);

        DocumentVersion::create([
            'document_id' => $doc->document_id,
            'version_number' => 1,
            'storage_key' => $v1Key,
            'original_file_name' => 'assessment_v1.pdf',
            'checksum_sha256' => hash('sha256', $v1Bytes),
            'uploaded_at' => now()->subDays(30),
        ]);

        $v2Bytes = $this->generateSamplePdfBytes('Confidential Assessment v2 (Final)', 'CONF-1003-V2');
        $v2Key = $folder.'/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($v2Key, $v2Bytes);

        DocumentVersion::create([
            'document_id' => $doc->document_id,
            'version_number' => 2,
            'storage_key' => $v2Key,
            'original_file_name' => 'assessment_v2_final.pdf',
            'checksum_sha256' => hash('sha256', $v2Bytes),
            'uploaded_at' => now(),
        ]);
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $rgb
     */
    private function generateSamplePngBytes(array $rgb): string
    {
        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(120, 120);
            $bg = imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]);
            $accent = imagecolorallocate($img, 235, 240, 248);
            imagefill($img, 0, 0, $bg);
            imagefilledellipse($img, 60, 46, 40, 40, $accent);
            imagefilledellipse($img, 60, 108, 72, 54, $accent);
            ob_start();
            imagepng($img);
            $data = (string) ob_get_clean();
            imagedestroy($img);

            if ($data !== '') {
                return $data;
            }
        }

        // Fallback valid 1x1 PNG
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    }

    private function generateSamplePdfBytes(string $title, string $ref): string
    {
        $safeRef = preg_replace('/[^\x20-\x7E]/', '', $ref) ?: 'UAS-DOC';
        $stream = "BT /F1 14 Tf 50 720 Td (Ibb University Archiving System - {$safeRef}) Tj 0 -24 Td (Verified Archive Document) Tj ET";
        $len = strlen($stream);

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length {$len} >>\nstream\n{$stream}\nendstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }

        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n";

        return $pdf;
    }
}
