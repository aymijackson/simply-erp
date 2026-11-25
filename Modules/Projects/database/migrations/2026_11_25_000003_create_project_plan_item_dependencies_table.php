<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finish-to-start dependency between two WBS lines of the same plan,
 * mirroring task_dependencies - converted 1:1 into TaskDependency rows
 * when the plan is converted (ProjectPlanController::convert()). Both
 * sides are validated at save time to never involve an is_milestone item,
 * since TaskDependency is task-to-task only.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('project_plan_item_dependencies')) {
            return;
        }

        Schema::create('project_plan_item_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_plan_item_id')->constrained('project_plan_items')->onDelete('cascade');
            $table->foreignId('depends_on_item_id')->constrained('project_plan_items')->onDelete('cascade');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['project_plan_item_id', 'depends_on_item_id'], 'uniq_plan_item_dependency');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_plan_item_dependencies');
    }
};
