<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('work_orders', 'project_id')) {
                $table->foreignId('project_id')->nullable()->after('company_id')
                    ->constrained('projects')->nullOnDelete();
            }
            if (!Schema::hasColumn('work_orders', 'project_component_id')) {
                $table->foreignId('project_component_id')->nullable()->after('project_id')
                    ->constrained('project_components')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            if (Schema::hasColumn('work_orders', 'project_component_id')) {
                $table->dropConstrainedForeignId('project_component_id');
            }
            if (Schema::hasColumn('work_orders', 'project_id')) {
                $table->dropConstrainedForeignId('project_id');
            }
        });
    }
};
