<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('system_policies')) {
            Schema::create('system_policies', function (Blueprint $table): void {
                $table->string('policy_key', 80)->primary();
                $table->string('policy_group', 40)->default('career');
                $table->string('label_ar', 180);
                $table->text('description_ar')->nullable();
                $table->string('value_type', 20)->default('mode');
                $table->string('policy_value', 60);
                $table->timestampTz('updated_at')->nullable();
            });
        }

        $defaults = [
            [
                'policy_key' => 'rank_qual_compatibility_mode',
                'policy_group' => 'career',
                'label_ar' => 'توافق الرتبة العلمية مع المؤهل',
                'description_ar' => 'يتحقق من أدنى وأعلى مؤهل مسموح لكل رتبة وفق إعدادات جدول الرتب الأكاديمية فقط (بدون نصوص ثابتة).',
                'value_type' => 'mode',
                'policy_value' => 'block',
            ],
            [
                'policy_key' => 'rank_progression_strict_mode',
                'policy_group' => 'career',
                'label_ar' => 'التسلسل الصارم للترقية بين الرتب',
                'description_ar' => 'يمنع أو يحذر عند تخطي رتبة علمية وسطية أثناء الترقية الأكاديمية.',
                'value_type' => 'mode',
                'policy_value' => 'block',
            ],
            [
                'policy_key' => 'qual_prerequisite_mode',
                'policy_group' => 'qualifications',
                'label_ar' => 'التحقق من المؤهل المتطلب السابق',
                'description_ar' => 'يضبط سلوك النظام عند إدخال مؤهل أعلى دون تسجيل المؤهل المتطلب له في جدول المستويات العلمية.',
                'value_type' => 'mode',
                'policy_value' => 'block',
            ],
            [
                'policy_key' => 'min_age_academic',
                'policy_group' => 'employees',
                'label_ar' => 'الحد الأدنى لسن الكادر الأكاديمي',
                'description_ar' => 'الحد الأدنى للعمر الحالي وعند التعيين للكادر الأكاديمي (بالسنوات).',
                'value_type' => 'integer',
                'policy_value' => '20',
            ],
            [
                'policy_key' => 'min_age_administrative',
                'policy_group' => 'employees',
                'label_ar' => 'الحد الأدنى لسن الكادر الإداري',
                'description_ar' => 'الحد الأدنى للعمر الحالي وعند التعيين للكادر الإداري والمتعاقد الإداري (بالسنوات).',
                'value_type' => 'integer',
                'policy_value' => '18',
            ],
            [
                'policy_key' => 'min_graduation_age',
                'policy_group' => 'qualifications',
                'label_ar' => 'الحد الأدنى للعمر عند التخرج',
                'description_ar' => 'أقل عمر مسموح به بين تاريخ الميلاد وتاريخ الحصول على المؤهل (بالسنوات).',
                'value_type' => 'integer',
                'policy_value' => '15',
            ],
        ];

        $now = now();
        foreach ($defaults as $row) {
            DB::table('system_policies')->insertOrIgnore([
                ...$row,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_policies');
    }
};
