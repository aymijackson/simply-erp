<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A site visit can have several measurement schedules attached (door +
 * window + floor all measured on the same visit) - a schedule belongs to
 * at most one visit, so this is a plain nullable FK on the many side, not
 * a pivot table. Optional: a schedule can still exist with no visit at
 * all, same as it can exist with no project/customer yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('measurement_schedules', function (Blueprint $table) {
            $table->foreignId('project_site_visit_id')->nullable()->after('customer_id')
                ->constrained('project_site_visits')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('measurement_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_site_visit_id');
        });
    }
};
