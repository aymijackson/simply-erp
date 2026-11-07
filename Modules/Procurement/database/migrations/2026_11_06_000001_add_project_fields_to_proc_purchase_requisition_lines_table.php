<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('proc_purchase_requisition_lines', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable()->after('store_id')->constrained('projects')->nullOnDelete();
            $table->foreignId('project_component_id')->nullable()->after('project_id')->constrained('project_components')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('proc_purchase_requisition_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_component_id');
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
