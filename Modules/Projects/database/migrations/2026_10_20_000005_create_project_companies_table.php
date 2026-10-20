<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Collaborating companies" for a project, in addition to its single
 * (owning) projects.company_id - lets more than one company handle the
 * same project. Project::companyIds() always includes the owning
 * company_id alongside whatever is synced here, so this pivot is the one
 * source of truth every scoping check reads from.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_companies')) {
            return;
        }

        Schema::create('project_companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_companies');
    }
};
