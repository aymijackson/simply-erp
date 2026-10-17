<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_issues', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_issues', 'project_id')) {
                $table->foreignId('project_id')->nullable()->after('issue_date')
                    ->constrained('projects')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_issues', 'project_component_id')) {
                $table->foreignId('project_component_id')->nullable()->after('project_id')
                    ->constrained('project_components')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_issues', function (Blueprint $table) {
            if (Schema::hasColumn('stock_issues', 'project_component_id')) {
                $table->dropConstrainedForeignId('project_component_id');
            }
            if (Schema::hasColumn('stock_issues', 'project_id')) {
                $table->dropConstrainedForeignId('project_id');
            }
        });
    }
};
