<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An actual filled-in measurement schedule (e.g. a Door Schedule) for a
 * project, built against a MeasurementTemplateType's columns. Versioned
 * the same way Modules\Document\Models\Document is - a "new version" is a
 * new row (parent_schedule_id -> the root, is_latest flips) rather than an
 * edit-in-place, so history is never lost.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('measurement_schedules')) {
            return;
        }

        Schema::create('measurement_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');
            $table->foreignId('project_component_id')->nullable()->constrained('project_components')->nullOnDelete();
            $table->foreignId('template_type_id')->constrained('measurement_template_types')->onDelete('cascade');
            $table->foreignId('parent_schedule_id')->nullable()->constrained('measurement_schedules')->nullOnDelete();
            $table->string('title');
            $table->string('drawing_no')->nullable();
            $table->string('client_name')->nullable();
            $table->string('location')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_latest')->default(true);
            $table->string('status')->default('draft'); // draft, issued
            $table->date('visit_date')->nullable();
            $table->string('prepared_by_name')->nullable();
            $table->string('checked_by_name')->nullable();
            $table->string('approved_by_name')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id']);
            $table->index(['parent_schedule_id', 'is_latest']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('measurement_schedules');
    }
};
