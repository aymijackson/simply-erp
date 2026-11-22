<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who visited a project site, by what transport, at what cost. "Who
 * visited" is modeled as the assignees of one auto-created Task per visit
 * (see ProjectSiteVisitController::store(), wired in a later migration's
 * ManagesTaskLifecycle registration) rather than a separate pivot table.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('project_site_visits')) {
            return;
        }

        Schema::create('project_site_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');
            $table->foreignId('project_component_id')->nullable()->constrained('project_components')->nullOnDelete();
            $table->date('visit_date');
            $table->text('purpose');
            $table->string('transport_mode')->default('other'); // company_vehicle, personal_vehicle, public_transport, flight, other
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->decimal('distance_km', 10, 2)->nullable();
            $table->decimal('cost_amount', 15, 2)->default(0);
            $table->text('cost_notes')->nullable();
            $table->string('status')->default('draft'); // draft, posted, cancelled
            $table->timestamp('posted_at')->nullable();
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
        Schema::dropIfExists('project_site_visits');
    }
};
