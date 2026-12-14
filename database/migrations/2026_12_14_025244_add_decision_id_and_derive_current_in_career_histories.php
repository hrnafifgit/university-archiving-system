<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('academic_rank_histories', 'decision_id')) {
            Schema::table('academic_rank_histories', function (Blueprint $table): void {
                $table->uuid('decision_id')->nullable()->after('academic_rank_id');
                $table->foreign('decision_id', 'fk_rank_hist_decision')
                    ->references('decision_id')
                    ->on('employee_decisions')
                    ->nullOnDelete();
                $table->index('decision_id', 'ix_rank_hist_decision');
            });
        }

        if (! Schema::hasColumn('administrative_grade_histories', 'decision_id')) {
            Schema::table('administrative_grade_histories', function (Blueprint $table): void {
                $table->uuid('decision_id')->nullable()->after('job_grade_id');
                $table->foreign('decision_id', 'fk_admin_grade_hist_decision')
                    ->references('decision_id')
                    ->on('employee_decisions')
                    ->nullOnDelete();
                $table->index('decision_id', 'ix_admin_grade_hist_decision');
            });
        }

        // مزامنة عمود is_current ليعكس (end_date IS NULL)
        DB::statement('UPDATE public.academic_rank_histories SET is_current = (end_date IS NULL) WHERE is_current IS DISTINCT FROM (end_date IS NULL)');
        DB::statement('UPDATE public.administrative_grade_histories SET is_current = (end_date IS NULL) WHERE is_current IS DISTINCT FROM (end_date IS NULL)');

        DB::statement('DROP INDEX IF EXISTS public.uq_current_academic_rank');
        DB::statement('CREATE UNIQUE INDEX uq_current_academic_rank ON public.academic_rank_histories (employee_id) WHERE (end_date IS NULL)');
        DB::statement('CREATE INDEX IF NOT EXISTS ix_rank_emp_end_date ON public.academic_rank_histories (employee_id, end_date)');

        DB::statement('DROP INDEX IF EXISTS public.uq_current_admin_grade');
        DB::statement('CREATE UNIQUE INDEX uq_current_admin_grade ON public.administrative_grade_histories (employee_id) WHERE (end_date IS NULL)');
        DB::statement('CREATE INDEX IF NOT EXISTS ix_admin_grade_emp_end_date ON public.administrative_grade_histories (employee_id, end_date)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION public.fn_trg_validate_academic_rank_history()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            DECLARE
                v_rank RECORD;
                v_min_qual RECORD;
                v_max_emp_qual INT;
            BEGIN
                NEW.is_current := (NEW.end_date IS NULL);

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
            $function$;

            CREATE OR REPLACE FUNCTION public.fn_trg_validate_admin_grade_history()
             RETURNS trigger
             LANGUAGE plpgsql
            AS $function$
            DECLARE
                v_grade RECORD;
                v_curr_grade RECORD;
                v_new_num INT;
                v_curr_num INT;
            BEGIN
                NEW.is_current := (NEW.end_date IS NULL);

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

                IF NEW.end_date IS NULL THEN
                    SELECT jg.grade_code, jg.grade_name_ar, agh.start_date
                    INTO v_curr_grade
                    FROM administrative_grade_histories agh
                    JOIN job_grades jg ON jg.job_grade_id = agh.job_grade_id
                    WHERE agh.employee_id = NEW.employee_id
                      AND agh.admin_grade_history_id <> NEW.admin_grade_history_id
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
            $function$;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS public.ix_rank_emp_end_date');
        DB::statement('DROP INDEX IF EXISTS public.uq_current_academic_rank');
        DB::statement('CREATE UNIQUE INDEX uq_current_academic_rank ON public.academic_rank_histories (employee_id) WHERE ((is_current = true) AND (end_date IS NULL))');

        DB::statement('DROP INDEX IF EXISTS public.ix_admin_grade_emp_end_date');
        DB::statement('DROP INDEX IF EXISTS public.uq_current_admin_grade');
        DB::statement('CREATE UNIQUE INDEX uq_current_admin_grade ON public.administrative_grade_histories (employee_id) WHERE ((is_current = true) AND (end_date IS NULL))');

        if (Schema::hasColumn('academic_rank_histories', 'decision_id')) {
            Schema::table('academic_rank_histories', function (Blueprint $table): void {
                $table->dropForeign('fk_rank_hist_decision');
                $table->dropIndex('ix_rank_hist_decision');
                $table->dropColumn('decision_id');
            });
        }

        if (Schema::hasColumn('administrative_grade_histories', 'decision_id')) {
            Schema::table('administrative_grade_histories', function (Blueprint $table): void {
                $table->dropForeign('fk_admin_grade_hist_decision');
                $table->dropIndex('ix_admin_grade_hist_decision');
                $table->dropColumn('decision_id');
            });
        }
    }
};
