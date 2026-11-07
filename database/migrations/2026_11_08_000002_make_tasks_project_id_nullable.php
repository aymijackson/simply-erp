<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tasks.project_id was required back when every row was a Project-scoped
 * ProjectTask. Now that a task can also be taskable_type-scoped (Work
 * Order, CRM, Procurement) or fully general, project_id has to be
 * optional - it stays NOT NULL today only for the original Project rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable(false)->change();
        });
    }
};
