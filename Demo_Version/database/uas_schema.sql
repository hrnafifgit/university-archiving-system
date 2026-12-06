--
-- PostgreSQL database dump
--

\restrict 5JlUbrKcnkMuMgykdJ3uQAySDM3xf2KYi9mqIncpqitxJPtl6jcXCvbj79Upzy0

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
-- Name: public; Type: SCHEMA; Schema: -; Owner: -
--

-- *not* creating schema, since initdb creates it


--
-- Name: SCHEMA public; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON SCHEMA public IS '';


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
            BEGIN
                v_emp_id := CASE WHEN TG_OP = 'DELETE' THEN OLD.employee_id ELSE NEW.employee_id END;

                IF EXISTS (SELECT 1 FROM employees WHERE employee_id = v_emp_id) THEN
                    IF NOT EXISTS (SELECT 1 FROM academic_staff WHERE employee_id = v_emp_id)
                       AND NOT EXISTS (SELECT 1 FROM administrative_staff WHERE employee_id = v_emp_id)
                       AND NOT EXISTS (SELECT 1 FROM hourly_contractors WHERE employee_id = v_emp_id) THEN
                        RAISE EXCEPTION 'Total ISA violation: employee (%) must belong to at least one subtype (academic_staff, administrative_staff, or hourly_contractors).', v_emp_id;
                    END IF;
                END IF;

                RETURN NULL;
            END;
            $$;


--
-- Name: fn_sync_hourly_contractor_to_contracts(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.fn_sync_hourly_contractor_to_contracts() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
    BEGIN
        IF NEW.contract_start_date IS NOT NULL THEN
            IF EXISTS (
                SELECT 1 FROM contractor_contracts
                WHERE employee_id = NEW.employee_id
                  AND contract_start_date = NEW.contract_start_date
            ) THEN
                UPDATE contractor_contracts
                SET contract_end_date = NEW.contract_end_date,
                    weekly_hours = NEW.weekly_hours,
                    updated_at = NOW()
                WHERE employee_id = NEW.employee_id
                  AND contract_start_date = NEW.contract_start_date;
            ELSE
                INSERT INTO contractor_contracts (
                    contract_id, employee_id, wage_system, weekly_hours,
                    contract_start_date, contract_end_date, created_at, updated_at
                ) VALUES (
                    gen_random_uuid(), NEW.employee_id, 'hourly', NEW.weekly_hours,
                    NEW.contract_start_date, NEW.contract_end_date, NOW(), NOW()
                );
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

                IF v_pk_col <> '' AND (v_row ? v_pk_col) THEN
                    BEGIN
                        v_entity_id := NULLIF(v_row ->> v_pk_col, '')::uuid;
                    EXCEPTION WHEN others THEN
                        v_entity_id := NULL;
                    END;
                END IF;

                INSERT INTO audit_logs (user_id, action_code, entity_name, entity_id, occurred_at, old_values, new_values)
                VALUES (v_user_id, 'DB_' || TG_OP, TG_TABLE_NAME, v_entity_id, now(), v_old, v_new);

                RETURN NULL;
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
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL
);


--
-- Name: academic_ranks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.academic_ranks (
    academic_rank_id uuid DEFAULT gen_random_uuid() NOT NULL,
    rank_code character varying(50) NOT NULL,
    rank_name_ar character varying(120) NOT NULL,
    rank_name_en character varying(120),
    rank_order smallint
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
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL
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
-- Name: api_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.api_tokens (
    token_id uuid DEFAULT '244de9c2-f7e6-4462-980c-77e77016af37'::uuid NOT NULL,
    user_id uuid NOT NULL,
    token_hash character varying(64) NOT NULL,
    token_name character varying(100),
    abilities character varying(500) DEFAULT 'read'::character varying NOT NULL,
    expires_at timestamp(0) without time zone,
    last_used_at timestamp(0) without time zone,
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
    default_scope_level character varying(20),
    allowed_staff_types json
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
    allowed_staff_types json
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
    updated_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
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
    decision_id uuid NOT NULL
);


--
-- Name: employee_decisions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employee_decisions (
    decision_id uuid DEFAULT gen_random_uuid() NOT NULL,
    employee_id uuid,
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
    statement text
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
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL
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
    national_id character varying(50),
    full_name_ar character varying(250) NOT NULL,
    gender character varying(20),
    date_of_birth date,
    place_of_birth character varying(180),
    phone_number character varying(40),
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
    approval_status character varying(30) DEFAULT 'approved'::character varying NOT NULL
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
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL
);


--
-- Name: employment_statuses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.employment_statuses (
    employment_status_id smallint NOT NULL,
    status_code character varying(40) NOT NULL,
    status_name_ar character varying(120) NOT NULL,
    status_name_en character varying(120),
    is_active_status boolean DEFAULT true NOT NULL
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
    contract_start_date date,
    contract_end_date date,
    weekly_hours smallint,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    first_contract_date date,
    job_classification character varying(30)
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
    is_active boolean DEFAULT true NOT NULL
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
    unit_type character varying(30) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) with time zone DEFAULT now() NOT NULL,
    CONSTRAINT chk_parent_not_self CHECK (((parent_unit_id IS NULL) OR (parent_unit_id <> organizational_unit_id)))
);


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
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
    is_active boolean DEFAULT true NOT NULL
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
    level_order smallint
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
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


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
    ou.unit_type,
    es.status_name_ar,
    jp.position_name_ar,
    ar.rank_name_ar,
    jt.title_name_ar,
    jg.grade_name_ar,
    ps.status_name_ar AS payroll_status_name,
        CASE
            WHEN ((acs.employee_id IS NOT NULL) AND (adm.employee_id IS NOT NULL)) THEN 'أكاديمي وإداري'::text
            WHEN (acs.employee_id IS NOT NULL) THEN 'أكاديمي'::text
            WHEN (adm.employee_id IS NOT NULL) THEN 'إداري'::text
            WHEN (hrc.employee_id IS NOT NULL) THEN 'متعاقد بالساعة'::text
            ELSE 'غير محدد'::text
        END AS computed_staff_type
   FROM (((((((((((((((public.employees e
     LEFT JOIN public.employee_organizational_units eou ON (((eou.employee_id = e.employee_id) AND (eou.is_primary_unit = true) AND (eou.end_date IS NULL))))
     LEFT JOIN public.organizational_units ou ON ((ou.organizational_unit_id = eou.organizational_unit_id)))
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
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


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
-- Name: api_tokens api_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.api_tokens
    ADD CONSTRAINT api_tokens_pkey PRIMARY KEY (token_id);


--
-- Name: api_tokens api_tokens_token_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.api_tokens
    ADD CONSTRAINT api_tokens_token_hash_unique UNIQUE (token_hash);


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
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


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
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: api_tokens_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX api_tokens_expires_at_index ON public.api_tokens USING btree (expires_at);


--
-- Name: api_tokens_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX api_tokens_user_id_index ON public.api_tokens USING btree (user_id);


--
-- Name: app_permissions_action_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_permissions_action_key_index ON public.app_permissions USING btree (action_key);


--
-- Name: app_permissions_screen_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_permissions_screen_key_index ON public.app_permissions USING btree (screen_key);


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
-- Name: idx_employees_national_id_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_employees_national_id_trgm ON public.employees USING gin (national_id public.gin_trgm_ops);


--
-- Name: idx_employees_number_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_employees_number_trgm ON public.employees USING gin (employee_number public.gin_trgm_ops);


--
-- Name: idx_employees_phone_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_employees_phone_trgm ON public.employees USING gin (phone_number public.gin_trgm_ops);


--
-- Name: idx_org_units_name_norm_trgm; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_org_units_name_norm_trgm ON public.organizational_units USING gin (public.uas_normalize_ar((unit_name_ar)::text) public.gin_trgm_ops);


--
-- Name: ix_admin_grade_hist_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_admin_grade_hist_emp ON public.administrative_grade_histories USING btree (employee_id, start_date DESC);


--
-- Name: ix_approvals_request; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_approvals_request ON public.change_request_approvals USING btree (request_id);


--
-- Name: ix_audit_date; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_audit_date ON public.audit_logs USING btree (occurred_at DESC);


--
-- Name: ix_audit_entity; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_audit_entity ON public.audit_logs USING btree (entity_name, entity_id);


--
-- Name: ix_change_requests_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_change_requests_emp ON public.change_requests USING btree (employee_id);


--
-- Name: ix_change_requests_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_change_requests_status ON public.change_requests USING btree (status);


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
-- Name: ix_decisions_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_decisions_emp ON public.employee_decisions USING btree (employee_id);


--
-- Name: ix_decisions_num; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_decisions_num ON public.employee_decisions USING btree (decision_number);


--
-- Name: ix_docs_autolink; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_autolink ON public.documents USING btree (auto_link_number);


--
-- Name: ix_docs_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_emp ON public.documents USING btree (employee_id);


--
-- Name: ix_docs_type; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_docs_type ON public.documents USING btree (document_type_id);


--
-- Name: ix_documents_contract; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_documents_contract ON public.documents USING btree (contract_id);


--
-- Name: ix_emp_org_unit_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_org_unit_emp ON public.employee_organizational_units USING btree (employee_id, start_date DESC);


--
-- Name: ix_emp_org_unit_org; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_emp_org_unit_org ON public.employee_organizational_units USING btree (organizational_unit_id);


--
-- Name: ix_employees_name_ar; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employees_name_ar ON public.employees USING btree (full_name_ar);


--
-- Name: ix_employees_phone; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employees_phone ON public.employees USING btree (phone_number);


--
-- Name: ix_employment_rec_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_employment_rec_emp ON public.employment_records USING btree (employee_id, start_date DESC);


--
-- Name: ix_payroll_emp_month; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_payroll_emp_month ON public.payroll_records USING btree (employee_id, payroll_month DESC, created_at DESC);


--
-- Name: ix_qual_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_qual_emp ON public.employee_qualifications USING btree (employee_id);


--
-- Name: ix_qual_level; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_qual_level ON public.employee_qualifications USING btree (qualification_level_id);


--
-- Name: ix_rank_hist_emp; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ix_rank_hist_emp ON public.academic_rank_histories USING btree (employee_id, start_date DESC);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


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
-- Name: uq_employees_emp_num; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_employees_emp_num ON public.employees USING btree (employee_number) WHERE ((employee_number IS NOT NULL) AND (btrim((employee_number)::text) <> ''::text));


--
-- Name: uq_employees_nat_id; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_employees_nat_id ON public.employees USING btree (national_id) WHERE ((national_id IS NOT NULL) AND (btrim((national_id)::text) <> ''::text));


--
-- Name: academic_staff trg_academic_staff_total_isa; Type: TRIGGER; Schema: public; Owner: -
--

CREATE CONSTRAINT TRIGGER trg_academic_staff_total_isa AFTER DELETE ON public.academic_staff DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION public.fn_enforce_total_isa_employee();


--
-- Name: administrative_staff trg_administrative_staff_total_isa; Type: TRIGGER; Schema: public; Owner: -
--

CREATE CONSTRAINT TRIGGER trg_administrative_staff_total_isa AFTER DELETE ON public.administrative_staff DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION public.fn_enforce_total_isa_employee();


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

CREATE CONSTRAINT TRIGGER trg_hourly_contractors_total_isa AFTER DELETE ON public.hourly_contractors DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION public.fn_enforce_total_isa_employee();


--
-- Name: hourly_contractors trg_sync_hourly_contractor_to_contracts; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_sync_hourly_contractor_to_contracts AFTER INSERT OR UPDATE OF contract_start_date, contract_end_date, weekly_hours ON public.hourly_contractors FOR EACH ROW EXECUTE FUNCTION public.fn_sync_hourly_contractor_to_contracts();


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
-- Name: api_tokens api_tokens_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.api_tokens
    ADD CONSTRAINT api_tokens_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.app_users(user_id) ON DELETE CASCADE;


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
-- Name: employee_decisions employee_decisions_employee_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.employee_decisions
    ADD CONSTRAINT employee_decisions_employee_id_foreign FOREIGN KEY (employee_id) REFERENCES public.employees(employee_id) ON DELETE RESTRICT;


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

\unrestrict 5JlUbrKcnkMuMgykdJ3uQAySDM3xf2KYi9mqIncpqitxJPtl6jcXCvbj79Upzy0

