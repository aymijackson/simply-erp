<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A site visit isn't always against an existing Project - a pre-sales
 * measurement/inspection visit to a client happens before any Project
 * exists yet (often before the quote/BoQ that would eventually create
 * one). project_id becomes optional and customer_id is added as the
 * alternative subject; the controller requires at least one of the two.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_site_visits', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('project_id')->constrained('customers')->nullOnDelete();
        });

        // avoid a doctrine/dbal dependency just to relax one column to nullable
        DB::statement('ALTER TABLE project_site_visits MODIFY project_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        Schema::table('project_site_visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
