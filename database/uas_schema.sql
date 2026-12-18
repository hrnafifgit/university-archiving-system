--
-- PostgreSQL database dump
--

\restrict mkI5mla4LQxJbjSyR6fHmj5nhIpunbFmOFgIlbdCdBGxbBO68QmNRZYtH9KTkcC

-- Dumped from database version 18.7
-- Dumped by pg_dump version 18.7

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: pg_trgm; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA public;


--
-- Name: EXTENSION pg_trgm; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION pg_trgm IS 'text similarity measurement and index searching based on trigrams';


--
-- Name: pgcrypto; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS pgcrypto WITH SCHEMA public;


--
-- Name: EXTENSION pgcrypto; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION pgcrypto IS 'cryptographic functions';


--
-- Name: fn_enforce_total_isa_employee(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_enforce_total_isa_employee() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
            DECLARE
                v_emp_id uuid;
                v_sub_count int := 0;
            BEGIN
                v_emp_id := CASE WHEN TG_OP = 'DELETE' THEN OLD.employee_id ELSE NEW.employee_id END;

                IF EXISTS (SELECT 1 FROM employees WHERE employee_id = v_emp_id) THEN
                    v_sub_count :=
                        (CASE WHEN EXISTS (SELECT 1 FROM academic_staff WHERE employee_id = v_emp_id) THEN 1 ELSE 0 END) +
                        (CASE WHEN EXISTS (SELECT 1 FROM administrative_staff WHERE employee_id = v_emp_id) THEN 1 ELSE 0 END) +
                        (CASE WHEN EXISTS (SELECT 1 FROM hourly_contractors WHERE employee_id = v_emp_id) THEN 1 ELSE 0 END);

                    IF v_sub_count = 0 THEN
                        RAISE EXCEPTION 'Total ISA violation: employee (%) must belong to one subtype (academic_staff, administrative_staff, or hourly_contractors).', v_emp_id;
                    ELSIF v_sub_count > 1 THEN
                        RAISE EXCEPTION 'Disjoint ISA violation: employee (%) cannot belong to multiple subtype tables simultaneously; record one primary category and document dual roles in notes.', v_emp_id;
                    END IF;
                END IF;

                RETURN NULL;
            END;
            $$;


--
-- Name: fn_trg_prevent_org_unit_cycle(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_prevent_org_unit_cycle() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
    DECLARE
        v_has_cycle BOOLEAN;
    BEGIN
        IF NEW.parent_unit_id IS NULL THEN
            RETURN NEW;
        END IF;

        IF NEW.parent_unit_id = NEW.organizational_unit_id THEN
            RAISE EXCEPTION 'لا يمكن جعل الوحدة التنظيمية أباً لنفسها.';
        END IF;

        WITH RECURSIVE ancestors AS (
            SELECT organizational_unit_id, parent_unit_id
            FROM organizational_units
            WHERE organizational_unit_id = NEW.parent_unit_id
            UNION ALL
            SELECT ou.organizational_unit_id, ou.parent_unit_id
            FROM organizational_units ou
            JOIN ancestors a ON a.parent_unit_id = ou.organizational_unit_id
        )
        SELECT EXISTS (
            SELECT 1 FROM ancestors WHERE organizational_unit_id = NEW.organizational_unit_id
        ) INTO v_has_cycle;

        IF v_has_cycle THEN
            RAISE EXCEPTION 'لا يمكن ربط الوحدة التنظيمية بفرع تابع لها (تعارض حلقة دائرية في الشجرة).';
        END IF;

        RETURN NEW;
    END;
    $$;


--
-- Name: fn_trg_sync_employee_active_status(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_sync_employee_active_status() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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
                  AND COALESCE(approval_status, 'approved') NOT IN ('pending', 'rejected')
                  AND is_active_record IS DISTINCT FROM v_is_active;
            END IF;
        END IF;
        RETURN NEW;
    END;
    $$;


--
-- Name: fn_trg_validate_academic_rank_history(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_validate_academic_rank_history() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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
    $$;


--
-- Name: fn_trg_validate_admin_grade_history(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_validate_admin_grade_history() RETURNS trigger
    LANGUAGE plpgsql
    AS $_$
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
    $_$;


--
-- Name: fn_trg_validate_contractor_contract_overlap(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_validate_contractor_contract_overlap() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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
    $$;


--
-- Name: fn_trg_validate_employee_dates(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_validate_employee_dates() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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
    $$;


--
-- Name: fn_trg_validate_employee_qualification(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_validate_employee_qualification() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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
    $$;


--
-- Name: fn_trg_validate_leadership_employment(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_validate_leadership_employment() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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
    $$;


--
-- Name: fn_trg_validate_leadership_unit(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_validate_leadership_unit() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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
    $$;


--
-- Name: fn_trg_validate_payroll_record(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_trg_validate_payroll_record() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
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
    $$;


--
-- Name: fn_uas_audit_trigger(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_uas_audit_trigger() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
    DECLARE
        v_pk_col text := COALESCE(TG_ARGV[0], '');
        v_entity_id uuid := NULL;
        v_user_id uuid := NULL;
        v_row jsonb;
        v_old jsonb := NULL;
        v_new jsonb := NULL;
        v_strip_keys text[] := ARRAY[
            'password_hash',
            'active_session_id',
            'national_id_hash',
            'phone_number_hash',
            'token_hash',
            'remember_token',
            'password',
            'token',
            'secret',
            'app_key'
        ];
    BEGIN
        BEGIN
            v_user_id := NULLIF(current_setting('app.current_user_id', true), '')::uuid;
        EXCEPTION WHEN others THEN
            v_user_id := NULL;
        END;

        IF v_user_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM app_users WHERE user_id = v_user_id) THEN
            v_user_id := NULL;
        END IF;

        IF TG_OP = 'INSERT' THEN
            v_new := to_jsonb(NEW);
            v_row := v_new;
        ELSIF TG_OP = 'UPDATE' THEN
            v_old := to_jsonb(OLD);
            v_new := to_jsonb(NEW);
            v_row := v_new;
        ELSE
            v_old := to_jsonb(OLD);
            v_row := v_old;
        END IF;

        IF v_pk_col <> '' AND jsonb_exists(v_row, v_pk_col) THEN
            BEGIN
                v_entity_id := NULLIF(v_row ->> v_pk_col, '')::uuid;
            EXCEPTION WHEN others THEN
                v_entity_id := NULL;
            END;
        END IF;

        IF v_old IS NOT NULL THEN
            v_old := v_old - v_strip_keys;
        END IF;

        IF v_new IS NOT NULL THEN
            v_new := v_new - v_strip_keys;
        END IF;

        IF TG_TABLE_NAME = 'employees' THEN
            IF v_old IS NOT NULL THEN
                IF jsonb_exists(v_old, 'national_id')
                   AND jsonb_typeof(v_old -> 'national_id') = 'string'
                   AND btrim(v_old ->> 'national_id') <> ''
                   AND LEFT(v_old ->> 'national_id', 7) <> 'enc:v1:'
                   AND (v_old ->> 'national_id') <> '[REDACTED]' THEN
                    v_old := jsonb_set(v_old, ARRAY['national_id'], '"[REDACTED]"'::jsonb, false);
                END IF;

                IF jsonb_exists(v_old, 'phone_number')
                   AND jsonb_typeof(v_old -> 'phone_number') = 'string'
                   AND btrim(v_old ->> 'phone_number') <> ''
                   AND LEFT(v_old ->> 'phone_number', 7) <> 'enc:v1:'
                   AND (v_old ->> 'phone_number') <> '[REDACTED]' THEN
                    v_old := jsonb_set(v_old, ARRAY['phone_number'], '"[REDACTED]"'::jsonb, false);
                END IF;
            END IF;

            IF v_new IS NOT NULL THEN
                IF jsonb_exists(v_new, 'national_id')
                   AND jsonb_typeof(v_new -> 'national_id') = 'string'
                   AND btrim(v_new ->> 'national_id') <> ''
                   AND LEFT(v_new ->> 'national_id', 7) <> 'enc:v1:'
                   AND (v_new ->> 'national_id') <> '[REDACTED]' THEN
                    v_new := jsonb_set(v_new, ARRAY['national_id'], '"[REDACTED]"'::jsonb, false);
                END IF;

                IF jsonb_exists(v_new, 'phone_number')
                   AND jsonb_typeof(v_new -> 'phone_number') = 'string'
                   AND btrim(v_new ->> 'phone_number') <> ''
                   AND LEFT(v_new ->> 'phone_number', 7) <> 'enc:v1:'
                   AND (v_new ->> 'phone_number') <> '[REDACTED]' THEN
                    v_new := jsonb_set(v_new, ARRAY['phone_number'], '"[REDACTED]"'::jsonb, false);
                END IF;
            END IF;
        END IF;

        IF TG_TABLE_NAME = 'change_requests' THEN
            IF v_old IS NOT NULL THEN
                IF jsonb_exists(v_old, 'requested_values') AND jsonb_typeof(v_old -> 'requested_values') <> 'null' THEN
                    v_old := jsonb_set(v_old, ARRAY['requested_values'], fn_uas_scrub_audit_payload(v_old -> 'requested_values'), false);
                END IF;

                IF jsonb_exists(v_old, 'old_values') AND jsonb_typeof(v_old -> 'old_values') <> 'null' THEN
                    v_old := jsonb_set(v_old, ARRAY['old_values'], fn_uas_scrub_audit_payload(v_old -> 'old_values'), false);
                END IF;
            END IF;

            IF v_new IS NOT NULL THEN
                IF jsonb_exists(v_new, 'requested_values') AND jsonb_typeof(v_new -> 'requested_values') <> 'null' THEN
                    v_new := jsonb_set(v_new, ARRAY['requested_values'], fn_uas_scrub_audit_payload(v_new -> 'requested_values'), false);
                END IF;

                IF jsonb_exists(v_new, 'old_values') AND jsonb_typeof(v_new -> 'old_values') <> 'null' THEN
                    v_new := jsonb_set(v_new, ARRAY['old_values'], fn_uas_scrub_audit_payload(v_new -> 'old_values'), false);
                END IF;
            END IF;
        END IF;

        INSERT INTO audit_logs (user_id, action_code, entity_name, entity_id, occurred_at, old_values, new_values)
        VALUES (v_user_id, 'DB_' || TG_OP, TG_TABLE_NAME, v_entity_id, now(), v_old, v_new);

        RETURN NULL;
    END;
    $$;


--
-- Name: fn_uas_prevent_audit_log_mutation(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_uas_prevent_audit_log_mutation() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
    BEGIN
        IF TG_OP = 'DELETE' THEN
            RAISE EXCEPTION 'سجل التدقيق محمي ضد الحذف (Append-Only Audit Log).';
        END IF;

        IF TG_OP = 'UPDATE' THEN
            IF OLD.user_id IS NOT NULL
               AND NEW.user_id IS NULL
               AND NEW.audit_log_id IS NOT DISTINCT FROM OLD.audit_log_id
               AND NEW.action_code IS NOT DISTINCT FROM OLD.action_code
               AND NEW.entity_name IS NOT DISTINCT FROM OLD.entity_name
               AND NEW.entity_id IS NOT DISTINCT FROM OLD.entity_id
               AND NEW.occurred_at IS NOT DISTINCT FROM OLD.occurred_at
               AND NEW.ip_address IS NOT DISTINCT FROM OLD.ip_address
               AND NEW.old_values IS NOT DISTINCT FROM OLD.old_values
               AND NEW.new_values IS NOT DISTINCT FROM OLD.new_values THEN
                RETURN NEW;
            END IF;

            RAISE EXCEPTION 'سجل التدقيق محمي ضد التعديل (Append-Only Audit Log).';
        END IF;

        RETURN NEW;
    END;
    $$;


--
-- Name: fn_uas_scrub_audit_payload(jsonb); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_uas_scrub_audit_payload(p_val jsonb) RETURNS jsonb
    LANGUAGE plpgsql
    AS $$
    DECLARE
        v_result jsonb;
        v_key text;
        v_item jsonb;
        v_lower text;
        v_arr jsonb := '[]'::jsonb;
    BEGIN
        IF p_val IS NULL OR jsonb_typeof(p_val) = 'null' THEN
            RETURN p_val;
        END IF;

        IF jsonb_typeof(p_val) = 'object' THEN
            v_result := '{}'::jsonb;
            FOR v_key, v_item IN SELECT key, value FROM jsonb_each(p_val) LOOP
                v_lower := lower(replace(regexp_replace(v_key, '([a-z0-9])([A-Z])', '\1_\2', 'g'), '-', '_'));

                IF v_lower IN ('national_id_hash', 'phone_number_hash') THEN
                    v_result := v_result || jsonb_build_object(v_key, '"[HASHED]"'::jsonb);
                ELSIF v_lower IN (
                    'password',
                    'password_hash',
                    'current_password',
                    'password_confirmation',
                    'new_password',
                    'active_session_id',
                    'remember_token',
                    'token',
                    'token_hash',
                    'raw_token',
                    'plain_api_token',
                    'api_token',
                    'access_token',
                    'refresh_token',
                    'secret',
                    'app_key',
                    'app_secret',
                    'client_secret'
                ) THEN
                    v_result := v_result || jsonb_build_object(v_key, '"[REDACTED]"'::jsonb);
                ELSIF v_lower IN ('national_id', 'phone_number') THEN
                    IF jsonb_typeof(v_item) = 'null'
                       OR (jsonb_typeof(v_item) = 'string' AND btrim(v_item #>> '{}') = '') THEN
                        v_result := v_result || jsonb_build_object(v_key, 'null'::jsonb);
                    ELSE
                        v_result := v_result || jsonb_build_object(v_key, '"[REDACTED]"'::jsonb);
                    END IF;
                ELSE
                    v_result := v_result || jsonb_build_object(v_key, fn_uas_scrub_audit_payload(v_item));
                END IF;
            END LOOP;

            RETURN v_result;
        ELSIF jsonb_typeof(p_val) = 'array' THEN
            FOR v_item IN SELECT value FROM jsonb_array_elements(p_val) LOOP
                v_arr := v_arr || jsonb_build_array(fn_uas_scrub_audit_payload(v_item));
            END LOOP;

            RETURN v_arr;
        END IF;

        RETURN p_val;
    END;
    $$;


--
-- Name: uas_normalize_ar(text); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.uas_normalize_ar(p_text text) RETURNS text
    LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
    AS $$
        SELECT TRIM(
            REGEXP_REPLACE(
                TRANSLATE(
                    REGEXP_REPLACE(
                        LOWER(p_text),
                        '[' || CHR(1600) || CHR(1611) || '-' || CHR(1631) || CHR(1648) || ']',
                        '',
                        'g'
                    ),
                    'أإآٱةى٠١٢٣٤٥٦٧٨٩',
                    REPEAT('ا', 4) || 'هي0123456789'
                ),
                '\s+',
                ' ',
                'g'
            )
        );
    $$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: academic_rank_histories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.academic_rank_histories (
    rank_history_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    academic_rank_id uuid NOT NULL,
    start_date date NOT NULL,
    end_date date,
    is_current boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    CONSTRAINT chk_rank_hist_dates CHECK (((end_date IS NULL) OR (end_date >= start_date)))
);


--
-- Name: academic_ranks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.academic_ranks (
    academic_rank_id uuid DEFAULT gen_random_uuid() NOT NULL,
    rank_code character varying(50) NOT NULL,
    rank_name_ar character varying(120) NOT NULL,
    rank_name_en character varying(120),
    rank_order smallint,
    min_qualification_level_id smallint,
    is_entry_rank boolean DEFAULT false NOT NULL
);


--
-- Name: academic_staff; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.academic_staff (
    employee_id uuid NOT NULL,
    academic_appointment_date date,
    is_department_head boolean DEFAULT false NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL
);


--
-- Name: administrative_grade_histories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.administrative_grade_histories (
    admin_grade_history_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    job_grade_id uuid NOT NULL,
    start_date date NOT NULL,
    end_date date,
    is_current boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    CONSTRAINT chk_admin_grade_dates CHECK (((end_date IS NULL) OR (end_date >= start_date)))
);


--
-- Name: administrative_staff; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.administrative_staff (
    employee_id uuid NOT NULL,
    admin_appointment_date date,
    contract_type character varying(50),
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL
);


--
-- Name: ai_chat_messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ai_chat_messages (
    message_id uuid NOT NULL,
    session_id uuid NOT NULL,
    role character varying(20) NOT NULL,
    content text NOT NULL,
    metadata json,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: ai_chat_sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.ai_chat_sessions (
    session_id uuid NOT NULL,
    user_id uuid NOT NULL,
    title character varying(255),
    model character varying(80) DEFAULT 'qwen3:1.7b'::character varying NOT NULL,
    last_message_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: app_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.app_permissions (
    permission_id uuid DEFAULT gen_random_uuid() NOT NULL,
    permission_code character varying(120) NOT NULL,
    screen_name character varying(120),
    operation_name character varying(120),
    description text,
    screen_key character varying(60),
    action_key character varying(30),
    sort_order smallint DEFAULT '0'::smallint NOT NULL
);


--
-- Name: app_roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.app_roles (
    role_id uuid DEFAULT gen_random_uuid() NOT NULL,
    role_code character varying(50) NOT NULL,
    role_name character varying(100) NOT NULL,
    description text,
    data_domain character varying(30) DEFAULT 'all'::character varying NOT NULL,
    default_scope_level character varying(20),
    allowed_staff_types json,
    default_scope_unit_id uuid
);


--
-- Name: app_users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.app_users (
    user_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid,
    username character varying(100) NOT NULL,
    password_hash text NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    scope_level character varying(20) DEFAULT 'self'::character varying NOT NULL,
    scope_unit_id uuid,
    last_login_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    data_domain character varying(30) DEFAULT 'all'::character varying NOT NULL,
    allowed_staff_types json,
    active_session_id character varying(255),
    last_login_ip character varying(45),
    last_user_agent character varying(512),
    is_unit_manager boolean DEFAULT false NOT NULL
);


--
-- Name: audit_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.audit_logs (
    audit_log_id bigint NOT NULL,
    user_id uuid,
    action_code character varying(80) NOT NULL,
    entity_name character varying(120) NOT NULL,
    entity_id uuid,
    occurred_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    ip_address inet,
    old_values jsonb,
    new_values jsonb
);


--
-- Name: audit_logs_audit_log_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.audit_logs_audit_log_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: audit_logs_audit_log_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.audit_logs_audit_log_id_seq OWNED BY public.audit_logs.audit_log_id;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration bigint NOT NULL
);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration bigint NOT NULL
);


--
-- Name: change_request_approvals; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.change_request_approvals (
    approval_id uuid DEFAULT gen_random_uuid() NOT NULL,
    request_id uuid NOT NULL,
    approver_user_id uuid NOT NULL,
    approval_level character varying(30) NOT NULL,
    action character varying(30) NOT NULL,
    digital_signature text,
    notes text,
    acted_at timestamp(0) with time zone DEFAULT now() NOT NULL
);


--
-- Name: change_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.change_requests (
    request_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    requested_by_user_id uuid NOT NULL,
    change_category character varying(50) NOT NULL,
    target_table character varying(100),
    target_record_id uuid,
    old_values jsonb,
    requested_values jsonb NOT NULL,
    status character varying(30) DEFAULT 'pending'::character varying NOT NULL,
    rejection_reason text,
    notes text,
    submitted_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    resolved_at timestamp(0) with time zone,
    request_type character varying(40) DEFAULT 'modification'::character varying NOT NULL,
    competent_authority character varying(40),
    request_channel character varying(30) DEFAULT 'web_portal'::character varying NOT NULL
);


--
-- Name: contractor_contracts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.contractor_contracts (
    contract_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    contract_number character varying(60),
    wage_system character varying(20) DEFAULT 'hourly'::character varying NOT NULL,
    approved_wage numeric(12,2),
    weekly_hours smallint,
    contract_start_date date NOT NULL,
    contract_end_date date,
    notes text,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_contractor_contract_dates CHECK (((contract_end_date IS NULL) OR (contract_end_date >= contract_start_date)))
);


--
-- Name: countries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.countries (
    country_id bigint NOT NULL,
    country_name_ar character varying(150) NOT NULL,
    country_name_en character varying(150),
    iso_code character(2)
);


--
-- Name: countries_country_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.countries_country_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: countries_country_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.countries_country_id_seq OWNED BY public.countries.country_id;


--
-- Name: decision_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.decision_types (
    decision_type_id smallint NOT NULL,
    type_code character varying(50) NOT NULL,
    type_name_ar character varying(150) NOT NULL,
    type_name_en character varying(150),
    requires_end_date boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL
);


--
-- Name: decision_types_decision_type_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.decision_types_decision_type_id_seq
    AS smallint
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: decision_types_decision_type_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.decision_types_decision_type_id_seq OWNED BY public.decision_types.decision_type_id;


--
-- Name: document_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.document_types (
    document_type_id uuid DEFAULT gen_random_uuid() NOT NULL,
    type_code character varying(60) NOT NULL,
    type_name_ar character varying(160) NOT NULL,
    type_name_en character varying(160),
    applies_to character varying(30) DEFAULT 'employee'::character varying NOT NULL,
    is_required_by_default boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL
);


--
-- Name: document_versions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.document_versions (
    document_version_id uuid DEFAULT gen_random_uuid() NOT NULL,
    document_id uuid NOT NULL,
    version_number integer NOT NULL,
    storage_key text NOT NULL,
    original_file_name character varying(255) NOT NULL,
    mime_type character varying(120),
    file_size_bytes bigint,
    checksum_sha256 character(64),
    uploaded_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    is_current boolean DEFAULT false NOT NULL
);


--
-- Name: documents; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.documents (
    document_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    document_type_id uuid NOT NULL,
    qualification_id uuid,
    decision_id uuid,
    document_title character varying(250) NOT NULL,
    auto_link_number character varying(100),
    document_date date,
    is_confidential boolean DEFAULT false NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    contract_id uuid
);


--
-- Name: employee_decision_members; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employee_decision_members (
    employee_id uuid NOT NULL,
    decision_id uuid NOT NULL,
    is_primary boolean DEFAULT false NOT NULL
);


--
-- Name: employee_decisions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employee_decisions (
    decision_id uuid DEFAULT gen_random_uuid() NOT NULL,
    decision_type_id smallint NOT NULL,
    decision_number character varying(100),
    issue_date date,
    effective_start_date date,
    effective_end_date date,
    is_valid boolean DEFAULT true NOT NULL,
    notes text,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    annual_number character varying(60),
    decision_year smallint,
    statement text,
    CONSTRAINT chk_emp_decision_dates CHECK (((effective_end_date IS NULL) OR (effective_start_date IS NULL) OR (effective_end_date >= effective_start_date)))
);


--
-- Name: employee_organizational_units; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employee_organizational_units (
    unit_assignment_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    organizational_unit_id uuid NOT NULL,
    start_date date NOT NULL,
    end_date date,
    is_primary_unit boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    CONSTRAINT chk_emp_org_unit_dates CHECK (((end_date IS NULL) OR (end_date >= start_date)))
);


--
-- Name: employee_qualifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employee_qualifications (
    qualification_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    qualification_level_id smallint NOT NULL,
    specialization_id uuid,
    university_id uuid,
    country_id bigint,
    degree_title character varying(200),
    grade_or_gpa character varying(100),
    graduation_date date,
    award_date date,
    is_highest_qualification boolean DEFAULT false NOT NULL,
    verification_status character varying(30) DEFAULT 'unknown'::character varying NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    study_mode character varying(30),
    dispatch_decision_id uuid
);


--
-- Name: employees; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employees (
    employee_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_number character varying(50),
    national_id text,
    full_name_ar character varying(250) NOT NULL,
    gender character varying(20),
    date_of_birth date,
    place_of_birth character varying(180),
    phone_number text,
    first_appointment_date date,
    initial_appointing_entity character varying(220),
    exact_specialization_id uuid,
    appointment_qual_level_id smallint,
    notes text,
    is_active_record boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    address character varying(255),
    email character varying(180),
    approval_status character varying(30) DEFAULT 'approved'::character varying NOT NULL,
    national_id_hash character varying(64),
    phone_number_hash character varying(64)
);


--
-- Name: employment_records; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employment_records (
    employment_record_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    employment_status_id smallint,
    job_position_id smallint,
    job_title_id uuid,
    start_date date NOT NULL,
    end_date date,
    is_primary boolean DEFAULT true NOT NULL,
    notes text,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    CONSTRAINT chk_emp_rec_dates CHECK (((end_date IS NULL) OR (end_date >= start_date)))
);


--
-- Name: employment_statuses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employment_statuses (
    employment_status_id smallint NOT NULL,
    status_code character varying(40) NOT NULL,
    status_name_ar character varying(120) NOT NULL,
    status_name_en character varying(120),
    is_active_status boolean DEFAULT true NOT NULL,
    allows_active_payroll boolean DEFAULT true NOT NULL
);


--
-- Name: employment_statuses_employment_status_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.employment_statuses_employment_status_id_seq
    AS smallint
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: employment_statuses_employment_status_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.employment_statuses_employment_status_id_seq OWNED BY public.employment_statuses.employment_status_id;


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection character varying(255) NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: hourly_contractors; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.hourly_contractors (
    employee_id uuid NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    first_contract_date date,
    job_classification character varying(30) DEFAULT 'administrative'::character varying NOT NULL,
    CONSTRAINT chk_hourly_contractors_job_classification CHECK (((job_classification)::text = ANY ((ARRAY['academic'::character varying, 'administrative'::character varying])::text[])))
);


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


--
-- Name: job_grades; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_grades (
    job_grade_id uuid DEFAULT gen_random_uuid() NOT NULL,
    grade_code character varying(50) NOT NULL,
    grade_name_ar character varying(120) NOT NULL,
    grade_name_en character varying(120),
    description text
);


--
-- Name: job_positions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_positions (
    job_position_id smallint NOT NULL,
    position_code character varying(40) NOT NULL,
    position_name_ar character varying(120) NOT NULL,
    position_name_en character varying(120),
    is_active boolean DEFAULT true NOT NULL
);


--
-- Name: job_positions_job_position_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.job_positions_job_position_id_seq
    AS smallint
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: job_positions_job_position_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.job_positions_job_position_id_seq OWNED BY public.job_positions.job_position_id;


--
-- Name: job_titles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_titles (
    job_title_id uuid DEFAULT gen_random_uuid() NOT NULL,
    title_name_ar character varying(180) NOT NULL,
    title_name_en character varying(180),
    is_active boolean DEFAULT true NOT NULL,
    is_unique_per_unit boolean DEFAULT false NOT NULL,
    allowed_unit_type_codes jsonb
);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: organizational_units; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organizational_units (
    organizational_unit_id uuid DEFAULT gen_random_uuid() NOT NULL,
    parent_unit_id uuid,
    unit_code character varying(50),
    unit_name_ar character varying(200) NOT NULL,
    unit_name_en character varying(200),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    unit_type_id smallint NOT NULL,
    CONSTRAINT chk_parent_not_self CHECK (((parent_unit_id IS NULL) OR (parent_unit_id <> organizational_unit_id)))
);


--
-- Name: payroll_records; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payroll_records (
    payroll_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid NOT NULL,
    payroll_month character varying(20),
    payroll_status_id smallint,
    job_title_id uuid,
    job_grade_id uuid,
    notes text,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL
);


--
-- Name: payroll_statuses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payroll_statuses (
    payroll_status_id smallint NOT NULL,
    status_code character varying(40) NOT NULL,
    status_name_ar character varying(120) NOT NULL,
    scope character varying(60) DEFAULT 'all'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    is_active_disbursement boolean DEFAULT false NOT NULL
);


--
-- Name: payroll_statuses_payroll_status_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.payroll_statuses_payroll_status_id_seq
    AS smallint
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: payroll_statuses_payroll_status_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.payroll_statuses_payroll_status_id_seq OWNED BY public.payroll_statuses.payroll_status_id;


--
-- Name: qualification_levels; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.qualification_levels (
    qualification_level_id smallint NOT NULL,
    level_code character varying(40) NOT NULL,
    level_name_ar character varying(120) NOT NULL,
    level_name_en character varying(120),
    level_order smallint,
    prerequisite_level_id smallint,
    min_graduation_age smallint DEFAULT '15'::smallint NOT NULL
);


--
-- Name: qualification_levels_qualification_level_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.qualification_levels_qualification_level_id_seq
    AS smallint
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: qualification_levels_qualification_level_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.qualification_levels_qualification_level_id_seq OWNED BY public.qualification_levels.qualification_level_id;


--
-- Name: role_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.role_permissions (
    role_id uuid NOT NULL,
    permission_id uuid NOT NULL
);


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


--
-- Name: specializations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.specializations (
    specialization_id uuid DEFAULT gen_random_uuid() NOT NULL,
    parent_specialization_id uuid,
    specialization_name_ar character varying(200) NOT NULL,
    specialization_name_en character varying(200),
    specialization_type character varying(20) DEFAULT 'general'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    CONSTRAINT chk_spec_parent_not_self CHECK (((parent_specialization_id IS NULL) OR (parent_specialization_id <> specialization_id)))
);


--
-- Name: system_critical_owners; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.system_critical_owners (
    owner_key character varying(32) NOT NULL,
    user_id uuid NOT NULL,
    assigned_by_user_id uuid,
    reason character varying(500) NOT NULL,
    assigned_at timestamp(0) with time zone NOT NULL
);


--
-- Name: unit_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.unit_types (
    unit_type_id smallint NOT NULL,
    type_code character varying(30) NOT NULL,
    type_name_ar character varying(100) NOT NULL,
    type_name_en character varying(100),
    is_top_branch boolean DEFAULT false NOT NULL,
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    is_scope_enabled boolean DEFAULT false NOT NULL,
    scope_level character varying(30)
);


--
-- Name: unit_types_unit_type_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.unit_types_unit_type_id_seq
    AS smallint
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: unit_types_unit_type_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.unit_types_unit_type_id_seq OWNED BY public.unit_types.unit_type_id;


--
-- Name: universities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.universities (
    university_id uuid DEFAULT gen_random_uuid() NOT NULL,
    university_name_ar character varying(220) NOT NULL,
    university_name_en character varying(220),
    country_id bigint,
    is_active boolean DEFAULT true NOT NULL
);


--
-- Name: user_permissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_permissions (
    user_id uuid NOT NULL,
    permission_id uuid NOT NULL
);


--
-- Name: user_roles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_roles (
    user_id uuid NOT NULL,
    role_id uuid NOT NULL
);


--
-- Name: v_ai_contracts; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.v_ai_contracts AS
 SELECT cc.contract_id,
    cc.employee_id,
    e.full_name_ar,
    e.employee_number,
    hc.job_classification,
    cc.contract_number,
    cc.wage_system,
    cc.approved_wage,
    cc.weekly_hours,
    cc.contract_start_date,
    cc.contract_end_date,
    hc.first_contract_date
   FROM ((public.contractor_contracts cc
     JOIN public.employees e ON (((e.employee_id = cc.employee_id) AND (e.is_active_record = true))))
     LEFT JOIN public.hourly_contractors hc ON ((hc.employee_id = cc.employee_id)));


--
-- Name: v_ai_decisions; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.v_ai_decisions AS
 SELECT d.decision_id,
    d.decision_number,
    d.annual_number,
    COALESCE((d.decision_year)::integer, (EXTRACT(year FROM d.issue_date))::integer) AS decision_year,
    dt.type_name_ar AS decision_type_ar,
    d.issue_date,
    d.effective_start_date,
    d.effective_end_date,
    d.is_valid,
    d.statement,
    edm.employee_id,
    e.full_name_ar,
    e.employee_number,
    edm.is_primary AS is_primary_member
   FROM (((public.employee_decisions d
     LEFT JOIN public.decision_types dt ON ((dt.decision_type_id = d.decision_type_id)))
     LEFT JOIN public.employee_decision_members edm ON ((edm.decision_id = d.decision_id)))
     LEFT JOIN public.employees e ON ((e.employee_id = edm.employee_id)));


--
-- Name: v_ai_employees; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.v_ai_employees AS
 SELECT e.employee_id,
    e.employee_number,
    e.full_name_ar,
        CASE
            WHEN (lower((COALESCE(e.gender, ''::character varying))::text) = ANY (ARRAY['f'::text, 'female'::text, 'أنثى'::text, 'انثى'::text])) THEN 'أنثى'::text
            WHEN (lower((COALESCE(e.gender, ''::character varying))::text) = ANY (ARRAY['m'::text, 'male'::text, 'ذكر'::text])) THEN 'ذكر'::text
            ELSE 'غير محدد'::text
        END AS gender_ar,
    e.date_of_birth,
        CASE
            WHEN (e.date_of_birth IS NOT NULL) THEN (EXTRACT(year FROM age((CURRENT_DATE)::timestamp with time zone, (e.date_of_birth)::timestamp with time zone)))::integer
            ELSE NULL::integer
        END AS age_years,
    e.first_appointment_date,
        CASE
            WHEN (ac.employee_id IS NOT NULL) THEN 'academic'::text
            WHEN (ad.employee_id IS NOT NULL) THEN 'administrative'::text
            WHEN (hc.employee_id IS NOT NULL) THEN 'hourly'::text
            ELSE 'other'::text
        END AS staff_category,
        CASE
            WHEN (ac.employee_id IS NOT NULL) THEN 'أكاديمي'::text
            WHEN (ad.employee_id IS NOT NULL) THEN 'إداري'::text
            WHEN (hc.employee_id IS NOT NULL) THEN 'متعاقد بالساعات'::text
            ELSE 'أخرى'::text
        END AS staff_category_ar,
    ou.organizational_unit_id AS unit_id,
    ou.unit_name_ar,
    ut.type_code AS unit_type_code,
    COALESCE(
        CASE
            WHEN ((ut.type_code)::text = 'department'::text) THEN parent_ou.unit_name_ar
            ELSE ou.unit_name_ar
        END, ou.unit_name_ar) AS faculty_or_branch_name_ar,
    aql.level_name_ar AS appointment_qualification,
    sp.specialization_name_ar AS exact_specialization,
    ar.rank_name_ar AS academic_rank,
    jg.grade_name_ar AS job_grade,
    es.status_name_ar AS employment_status,
    jt.title_name_ar AS job_title,
    jp.position_name_ar AS job_position
   FROM (((((((((((((((((public.employees e
     LEFT JOIN public.academic_staff ac ON ((ac.employee_id = e.employee_id)))
     LEFT JOIN public.administrative_staff ad ON ((ad.employee_id = e.employee_id)))
     LEFT JOIN public.hourly_contractors hc ON ((hc.employee_id = e.employee_id)))
     LEFT JOIN public.employee_organizational_units eou ON (((eou.employee_id = e.employee_id) AND (eou.is_primary_unit = true) AND (eou.end_date IS NULL))))
     LEFT JOIN public.organizational_units ou ON ((ou.organizational_unit_id = eou.organizational_unit_id)))
     LEFT JOIN public.unit_types ut ON ((ut.unit_type_id = ou.unit_type_id)))
     LEFT JOIN public.organizational_units parent_ou ON ((parent_ou.organizational_unit_id = ou.parent_unit_id)))
     LEFT JOIN public.qualification_levels aql ON ((aql.qualification_level_id = e.appointment_qual_level_id)))
     LEFT JOIN public.specializations sp ON ((sp.specialization_id = e.exact_specialization_id)))
     LEFT JOIN public.academic_rank_histories arh ON (((arh.employee_id = e.employee_id) AND (arh.is_current = true))))
     LEFT JOIN public.academic_ranks ar ON ((ar.academic_rank_id = arh.academic_rank_id)))
     LEFT JOIN public.administrative_grade_histories agh ON (((agh.employee_id = e.employee_id) AND (agh.is_current = true))))
     LEFT JOIN public.job_grades jg ON ((jg.job_grade_id = agh.job_grade_id)))
     LEFT JOIN LATERAL ( SELECT er.employment_status_id,
            er.job_title_id,
            er.job_position_id
           FROM public.employment_records er
          WHERE ((er.employee_id = e.employee_id) AND (er.end_date IS NULL))
          ORDER BY er.is_primary DESC, er.start_date DESC
         LIMIT 1) cur_emp ON (true))
     LEFT JOIN public.employment_statuses es ON ((es.employment_status_id = cur_emp.employment_status_id)))
     LEFT JOIN public.job_titles jt ON ((jt.job_title_id = cur_emp.job_title_id)))
     LEFT JOIN public.job_positions jp ON ((jp.job_position_id = cur_emp.job_position_id)))
  WHERE (e.is_active_record = true);


--
-- Name: v_ai_qualifications; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.v_ai_qualifications AS
 SELECT eq.qualification_id,
    eq.employee_id,
    e.full_name_ar,
    e.employee_number,
    ql.level_name_ar AS qualification_level,
    eq.degree_title,
    sp.specialization_name_ar,
    u.university_name_ar,
    c.country_name_ar,
    eq.graduation_date,
    eq.award_date,
    eq.is_highest_qualification,
    eq.study_mode
   FROM (((((public.employee_qualifications eq
     JOIN public.employees e ON (((e.employee_id = eq.employee_id) AND (e.is_active_record = true))))
     LEFT JOIN public.qualification_levels ql ON ((ql.qualification_level_id = eq.qualification_level_id)))
     LEFT JOIN public.specializations sp ON ((sp.specialization_id = eq.specialization_id)))
     LEFT JOIN public.universities u ON ((u.university_id = eq.university_id)))
     LEFT JOIN public.countries c ON ((c.country_id = eq.country_id)));


--
-- Name: v_ai_units; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.v_ai_units AS
 SELECT ou.organizational_unit_id,
    ou.unit_code,
    ou.unit_name_ar,
    ut.type_code,
    ut.type_name_ar AS unit_type_ar,
    ut.scope_level,
    parent_ou.unit_name_ar AS parent_unit_name_ar,
    count(DISTINCT eou.employee_id) AS active_employees_count
   FROM ((((public.organizational_units ou
     LEFT JOIN public.unit_types ut ON ((ut.unit_type_id = ou.unit_type_id)))
     LEFT JOIN public.organizational_units parent_ou ON ((parent_ou.organizational_unit_id = ou.parent_unit_id)))
     LEFT JOIN public.employee_organizational_units eou ON (((eou.organizational_unit_id = ou.organizational_unit_id) AND (eou.is_primary_unit = true) AND (eou.end_date IS NULL))))
     LEFT JOIN public.employees e ON (((e.employee_id = eou.employee_id) AND (e.is_active_record = true))))
  WHERE (ou.is_active = true)
  GROUP BY ou.organizational_unit_id, ou.unit_code, ou.unit_name_ar, ut.type_code, ut.type_name_ar, ut.scope_level, parent_ou.unit_name_ar;


--
-- Name: v_employee_current_primary_employment; Type: VIEW; Schema: public; Owner: -
--

CREATE VIEW public.v_employee_current_primary_employment AS
 SELECT e.employee_id,
    e.employee_number,
    e.full_name_ar,
    e.is_active_record,
    er.employment_record_id,
    er.start_date AS employment_start_date,
    eou.organizational_unit_id,
    ou.unit_name_ar,
    ut.type_code AS unit_type,
    es.status_name_ar,
    jp.position_name_ar,
    ar.rank_name_ar,
    jt.title_name_ar,
    jg.grade_name_ar,
    ps.status_name_ar AS payroll_status_name,
        CASE
            WHEN (acs.employee_id IS NOT NULL) THEN 'أكاديمي'::text
            WHEN (adm.employee_id IS NOT NULL) THEN 'إداري'::text
            WHEN ((hrc.employee_id IS NOT NULL) AND ((hrc.job_classification)::text = 'academic'::text)) THEN 'متعاقد أكاديمي'::text
            WHEN (hrc.employee_id IS NOT NULL) THEN 'متعاقد إداري'::text
            ELSE 'غير محدد'::text
        END AS computed_staff_type
   FROM ((((((((((((((((public.employees e
     LEFT JOIN public.employee_organizational_units eou ON (((eou.employee_id = e.employee_id) AND (eou.is_primary_unit = true) AND (eou.end_date IS NULL))))
     LEFT JOIN public.organizational_units ou ON ((ou.organizational_unit_id = eou.organizational_unit_id)))
     LEFT JOIN public.unit_types ut ON ((ut.unit_type_id = ou.unit_type_id)))
     LEFT JOIN public.employment_records er ON (((er.employee_id = e.employee_id) AND (er.is_primary = true) AND (er.end_date IS NULL))))
     LEFT JOIN public.employment_statuses es ON ((es.employment_status_id = er.employment_status_id)))
     LEFT JOIN public.job_positions jp ON ((jp.job_position_id = er.job_position_id)))
     LEFT JOIN public.job_titles jt ON ((jt.job_title_id = er.job_title_id)))
     LEFT JOIN public.academic_staff acs ON ((acs.employee_id = e.employee_id)))
     LEFT JOIN public.academic_rank_histories arh ON (((arh.employee_id = acs.employee_id) AND (arh.is_current = true) AND (arh.end_date IS NULL))))
     LEFT JOIN public.academic_ranks ar ON ((ar.academic_rank_id = arh.academic_rank_id)))
     LEFT JOIN public.administrative_staff adm ON ((adm.employee_id = e.employee_id)))
     LEFT JOIN public.administrative_grade_histories agh ON (((agh.employee_id = adm.employee_id) AND (agh.is_current = true) AND (agh.end_date IS NULL))))
     LEFT JOIN public.job_grades jg ON ((jg.job_grade_id = agh.job_grade_id)))
     LEFT JOIN public.hourly_contractors hrc ON ((hrc.employee_id = e.employee_id)))
     LEFT JOIN LATERAL ( SELECT pr.payroll_id,
            pr.employee_id,
            pr.payroll_month,
            pr.payroll_status_id,
            pr.job_title_id,
            pr.job_grade_id,
            pr.notes,
            pr.created_at,
            pr.updated_at
           FROM public.payroll_records pr
          WHERE (pr.employee_id = e.employee_id)
          ORDER BY pr.payroll_month DESC NULLS LAST, pr.created_at DESC
         LIMIT 1) latest_pay ON (true))
     LEFT JOIN public.payroll_statuses ps ON ((ps.payroll_status_id = latest_pay.payroll_status_id)));


--
-- Name: audit_logs audit_log_id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs ALTER COLUMN audit_log_id SET DEFAULT nextval('public.audit_logs_audit_log_id_seq'::regclass);


--
-- Name: countries country_id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.countries ALTER COLUMN country_id SET DEFAULT nextval('public.countries_country_id_seq'::regclass);


--
-- Name: decision_types decision_type_id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.decision_types ALTER COLUMN decision_type_id SET DEFAULT nextval('public.decision_types_decision_type_id_seq'::regclass);


--
-- Name: employment_statuses employment_status_id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_statuses ALTER COLUMN employment_status_id SET DEFAULT nextval('public.employment_statuses_employment_status_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: job_positions job_position_id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_positions ALTER COLUMN job_position_id SET DEFAULT nextval('public.job_positions_job_position_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: payroll_statuses payroll_status_id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_statuses ALTER COLUMN payroll_status_id SET DEFAULT nextval('public.payroll_statuses_payroll_status_id_seq'::regclass);


--
-- Name: qualification_levels qualification_level_id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.qualification_levels ALTER COLUMN qualification_level_id SET DEFAULT nextval('public.qualification_levels_qualification_level_id_seq'::regclass);


--
-- Name: unit_types unit_type_id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.unit_types ALTER COLUMN unit_type_id SET DEFAULT nextval('public.unit_types_unit_type_id_seq'::regclass);


--
-- Name: academic_rank_histories academic_rank_histories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_rank_histories
    ADD CONSTRAINT academic_rank_histories_pkey PRIMARY KEY (rank_history_id);


--
-- Name: academic_ranks academic_ranks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_ranks
    ADD CONSTRAINT academic_ranks_pkey PRIMARY KEY (academic_rank_id);


--
-- Name: academic_ranks academic_ranks_rank_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_ranks
    ADD CONSTRAINT academic_ranks_rank_code_unique UNIQUE (rank_code);


--
-- Name: academic_ranks academic_ranks_rank_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_ranks
    ADD CONSTRAINT academic_ranks_rank_name_ar_unique UNIQUE (rank_name_ar);


--
-- Name: academic_staff academic_staff_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_staff
    ADD CONSTRAINT academic_staff_pkey PRIMARY KEY (employee_id);


--
-- Name: administrative_grade_histories administrative_grade_histories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administrative_grade_histories
    ADD CONSTRAINT administrative_grade_histories_pkey PRIMARY KEY (admin_grade_history_id);


--
-- Name: administrative_staff administrative_staff_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administrative_staff
    ADD CONSTRAINT administrative_staff_pkey PRIMARY KEY (employee_id);


--
-- Name: ai_chat_messages ai_chat_messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ai_chat_messages
    ADD CONSTRAINT ai_chat_messages_pkey PRIMARY KEY (message_id);


--
-- Name: ai_chat_sessions ai_chat_sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ai_chat_sessions
    ADD CONSTRAINT ai_chat_sessions_pkey PRIMARY KEY (session_id);


--
-- Name: app_permissions app_permissions_permission_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_permissions
    ADD CONSTRAINT app_permissions_permission_code_unique UNIQUE (permission_code);


--
-- Name: app_permissions app_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_permissions
    ADD CONSTRAINT app_permissions_pkey PRIMARY KEY (permission_id);


--
-- Name: app_roles app_roles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_roles
    ADD CONSTRAINT app_roles_pkey PRIMARY KEY (role_id);


--
-- Name: app_roles app_roles_role_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_roles
    ADD CONSTRAINT app_roles_role_code_unique UNIQUE (role_code);


--
-- Name: app_roles app_roles_role_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_roles
    ADD CONSTRAINT app_roles_role_name_unique UNIQUE (role_name);


--
-- Name: app_users app_users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_users
    ADD CONSTRAINT app_users_pkey PRIMARY KEY (user_id);


--
-- Name: app_users app_users_username_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_users
    ADD CONSTRAINT app_users_username_unique UNIQUE (username);


--
-- Name: audit_logs audit_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (audit_log_id);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: change_request_approvals change_request_approvals_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.change_request_approvals
    ADD CONSTRAINT change_request_approvals_pkey PRIMARY KEY (approval_id);


--
-- Name: change_requests change_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.change_requests
    ADD CONSTRAINT change_requests_pkey PRIMARY KEY (request_id);


--
-- Name: contractor_contracts contractor_contracts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contractor_contracts
    ADD CONSTRAINT contractor_contracts_pkey PRIMARY KEY (contract_id);


--
-- Name: countries countries_iso_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.countries
    ADD CONSTRAINT countries_iso_code_unique UNIQUE (iso_code);


--
-- Name: countries countries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.countries
    ADD CONSTRAINT countries_pkey PRIMARY KEY (country_id);


--
-- Name: decision_types decision_types_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.decision_types
    ADD CONSTRAINT decision_types_pkey PRIMARY KEY (decision_type_id);


--
-- Name: decision_types decision_types_type_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.decision_types
    ADD CONSTRAINT decision_types_type_code_unique UNIQUE (type_code);


--
-- Name: decision_types decision_types_type_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.decision_types
    ADD CONSTRAINT decision_types_type_name_ar_unique UNIQUE (type_name_ar);


--
-- Name: document_types document_types_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.document_types
    ADD CONSTRAINT document_types_pkey PRIMARY KEY (document_type_id);


--
-- Name: document_types document_types_type_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.document_types
    ADD CONSTRAINT document_types_type_code_unique UNIQUE (type_code);


--
-- Name: document_types document_types_type_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.document_types
    ADD CONSTRAINT document_types_type_name_ar_unique UNIQUE (type_name_ar);


--
-- Name: document_versions document_versions_document_id_version_number_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.document_versions
    ADD CONSTRAINT document_versions_document_id_version_number_unique UNIQUE (document_id, version_number);


--
-- Name: document_versions document_versions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.document_versions
    ADD CONSTRAINT document_versions_pkey PRIMARY KEY (document_version_id);


--
-- Name: document_versions document_versions_storage_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.document_versions
    ADD CONSTRAINT document_versions_storage_key_unique UNIQUE (storage_key);


--
-- Name: documents documents_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_pkey PRIMARY KEY (document_id);


--
-- Name: employee_decision_members employee_decision_members_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_decision_members
    ADD CONSTRAINT employee_decision_members_pkey PRIMARY KEY (employee_id, decision_id);


--
-- Name: employee_decisions employee_decisions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_decisions
    ADD CONSTRAINT employee_decisions_pkey PRIMARY KEY (decision_id);


--
-- Name: employee_organizational_units employee_organizational_units_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_organizational_units
    ADD CONSTRAINT employee_organizational_units_pkey PRIMARY KEY (unit_assignment_id);


--
-- Name: employee_qualifications employee_qualifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_qualifications
    ADD CONSTRAINT employee_qualifications_pkey PRIMARY KEY (qualification_id);


--
-- Name: employees employees_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employees
    ADD CONSTRAINT employees_pkey PRIMARY KEY (employee_id);


--
-- Name: employment_records employment_records_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_records
    ADD CONSTRAINT employment_records_pkey PRIMARY KEY (employment_record_id);


--
-- Name: employment_statuses employment_statuses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_statuses
    ADD CONSTRAINT employment_statuses_pkey PRIMARY KEY (employment_status_id);


--
-- Name: employment_statuses employment_statuses_status_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_statuses
    ADD CONSTRAINT employment_statuses_status_code_unique UNIQUE (status_code);


--
-- Name: employment_statuses employment_statuses_status_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_statuses
    ADD CONSTRAINT employment_statuses_status_name_ar_unique UNIQUE (status_name_ar);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: hourly_contractors hourly_contractors_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.hourly_contractors
    ADD CONSTRAINT hourly_contractors_pkey PRIMARY KEY (employee_id);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: job_grades job_grades_grade_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_grades
    ADD CONSTRAINT job_grades_grade_code_unique UNIQUE (grade_code);


--
-- Name: job_grades job_grades_grade_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_grades
    ADD CONSTRAINT job_grades_grade_name_ar_unique UNIQUE (grade_name_ar);


--
-- Name: job_grades job_grades_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_grades
    ADD CONSTRAINT job_grades_pkey PRIMARY KEY (job_grade_id);


--
-- Name: job_positions job_positions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_positions
    ADD CONSTRAINT job_positions_pkey PRIMARY KEY (job_position_id);


--
-- Name: job_positions job_positions_position_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_positions
    ADD CONSTRAINT job_positions_position_code_unique UNIQUE (position_code);


--
-- Name: job_positions job_positions_position_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_positions
    ADD CONSTRAINT job_positions_position_name_ar_unique UNIQUE (position_name_ar);


--
-- Name: job_titles job_titles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_titles
    ADD CONSTRAINT job_titles_pkey PRIMARY KEY (job_title_id);


--
-- Name: job_titles job_titles_title_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_titles
    ADD CONSTRAINT job_titles_title_name_ar_unique UNIQUE (title_name_ar);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: organizational_units organizational_units_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizational_units
    ADD CONSTRAINT organizational_units_pkey PRIMARY KEY (organizational_unit_id);


--
-- Name: organizational_units organizational_units_unit_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizational_units
    ADD CONSTRAINT organizational_units_unit_code_unique UNIQUE (unit_code);


--
-- Name: payroll_records payroll_records_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_records
    ADD CONSTRAINT payroll_records_pkey PRIMARY KEY (payroll_id);


--
-- Name: payroll_statuses payroll_statuses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_statuses
    ADD CONSTRAINT payroll_statuses_pkey PRIMARY KEY (payroll_status_id);


--
-- Name: payroll_statuses payroll_statuses_status_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_statuses
    ADD CONSTRAINT payroll_statuses_status_code_unique UNIQUE (status_code);


--
-- Name: payroll_statuses payroll_statuses_status_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_statuses
    ADD CONSTRAINT payroll_statuses_status_name_ar_unique UNIQUE (status_name_ar);


--
-- Name: qualification_levels qualification_levels_level_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.qualification_levels
    ADD CONSTRAINT qualification_levels_level_code_unique UNIQUE (level_code);


--
-- Name: qualification_levels qualification_levels_level_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.qualification_levels
    ADD CONSTRAINT qualification_levels_level_name_ar_unique UNIQUE (level_name_ar);


--
-- Name: qualification_levels qualification_levels_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.qualification_levels
    ADD CONSTRAINT qualification_levels_pkey PRIMARY KEY (qualification_level_id);


--
-- Name: role_permissions role_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_permissions
    ADD CONSTRAINT role_permissions_pkey PRIMARY KEY (role_id, permission_id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: specializations specializations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.specializations
    ADD CONSTRAINT specializations_pkey PRIMARY KEY (specialization_id);


--
-- Name: specializations specializations_specialization_name_ar_specialization_type_uniq; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.specializations
    ADD CONSTRAINT specializations_specialization_name_ar_specialization_type_uniq UNIQUE (specialization_name_ar, specialization_type);


--
-- Name: system_critical_owners system_critical_owners_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.system_critical_owners
    ADD CONSTRAINT system_critical_owners_pkey PRIMARY KEY (owner_key);


--
-- Name: system_critical_owners system_critical_owners_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.system_critical_owners
    ADD CONSTRAINT system_critical_owners_user_id_unique UNIQUE (user_id);


--
-- Name: unit_types unit_types_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.unit_types
    ADD CONSTRAINT unit_types_pkey PRIMARY KEY (unit_type_id);


--
-- Name: unit_types unit_types_type_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.unit_types
    ADD CONSTRAINT unit_types_type_code_unique UNIQUE (type_code);


--
-- Name: unit_types unit_types_type_name_ar_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.unit_types
    ADD CONSTRAINT unit_types_type_name_ar_unique UNIQUE (type_name_ar);


--
-- Name: universities universities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.universities
    ADD CONSTRAINT universities_pkey PRIMARY KEY (university_id);


--
-- Name: universities universities_university_name_ar_country_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.universities
    ADD CONSTRAINT universities_university_name_ar_country_id_unique UNIQUE (university_name_ar, country_id);


--
-- Name: user_permissions user_permissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_permissions
    ADD CONSTRAINT user_permissions_pkey PRIMARY KEY (user_id, permission_id);


--
-- Name: user_roles user_roles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_roles
    ADD CONSTRAINT user_roles_pkey PRIMARY KEY (user_id, role_id);


--
-- Name: ai_chat_messages_session_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ai_chat_messages_session_id_created_at_index ON public.ai_chat_messages USING btree (session_id, created_at);


--
-- Name: ai_chat_sessions_user_id_last_message_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ai_chat_sessions_user_id_last_message_at_index ON public.ai_chat_sessions USING btree (user_id, last_message_at);


--
-- Name: app_permissions_action_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_permissions_action_key_index ON public.app_permissions USING btree (action_key);


--
-- Name: app_permissions_screen_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_permissions_screen_key_index ON public.app_permissions USING btree (screen_key);


--
-- Name: app_users_active_session_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_users_active_session_id_index ON public.app_users USING btree (active_session_id);


--
-- Name: app_users_employee_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX app_users_employee_id_unique ON public.app_users USING btree (employee_id) WHERE (employee_id IS NOT NULL);


--
-- Name: cache_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);


--
-- Name: cache_locks_expiration_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);


--
-- Name: employees_approval_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX employees_approval_status_index ON public.employees USING btree (approval_status);


--
-- Name: failed_jobs_connection_queue_failed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX failed_jobs_connection_queue_failed_at_index ON public.failed_jobs USING btree (connection, queue, failed_at);


--
-- Name: idx_decisions_notes_norm_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_decisions_notes_norm_trgm ON public.employee_decisions USING gin (public.uas_normalize_ar(notes) public.gin_trgm_ops);


--
-- Name: idx_decisions_num_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_decisions_num_trgm ON public.employee_decisions USING gin (decision_number public.gin_trgm_ops);


--
-- Name: idx_documents_autolink_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_documents_autolink_trgm ON public.documents USING gin (auto_link_number public.gin_trgm_ops);


--
-- Name: idx_documents_title_norm_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_documents_title_norm_trgm ON public.documents USING gin (public.uas_normalize_ar((document_title)::text) public.gin_trgm_ops);


--
-- Name: idx_employees_name_norm_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_employees_name_norm_trgm ON public.employees USING gin (public.uas_normalize_ar((full_name_ar)::text) public.gin_trgm_ops);


--
-- Name: idx_employees_name_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_employees_name_trgm ON public.employees USING gin (full_name_ar public.gin_trgm_ops);


--
-- Name: idx_employees_number_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_employees_number_trgm ON public.employees USING gin (employee_number public.gin_trgm_ops);


--
-- Name: idx_org_units_name_norm_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_org_units_name_norm_trgm ON public.organizational_units USING gin (public.uas_normalize_ar((unit_name_ar)::text) public.gin_trgm_ops);


--
-- Name: ix_admin_grade_hist_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_admin_grade_hist_emp ON public.administrative_grade_histories USING btree (employee_id, start_date DESC);


--
-- Name: ix_app_users_username_lower; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_app_users_username_lower ON public.app_users USING btree (lower((username)::text));


--
-- Name: ix_approvals_request; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_approvals_request ON public.change_request_approvals USING btree (request_id);


--
-- Name: ix_audit_action_code; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_audit_action_code ON public.audit_logs USING btree (action_code);


--
-- Name: ix_audit_date; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_audit_date ON public.audit_logs USING btree (occurred_at DESC);


--
-- Name: ix_audit_entity; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_audit_entity ON public.audit_logs USING btree (entity_name, entity_id);


--
-- Name: ix_audit_occurred_at; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_audit_occurred_at ON public.audit_logs USING btree (occurred_at DESC);


--
-- Name: ix_change_requests_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_change_requests_emp ON public.change_requests USING btree (employee_id);


--
-- Name: ix_change_requests_requested_by; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_change_requests_requested_by ON public.change_requests USING btree (requested_by_user_id);


--
-- Name: ix_change_requests_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_change_requests_status ON public.change_requests USING btree (status);


--
-- Name: ix_change_requests_submitted_at; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_change_requests_submitted_at ON public.change_requests USING btree (submitted_at);


--
-- Name: ix_change_requests_type_auth; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_change_requests_type_auth ON public.change_requests USING btree (request_type, competent_authority);


--
-- Name: ix_contractor_contracts_emp_start; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_contractor_contracts_emp_start ON public.contractor_contracts USING btree (employee_id, contract_start_date);


--
-- Name: ix_contractor_contracts_end_date; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_contractor_contracts_end_date ON public.contractor_contracts USING btree (contract_end_date);


--
-- Name: ix_contracts_emp_start_end; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_contracts_emp_start_end ON public.contractor_contracts USING btree (employee_id, contract_start_date DESC, contract_end_date);


--
-- Name: ix_cr_status_submitted; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_cr_status_submitted ON public.change_requests USING btree (status, submitted_at);


--
-- Name: ix_decisions_eff_end_date; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_decisions_eff_end_date ON public.employee_decisions USING btree (effective_end_date);


--
-- Name: ix_decisions_is_valid; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_decisions_is_valid ON public.employee_decisions USING btree (is_valid);


--
-- Name: ix_decisions_issue_date; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_decisions_issue_date ON public.employee_decisions USING btree (issue_date);


--
-- Name: ix_decisions_num; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_decisions_num ON public.employee_decisions USING btree (decision_number);


--
-- Name: ix_decisions_year; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_decisions_year ON public.employee_decisions USING btree (decision_year);


--
-- Name: ix_doc_ver_doc_current; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_doc_ver_doc_current ON public.document_versions USING btree (document_id, is_current);


--
-- Name: ix_docs_autolink; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_autolink ON public.documents USING btree (auto_link_number);


--
-- Name: ix_docs_created_at; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_created_at ON public.documents USING btree (created_at);


--
-- Name: ix_docs_decision; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_decision ON public.documents USING btree (decision_id);


--
-- Name: ix_docs_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_emp ON public.documents USING btree (employee_id);


--
-- Name: ix_docs_qualification; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_qualification ON public.documents USING btree (qualification_id);


--
-- Name: ix_docs_type; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_type ON public.documents USING btree (document_type_id);


--
-- Name: ix_documents_contract; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_documents_contract ON public.documents USING btree (contract_id);


--
-- Name: ix_emp_org_primary_end; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_org_primary_end ON public.employee_organizational_units USING btree (employee_id, is_primary_unit, end_date);


--
-- Name: ix_emp_org_unit_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_org_unit_emp ON public.employee_organizational_units USING btree (employee_id, start_date DESC);


--
-- Name: ix_emp_org_unit_end; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_org_unit_end ON public.employee_organizational_units USING btree (organizational_unit_id, end_date);


--
-- Name: ix_emp_org_unit_org; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_org_unit_org ON public.employee_organizational_units USING btree (organizational_unit_id);


--
-- Name: ix_emp_qual_dispatch; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_qual_dispatch ON public.employee_qualifications USING btree (employee_id, dispatch_decision_id);


--
-- Name: ix_emp_qual_highest_grad; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_qual_highest_grad ON public.employee_qualifications USING btree (employee_id, is_highest_qualification DESC, graduation_date DESC);


--
-- Name: ix_emp_rec_emp_primary_end; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_rec_emp_primary_end ON public.employment_records USING btree (employee_id, is_primary, end_date);


--
-- Name: ix_employees_active_record; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employees_active_record ON public.employees USING btree (is_active_record);


--
-- Name: ix_employees_exact_spec; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employees_exact_spec ON public.employees USING btree (exact_specialization_id);


--
-- Name: ix_employees_name_ar; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employees_name_ar ON public.employees USING btree (full_name_ar);


--
-- Name: ix_employees_phone_hash; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employees_phone_hash ON public.employees USING btree (phone_number_hash);


--
-- Name: ix_employment_rec_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employment_rec_emp ON public.employment_records USING btree (employee_id, start_date DESC);


--
-- Name: ix_employment_rec_position; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employment_rec_position ON public.employment_records USING btree (job_position_id);


--
-- Name: ix_employment_rec_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employment_rec_status ON public.employment_records USING btree (employment_status_id);


--
-- Name: ix_employment_rec_title; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employment_rec_title ON public.employment_records USING btree (job_title_id);


--
-- Name: ix_org_units_unit_type_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_org_units_unit_type_id ON public.organizational_units USING btree (unit_type_id);


--
-- Name: ix_payroll_emp_month; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_payroll_emp_month ON public.payroll_records USING btree (employee_id, payroll_month DESC, created_at DESC);


--
-- Name: ix_payroll_emp_month_created; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_payroll_emp_month_created ON public.payroll_records USING btree (employee_id, payroll_month DESC NULLS LAST, created_at DESC);


--
-- Name: ix_qual_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_qual_emp ON public.employee_qualifications USING btree (employee_id);


--
-- Name: ix_qual_level; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_qual_level ON public.employee_qualifications USING btree (qualification_level_id);


--
-- Name: ix_rank_emp_current_end; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_rank_emp_current_end ON public.academic_rank_histories USING btree (employee_id, is_current, end_date);


--
-- Name: ix_rank_hist_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_rank_hist_emp ON public.academic_rank_histories USING btree (employee_id, start_date DESC);


--
-- Name: ix_rank_hist_rank_id; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_rank_hist_rank_id ON public.academic_rank_histories USING btree (academic_rank_id);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: org_units_single_root_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX org_units_single_root_unique ON public.organizational_units USING btree ((1)) WHERE (parent_unit_id IS NULL);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: uq_active_unit_manager; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_active_unit_manager ON public.app_users USING btree (scope_unit_id) WHERE ((is_unit_manager = true) AND (is_active = true) AND (scope_unit_id IS NOT NULL));


--
-- Name: uq_app_users_employee; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_app_users_employee ON public.app_users USING btree (employee_id) WHERE (employee_id IS NOT NULL);


--
-- Name: uq_current_academic_rank; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_current_academic_rank ON public.academic_rank_histories USING btree (employee_id) WHERE ((is_current = true) AND (end_date IS NULL));


--
-- Name: uq_current_admin_grade; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_current_admin_grade ON public.administrative_grade_histories USING btree (employee_id) WHERE ((is_current = true) AND (end_date IS NULL));


--
-- Name: uq_current_primary_employment; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_current_primary_employment ON public.employment_records USING btree (employee_id) WHERE ((is_primary = true) AND (end_date IS NULL));


--
-- Name: uq_current_primary_unit; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_current_primary_unit ON public.employee_organizational_units USING btree (employee_id) WHERE ((is_primary_unit = true) AND (end_date IS NULL));


--
-- Name: uq_doc_one_current_version; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_doc_one_current_version ON public.document_versions USING btree (document_id) WHERE (is_current = true);


--
-- Name: uq_doc_ver_single_current; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_doc_ver_single_current ON public.document_versions USING btree (document_id) WHERE (is_current = true);


--
-- Name: uq_employees_emp_num; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_employees_emp_num ON public.employees USING btree (employee_number) WHERE ((employee_number IS NOT NULL) AND (btrim((employee_number)::text) <> ''::text));


--
-- Name: uq_employees_nat_id_hash; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_employees_nat_id_hash ON public.employees USING btree (national_id_hash) WHERE (national_id_hash IS NOT NULL);


--
-- Name: academic_staff trg_academic_staff_total_isa; Type: TRIGGER; Schema: public; Owner: -
--

CREATE CONSTRAINT TRIGGER trg_academic_staff_total_isa AFTER INSERT OR DELETE ON public.academic_staff DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION public.fn_enforce_total_isa_employee();


--
-- Name: administrative_staff trg_administrative_staff_total_isa; Type: TRIGGER; Schema: public; Owner: -
--

CREATE CONSTRAINT TRIGGER trg_administrative_staff_total_isa AFTER INSERT OR DELETE ON public.administrative_staff DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION public.fn_enforce_total_isa_employee();


--
-- Name: academic_rank_histories trg_audit_academic_rank_histories; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_academic_rank_histories AFTER INSERT OR DELETE OR UPDATE ON public.academic_rank_histories FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('rank_history_id');


--
-- Name: administrative_grade_histories trg_audit_administrative_grade_histories; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_administrative_grade_histories AFTER INSERT OR DELETE OR UPDATE ON public.administrative_grade_histories FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('admin_grade_history_id');


--
-- Name: app_users trg_audit_app_users; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_app_users AFTER INSERT OR DELETE OR UPDATE ON public.app_users FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('user_id');


--
-- Name: change_requests trg_audit_change_requests; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_change_requests AFTER INSERT OR DELETE OR UPDATE ON public.change_requests FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('request_id');


--
-- Name: contractor_contracts trg_audit_contractor_contracts; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_contractor_contracts AFTER INSERT OR DELETE OR UPDATE ON public.contractor_contracts FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('contract_id');


--
-- Name: documents trg_audit_documents; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_documents AFTER INSERT OR DELETE OR UPDATE ON public.documents FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('document_id');


--
-- Name: employee_decision_members trg_audit_employee_decision_members; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_employee_decision_members AFTER INSERT OR DELETE OR UPDATE ON public.employee_decision_members FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('decision_id');


--
-- Name: employee_decisions trg_audit_employee_decisions; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_employee_decisions AFTER INSERT OR DELETE OR UPDATE ON public.employee_decisions FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('decision_id');


--
-- Name: employee_organizational_units trg_audit_employee_organizational_units; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_employee_organizational_units AFTER INSERT OR DELETE OR UPDATE ON public.employee_organizational_units FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('unit_assignment_id');


--
-- Name: employees trg_audit_employees; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_employees AFTER INSERT OR DELETE OR UPDATE ON public.employees FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('employee_id');


--
-- Name: employment_records trg_audit_employment_records; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_employment_records AFTER INSERT OR DELETE OR UPDATE ON public.employment_records FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('employment_record_id');


--
-- Name: payroll_records trg_audit_payroll_records; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_payroll_records AFTER INSERT OR DELETE OR UPDATE ON public.payroll_records FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('payroll_id');


--
-- Name: user_permissions trg_audit_user_permissions; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_audit_user_permissions AFTER INSERT OR DELETE OR UPDATE ON public.user_permissions FOR EACH ROW EXECUTE FUNCTION public.fn_uas_audit_trigger('user_id');


--
-- Name: employees trg_employees_total_isa; Type: TRIGGER; Schema: public; Owner: -
--

CREATE CONSTRAINT TRIGGER trg_employees_total_isa AFTER INSERT OR UPDATE ON public.employees DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION public.fn_enforce_total_isa_employee();


--
-- Name: hourly_contractors trg_hourly_contractors_total_isa; Type: TRIGGER; Schema: public; Owner: -
--

CREATE CONSTRAINT TRIGGER trg_hourly_contractors_total_isa AFTER INSERT OR DELETE ON public.hourly_contractors DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION public.fn_enforce_total_isa_employee();


--
-- Name: organizational_units trg_prevent_org_unit_cycle; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_prevent_org_unit_cycle BEFORE INSERT OR UPDATE OF parent_unit_id ON public.organizational_units FOR EACH ROW EXECUTE FUNCTION public.fn_trg_prevent_org_unit_cycle();


--
-- Name: employment_records trg_sync_employee_active_status; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_sync_employee_active_status AFTER INSERT OR UPDATE OF employment_status_id, is_primary, end_date ON public.employment_records FOR EACH ROW EXECUTE FUNCTION public.fn_trg_sync_employee_active_status();


--
-- Name: audit_logs trg_uas_audit_logs_immutable; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_uas_audit_logs_immutable BEFORE DELETE OR UPDATE ON public.audit_logs FOR EACH ROW EXECUTE FUNCTION public.fn_uas_prevent_audit_log_mutation();


--
-- Name: academic_rank_histories trg_validate_academic_rank_history; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_validate_academic_rank_history BEFORE INSERT OR UPDATE ON public.academic_rank_histories FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_academic_rank_history();


--
-- Name: administrative_grade_histories trg_validate_admin_grade_history; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_validate_admin_grade_history BEFORE INSERT OR UPDATE ON public.administrative_grade_histories FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_admin_grade_history();


--
-- Name: contractor_contracts trg_validate_contractor_contract_overlap; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_validate_contractor_contract_overlap BEFORE INSERT OR UPDATE ON public.contractor_contracts FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_contractor_contract_overlap();


--
-- Name: employees trg_validate_employee_dates; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_validate_employee_dates BEFORE INSERT OR UPDATE OF date_of_birth, first_appointment_date ON public.employees FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_employee_dates();


--
-- Name: employee_qualifications trg_validate_employee_qualification; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_validate_employee_qualification BEFORE INSERT OR UPDATE ON public.employee_qualifications FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_employee_qualification();


--
-- Name: employment_records trg_validate_leadership_employment; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_validate_leadership_employment BEFORE INSERT OR UPDATE OF job_title_id, is_primary, end_date ON public.employment_records FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_leadership_employment();


--
-- Name: employee_organizational_units trg_validate_leadership_unit; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_validate_leadership_unit BEFORE INSERT OR UPDATE OF organizational_unit_id, is_primary_unit, end_date ON public.employee_organizational_units FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_leadership_unit();


--
-- Name: payroll_records trg_validate_payroll_record; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_validate_payroll_record BEFORE INSERT OR UPDATE ON public.payroll_records FOR EACH ROW EXECUTE FUNCTION public.fn_trg_validate_payroll_record();


--
-- Name: academic_rank_histories academic_rank_histories_academic_rank_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_rank_histories
    ADD CONSTRAINT academic_rank_histories_academic_rank_id_foreign FOREIGN KEY (academic_rank_id) REFERENCES public.academic_ranks(academic_rank_id) ON DELETE RESTRICT;


--
-- Name: academic_rank_histories academic_rank_histories_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_rank_histories
    ADD CONSTRAINT academic_rank_histories_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.academic_staff(employee_id) ON DELETE CASCADE;


--
-- Name: academic_ranks academic_ranks_min_qualification_level_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_ranks
    ADD CONSTRAINT academic_ranks_min_qualification_level_id_foreign FOREIGN KEY (min_qualification_level_id) REFERENCES public.qualification_levels(qualification_level_id) ON DELETE SET NULL;


--
-- Name: academic_staff academic_staff_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.academic_staff
    ADD CONSTRAINT academic_staff_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE CASCADE;


--
-- Name: administrative_grade_histories administrative_grade_histories_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administrative_grade_histories
    ADD CONSTRAINT administrative_grade_histories_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.administrative_staff(employee_id) ON DELETE CASCADE;


--
-- Name: administrative_grade_histories administrative_grade_histories_job_grade_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administrative_grade_histories
    ADD CONSTRAINT administrative_grade_histories_job_grade_id_foreign FOREIGN KEY (job_grade_id) REFERENCES public.job_grades(job_grade_id) ON DELETE RESTRICT;


--
-- Name: administrative_staff administrative_staff_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.administrative_staff
    ADD CONSTRAINT administrative_staff_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE CASCADE;


--
-- Name: ai_chat_messages ai_chat_messages_session_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ai_chat_messages
    ADD CONSTRAINT ai_chat_messages_session_id_foreign FOREIGN KEY (session_id) REFERENCES public.ai_chat_sessions(session_id) ON DELETE CASCADE;


--
-- Name: ai_chat_sessions ai_chat_sessions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.ai_chat_sessions
    ADD CONSTRAINT ai_chat_sessions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.app_users(user_id) ON DELETE CASCADE;


--
-- Name: app_roles app_roles_default_scope_unit_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_roles
    ADD CONSTRAINT app_roles_default_scope_unit_id_foreign FOREIGN KEY (default_scope_unit_id) REFERENCES public.organizational_units(organizational_unit_id) ON DELETE SET NULL;


--
-- Name: app_users app_users_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_users
    ADD CONSTRAINT app_users_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE SET NULL;


--
-- Name: app_users app_users_scope_unit_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_users
    ADD CONSTRAINT app_users_scope_unit_id_foreign FOREIGN KEY (scope_unit_id) REFERENCES public.organizational_units(organizational_unit_id) ON DELETE SET NULL;


--
-- Name: audit_logs audit_logs_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.app_users(user_id) ON DELETE SET NULL;


--
-- Name: change_request_approvals change_request_approvals_approver_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.change_request_approvals
    ADD CONSTRAINT change_request_approvals_approver_user_id_foreign FOREIGN KEY (approver_user_id) REFERENCES public.app_users(user_id) ON DELETE RESTRICT;


--
-- Name: change_request_approvals change_request_approvals_request_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.change_request_approvals
    ADD CONSTRAINT change_request_approvals_request_id_foreign FOREIGN KEY (request_id) REFERENCES public.change_requests(request_id) ON DELETE CASCADE;


--
-- Name: change_requests change_requests_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.change_requests
    ADD CONSTRAINT change_requests_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE RESTRICT;


--
-- Name: change_requests change_requests_requested_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.change_requests
    ADD CONSTRAINT change_requests_requested_by_user_id_foreign FOREIGN KEY (requested_by_user_id) REFERENCES public.app_users(user_id) ON DELETE RESTRICT;


--
-- Name: contractor_contracts contractor_contracts_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contractor_contracts
    ADD CONSTRAINT contractor_contracts_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.hourly_contractors(employee_id) ON DELETE CASCADE;


--
-- Name: document_versions document_versions_document_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.document_versions
    ADD CONSTRAINT document_versions_document_id_foreign FOREIGN KEY (document_id) REFERENCES public.documents(document_id) ON DELETE RESTRICT;


--
-- Name: documents documents_contract_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES public.contractor_contracts(contract_id) ON DELETE SET NULL;


--
-- Name: documents documents_decision_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_decision_id_foreign FOREIGN KEY (decision_id) REFERENCES public.employee_decisions(decision_id) ON DELETE SET NULL;


--
-- Name: documents documents_document_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_document_type_id_foreign FOREIGN KEY (document_type_id) REFERENCES public.document_types(document_type_id);


--
-- Name: documents documents_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE RESTRICT;


--
-- Name: documents documents_qualification_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.documents
    ADD CONSTRAINT documents_qualification_id_foreign FOREIGN KEY (qualification_id) REFERENCES public.employee_qualifications(qualification_id) ON DELETE SET NULL;


--
-- Name: employee_decision_members employee_decision_members_decision_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_decision_members
    ADD CONSTRAINT employee_decision_members_decision_id_foreign FOREIGN KEY (decision_id) REFERENCES public.employee_decisions(decision_id) ON DELETE CASCADE;


--
-- Name: employee_decision_members employee_decision_members_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_decision_members
    ADD CONSTRAINT employee_decision_members_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE CASCADE;


--
-- Name: employee_decisions employee_decisions_decision_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_decisions
    ADD CONSTRAINT employee_decisions_decision_type_id_foreign FOREIGN KEY (decision_type_id) REFERENCES public.decision_types(decision_type_id);


--
-- Name: employee_organizational_units employee_organizational_units_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_organizational_units
    ADD CONSTRAINT employee_organizational_units_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE CASCADE;


--
-- Name: employee_organizational_units employee_organizational_units_organizational_unit_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_organizational_units
    ADD CONSTRAINT employee_organizational_units_organizational_unit_id_foreign FOREIGN KEY (organizational_unit_id) REFERENCES public.organizational_units(organizational_unit_id) ON DELETE RESTRICT;


--
-- Name: employee_qualifications employee_qualifications_country_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_qualifications
    ADD CONSTRAINT employee_qualifications_country_id_foreign FOREIGN KEY (country_id) REFERENCES public.countries(country_id) ON DELETE SET NULL;


--
-- Name: employee_qualifications employee_qualifications_dispatch_decision_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_qualifications
    ADD CONSTRAINT employee_qualifications_dispatch_decision_id_foreign FOREIGN KEY (dispatch_decision_id) REFERENCES public.employee_decisions(decision_id) ON DELETE SET NULL;


--
-- Name: employee_qualifications employee_qualifications_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_qualifications
    ADD CONSTRAINT employee_qualifications_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE RESTRICT;


--
-- Name: employee_qualifications employee_qualifications_qualification_level_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_qualifications
    ADD CONSTRAINT employee_qualifications_qualification_level_id_foreign FOREIGN KEY (qualification_level_id) REFERENCES public.qualification_levels(qualification_level_id);


--
-- Name: employee_qualifications employee_qualifications_specialization_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_qualifications
    ADD CONSTRAINT employee_qualifications_specialization_id_foreign FOREIGN KEY (specialization_id) REFERENCES public.specializations(specialization_id) ON DELETE SET NULL;


--
-- Name: employee_qualifications employee_qualifications_university_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_qualifications
    ADD CONSTRAINT employee_qualifications_university_id_foreign FOREIGN KEY (university_id) REFERENCES public.universities(university_id) ON DELETE SET NULL;


--
-- Name: employees employees_appointment_qual_level_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employees
    ADD CONSTRAINT employees_appointment_qual_level_id_foreign FOREIGN KEY (appointment_qual_level_id) REFERENCES public.qualification_levels(qualification_level_id) ON DELETE SET NULL;


--
-- Name: employees employees_exact_specialization_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employees
    ADD CONSTRAINT employees_exact_specialization_id_foreign FOREIGN KEY (exact_specialization_id) REFERENCES public.specializations(specialization_id) ON DELETE SET NULL;


--
-- Name: employment_records employment_records_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_records
    ADD CONSTRAINT employment_records_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE RESTRICT;


--
-- Name: employment_records employment_records_employment_status_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_records
    ADD CONSTRAINT employment_records_employment_status_id_foreign FOREIGN KEY (employment_status_id) REFERENCES public.employment_statuses(employment_status_id) ON DELETE SET NULL;


--
-- Name: employment_records employment_records_job_position_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_records
    ADD CONSTRAINT employment_records_job_position_id_foreign FOREIGN KEY (job_position_id) REFERENCES public.job_positions(job_position_id) ON DELETE SET NULL;


--
-- Name: employment_records employment_records_job_title_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employment_records
    ADD CONSTRAINT employment_records_job_title_id_foreign FOREIGN KEY (job_title_id) REFERENCES public.job_titles(job_title_id) ON DELETE SET NULL;


--
-- Name: organizational_units fk_organizational_units_unit_type; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizational_units
    ADD CONSTRAINT fk_organizational_units_unit_type FOREIGN KEY (unit_type_id) REFERENCES public.unit_types(unit_type_id) ON DELETE RESTRICT;


--
-- Name: specializations fk_parent_specialization; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.specializations
    ADD CONSTRAINT fk_parent_specialization FOREIGN KEY (parent_specialization_id) REFERENCES public.specializations(specialization_id) ON DELETE SET NULL;


--
-- Name: organizational_units fk_parent_unit; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizational_units
    ADD CONSTRAINT fk_parent_unit FOREIGN KEY (parent_unit_id) REFERENCES public.organizational_units(organizational_unit_id) ON DELETE SET NULL;


--
-- Name: hourly_contractors hourly_contractors_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.hourly_contractors
    ADD CONSTRAINT hourly_contractors_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE CASCADE;


--
-- Name: payroll_records payroll_records_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_records
    ADD CONSTRAINT payroll_records_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE CASCADE;


--
-- Name: payroll_records payroll_records_job_grade_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_records
    ADD CONSTRAINT payroll_records_job_grade_id_foreign FOREIGN KEY (job_grade_id) REFERENCES public.job_grades(job_grade_id) ON DELETE SET NULL;


--
-- Name: payroll_records payroll_records_job_title_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_records
    ADD CONSTRAINT payroll_records_job_title_id_foreign FOREIGN KEY (job_title_id) REFERENCES public.job_titles(job_title_id) ON DELETE SET NULL;


--
-- Name: payroll_records payroll_records_payroll_status_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payroll_records
    ADD CONSTRAINT payroll_records_payroll_status_id_foreign FOREIGN KEY (payroll_status_id) REFERENCES public.payroll_statuses(payroll_status_id) ON DELETE SET NULL;


--
-- Name: qualification_levels qualification_levels_prerequisite_level_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.qualification_levels
    ADD CONSTRAINT qualification_levels_prerequisite_level_id_foreign FOREIGN KEY (prerequisite_level_id) REFERENCES public.qualification_levels(qualification_level_id) ON DELETE SET NULL;


--
-- Name: role_permissions role_permissions_permission_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_permissions
    ADD CONSTRAINT role_permissions_permission_id_foreign FOREIGN KEY (permission_id) REFERENCES public.app_permissions(permission_id) ON DELETE CASCADE;


--
-- Name: role_permissions role_permissions_role_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.role_permissions
    ADD CONSTRAINT role_permissions_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.app_roles(role_id) ON DELETE CASCADE;


--
-- Name: system_critical_owners system_critical_owners_assigned_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.system_critical_owners
    ADD CONSTRAINT system_critical_owners_assigned_by_user_id_foreign FOREIGN KEY (assigned_by_user_id) REFERENCES public.app_users(user_id) ON DELETE SET NULL;


--
-- Name: system_critical_owners system_critical_owners_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.system_critical_owners
    ADD CONSTRAINT system_critical_owners_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.app_users(user_id) ON DELETE RESTRICT;


--
-- Name: universities universities_country_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.universities
    ADD CONSTRAINT universities_country_id_foreign FOREIGN KEY (country_id) REFERENCES public.countries(country_id) ON DELETE SET NULL;


--
-- Name: user_permissions user_permissions_permission_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_permissions
    ADD CONSTRAINT user_permissions_permission_id_foreign FOREIGN KEY (permission_id) REFERENCES public.app_permissions(permission_id) ON DELETE CASCADE;


--
-- Name: user_permissions user_permissions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_permissions
    ADD CONSTRAINT user_permissions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.app_users(user_id) ON DELETE CASCADE;


--
-- Name: user_roles user_roles_role_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_roles
    ADD CONSTRAINT user_roles_role_id_foreign FOREIGN KEY (role_id) REFERENCES public.app_roles(role_id) ON DELETE CASCADE;


--
-- Name: user_roles user_roles_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_roles
    ADD CONSTRAINT user_roles_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.app_users(user_id) ON DELETE CASCADE;


--
-- PostgreSQL database dump complete
--

\unrestrict mkI5mla4LQxJbjSyR6fHmj5nhIpunbFmOFgIlbdCdBGxbBO68QmNRZYtH9KTkcC



--
-- Activity Notifications (Real-time & Per-User Tab Updates)
--

CREATE TABLE IF NOT EXISTS public.activity_notifications (
    notification_id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    tab varchar(40) NOT NULL,
    action_code varchar(60) NOT NULL,
    title varchar(180) NOT NULL,
    summary varchar(320) NOT NULL,
    target_url varchar(255) NULL,
    actor_user_id uuid NULL REFERENCES public.app_users(user_id) ON DELETE SET NULL,
    unit_id uuid NULL REFERENCES public.organizational_units(organizational_unit_id) ON DELETE SET NULL,
    staff_type varchar(30) NULL,
    required_permission varchar(100) NULL,
    created_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_activity_notifications_tab_created
    ON public.activity_notifications (tab, created_at DESC);

CREATE TABLE IF NOT EXISTS public.activity_notification_reads (
    notification_id uuid NOT NULL REFERENCES public.activity_notifications(notification_id) ON DELETE CASCADE,
    user_id uuid NOT NULL REFERENCES public.app_users(user_id) ON DELETE CASCADE,
    read_at timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (notification_id, user_id)
);

CREATE INDEX IF NOT EXISTS idx_activity_notification_reads_user
    ON public.activity_notification_reads (user_id, read_at DESC);
