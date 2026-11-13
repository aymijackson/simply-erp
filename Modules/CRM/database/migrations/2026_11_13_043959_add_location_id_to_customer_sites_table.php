<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer Sites now link to the Locations module (locations.id, already
 * seeded with a "Customer Site" location_type) instead of free-text
 * location/state. Those two columns stay - nullable now - only so existing
 * un-migrated rows keep displaying; new/edited sites go through location_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_sites', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable()->after('customer_id')
                ->constrained('locations')->nullOnDelete();
        });

        // avoid a doctrine/dbal dependency just to relax one column to nullable
        DB::statement('ALTER TABLE customer_sites MODIFY location VARCHAR(255) NULL');
    }

    public function down(): void
    {
        Schema::table('customer_sites', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_id');
        });
    }
};
