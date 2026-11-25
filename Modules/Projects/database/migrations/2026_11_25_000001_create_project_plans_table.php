<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A pre-execution planning document for a Project: a work breakdown
 * structure (ProjectPlanItem rows) with rough estimated hours/cost and
 * planned dates, gated by a draft -> approved -> converted lifecycle
 * (same shape as ProjectRequirement's state machine). Converting an
 * approved plan creates the real Task/ProjectMilestone/TaskDependency
 * rows the rest of the app runs on - see ProjectPlanController::convert().
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('project_plans')) {
            return;
        }

        Schema::create('project_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');
            $table->string('title');
            $table->string('status')->default('draft'); // draft, approved, converted, cancelled
            $table->unsignedInteger('version')->default(1);
            $table->text('notes')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_plans');
    }
};
