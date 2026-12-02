<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * تحديث مشغل التدقيق في قاعدة البيانات لحجب وحذف الحقول الحساسة والأسرار وبصمات الهوية قبل الإدراج في audit_logs.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_uas_scrub_audit_payload(p_val jsonb)
            RETURNS jsonb AS $$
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
            $$ LANGUAGE plpgsql;

            CREATE OR REPLACE FUNCTION fn_uas_audit_trigger()
            RETURNS trigger AS $$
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
            $$ LANGUAGE plpgsql;

            -- تنظيف السجلات التاريخية التي سجلها المشغل مسبقاً من الحقول الحساسة والأسرار
            UPDATE audit_logs
            SET
                old_values = CASE
                    WHEN old_values IS NOT NULL THEN old_values - ARRAY[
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
                    ]
                    ELSE NULL
                END,
                new_values = CASE
                    WHEN new_values IS NOT NULL THEN new_values - ARRAY[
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
                    ]
                    ELSE NULL
                END
            WHERE action_code IN ('DB_INSERT', 'DB_UPDATE', 'DB_DELETE')
              AND (
                  (old_values IS NOT NULL AND jsonb_exists_any(old_values, ARRAY[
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
                  ]))
                  OR (new_values IS NOT NULL AND jsonb_exists_any(new_values, ARRAY[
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
                  ]))
              );

            UPDATE audit_logs
            SET
                old_values = CASE
                    WHEN old_values IS NOT NULL THEN
                        CASE
                            WHEN jsonb_exists(old_values, 'requested_values') AND jsonb_typeof(old_values -> 'requested_values') <> 'null'
                                THEN jsonb_set(
                                    CASE
                                        WHEN jsonb_exists(old_values, 'old_values') AND jsonb_typeof(old_values -> 'old_values') <> 'null'
                                            THEN jsonb_set(old_values, ARRAY['old_values'], fn_uas_scrub_audit_payload(old_values -> 'old_values'), false)
                                        ELSE old_values
                                    END,
                                    ARRAY['requested_values'],
                                    fn_uas_scrub_audit_payload(old_values -> 'requested_values'),
                                    false
                                )
                            WHEN jsonb_exists(old_values, 'old_values') AND jsonb_typeof(old_values -> 'old_values') <> 'null'
                                THEN jsonb_set(old_values, ARRAY['old_values'], fn_uas_scrub_audit_payload(old_values -> 'old_values'), false)
                            ELSE old_values
                        END
                    ELSE NULL
                END,
                new_values = CASE
                    WHEN new_values IS NOT NULL THEN
                        CASE
                            WHEN jsonb_exists(new_values, 'requested_values') AND jsonb_typeof(new_values -> 'requested_values') <> 'null'
                                THEN jsonb_set(
                                    CASE
                                        WHEN jsonb_exists(new_values, 'old_values') AND jsonb_typeof(new_values -> 'old_values') <> 'null'
                                            THEN jsonb_set(new_values, ARRAY['old_values'], fn_uas_scrub_audit_payload(new_values -> 'old_values'), false)
                                        ELSE new_values
                                    END,
                                    ARRAY['requested_values'],
                                    fn_uas_scrub_audit_payload(new_values -> 'requested_values'),
                                    false
                                )
                            WHEN jsonb_exists(new_values, 'old_values') AND jsonb_typeof(new_values -> 'old_values') <> 'null'
                                THEN jsonb_set(new_values, ARRAY['old_values'], fn_uas_scrub_audit_payload(new_values -> 'old_values'), false)
                            ELSE new_values
                        END
                    ELSE NULL
                END
            WHERE entity_name = 'change_requests'
              AND action_code IN ('DB_INSERT', 'DB_UPDATE', 'DB_DELETE');

            UPDATE audit_logs
            SET
                old_values = CASE
                    WHEN old_values IS NOT NULL
                         AND jsonb_exists(old_values, 'national_id')
                         AND jsonb_typeof(old_values -> 'national_id') = 'string'
                         AND btrim(old_values ->> 'national_id') <> ''
                         AND LEFT(old_values ->> 'national_id', 7) <> 'enc:v1:'
                         AND (old_values ->> 'national_id') <> '[REDACTED]'
                        THEN jsonb_set(old_values, ARRAY['national_id'], '"[REDACTED]"'::jsonb, false)
                    ELSE old_values
                END,
                new_values = CASE
                    WHEN new_values IS NOT NULL
                         AND jsonb_exists(new_values, 'national_id')
                         AND jsonb_typeof(new_values -> 'national_id') = 'string'
                         AND btrim(new_values ->> 'national_id') <> ''
                         AND LEFT(new_values ->> 'national_id', 7) <> 'enc:v1:'
                         AND (new_values ->> 'national_id') <> '[REDACTED]'
                        THEN jsonb_set(new_values, ARRAY['national_id'], '"[REDACTED]"'::jsonb, false)
                    ELSE new_values
                END
            WHERE entity_name = 'employees'
              AND action_code IN ('DB_INSERT', 'DB_UPDATE', 'DB_DELETE')
              AND (
                  (old_values IS NOT NULL AND jsonb_exists(old_values, 'national_id') AND jsonb_typeof(old_values -> 'national_id') = 'string' AND btrim(old_values ->> 'national_id') <> '' AND LEFT(old_values ->> 'national_id', 7) <> 'enc:v1:' AND (old_values ->> 'national_id') <> '[REDACTED]')
                  OR (new_values IS NOT NULL AND jsonb_exists(new_values, 'national_id') AND jsonb_typeof(new_values -> 'national_id') = 'string' AND btrim(new_values ->> 'national_id') <> '' AND LEFT(new_values ->> 'national_id', 7) <> 'enc:v1:' AND (new_values ->> 'national_id') <> '[REDACTED]')
              );

            UPDATE audit_logs
            SET
                old_values = CASE
                    WHEN old_values IS NOT NULL
                         AND jsonb_exists(old_values, 'phone_number')
                         AND jsonb_typeof(old_values -> 'phone_number') = 'string'
                         AND btrim(old_values ->> 'phone_number') <> ''
                         AND LEFT(old_values ->> 'phone_number', 7) <> 'enc:v1:'
                         AND (old_values ->> 'phone_number') <> '[REDACTED]'
                        THEN jsonb_set(old_values, ARRAY['phone_number'], '"[REDACTED]"'::jsonb, false)
                    ELSE old_values
                END,
                new_values = CASE
                    WHEN new_values IS NOT NULL
                         AND jsonb_exists(new_values, 'phone_number')
                         AND jsonb_typeof(new_values -> 'phone_number') = 'string'
                         AND btrim(new_values ->> 'phone_number') <> ''
                         AND LEFT(new_values ->> 'phone_number', 7) <> 'enc:v1:'
                         AND (new_values ->> 'phone_number') <> '[REDACTED]'
                        THEN jsonb_set(new_values, ARRAY['phone_number'], '"[REDACTED]"'::jsonb, false)
                    ELSE new_values
                END
            WHERE entity_name = 'employees'
              AND action_code IN ('DB_INSERT', 'DB_UPDATE', 'DB_DELETE')
              AND (
                  (old_values IS NOT NULL AND jsonb_exists(old_values, 'phone_number') AND jsonb_typeof(old_values -> 'phone_number') = 'string' AND btrim(old_values ->> 'phone_number') <> '' AND LEFT(old_values ->> 'phone_number', 7) <> 'enc:v1:' AND (old_values ->> 'phone_number') <> '[REDACTED]')
                  OR (new_values IS NOT NULL AND jsonb_exists(new_values, 'phone_number') AND jsonb_typeof(new_values -> 'phone_number') = 'string' AND btrim(new_values ->> 'phone_number') <> '' AND LEFT(new_values ->> 'phone_number', 7) <> 'enc:v1:' AND (new_values ->> 'phone_number') <> '[REDACTED]')
              );
        SQL);
    }

    /**
     * استعادة مشغل التدقيق الأصلي عند التراجع عن الترحيل.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fn_uas_audit_trigger()
            RETURNS trigger AS $$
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
            $$ LANGUAGE plpgsql;

            DROP FUNCTION IF EXISTS fn_uas_scrub_audit_payload(jsonb);
        SQL);
    }
};
