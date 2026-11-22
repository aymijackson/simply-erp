<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A cumulative, editable list of design/spec requirement notes against a
 * Project (and optionally one of its Components) - e.g. "cream coloured
 * leather furniture", "glass for wardrobe" - with a requirements-engineering
 * style status lifecycle: draft -> approved -> confirmed -> implemented,
 * with reject/cancel off-ramps and an automatic "changed" flag when an
 * already-approved+ requirement is edited (see ProjectRequirement::update()).
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('project_requirements')) {
            return;
        }

        Schema::create('project_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');
            $table->foreignId('project_component_id')->nullable()->constrained('project_components')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->string('priority')->default('medium'); // low, medium, high, critical
            $table->string('status')->default('draft'); // draft, approved, confirmed, implemented, changed, rejected, cancelled
            $table->unsignedInteger('version')->default(1);
            $table->string('requested_by')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('implemented_at')->nullable();
            $table->foreignId('implemented_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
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
        Schema::dropIfExists('project_requirements');
    }
};
