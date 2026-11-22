<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Same reasoning as project_site_visits: a measurement schedule (Door
 * Schedule, etc.) is often built during a pre-sales site inspection,
 * before any Project exists yet. project_id becomes optional and
 * customer_id is added as the alternative subject.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('measurement_schedules', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('project_id')->constrained('customers')->nullOnDelete();
        });

        DB::statement('ALTER TABLE measurement_schedules MODIFY project_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        Schema::table('measurement_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
