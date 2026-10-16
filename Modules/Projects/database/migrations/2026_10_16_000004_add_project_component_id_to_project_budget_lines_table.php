<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('project_budget_lines', 'project_component_id')) {
            Schema::table('project_budget_lines', function (Blueprint $table) {
                $table->foreignId('project_component_id')->nullable()->constrained('project_components')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_budget_lines', 'project_component_id')) {
            Schema::table('project_budget_lines', function (Blueprint $table) {
                $table->dropConstrainedForeignId('project_component_id');
            });
        }
    }
};
