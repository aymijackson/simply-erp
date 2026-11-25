<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One WBS line of a ProjectPlan: a phase/task/subtask (parent_item_id gives
 * the nesting), optionally flagged is_milestone so it becomes a
 * ProjectMilestone rather than a Task on conversion. planned_start_date/
 * planned_end_date are deliberately named "planned" (not start_date/due_date)
 * to stay distinct from the single mutable date pair Task already uses live
 * for Gantt rescheduling - these are a pre-conversion baseline only.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('project_plan_items')) {
            return;
        }

        Schema::create('project_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_plan_id')->constrained('project_plans')->onDelete('cascade');
            $table->foreignId('project_component_id')->nullable()->constrained('project_components')->nullOnDelete();
            $table->foreignId('parent_item_id')->nullable()->constrained('project_plan_items')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_milestone')->default(false);
            $table->decimal('estimated_hours', 10, 2)->nullable();
            $table->decimal('estimated_cost', 15, 2)->nullable();
            $table->date('planned_start_date')->nullable();
            $table->date('planned_end_date')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('converted_task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('converted_milestone_id')->nullable()->constrained('project_milestones')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_plan_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_plan_items');
    }
};
