<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_costs', function (Blueprint $table) {
            if (!Schema::hasColumn('project_costs', 'contractor_id')) {
                $table->foreignId('contractor_id')->nullable()->after('project_component_id')
                    ->constrained('contractors')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('project_costs', function (Blueprint $table) {
            if (Schema::hasColumn('project_costs', 'contractor_id')) {
                $table->dropConstrainedForeignId('contractor_id');
            }
        });
    }
};
