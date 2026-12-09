<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // 1. مزامنة employees.is_active_record مع الحالة الوظيفية الأساسية الحالية
        DB::statement('
            UPDATE employees e
            SET is_active_record = es.is_active_status
            FROM employment_records er
            JOIN employment_statuses es ON es.employment_status_id = er.employment_status_id
            WHERE er.employee_id = e.employee_id
              AND er.is_primary = true
              AND er.end_date IS NULL
              AND e.is_active_record <> es.is_active_status
        ');

        // 2. إضافة Triggers وقيود المرحلة الثانية
        DB::unprepared(<<<'SQL'
            -- أ. Trigger التحقق من تدرج الدرجات الإدارية ومنع التكرار أو وجود درجة بدون administrative_staff
            CREATE OR REPLACE FUNCTION fn_trg_validate_admin_grade_history()
            RETURNS TRIGGER AS $$
            DECLARE
                v_grade RECORD;
                v_curr_grade RECORD;
                v_new_num INT;
                v_curr_num INT;
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM administrative_staff WHERE employee_id = NEW.employee_id) THEN
                    RAISE EXCEPTION 'سجل الدرجات الإدارية يقتصر على الكادر الإداري المسجل في administrative_staff.';
                END IF;

                SELECT job_grade_id, grade_code, grade_name_ar
                INTO v_grade
                FROM job_grades
                WHERE job_grade_id = NEW.job_grade_id;

                IF NOT FOUND THEN
                    RETURN NEW;
                END IF;

                IF EXISTS (
                    SELECT 1 FROM administrative_grade_histories
                    WHERE employee_id = NEW.employee_id
                      AND job_grade_id = NEW.job_grade_id
                      AND admin_grade_history_id <> NEW.admin_grade_history_id
                ) THEN
                    RAISE EXCEPTION 'الدرجة الإدارية (%) مسجلة للموظف مسبقاً ولا يمكن تكرارها.', v_grade.grade_name_ar;
                END IF;

                IF NEW.is_current = TRUE AND NEW.end_date IS NULL THEN
                    SELECT jg.grade_code, jg.grade_name_ar, agh.start_date
                    INTO v_curr_grade
                    FROM administrative_grade_histories agh
                    JOIN job_grades jg ON jg.job_grade_id = agh.job_grade_id
                    WHERE agh.employee_id = NEW.employee_id
                      AND agh.admin_grade_history_id <> NEW.admin_grade_history_id
                      AND agh.is_current = TRUE
                      AND agh.end_date IS NULL
                    LIMIT 1;

                    IF v_curr_grade.grade_code IS NOT NULL THEN
                        IF v_grade.grade_code ~ '^G[0-9]+$' AND v_curr_grade.grade_code ~ '^G[0-9]+$' THEN
                            v_new_num := substring(v_grade.grade_code FROM 2)::int;
                            v_curr_num := substring(v_curr_grade.grade_code FROM 2)::int;
                            IF v_new_num >= v_curr_num THEN
                                RAISE EXCEPTION 'لا يمكن خفض الدرجة الإدارية من (%) إلى (%).', v_curr_grade.grade_name_ar, v_grade.grade_name_ar;
                            END IF;
                        END IF;

                        IF v_curr_grade.start_date IS NOT NULL AND NEW.start_date < v_curr_grade.start_date THEN
                            RAISE EXCEPTION 'تاريخ بدء الدرجة الجديدة لا يمكن أن يسبق تاريخ بدء الدرجة الحالية (%).', v_curr_grade.start_date;
                        END IF;
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_validate_admin_grade_history ON administrative_grade_histories;
            CREATE TRIGGER trg_validate_admin_grade_history
            BEFORE INSERT OR UPDATE ON administrative_grade_histories
            FOR EACH ROW EXECUTE FUNCTION fn_trg_validate_admin_grade_history();

            -- ب. Trigger مزامنة employees.is_active_record تلقائياً مع الحالة الوظيفية الأساسية
            CREATE OR REPLACE FUNCTION fn_trg_sync_employee_active_status()
            RETURNS TRIGGER AS $$
            DECLARE
                v_is_active BOOLEAN;
            BEGIN
                IF NEW.is_primary = TRUE AND NEW.end_date IS NULL AND NEW.employment_status_id IS NOT NULL THEN
                    SELECT is_active_status INTO v_is_active
                    FROM employment_statuses
                    WHERE employment_status_id = NEW.employment_status_id;

                    IF v_is_active IS NOT NULL THEN
                        UPDATE employees
                        SET is_active_record = v_is_active
                        WHERE employee_id = NEW.employee_id
                          AND is_active_record IS DISTINCT FROM v_is_active;
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS trg_sync_employee_active_status ON employment_records;
            CREATE TRIGGER trg_sync_employee_active_status
            AFTER INSERT OR UPDATE OF employment_status_id, is_primary, end_date ON employment_records
            FOR EACH ROW EXECUTE FUNCTION fn_trg_sync_employee_active_status();

            -- ج. ضمان وجود إصدار واحد فقط معتمد حالياً لكل وثيقة
            CREATE UNIQUE INDEX IF NOT EXISTS uq_doc_ver_single_current
            ON document_versions(document_id)
            WHERE is_current = TRUE;
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS uq_doc_ver_single_current;

            DROP TRIGGER IF EXISTS trg_sync_employee_active_status ON employment_records;
            DROP FUNCTION IF EXISTS fn_trg_sync_employee_active_status();

            DROP TRIGGER IF EXISTS trg_validate_admin_grade_history ON administrative_grade_histories;
            DROP FUNCTION IF EXISTS fn_trg_validate_admin_grade_history();
        SQL);
    }
};
