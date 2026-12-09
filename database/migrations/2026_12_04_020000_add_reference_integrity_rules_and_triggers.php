<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // 1. إضافة أعمدة القواعد الديناميكية في الجداول المرجعية (Zero Hardcoding)
        Schema::table('job_titles', function (Blueprint $table) {
            if (! Schema::hasColumn('job_titles', 'is_unique_per_unit')) {
                $table->boolean('is_unique_per_unit')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('job_titles', 'allowed_unit_type_codes')) {
                $table->jsonb('allowed_unit_type_codes')->nullable()->after('is_unique_per_unit');
            }
        });

        Schema::table('qualification_levels', function (Blueprint $table) {
            if (! Schema::hasColumn('qualification_levels', 'prerequisite_level_id')) {
                $table->unsignedSmallInteger('prerequisite_level_id')->nullable()->after('level_order');
                $table->foreign('prerequisite_level_id')
                    ->references('qualification_level_id')
                    ->on('qualification_levels')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('qualification_levels', 'min_graduation_age')) {
                $table->unsignedSmallInteger('min_graduation_age')->default(15)->after('prerequisite_level_id');
            }
        });

        Schema::table('academic_ranks', function (Blueprint $table) {
            if (! Schema::hasColumn('academic_ranks', 'min_qualification_level_id')) {
                $table->unsignedSmallInteger('min_qualification_level_id')->nullable()->after('rank_order');
                $table->foreign('min_qualification_level_id')
                    ->references('qualification_level_id')
                    ->on('qualification_levels')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('academic_ranks', 'is_entry_rank')) {
                $table->boolean('is_entry_rank')->default(false)->after('min_qualification_level_id');
            }
        });

        Schema::table('employment_statuses', function (Blueprint $table) {
            if (! Schema::hasColumn('employment_statuses', 'allows_active_payroll')) {
                $table->boolean('allows_active_payroll')->default(true)->after('is_active_status');
            }
        });

        Schema::table('payroll_statuses', function (Blueprint $table) {
            if (! Schema::hasColumn('payroll_statuses', 'is_active_disbursement')) {
                $table->boolean('is_active_disbursement')->default(false)->after('is_active');
            }
        });

        // 2. تعبئة البيانات المرجعية للقواعد
        $this->seedReferenceMetadata();

        // 3. تسوية وتنظيف البيانات الحالية قبل فرض القيود والـ Triggers
        $this->remediateExistingData();

        // 4. فرض قيود CHECK و Triggers على مستوى PostgreSQL
        if (DB::getDriverName() === 'pgsql') {
            $this->installCheckConstraintsAndTriggers();
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS trg_validate_employee_dates ON employees;
                DROP FUNCTION IF EXISTS fn_trg_validate_employee_dates();

                DROP TRIGGER IF EXISTS trg_validate_leadership_employment ON employment_records;
                DROP FUNCTION IF EXISTS fn_trg_validate_leadership_employment();

                DROP TRIGGER IF EXISTS trg_validate_leadership_unit ON employee_organizational_units;
                DROP FUNCTION IF EXISTS fn_trg_validate_leadership_unit();

                DROP TRIGGER IF EXISTS trg_validate_employee_qualification ON employee_qualifications;
                DROP FUNCTION IF EXISTS fn_trg_validate_employee_qualification();

                DROP TRIGGER IF EXISTS trg_validate_academic_rank_history ON academic_rank_histories;
                DROP FUNCTION IF EXISTS fn_trg_validate_academic_rank_history();

                DROP TRIGGER IF EXISTS trg_validate_payroll_record ON payroll_records;
                DROP FUNCTION IF EXISTS fn_trg_validate_payroll_record();

                DROP TRIGGER IF EXISTS trg_validate_contractor_contract_overlap ON contractor_contracts;
                DROP FUNCTION IF EXISTS fn_trg_validate_contractor_contract_overlap();

                ALTER TABLE employment_records DROP CONSTRAINT IF EXISTS chk_emp_rec_dates;
                ALTER TABLE employee_organizational_units DROP CONSTRAINT IF EXISTS chk_emp_org_unit_dates;
                ALTER TABLE academic_rank_histories DROP CONSTRAINT IF EXISTS chk_rank_hist_dates;
                ALTER TABLE administrative_grade_histories DROP CONSTRAINT IF EXISTS chk_admin_grade_dates;
                ALTER TABLE employee_decisions DROP CONSTRAINT IF EXISTS chk_emp_decision_dates;
                ALTER TABLE contractor_contracts DROP CONSTRAINT IF EXISTS chk_contractor_contract_dates;
            SQL);
        }

        Schema::table('payroll_statuses', fn (Blueprint $t) => $t->dropColumn('is_active_disbursement'));
        Schema::table('employment_statuses', fn (Blueprint $t) => $t->dropColumn('allows_active_payroll'));
        Schema::table('academic_ranks', function (Blueprint $t) {
            $t->dropForeign(['min_qualification_level_id']);
            $t->dropColumn(['min_qualification_level_id', 'is_entry_rank']);
        });
        Schema::table('qualification_levels', function (Blueprint $t) {
            $t->dropForeign(['prerequisite_level_id']);
            $t->dropColumn(['prerequisite_level_id', 'min_graduation_age']);
        });
        Schema::table('job_titles', fn (Blueprint $t) => $t->dropColumn(['is_unique_per_unit', 'allowed_unit_type_codes']));
    }

    private function seedReferenceMetadata(): void
    {
        // إضافة مسمى رئيس جامعة إن لم يكن موجوداً
        if (! DB::table('job_titles')->where('title_name_ar', 'رئيس جامعة')->exists()) {
            DB::table('job_titles')->insert([
                'job_title_id' => Str::uuid()->toString(),
                'title_name_ar' => 'رئيس جامعة',
                'title_name_en' => 'University President',
                'is_active' => true,
                'is_unique_per_unit' => true,
                'allowed_unit_type_codes' => json_encode(['university']),
            ]);
        }

        DB::table('job_titles')->where('title_name_ar', 'عميد كلية')->update([
            'is_unique_per_unit' => true,
            'allowed_unit_type_codes' => json_encode(['faculty', 'college']),
        ]);
        DB::table('job_titles')->where('title_name_ar', 'نائب عميد')->update([
            'is_unique_per_unit' => false,
            'allowed_unit_type_codes' => json_encode(['faculty', 'college']),
        ]);
        DB::table('job_titles')->where('title_name_ar', 'رئيس قسم علمي')->update([
            'is_unique_per_unit' => true,
            'allowed_unit_type_codes' => json_encode(['department']),
        ]);
        DB::table('job_titles')->where('title_name_ar', 'رئيس جامعة')->update([
            'is_unique_per_unit' => true,
            'allowed_unit_type_codes' => json_encode(['university']),
        ]);

        // مستويات المؤهلات (السماح بالمسار المباشر: الماجستير والدكتوراه تشترط البكالوريوس على الأقل)
        $levels = DB::table('qualification_levels')->pluck('qualification_level_id', 'level_code');
        $bachelorId = $levels['BACHELOR'] ?? null;
        $highSchoolId = $levels['HIGH_SCHOOL'] ?? null;
        $masterId = $levels['MASTER'] ?? null;
        $doctorateId = $levels['DOCTORATE'] ?? null;

        if ($highSchoolId) {
            DB::table('qualification_levels')->where('qualification_level_id', $highSchoolId)->update(['min_graduation_age' => 16]);
        }
        if (isset($levels['POST_SEC_DIPLOMA']) && $highSchoolId) {
            DB::table('qualification_levels')->where('qualification_level_id', $levels['POST_SEC_DIPLOMA'])->update([
                'prerequisite_level_id' => $highSchoolId,
                'min_graduation_age' => 18,
            ]);
        }
        if ($bachelorId) {
            DB::table('qualification_levels')->where('qualification_level_id', $bachelorId)->update([
                'prerequisite_level_id' => null,
                'min_graduation_age' => 20,
            ]);
        }
        foreach (['HIGHER_DIPLOMA' => 21, 'MASTER' => 22, 'DOCTORATE' => 24, 'PROF_DOCTORATE' => 24, 'BOARD' => 24] as $code => $age) {
            if (isset($levels[$code]) && $bachelorId) {
                DB::table('qualification_levels')->where('qualification_level_id', $levels[$code])->update([
                    'prerequisite_level_id' => $bachelorId,
                    'min_graduation_age' => $age,
                ]);
            }
        }

        // الرتب العلمية
        if ($doctorateId) {
            DB::table('academic_ranks')->whereIn('rank_code', ['PROF', 'ASSOC_PROF', 'ASST_PROF'])->update([
                'min_qualification_level_id' => $doctorateId,
            ]);
        }
        if ($masterId) {
            DB::table('academic_ranks')->where('rank_code', 'LECTURER')->update([
                'min_qualification_level_id' => $masterId,
            ]);
        }
        if ($bachelorId) {
            DB::table('academic_ranks')->whereIn('rank_code', ['TEACHING_ASST', 'RESEARCHER'])->update([
                'min_qualification_level_id' => $bachelorId,
            ]);
        }
        DB::table('academic_ranks')->whereIn('rank_code', ['ASST_PROF', 'LECTURER', 'TEACHING_ASST', 'RESEARCHER'])->update([
            'is_entry_rank' => true,
        ]);
        DB::table('academic_ranks')->whereIn('rank_code', ['PROF', 'ASSOC_PROF'])->update([
            'is_entry_rank' => false,
        ]);

        // حالات التوظيف وحالات الصرف
        DB::table('employment_statuses')->where('is_active_status', false)->update(['allows_active_payroll' => false]);
        DB::table('employment_statuses')->where('is_active_status', true)->update(['allows_active_payroll' => true]);
        DB::table('payroll_statuses')->update(['is_active_disbursement' => false]);
        DB::table('payroll_statuses')->where('status_code', 'CONTINUOUS')->update(['is_active_disbursement' => true]);
    }

    private function remediateExistingData(): void
    {
        // 1. تصحيح أي سجل تعيين قبل سن 18
        DB::statement("
            UPDATE employees
            SET date_of_birth = (first_appointment_date - interval '22 years')::date
            WHERE date_of_birth IS NOT NULL
              AND first_appointment_date IS NOT NULL
              AND first_appointment_date < (date_of_birth + interval '18 years')
        ");

        // 2. تصحيح أي تواريخ منتهية قبل تاريخ البدء
        DB::statement('UPDATE employment_records SET end_date = NULL WHERE end_date IS NOT NULL AND end_date < start_date');
        DB::statement('UPDATE employee_organizational_units SET end_date = NULL WHERE end_date IS NOT NULL AND end_date < start_date');
        DB::statement('UPDATE academic_rank_histories SET end_date = NULL WHERE end_date IS NOT NULL AND end_date < start_date');
        DB::statement('UPDATE administrative_grade_histories SET end_date = NULL WHERE end_date IS NOT NULL AND end_date < start_date');
        DB::statement('UPDATE employee_decisions SET effective_end_date = effective_start_date WHERE effective_end_date IS NOT NULL AND effective_start_date IS NOT NULL AND effective_end_date < effective_start_date');
        DB::statement('UPDATE employee_qualifications SET award_date = graduation_date WHERE award_date IS NOT NULL AND graduation_date IS NOT NULL AND award_date < graduation_date');
        DB::statement("UPDATE hourly_contractors SET contract_end_date = (contract_start_date + interval '9 months')::date WHERE contract_end_date IS NOT NULL AND contract_end_date < contract_start_date");
        DB::statement("UPDATE contractor_contracts SET contract_end_date = (contract_start_date + interval '9 months')::date WHERE contract_end_date IS NOT NULL AND contract_end_date < contract_start_date");

        // 3. إزالة التكرار في المناصب القيادية الفردية الحالية (الإبقاء على الأقدم وإعادة البقية إلى عضو هيئة تدريس)
        $facultyTitleId = DB::table('job_titles')->where('title_name_ar', 'عضو هيئة تدريس')->value('job_title_id');
        if ($facultyTitleId) {
            $dups = DB::select('
                SELECT er.employment_record_id, er.employee_id, jt.title_name_ar,
                       ROW_NUMBER() OVER (PARTITION BY eou.organizational_unit_id, er.job_title_id ORDER BY er.start_date ASC, er.created_at ASC, er.employment_record_id ASC) AS rn
                FROM employment_records er
                JOIN job_titles jt ON jt.job_title_id = er.job_title_id
                JOIN employee_organizational_units eou ON eou.employee_id = er.employee_id
                WHERE jt.is_unique_per_unit = true
                  AND er.is_primary = true AND er.end_date IS NULL
                  AND eou.is_primary_unit = true AND eou.end_date IS NULL
            ');
            foreach ($dups as $row) {
                if ((int) $row->rn > 1) {
                    DB::table('employment_records')
                        ->where('employment_record_id', $row->employment_record_id)
                        ->update(['job_title_id' => $facultyTitleId]);
                    if ($row->title_name_ar === 'رئيس قسم علمي') {
                        DB::table('academic_staff')
                            ->where('employee_id', $row->employee_id)
                            ->update(['is_department_head' => false]);
                    }
                }
            }
        }

        // 4. استكمال مؤهل البكالوريوس للموظفين الذين سُجّلت لهم مؤهلات أعلى (ماجستير/دكتوراه) دون البكالوريوس في البذر
        $bachelorId = DB::table('qualification_levels')->where('level_code', 'BACHELOR')->value('qualification_level_id');
        if ($bachelorId) {
            $missingBachelors = DB::select('
                SELECT DISTINCT ON (eq.employee_id)
                    eq.employee_id, eq.specialization_id, eq.university_id, eq.country_id,
                    eq.graduation_date, e.date_of_birth, e.first_appointment_date
                FROM employee_qualifications eq
                JOIN qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
                JOIN employees e ON e.employee_id = eq.employee_id
                WHERE ql.level_order >= 8
                  AND NOT EXISTS (
                      SELECT 1 FROM employee_qualifications b
                      JOIN qualification_levels bql ON bql.qualification_level_id = b.qualification_level_id
                      WHERE b.employee_id = eq.employee_id AND bql.level_order = 6
                  )
                ORDER BY eq.employee_id, eq.graduation_date ASC NULLS LAST
            ');

            $now = now()->toDateTimeString();
            $batch = [];
            foreach ($missingBachelors as $row) {
                $gradDate = $row->first_appointment_date ?? ($row->graduation_date ? date('Y-m-d', strtotime($row->graduation_date.' -3 years')) : '2010-06-30');
                if ($row->graduation_date && $gradDate >= $row->graduation_date) {
                    $gradDate = date('Y-m-d', strtotime($row->graduation_date.' -3 years'));
                }
                if ($row->date_of_birth) {
                    $minDate = date('Y-m-d', strtotime($row->date_of_birth.' +21 years'));
                    if ($gradDate < $minDate) {
                        $gradDate = $minDate;
                    }
                }
                $batch[] = [
                    'qualification_id' => Str::uuid()->toString(),
                    'employee_id' => $row->employee_id,
                    'qualification_level_id' => $bachelorId,
                    'specialization_id' => $row->specialization_id,
                    'university_id' => $row->university_id,
                    'country_id' => $row->country_id,
                    'degree_title' => 'بكالوريوس (مؤهل أساسي)',
                    'grade_or_gpa' => 'جيد جداً',
                    'study_mode' => 'internal',
                    'graduation_date' => $gradDate,
                    'award_date' => $gradDate,
                    'is_highest_qualification' => false,
                    'verification_status' => 'verified',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (count($batch) >= 500) {
                    DB::table('employee_qualifications')->insert($batch);
                    $batch = [];
                }
            }
            if (! empty($batch)) {
                DB::table('employee_qualifications')->insert($batch);
            }
        }
    }

    private function installCheckConstraintsAndTriggers(): void
    {
        DB::unprepared(<<<'SQL'
            -- قيود CHECK لتسلسل التواريخ
            ALTER TABLE employment_records DROP CONSTRAINT IF EXISTS chk_emp_rec_dates;
            ALTER TABLE employment_records ADD CONSTRAINT chk_emp_rec_dates CHECK (end_date IS NULL OR end_date >= start_date);

            ALTER TABLE employee_organizational_units DROP CONSTRAINT IF EXISTS chk_emp_org_unit_dates;
            ALTER TABLE employee_organizational_units ADD CONSTRAINT chk_emp_org_unit_dates CHECK (end_date IS NULL OR end_date >= start_date);

            ALTER TABLE academic_rank_histories DROP CONSTRAINT IF EXISTS chk_rank_hist_dates;
            ALTER TABLE academic_rank_histories ADD CONSTRAINT chk_rank_hist_dates CHECK (end_date IS NULL OR end_date >= start_date);

            ALTER TABLE administrative_grade_histories DROP CONSTRAINT IF EXISTS chk_admin_grade_dates;
            ALTER TABLE administrative_grade_histories ADD CONSTRAINT chk_admin_grade_dates CHECK (end_date IS NULL OR end_date >= start_date);

            ALTER TABLE employee_decisions DROP CONSTRAINT IF EXISTS chk_emp_decision_dates;
            ALTER TABLE employee_decisions ADD CONSTRAINT chk_emp_decision_dates CHECK (effective_end_date IS NULL OR effective_start_date IS NULL OR effective_end_date >= effective_start_date);

            ALTER TABLE contractor_contracts DROP CONSTRAINT IF EXISTS chk_contractor_contract_dates;
            ALTER TABLE contractor_contracts ADD CONSTRAINT chk_contractor_contract_dates CHECK (contract_end_date IS NULL OR contract_end_date >= contract_start_date);

            -- 1. Trigger التحقق من تواريخ الموظف والسن القانوني (>= 18 سنة عند التعيين)
            CREATE OR REPLACE FUNCTION fn_trg_validate_employee_dates()
            RETURNS TRIGGER AS $$
            BEGIN
                IF NEW.date_of_birth IS NOT NULL AND NEW.date_of_birth > CURRENT_DATE THEN
                    RAISE EXCEPTION 'تاريخ الميلاد لا يمكن أن يكون في المستقبل.';
                END IF;
                IF NEW.date_of_birth IS NOT NULL AND NEW.first_appointment_date IS NOT NULL
                   AND NEW.first_appointment_date < (NEW.date_of_birth + interval '18 years')::date THEN
                    RAISE EXCEPTION 'لا يمكن أن يقل عمر الموظف عند تاريخ أول تعيين عن 18 سنة.';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_validate_employee_dates ON employees;
            CREATE TRIGGER trg_validate_employee_dates
            BEFORE INSERT OR UPDATE OF date_of_birth, first_appointment_date ON employees
            FOR EACH ROW EXECUTE FUNCTION fn_trg_validate_employee_dates();

            -- 2. Trigger التحقق من تفرد المناصب القيادية وملاءمة نوع الوحدة (من job_titles)
            CREATE OR REPLACE FUNCTION fn_trg_validate_leadership_employment()
            RETURNS TRIGGER AS $$
            DECLARE
                v_title RECORD;
                v_unit RECORD;
                v_conflict_name TEXT;
            BEGIN
                IF NEW.job_title_id IS NULL OR NEW.is_primary = FALSE OR NEW.end_date IS NOT NULL THEN
                    RETURN NEW;
                END IF;

                SELECT title_name_ar, is_unique_per_unit, allowed_unit_type_codes
                INTO v_title
                FROM job_titles
                WHERE job_title_id = NEW.job_title_id;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                SELECT eou.organizational_unit_id, ou.unit_name_ar, ut.type_code
                INTO v_unit
                FROM employee_organizational_units eou
                JOIN organizational_units ou ON ou.organizational_unit_id = eou.organizational_unit_id
                LEFT JOIN unit_types ut ON ut.unit_type_id = ou.unit_type_id
                WHERE eou.employee_id = NEW.employee_id
                  AND eou.is_primary_unit = TRUE
                  AND eou.end_date IS NULL
                LIMIT 1;

                IF v_unit.organizational_unit_id IS NULL THEN
                    RETURN NEW;
                END IF;

                IF v_title.allowed_unit_type_codes IS NOT NULL
                   AND jsonb_typeof(v_title.allowed_unit_type_codes) = 'array'
                   AND jsonb_array_length(v_title.allowed_unit_type_codes) > 0
                   AND v_unit.type_code IS NOT NULL
                   AND NOT (v_title.allowed_unit_type_codes ? v_unit.type_code) THEN
                    RAISE EXCEPTION 'المسمى الوظيفي (%) لا يتوافق مع مستوى الوحدة التنظيمية (%).', v_title.title_name_ar, v_unit.unit_name_ar;
                END IF;

                IF v_title.is_unique_per_unit = TRUE THEN
                    SELECT e.full_name_ar INTO v_conflict_name
                    FROM employment_records er
                    JOIN employees e ON e.employee_id = er.employee_id
                    JOIN employee_organizational_units eou ON eou.employee_id = er.employee_id
                    WHERE er.job_title_id = NEW.job_title_id
                      AND er.is_primary = TRUE
                      AND er.end_date IS NULL
                      AND er.employee_id <> NEW.employee_id
                      AND eou.organizational_unit_id = v_unit.organizational_unit_id
                      AND eou.is_primary_unit = TRUE
                      AND eou.end_date IS NULL
                    LIMIT 1;

                    IF v_conflict_name IS NOT NULL THEN
                        RAISE EXCEPTION 'يوجد حالياً شاغل نشط لمنصب (%) في (%) وهو (%)؛ يرجى إنهاء تكليفه أولاً.',
                            v_title.title_name_ar, v_unit.unit_name_ar, v_conflict_name;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_validate_leadership_employment ON employment_records;
            CREATE TRIGGER trg_validate_leadership_employment
            BEFORE INSERT OR UPDATE OF job_title_id, is_primary, end_date ON employment_records
            FOR EACH ROW EXECUTE FUNCTION fn_trg_validate_leadership_employment();

            CREATE OR REPLACE FUNCTION fn_trg_validate_leadership_unit()
            RETURNS TRIGGER AS $$
            DECLARE
                v_emp_rec RECORD;
                v_title RECORD;
                v_unit RECORD;
                v_conflict_name TEXT;
            BEGIN
                IF NEW.is_primary_unit = FALSE OR NEW.end_date IS NOT NULL THEN
                    RETURN NEW;
                END IF;

                SELECT er.job_title_id INTO v_emp_rec
                FROM employment_records er
                WHERE er.employee_id = NEW.employee_id
                  AND er.is_primary = TRUE
                  AND er.end_date IS NULL
                LIMIT 1;

                IF v_emp_rec.job_title_id IS NULL THEN
                    RETURN NEW;
                END IF;

                SELECT title_name_ar, is_unique_per_unit, allowed_unit_type_codes
                INTO v_title
                FROM job_titles
                WHERE job_title_id = v_emp_rec.job_title_id;

                SELECT ou.unit_name_ar, ut.type_code
                INTO v_unit
                FROM organizational_units ou
                LEFT JOIN unit_types ut ON ut.unit_type_id = ou.unit_type_id
                WHERE ou.organizational_unit_id = NEW.organizational_unit_id;

                IF v_title.allowed_unit_type_codes IS NOT NULL
                   AND jsonb_typeof(v_title.allowed_unit_type_codes) = 'array'
                   AND jsonb_array_length(v_title.allowed_unit_type_codes) > 0
                   AND v_unit.type_code IS NOT NULL
                   AND NOT (v_title.allowed_unit_type_codes ? v_unit.type_code) THEN
                    RAISE EXCEPTION 'لا يمكن نقل شاغل منصب (%) إلى وحدة (%) غير متوافقة.', v_title.title_name_ar, v_unit.unit_name_ar;
                END IF;

                IF v_title.is_unique_per_unit = TRUE THEN
                    SELECT e.full_name_ar INTO v_conflict_name
                    FROM employment_records er
                    JOIN employees e ON e.employee_id = er.employee_id
                    JOIN employee_organizational_units eou ON eou.employee_id = er.employee_id
                    WHERE er.job_title_id = v_emp_rec.job_title_id
                      AND er.is_primary = TRUE
                      AND er.end_date IS NULL
                      AND er.employee_id <> NEW.employee_id
                      AND eou.organizational_unit_id = NEW.organizational_unit_id
                      AND eou.is_primary_unit = TRUE
                      AND eou.end_date IS NULL
                    LIMIT 1;

                    IF v_conflict_name IS NOT NULL THEN
                        RAISE EXCEPTION 'يوجد حالياً شاغل نشط لمنصب (%) في (%) وهو (%).',
                            v_title.title_name_ar, v_unit.unit_name_ar, v_conflict_name;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_validate_leadership_unit ON employee_organizational_units;
            CREATE TRIGGER trg_validate_leadership_unit
            BEFORE INSERT OR UPDATE OF organizational_unit_id, is_primary_unit, end_date ON employee_organizational_units
            FOR EACH ROW EXECUTE FUNCTION fn_trg_validate_leadership_unit();

            -- 3. Trigger التحقق من تسلسل المؤهلات العلمية والزمنية والعمر عند التخرج
            CREATE OR REPLACE FUNCTION fn_trg_validate_employee_qualification()
            RETURNS TRIGGER AS $$
            DECLARE
                v_lvl RECORD;
                v_prereq_name TEXT;
                v_dob DATE;
                v_age INT;
                v_conflict_lvl TEXT;
            BEGIN
                SELECT qualification_level_id, level_name_ar, level_order, prerequisite_level_id, min_graduation_age
                INTO v_lvl
                FROM qualification_levels
                WHERE qualification_level_id = NEW.qualification_level_id;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                IF NEW.award_date IS NOT NULL AND NEW.graduation_date IS NOT NULL AND NEW.award_date < NEW.graduation_date THEN
                    RAISE EXCEPTION 'تاريخ منح الشهادة لا يمكن أن يسبق تاريخ التخرج.';
                END IF;

                SELECT date_of_birth INTO v_dob FROM employees WHERE employee_id = NEW.employee_id;
                IF v_dob IS NOT NULL AND NEW.graduation_date IS NOT NULL THEN
                    v_age := EXTRACT(YEAR FROM age(NEW.graduation_date, v_dob))::int;
                    IF v_age < COALESCE(v_lvl.min_graduation_age, 15) THEN
                        RAISE EXCEPTION 'عمر الموظف عند التخرج (% سنة) أقل من الحد الأدنى المسموح لمستوى (%).', v_age, v_lvl.level_name_ar;
                    END IF;
                END IF;

                IF v_lvl.prerequisite_level_id IS NOT NULL THEN
                    IF NOT EXISTS (
                        SELECT 1
                        FROM employee_qualifications eq
                        JOIN qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
                        JOIN qualification_levels pre ON pre.qualification_level_id = v_lvl.prerequisite_level_id
                        WHERE eq.employee_id = NEW.employee_id
                          AND eq.qualification_id <> NEW.qualification_id
                          AND ql.level_order >= pre.level_order
                          AND ql.level_order < v_lvl.level_order
                    ) THEN
                        SELECT level_name_ar INTO v_prereq_name FROM qualification_levels WHERE qualification_level_id = v_lvl.prerequisite_level_id;
                        RAISE EXCEPTION 'لا يمكن منح مؤهل (%) قبل تسجيل المؤهل المتطلب له (% على الأقل).', v_lvl.level_name_ar, v_prereq_name;
                    END IF;
                END IF;

                IF NEW.graduation_date IS NOT NULL THEN
                    SELECT ql.level_name_ar INTO v_conflict_lvl
                    FROM employee_qualifications eq
                    JOIN qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
                    WHERE eq.employee_id = NEW.employee_id
                      AND eq.qualification_id <> NEW.qualification_id
                      AND eq.graduation_date IS NOT NULL
                      AND (
                          (ql.level_order < v_lvl.level_order AND NEW.graduation_date < eq.graduation_date)
                          OR
                          (ql.level_order > v_lvl.level_order AND NEW.graduation_date > eq.graduation_date)
                      )
                    LIMIT 1;

                    IF v_conflict_lvl IS NOT NULL THEN
                        RAISE EXCEPTION 'تاريخ التخرج لمؤهل (%) يتعارض زمنياً مع مؤهل (%) المسجل للموظف.', v_lvl.level_name_ar, v_conflict_lvl;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_validate_employee_qualification ON employee_qualifications;
            CREATE TRIGGER trg_validate_employee_qualification
            BEFORE INSERT OR UPDATE ON employee_qualifications
            FOR EACH ROW EXECUTE FUNCTION fn_trg_validate_employee_qualification();

            -- 4. Trigger التحقق من الرتبة العلمية وتوافقها مع المؤهل وعدم تكرارها
            CREATE OR REPLACE FUNCTION fn_trg_validate_academic_rank_history()
            RETURNS TRIGGER AS $$
            DECLARE
                v_rank RECORD;
                v_min_qual RECORD;
                v_max_emp_qual INT;
            BEGIN
                SELECT academic_rank_id, rank_name_ar, rank_order, min_qualification_level_id
                INTO v_rank
                FROM academic_ranks
                WHERE academic_rank_id = NEW.academic_rank_id;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                IF EXISTS (
                    SELECT 1 FROM academic_rank_histories
                    WHERE employee_id = NEW.employee_id
                      AND academic_rank_id = NEW.academic_rank_id
                      AND rank_history_id <> NEW.rank_history_id
                ) THEN
                    RAISE EXCEPTION 'الموظف حاصل على رتبة (%) مسبقاً ولا يمكن تكرارها.', v_rank.rank_name_ar;
                END IF;

                IF v_rank.min_qualification_level_id IS NOT NULL THEN
                    SELECT level_name_ar, level_order INTO v_min_qual
                    FROM qualification_levels WHERE qualification_level_id = v_rank.min_qualification_level_id;

                    SELECT COALESCE(MAX(ql.level_order), 0) INTO v_max_emp_qual
                    FROM employee_qualifications eq
                    JOIN qualification_levels ql ON ql.qualification_level_id = eq.qualification_level_id
                    WHERE eq.employee_id = NEW.employee_id;

                    IF v_max_emp_qual > 0 AND v_max_emp_qual < v_min_qual.level_order THEN
                        RAISE EXCEPTION 'رتبة (%) تشترط مؤهل (%) على الأقل.', v_rank.rank_name_ar, v_min_qual.level_name_ar;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_validate_academic_rank_history ON academic_rank_histories;
            CREATE TRIGGER trg_validate_academic_rank_history
            BEFORE INSERT OR UPDATE ON academic_rank_histories
            FOR EACH ROW EXECUTE FUNCTION fn_trg_validate_academic_rank_history();

            -- 5. Trigger التحقق من كشف الراتب (منع الصرف النشط للمتقاعد/المنتهي وتطابق الدرجة الإدارية)
            CREATE OR REPLACE FUNCTION fn_trg_validate_payroll_record()
            RETURNS TRIGGER AS $$
            DECLARE
                v_is_active_pay BOOLEAN;
                v_emp_allows_pay BOOLEAN;
                v_emp_status_name TEXT;
                v_admin_grade_id UUID;
            BEGIN
                IF NEW.payroll_status_id IS NOT NULL THEN
                    SELECT is_active_disbursement INTO v_is_active_pay
                    FROM payroll_statuses WHERE payroll_status_id = NEW.payroll_status_id;

                    IF v_is_active_pay = TRUE THEN
                        SELECT es.allows_active_payroll, es.status_name_ar
                        INTO v_emp_allows_pay, v_emp_status_name
                        FROM employment_records er
                        JOIN employment_statuses es ON es.employment_status_id = er.employment_status_id
                        WHERE er.employee_id = NEW.employee_id
                          AND er.is_primary = TRUE
                          AND er.end_date IS NULL
                        LIMIT 1;

                        IF v_emp_allows_pay = FALSE THEN
                            RAISE EXCEPTION 'لا يمكن تسجيل صرف راتب مستمر لموظف حالته الوظيفية (%).', v_emp_status_name;
                        END IF;
                    END IF;
                END IF;

                IF NEW.job_grade_id IS NOT NULL THEN
                    SELECT job_grade_id INTO v_admin_grade_id
                    FROM administrative_grade_histories
                    WHERE employee_id = NEW.employee_id AND is_current = TRUE AND end_date IS NULL
                    LIMIT 1;

                    IF v_admin_grade_id IS NOT NULL AND v_admin_grade_id <> NEW.job_grade_id THEN
                        RAISE EXCEPTION 'درجة كشف الراتب لا تطابق الدرجة الإدارية الحالية للموظف.';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_validate_payroll_record ON payroll_records;
            CREATE TRIGGER trg_validate_payroll_record
            BEFORE INSERT OR UPDATE ON payroll_records
            FOR EACH ROW EXECUTE FUNCTION fn_trg_validate_payroll_record();

            -- 6. Trigger منع تداخل عقود المتعاقد بالساعات
            CREATE OR REPLACE FUNCTION fn_trg_validate_contractor_contract_overlap()
            RETURNS TRIGGER AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM contractor_contracts c
                    WHERE c.employee_id = NEW.employee_id
                      AND c.contract_id <> NEW.contract_id
                      AND (
                          NEW.contract_start_date <= COALESCE(c.contract_end_date, '9999-12-31'::date)
                          AND COALESCE(NEW.contract_end_date, '9999-12-31'::date) >= c.contract_start_date
                      )
                ) THEN
                    RAISE EXCEPTION 'تداخل زمني في فترة عقد المتعاقد مع عقد آخر قائم.';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_validate_contractor_contract_overlap ON contractor_contracts;
            CREATE TRIGGER trg_validate_contractor_contract_overlap
            BEFORE INSERT OR UPDATE ON contractor_contracts
            FOR EACH ROW EXECUTE FUNCTION fn_trg_validate_contractor_contract_overlap();
        SQL);
    }
};
