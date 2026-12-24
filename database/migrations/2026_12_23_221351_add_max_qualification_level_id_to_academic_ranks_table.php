<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('academic_ranks', 'max_qualification_level_id')) {
            Schema::table('academic_ranks', function (Blueprint $table): void {
                $table->smallInteger('max_qualification_level_id')
                    ->nullable()
                    ->after('min_qualification_level_id');

                $table->foreign('max_qualification_level_id', 'fk_academic_ranks_max_qual_level')
                    ->references('qualification_level_id')
                    ->on('qualification_levels')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('academic_ranks', 'max_qualification_level_id')) {
            Schema::table('academic_ranks', function (Blueprint $table): void {
                $table->dropForeign('fk_academic_ranks_max_qual_level');
                $table->dropColumn('max_qualification_level_id');
            });
        }
    }
};
