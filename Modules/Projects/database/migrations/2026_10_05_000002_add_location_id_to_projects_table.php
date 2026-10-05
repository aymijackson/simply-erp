<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a Project be assigned to a Location (the site/building level of
 * the existing Location -> Block -> Floor -> Room hierarchy in
 * app/Models/Location.php) - e.g. the physical site a project is being
 * executed at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (!Schema::hasColumn('projects', 'location_id')) {
                $table->foreignId('location_id')->nullable()->after('client_id')
                    ->constrained('locations')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            if (Schema::hasColumn('projects', 'location_id')) {
                $table->dropConstrainedForeignId('location_id');
            }
        });
    }
};
