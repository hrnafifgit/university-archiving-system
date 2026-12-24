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

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION public.fn_uas_scrub_audit_payload(p_val jsonb)
RETURNS jsonb
LANGUAGE plpgsql
IMMUTABLE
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

            IF v_lower IN (
                'password', 'password_hash', 'current_password', 'password_confirmation',
                'new_password', 'db_password', 'passphrase', 'recovery_key',
                'signature', 'x_ai_signature', 'x_ai_internal_secret', 'sso_secret',
                'remember_token', 'active_session_id', 'session_token', 'approval_token',
                'token', 'token_hash', 'raw_token', 'plain_api_token', 'api_token',
                'access_token', 'refresh_token', 'authorization', 'cookie', 'set_cookie',
                'otp', 'secret', 'two_factor_secret', 'app_key', 'previous_keys',
                'app_secret', 'client_secret'
            ) THEN
                v_result := v_result || jsonb_build_object(v_key, '"[REDACTED]"'::jsonb);
            ELSIF v_lower IN ('national_id_hash', 'phone_number_hash') THEN
                v_result := v_result || jsonb_build_object(v_key, '"[HASHED]"'::jsonb);
            ELSIF v_lower IN ('national_id', 'phone_number') THEN
                IF jsonb_typeof(v_item) = 'null'
                   OR (jsonb_typeof(v_item) = 'string' AND btrim(v_item #>> '{}') = '') THEN
                    v_result := v_result || jsonb_build_object(v_key, 'null'::jsonb);
                ELSE
                    v_result := v_result || jsonb_build_object(v_key, '"[REDACTED]"'::jsonb);
                END IF;
            ELSE
                v_result := v_result || jsonb_build_object(v_key, public.fn_uas_scrub_audit_payload(v_item));
            END IF;
        END LOOP;

        RETURN v_result;
    ELSIF jsonb_typeof(p_val) = 'array' THEN
        FOR v_item IN SELECT value FROM jsonb_array_elements(p_val) LOOP
            v_arr := v_arr || jsonb_build_array(public.fn_uas_scrub_audit_payload(v_item));
        END LOOP;

        RETURN v_arr;
    END IF;

    RETURN p_val;
END;
$$;

CREATE OR REPLACE FUNCTION public.fn_uas_audit_trigger()
RETURNS trigger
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
        'password_hash', 'two_factor_secret', 'token_hash',
        'remember_token', 'active_session_id', 'session_token',
        'approval_token', 'password', 'token', 'secret',
        'sso_secret', 'app_key', 'previous_keys',
        'national_id_hash', 'phone_number_hash'
    ];
BEGIN
    BEGIN
        v_user_id := NULLIF(current_setting('app.current_user_id', true), '')::uuid;
    EXCEPTION WHEN others THEN
        v_user_id := NULL;
    END;

    IF v_user_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM public.app_users WHERE user_id = v_user_id) THEN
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

    IF v_old IS NOT NULL THEN v_old := v_old - v_strip_keys; END IF;
    IF v_new IS NOT NULL THEN v_new := v_new - v_strip_keys; END IF;

    IF TG_TABLE_NAME = 'employees' THEN
        IF v_old IS NOT NULL THEN
            IF jsonb_exists(v_old, 'national_id') AND jsonb_typeof(v_old -> 'national_id') = 'string'
               AND btrim(v_old ->> 'national_id') <> '' AND LEFT(v_old ->> 'national_id', 7) <> 'enc:v1:' THEN
                v_old := jsonb_set(v_old, ARRAY['national_id'], '"[REDACTED]"'::jsonb, false);
            END IF;
            IF jsonb_exists(v_old, 'phone_number') AND jsonb_typeof(v_old -> 'phone_number') = 'string'
               AND btrim(v_old ->> 'phone_number') <> '' AND LEFT(v_old ->> 'phone_number', 7) <> 'enc:v1:' THEN
                v_old := jsonb_set(v_old, ARRAY['phone_number'], '"[REDACTED]"'::jsonb, false);
            END IF;
        END IF;
        IF v_new IS NOT NULL THEN
            IF jsonb_exists(v_new, 'national_id') AND jsonb_typeof(v_new -> 'national_id') = 'string'
               AND btrim(v_new ->> 'national_id') <> '' AND LEFT(v_new ->> 'national_id', 7) <> 'enc:v1:' THEN
                v_new := jsonb_set(v_new, ARRAY['national_id'], '"[REDACTED]"'::jsonb, false);
            END IF;
            IF jsonb_exists(v_new, 'phone_number') AND jsonb_typeof(v_new -> 'phone_number') = 'string'
               AND btrim(v_new ->> 'phone_number') <> '' AND LEFT(v_new ->> 'phone_number', 7) <> 'enc:v1:' THEN
                v_new := jsonb_set(v_new, ARRAY['phone_number'], '"[REDACTED]"'::jsonb, false);
            END IF;
        END IF;
    END IF;

    IF TG_TABLE_NAME = 'change_requests' THEN
        IF v_old IS NOT NULL AND jsonb_exists(v_old, 'requested_values') AND jsonb_typeof(v_old -> 'requested_values') <> 'null' THEN
            v_old := jsonb_set(v_old, ARRAY['requested_values'], public.fn_uas_scrub_audit_payload(v_old -> 'requested_values'), false);
        END IF;
        IF v_new IS NOT NULL AND jsonb_exists(v_new, 'requested_values') AND jsonb_typeof(v_new -> 'requested_values') <> 'null' THEN
            v_new := jsonb_set(v_new, ARRAY['requested_values'], public.fn_uas_scrub_audit_payload(v_new -> 'requested_values'), false);
        END IF;
    END IF;

    INSERT INTO public.audit_logs (user_id, action_code, entity_name, entity_id, occurred_at, old_values, new_values)
    VALUES (v_user_id, 'DB_' || TG_OP, TG_TABLE_NAME, v_entity_id, now(), v_old, v_new);

    RETURN NULL;
END;
$$;
SQL);
    }

    public function down(): void
    {
        // Security hardening trigger update intentionally retained.
    }
};
