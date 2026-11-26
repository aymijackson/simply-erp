<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('project_components', function (Blueprint $table) {
            $table->unsignedBigInteger('parent_component_id')->nullable()->after('project_id');
            $table->foreign('parent_component_id')->references('id')->on('project_components')->nullOnDelete();
            $table->index(['project_id', 'parent_component_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_components', function (Blueprint $table) {
            $table->dropForeign(['parent_component_id']);
            $table->dropIndex(['project_id', 'parent_component_id']);
            $table->dropColumn('parent_component_id');
        });
    }
};
