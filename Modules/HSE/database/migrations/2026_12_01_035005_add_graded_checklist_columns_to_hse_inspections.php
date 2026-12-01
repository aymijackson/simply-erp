<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets an Inspection's checklist be scored like App\Models\TaskChecklist
 * (plain checked/unchecked, or graded/weighted against a pass threshold) -
 * mirrors that model's columns exactly rather than inventing new ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hse_inspections', function (Blueprint $table) {
            $table->string('checklist_type')->default('plain')->after('status'); // plain, graded
            $table->decimal('pass_threshold_percent', 8, 2)->nullable()->after('checklist_type');
        });

        Schema::table('hse_inspection_checklist_items', function (Blueprint $table) {
            $table->decimal('weight', 8, 2)->default(1)->after('is_checked');
            $table->decimal('max_score', 8, 2)->nullable()->default(100)->after('weight');
            $table->decimal('achieved_score', 8, 2)->nullable()->after('max_score');
        });
    }

    public function down(): void
    {
        Schema::table('hse_inspections', function (Blueprint $table) {
            $table->dropColumn(['checklist_type', 'pass_threshold_percent']);
        });

        Schema::table('hse_inspection_checklist_items', function (Blueprint $table) {
            $table->dropColumn(['weight', 'max_score', 'achieved_score']);
        });
    }
};
