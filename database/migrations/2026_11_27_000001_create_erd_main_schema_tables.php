<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations matching ERD-MAIN.html literally (28 entities, 35 relationships,
     * Total Overlapping ISA, weak entities, M:N historical links, exceptional permissions,
     * and PostgreSQL technical audit triggers).
     */
    public function up(): void
    {
        // 0. تمكين إضافة التشفير وتوليد الـ UUID في PostgreSQL
        DB::statement('CREATE EXTENSION IF NOT EXISTS pgcrypto;');

        // 1. countries (دولة)
        Schema::create('countries', function (Blueprint $table) {
            $table->id('country_id');
            $table->string('country_name_ar', 150);
            $table->string('country_name_en', 150)->nullable();
            $table->char('iso_code', 2)->nullable()->unique();
        });

        // 2. organizational_units (وحدة تنظيمية - تبعية هرمية 1:N)
        Schema::create('organizational_units', function (Blueprint $table) {
            $table->uuid('organizational_unit_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('parent_unit_id')->nullable();
            $table->string('unit_code', 50)->nullable()->unique();
            $table->string('unit_name_ar', 200);
            $table->string('unit_name_en', 200)->nullable();
            $table->string('unit_type', 30); // university, faculty, college, center, department, administration, office, other
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->default(DB::raw('now()'));
        });
        DB::statement('ALTER TABLE organizational_units ADD CONSTRAINT fk_parent_unit FOREIGN KEY (parent_unit_id) REFERENCES organizational_units(organizational_unit_id) ON DELETE SET NULL;');
        DB::statement('ALTER TABLE organizational_units ADD CONSTRAINT chk_parent_not_self CHECK (parent_unit_id IS NULL OR parent_unit_id <> organizational_unit_id);');

        // 3. specializations (تخصص - فرعي من 1:N)
        Schema::create('specializations', function (Blueprint $table) {
            $table->uuid('specialization_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('parent_specialization_id')->nullable();
            $table->string('specialization_name_ar', 200);
            $table->string('specialization_name_en', 200)->nullable();
            $table->string('specialization_type', 20)->default('general'); // general, sub
            $table->boolean('is_active')->default(true);
            $table->unique(['specialization_name_ar', 'specialization_type']);
        });
        DB::statement('ALTER TABLE specializations ADD CONSTRAINT fk_parent_specialization FOREIGN KEY (parent_specialization_id) REFERENCES specializations(specialization_id) ON DELETE SET NULL;');
        DB::statement('ALTER TABLE specializations ADD CONSTRAINT chk_spec_parent_not_self CHECK (parent_specialization_id IS NULL OR parent_specialization_id <> specialization_id);');

        // 4. universities (جامعة)
        Schema::create('universities', function (Blueprint $table) {
            $table->uuid('university_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('university_name_ar', 220);
            $table->string('university_name_en', 220)->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->boolean('is_active')->default(true);

            $table->foreign('country_id')->references('country_id')->on('countries')->nullOnDelete();
            $table->unique(['university_name_ar', 'country_id']);
        });

        // 5. qualification_levels (مستوى مؤهل)
        Schema::create('qualification_levels', function (Blueprint $table) {
            $table->smallIncrements('qualification_level_id');
            $table->string('level_code', 40)->unique();
            $table->string('level_name_ar', 120)->unique();
            $table->string('level_name_en', 120)->nullable();
            $table->smallInteger('level_order')->nullable();
        });

        // 6. academic_ranks (رتبة علمية)
        Schema::create('academic_ranks', function (Blueprint $table) {
            $table->uuid('academic_rank_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('rank_code', 50)->unique();
            $table->string('rank_name_ar', 120)->unique();
            $table->string('rank_name_en', 120)->nullable();
            $table->smallInteger('rank_order')->nullable();
        });

        // 7. job_grades (درجة وظيفية)
        Schema::create('job_grades', function (Blueprint $table) {
            $table->uuid('job_grade_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('grade_code', 50)->unique();
            $table->string('grade_name_ar', 120)->unique();
            $table->string('grade_name_en', 120)->nullable();
            $table->text('description')->nullable();
        });

        // 8. job_titles (مسمى وظيفي)
        Schema::create('job_titles', function (Blueprint $table) {
            $table->uuid('job_title_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('title_name_ar', 180)->unique();
            $table->string('title_name_en', 180)->nullable();
            $table->boolean('is_active')->default(true);
        });

        // 9. employment_statuses (حالة توظيف)
        Schema::create('employment_statuses', function (Blueprint $table) {
            $table->smallIncrements('employment_status_id');
            $table->string('status_code', 40)->unique();
            $table->string('status_name_ar', 120)->unique();
            $table->string('status_name_en', 120)->nullable();
            $table->boolean('is_active_status')->default(true);
        });

        // 10. job_positions (موقف وظيفي)
        Schema::create('job_positions', function (Blueprint $table) {
            $table->smallIncrements('job_position_id');
            $table->string('position_code', 40)->unique();
            $table->string('position_name_ar', 120)->unique();
            $table->string('position_name_en', 120)->nullable();
            $table->boolean('is_active')->default(true);
        });

        // 11. payroll_statuses (حالة كشف الراتب)
        Schema::create('payroll_statuses', function (Blueprint $table) {
            $table->smallIncrements('payroll_status_id');
            $table->string('status_code', 40)->unique();
            $table->string('status_name_ar', 120)->unique();
            $table->string('scope', 60)->default('all'); // all, academic, administrative
            $table->boolean('is_active')->default(true);
        });

        // 12. decision_types (نوع قرار)
        Schema::create('decision_types', function (Blueprint $table) {
            $table->smallIncrements('decision_type_id');
            $table->string('type_code', 50)->unique();
            $table->string('type_name_ar', 150)->unique();
            $table->string('type_name_en', 150)->nullable();
            $table->boolean('requires_end_date')->default(false);
            $table->boolean('is_active')->default(true);
        });

        // 13. document_types (نوع وثيقة)
        Schema::create('document_types', function (Blueprint $table) {
            $table->uuid('document_type_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('type_code', 60)->unique();
            $table->string('type_name_ar', 160)->unique();
            $table->string('type_name_en', 160)->nullable();
            $table->string('applies_to', 30)->default('employee');
            $table->boolean('is_required_by_default')->default(false);
            $table->boolean('is_active')->default(true);
        });

        // 14. employees (كادر — الكيان الأب المشترك مع التزام كامل بصفات المخطط)
        Schema::create('employees', function (Blueprint $table) {
            $table->uuid('employee_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('employee_number', 50)->nullable();
            $table->string('national_id', 50)->nullable();
            $table->string('full_name_ar', 250);
            $table->string('gender', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('place_of_birth', 180)->nullable();
            $table->string('phone_number', 40)->nullable();
            $table->date('first_appointment_date')->nullable(); // ت_التعيين_الأول
            $table->string('initial_appointing_entity', 220)->nullable(); // الجهة_المعين_بها
            $table->uuid('exact_specialization_id')->nullable(); // تخصصه الدقيق (N:1 -> specializations)
            $table->unsignedSmallInteger('appointment_qual_level_id')->nullable(); // مؤهل عند التعيين (N:1 -> qualification_levels)
            $table->text('notes')->nullable();
            $table->boolean('is_active_record')->default(true); // ~نشط (صفة مشتقة محفوظة للأداء)
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('exact_specialization_id')->references('specialization_id')->on('specializations')->nullOnDelete();
            $table->foreign('appointment_qual_level_id')->references('qualification_level_id')->on('qualification_levels')->nullOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX uq_employees_emp_num ON employees(employee_number) WHERE employee_number IS NOT NULL AND btrim(employee_number) <> '';");
        DB::statement("CREATE UNIQUE INDEX uq_employees_nat_id ON employees(national_id) WHERE national_id IS NOT NULL AND btrim(national_id) <> '';");
        DB::statement('CREATE INDEX ix_employees_name_ar ON employees (full_name_ar);');
        DB::statement('CREATE INDEX ix_employees_phone ON employees (phone_number);');

        // 15. academic_staff (أكاديمي — Total Overlapping ISA 1)
        Schema::create('academic_staff', function (Blueprint $table) {
            $table->uuid('employee_id')->primary();
            $table->date('academic_appointment_date')->nullable(); // ت_التعيين_الأكاديمي
            $table->boolean('is_department_head')->default(false); // رئيس_قسم
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->cascadeOnDelete();
        });

        // 16. administrative_staff (إداري — Total Overlapping ISA 2)
        Schema::create('administrative_staff', function (Blueprint $table) {
            $table->uuid('employee_id')->primary();
            $table->date('admin_appointment_date')->nullable(); // ت_التعيين_الإداري
            $table->string('contract_type', 50)->nullable(); // نوع_العقد (دائم | مؤقت | انتداب)
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->cascadeOnDelete();
        });

        // 17. hourly_contractors (متعاقد بالساعة — Total Overlapping ISA 3)
        Schema::create('hourly_contractors', function (Blueprint $table) {
            $table->uuid('employee_id')->primary();
            $table->date('contract_start_date'); // ت_بدء_العقد
            $table->date('contract_end_date')->nullable(); // ت_انتهاء_العقد
            $table->smallInteger('weekly_hours')->nullable(); // ساعات_أسبوعية
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->cascadeOnDelete();
        });

        // 18. employee_organizational_units (يعمل_في: N:M بين كادر ووحدة تنظيمية مع التواريخ)
        Schema::create('employee_organizational_units', function (Blueprint $table) {
            $table->uuid('unit_assignment_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id');
            $table->uuid('organizational_unit_id');
            $table->date('start_date'); // ت_البدء
            $table->date('end_date')->nullable(); // ت_الانتهاء
            $table->boolean('is_primary_unit')->default(true); // وحدة_أساسية
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->cascadeOnDelete();
            $table->foreign('organizational_unit_id')->references('organizational_unit_id')->on('organizational_units')->restrictOnDelete();
        });
        DB::statement('CREATE INDEX ix_emp_org_unit_emp ON employee_organizational_units(employee_id, start_date DESC);');
        DB::statement('CREATE INDEX ix_emp_org_unit_org ON employee_organizational_units(organizational_unit_id);');
        DB::statement('CREATE UNIQUE INDEX uq_current_primary_unit ON employee_organizational_units(employee_id) WHERE is_primary_unit = TRUE AND end_date IS NULL;');

        // 19. academic_rank_histories (يتدرج_برتبة: N:M بين أكاديمي ورتبة علمية مع التواريخ)
        Schema::create('academic_rank_histories', function (Blueprint $table) {
            $table->uuid('rank_history_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id');
            $table->uuid('academic_rank_id');
            $table->date('start_date'); // ت_البدء
            $table->date('end_date')->nullable(); // ت_الانتهاء
            $table->boolean('is_current')->default(true); // حالية
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('academic_staff')->cascadeOnDelete();
            $table->foreign('academic_rank_id')->references('academic_rank_id')->on('academic_ranks')->restrictOnDelete();
        });
        DB::statement('CREATE INDEX ix_rank_hist_emp ON academic_rank_histories(employee_id, start_date DESC);');
        DB::statement('CREATE UNIQUE INDEX uq_current_academic_rank ON academic_rank_histories(employee_id) WHERE is_current = TRUE AND end_date IS NULL;');

        // 20. employment_records (سجل وظيفي — كيان ضعيف يربط الحالة والموقف والمسمى والدرجة)
        Schema::create('employment_records', function (Blueprint $table) {
            $table->uuid('employment_record_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id');
            $table->unsignedSmallInteger('employment_status_id')->nullable(); // بحالة
            $table->unsignedSmallInteger('job_position_id')->nullable(); // بموقف
            $table->uuid('job_title_id')->nullable(); // بمسمى
            $table->uuid('job_grade_id')->nullable(); // بدرجة
            $table->date('start_date'); // ت_البدء
            $table->date('end_date')->nullable(); // ت_الانتهاء
            $table->boolean('is_primary')->default(true); // تكليف_أساسي
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->restrictOnDelete();
            $table->foreign('employment_status_id')->references('employment_status_id')->on('employment_statuses')->nullOnDelete();
            $table->foreign('job_position_id')->references('job_position_id')->on('job_positions')->nullOnDelete();
            $table->foreign('job_title_id')->references('job_title_id')->on('job_titles')->nullOnDelete();
            $table->foreign('job_grade_id')->references('job_grade_id')->on('job_grades')->nullOnDelete();
        });
        DB::statement('CREATE INDEX ix_employment_rec_emp ON employment_records(employee_id, start_date DESC);');
        DB::statement('CREATE UNIQUE INDEX uq_current_primary_employment ON employment_records(employee_id) WHERE is_primary = TRUE AND end_date IS NULL;');

        // 21. payroll_records (كشف راتب — كيان ضعيف مستقل تابع للكادر)
        Schema::create('payroll_records', function (Blueprint $table) {
            $table->uuid('payroll_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id');
            $table->string('payroll_month', 20)->nullable(); // شهر_الكشف
            $table->unsignedSmallInteger('payroll_status_id')->nullable(); // بحالة صرف
            $table->uuid('job_title_id')->nullable(); // وظيفة بالراتب
            $table->uuid('job_grade_id')->nullable(); // درجة بالراتب
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->cascadeOnDelete();
            $table->foreign('payroll_status_id')->references('payroll_status_id')->on('payroll_statuses')->nullOnDelete();
            $table->foreign('job_title_id')->references('job_title_id')->on('job_titles')->nullOnDelete();
            $table->foreign('job_grade_id')->references('job_grade_id')->on('job_grades')->nullOnDelete();
        });
        DB::statement('CREATE INDEX ix_payroll_emp_month ON payroll_records(employee_id, payroll_month DESC, created_at DESC);');

        // 22. employee_qualifications (مؤهل علمي)
        Schema::create('employee_qualifications', function (Blueprint $table) {
            $table->uuid('qualification_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id');
            $table->unsignedSmallInteger('qualification_level_id'); // بمستوى (مشاركة كلية N!)
            $table->uuid('specialization_id')->nullable(); // بتخصص
            $table->uuid('university_id')->nullable(); // من جامعة
            $table->unsignedBigInteger('country_id')->nullable(); // بدولة_الدراسة
            $table->string('degree_title', 200)->nullable(); // عنوان_الشهادة
            $table->string('grade_or_gpa', 100)->nullable(); // التقدير
            $table->date('graduation_date')->nullable(); // ت_التخرج
            $table->date('award_date')->nullable(); // ت_المنح
            $table->boolean('is_highest_qualification')->default(false); // ~أعلى_مؤهل
            $table->string('verification_status', 30)->default('unknown'); // حالة_التحقق
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->restrictOnDelete();
            $table->foreign('qualification_level_id')->references('qualification_level_id')->on('qualification_levels');
            $table->foreign('specialization_id')->references('specialization_id')->on('specializations')->nullOnDelete();
            $table->foreign('university_id')->references('university_id')->on('universities')->nullOnDelete();
            $table->foreign('country_id')->references('country_id')->on('countries')->nullOnDelete();
        });
        DB::statement('CREATE INDEX ix_qual_emp ON employee_qualifications(employee_id);');
        DB::statement('CREATE INDEX ix_qual_level ON employee_qualifications(qualification_level_id);');

        // 23. employee_decisions (قرار إداري — مبسط بصفة ساري 0/1)
        Schema::create('employee_decisions', function (Blueprint $table) {
            $table->uuid('decision_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id');
            $table->unsignedSmallInteger('decision_type_id'); // من نوع (مشاركة كلية N!)
            $table->string('decision_number', 100)->nullable(); // رقم_الرسمي
            $table->date('issue_date')->nullable(); // ت_الإصدار
            $table->date('effective_start_date')->nullable(); // ت_النفاذ
            $table->date('effective_end_date')->nullable(); // ت_الانتهاء
            $table->boolean('is_valid')->default(true); // ساري_0_1
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->restrictOnDelete();
            $table->foreign('decision_type_id')->references('decision_type_id')->on('decision_types');
        });
        DB::statement('CREATE INDEX ix_decisions_emp ON employee_decisions(employee_id);');
        DB::statement('CREATE INDEX ix_decisions_num ON employee_decisions(decision_number);');

        // 24. documents (وثيقة)
        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('document_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id'); // له وثيقة (مشاركة كلية N!)
            $table->uuid('document_type_id'); // من نوع (مشاركة كلية N!)
            $table->uuid('qualification_id')->nullable(); // تثبت مؤهلاً
            $table->uuid('decision_id')->nullable(); // تثبت قراراً
            $table->string('document_title', 250); // العنوان
            $table->string('auto_link_number', 100)->nullable(); // رقم_الربط_الآلي
            $table->date('document_date')->nullable(); // ت_الوثيقة
            $table->boolean('is_confidential')->default(false); // سري
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->restrictOnDelete();
            $table->foreign('document_type_id')->references('document_type_id')->on('document_types');
            $table->foreign('qualification_id')->references('qualification_id')->on('employee_qualifications')->nullOnDelete();
            $table->foreign('decision_id')->references('decision_id')->on('employee_decisions')->nullOnDelete();
        });
        DB::statement('CREATE INDEX ix_docs_emp ON documents(employee_id);');
        DB::statement('CREATE INDEX ix_docs_type ON documents(document_type_id);');
        DB::statement('CREATE INDEX ix_docs_autolink ON documents(auto_link_number);');

        // 25. document_versions (إصدار وثيقة — كيان ضعيف)
        Schema::create('document_versions', function (Blueprint $table) {
            $table->uuid('document_version_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('document_id'); // له إصدارات (مشاركة كلية N!)
            $table->integer('version_number'); // رقم_النسخة
            $table->text('storage_key')->unique(); // مفتاح_التخزين
            $table->string('original_file_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->bigInteger('file_size_bytes')->nullable(); // حجم_الملف
            $table->char('checksum_sha256', 64)->nullable(); // بصمة_SHA256
            $table->timestampTz('uploaded_at')->default(DB::raw('now()')); // ت_الرفع
            $table->boolean('is_current')->default(false); // معتمد_حالياً

            $table->foreign('document_id')->references('document_id')->on('documents')->restrictOnDelete();
            $table->unique(['document_id', 'version_number']);
        });
        DB::statement('CREATE UNIQUE INDEX uq_doc_one_current_version ON document_versions(document_id) WHERE is_current = TRUE;');

        // 26. app_users (مستخدم النظام — له حساب 1:1 مع كادر، نطاقه N:1 مع وحدة تنظيمية)
        Schema::create('app_users', function (Blueprint $table) {
            $table->uuid('user_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id')->nullable();
            $table->string('username', 100)->unique();
            $table->text('password_hash');
            $table->boolean('is_active')->default(true);
            $table->string('scope_level', 20)->default('self'); // مستوى_الصلاحية: self, department, faculty, university, system
            $table->uuid('scope_unit_id')->nullable(); // نطاقه
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampTz('created_at')->default(DB::raw('now()'));
            $table->timestampTz('updated_at')->default(DB::raw('now()'));

            $table->foreign('employee_id')->references('employee_id')->on('employees')->nullOnDelete();
            $table->foreign('scope_unit_id')->references('organizational_unit_id')->on('organizational_units')->nullOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX uq_app_users_employee ON app_users(employee_id) WHERE employee_id IS NOT NULL;');

        // 27. app_roles (دور)
        Schema::create('app_roles', function (Blueprint $table) {
            $table->uuid('role_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('role_code', 50)->unique();
            $table->string('role_name', 100)->unique();
            $table->text('description')->nullable();
        });

        // 28. app_permissions (صلاحية — مع الشاشة والعملية)
        Schema::create('app_permissions', function (Blueprint $table) {
            $table->uuid('permission_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('permission_code', 120)->unique(); // رمز_الصلاحية
            $table->string('screen_name', 120)->nullable(); // الشاشة
            $table->string('operation_name', 120)->nullable(); // العملية
            $table->text('description')->nullable();
        });

        // 29. user_roles (يملك دور N:M)
        Schema::create('user_roles', function (Blueprint $table) {
            $table->uuid('user_id');
            $table->uuid('role_id');
            $table->primary(['user_id', 'role_id']);

            $table->foreign('user_id')->references('user_id')->on('app_users')->cascadeOnDelete();
            $table->foreign('role_id')->references('role_id')->on('app_roles')->cascadeOnDelete();
        });

        // 30. role_permissions (يمنح صلاحية N:M)
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->uuid('role_id');
            $table->uuid('permission_id');
            $table->primary(['role_id', 'permission_id']);

            $table->foreign('role_id')->references('role_id')->on('app_roles')->cascadeOnDelete();
            $table->foreign('permission_id')->references('permission_id')->on('app_permissions')->cascadeOnDelete();
        });

        // 31. user_permissions (صلاحية_استثنائية N:M — منح إضافي مباشر فقط مطابق للمخطط)
        Schema::create('user_permissions', function (Blueprint $table) {
            $table->uuid('user_id');
            $table->uuid('permission_id');
            $table->primary(['user_id', 'permission_id']);

            $table->foreign('user_id')->references('user_id')->on('app_users')->cascadeOnDelete();
            $table->foreign('permission_id')->references('permission_id')->on('app_permissions')->cascadeOnDelete();
        });

        // 32. change_requests (طلب تعديل)
        Schema::create('change_requests', function (Blueprint $table) {
            $table->uuid('request_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('employee_id'); // يخص (N!)
            $table->uuid('requested_by_user_id'); // يرفعه (N!)
            $table->string('change_category', 50); // فئة_التعديل
            $table->string('target_table', 100)->nullable();
            $table->uuid('target_record_id')->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('requested_values'); // القيم_المطلوبة
            $table->string('status', 30)->default('pending'); // الحالة
            $table->text('rejection_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('submitted_at')->default(DB::raw('now()')); // ت_الإرسال
            $table->timestampTz('resolved_at')->nullable();

            $table->foreign('employee_id')->references('employee_id')->on('employees')->restrictOnDelete();
            $table->foreign('requested_by_user_id')->references('user_id')->on('app_users')->restrictOnDelete();
        });
        DB::statement('CREATE INDEX ix_change_requests_status ON change_requests(status);');
        DB::statement('CREATE INDEX ix_change_requests_emp ON change_requests(employee_id);');

        // 33. change_request_approvals (موافقة — كيان ضعيف)
        Schema::create('change_request_approvals', function (Blueprint $table) {
            $table->uuid('approval_id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->uuid('request_id'); // له موافقات (N!)
            $table->uuid('approver_user_id'); // يوافق (N!)
            $table->string('approval_level', 30); // مستوى_الموافقة
            $table->string('action', 30); // الإجراء
            $table->text('digital_signature')->nullable(); // التوقيع
            $table->text('notes')->nullable();
            $table->timestampTz('acted_at')->default(DB::raw('now()'));

            $table->foreign('request_id')->references('request_id')->on('change_requests')->cascadeOnDelete();
            $table->foreign('approver_user_id')->references('user_id')->on('app_users')->restrictOnDelete();
        });
        DB::statement('CREATE INDEX ix_approvals_request ON change_request_approvals(request_id);');

        // 34. audit_logs (الجدول التقني للرقابة والتدقيق وفق البند 7 من المخطط)
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id('audit_log_id');
            $table->uuid('user_id')->nullable();
            $table->string('action_code', 80);
            $table->string('entity_name', 120);
            $table->uuid('entity_id')->nullable();
            $table->timestampTz('occurred_at')->default(DB::raw('now()'));
            $table->ipAddress('ip_address')->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();

            $table->foreign('user_id')->references('user_id')->on('app_users')->nullOnDelete();
        });
        DB::statement('CREATE INDEX ix_audit_entity ON audit_logs(entity_name, entity_id);');
        DB::statement('CREATE INDEX ix_audit_date ON audit_logs(occurred_at DESC);');

        // 35. دوال ومشغلات PostgreSQL للتحقق من Total Overlapping ISA والتدقيق الآلي
        DB::statement("
            CREATE OR REPLACE FUNCTION fn_enforce_total_isa_employee()
            RETURNS trigger AS \$\$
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
            \$\$ LANGUAGE plpgsql;
        ");

        DB::statement('
            CREATE CONSTRAINT TRIGGER trg_employees_total_isa
            AFTER INSERT OR UPDATE ON employees
            DEFERRABLE INITIALLY DEFERRED
            FOR EACH ROW EXECUTE FUNCTION fn_enforce_total_isa_employee();
        ');

        foreach (['academic_staff', 'administrative_staff', 'hourly_contractors'] as $subTable) {
            DB::statement("
                CREATE CONSTRAINT TRIGGER trg_{$subTable}_total_isa
                AFTER DELETE ON {$subTable}
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION fn_enforce_total_isa_employee();
            ");
        }

        // مشغلات التدقيق التقنية على مستوى قاعدة البيانات (البند 7)
        DB::statement("
            CREATE OR REPLACE FUNCTION fn_uas_audit_trigger()
            RETURNS trigger AS \$\$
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
            \$\$ LANGUAGE plpgsql;
        ");

        $auditedTables = [
            'employees' => 'employee_id',
            'employee_organizational_units' => 'unit_assignment_id',
            'academic_rank_histories' => 'rank_history_id',
            'employment_records' => 'employment_record_id',
            'payroll_records' => 'payroll_id',
            'employee_decisions' => 'decision_id',
            'documents' => 'document_id',
            'app_users' => 'user_id',
            'user_permissions' => 'user_id',
            'change_requests' => 'request_id',
        ];
        foreach ($auditedTables as $tbl => $pk) {
            DB::statement("
                CREATE TRIGGER trg_audit_{$tbl}
                AFTER INSERT OR UPDATE OR DELETE ON {$tbl}
                FOR EACH ROW EXECUTE FUNCTION fn_uas_audit_trigger('{$pk}');
            ");
        }

        // 36. View الموحد للوضع الوظيفي الحالي للكادر
        DB::statement("
            CREATE OR REPLACE VIEW v_employee_current_primary_employment AS
            SELECT
                e.employee_id,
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
                    WHEN acs.employee_id IS NOT NULL AND adm.employee_id IS NOT NULL THEN 'أكاديمي وإداري'
                    WHEN acs.employee_id IS NOT NULL THEN 'أكاديمي'
                    WHEN adm.employee_id IS NOT NULL THEN 'إداري'
                    WHEN hrc.employee_id IS NOT NULL THEN 'متعاقد بالساعة'
                    ELSE 'غير محدد'
                END AS computed_staff_type
            FROM employees e
            LEFT JOIN employee_organizational_units eou
              ON eou.employee_id = e.employee_id
             AND eou.is_primary_unit = TRUE
             AND eou.end_date IS NULL
            LEFT JOIN organizational_units ou ON ou.organizational_unit_id = eou.organizational_unit_id
            LEFT JOIN employment_records er
              ON er.employee_id = e.employee_id
             AND er.is_primary = TRUE
             AND er.end_date IS NULL
            LEFT JOIN employment_statuses es ON es.employment_status_id = er.employment_status_id
            LEFT JOIN job_positions jp ON jp.job_position_id = er.job_position_id
            LEFT JOIN job_titles jt ON jt.job_title_id = er.job_title_id
            LEFT JOIN job_grades jg ON jg.job_grade_id = er.job_grade_id
            LEFT JOIN academic_staff acs ON acs.employee_id = e.employee_id
            LEFT JOIN academic_rank_histories arh
              ON arh.employee_id = acs.employee_id
             AND arh.is_current = TRUE
             AND arh.end_date IS NULL
            LEFT JOIN academic_ranks ar ON ar.academic_rank_id = arh.academic_rank_id
            LEFT JOIN administrative_staff adm ON adm.employee_id = e.employee_id
            LEFT JOIN hourly_contractors hrc ON hrc.employee_id = e.employee_id
            LEFT JOIN LATERAL (
                SELECT pr.*
                FROM payroll_records pr
                WHERE pr.employee_id = e.employee_id
                ORDER BY pr.payroll_month DESC NULLS LAST, pr.created_at DESC
                LIMIT 1
            ) latest_pay ON TRUE
            LEFT JOIN payroll_statuses ps ON ps.payroll_status_id = latest_pay.payroll_status_id;
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_employee_current_primary_employment CASCADE;');

        $auditedTables = [
            'employees',
            'employee_organizational_units',
            'academic_rank_histories',
            'employment_records',
            'payroll_records',
            'employee_decisions',
            'documents',
            'app_users',
            'user_permissions',
            'change_requests',
        ];
        foreach ($auditedTables as $tbl) {
            DB::statement("DROP TRIGGER IF EXISTS trg_audit_{$tbl} ON {$tbl};");
        }
        DB::statement('DROP FUNCTION IF EXISTS fn_uas_audit_trigger();');

        DB::statement('DROP TRIGGER IF EXISTS trg_employees_total_isa ON employees;');
        foreach (['academic_staff', 'administrative_staff', 'hourly_contractors'] as $subTable) {
            DB::statement("DROP TRIGGER IF EXISTS trg_{$subTable}_total_isa ON {$subTable};");
        }
        DB::statement('DROP FUNCTION IF EXISTS fn_enforce_total_isa_employee();');

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('change_request_approvals');
        Schema::dropIfExists('change_requests');
        Schema::dropIfExists('user_permissions');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('app_permissions');
        Schema::dropIfExists('app_roles');
        Schema::dropIfExists('app_users');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('employee_decisions');
        Schema::dropIfExists('employee_qualifications');
        Schema::dropIfExists('payroll_records');
        Schema::dropIfExists('employment_records');
        Schema::dropIfExists('academic_rank_histories');
        Schema::dropIfExists('employee_organizational_units');
        Schema::dropIfExists('hourly_contractors');
        Schema::dropIfExists('administrative_staff');
        Schema::dropIfExists('academic_staff');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('decision_types');
        Schema::dropIfExists('payroll_statuses');
        Schema::dropIfExists('job_positions');
        Schema::dropIfExists('employment_statuses');
        Schema::dropIfExists('job_titles');
        Schema::dropIfExists('job_grades');
        Schema::dropIfExists('academic_ranks');
        Schema::dropIfExists('qualification_levels');
        Schema::dropIfExists('universities');
        Schema::dropIfExists('specializations');
        Schema::dropIfExists('organizational_units');
        Schema::dropIfExists('countries');
    }
};
