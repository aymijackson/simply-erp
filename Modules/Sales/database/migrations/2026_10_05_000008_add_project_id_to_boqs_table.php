<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links a BoQ to a Project - selected from existing projects, or a new
 * Project auto-created on save when the user types a name that doesn't
 * match one. project_name stays as a snapshot (kept in sync with the
 * linked project at save time) so the PDF/Excel banner text never needs
 * a join, consistent with other snapshot fields in this module.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('boqs', 'project_id')) {
            return;
        }

        Schema::table('boqs', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('customer_site_id')
                ->constrained('projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('boqs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
