<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The board/panel breakdown for one furniture piece (a leaf
 * ProjectComponent, e.g. "Living Room" > "Dining Table") - the bridge
 * between a Project's design side and a Production Work Order. Pushing
 * it (status draft -> pushed) auto-provisions a disposable catalog
 * product/variant/routing/BOM and a draft Work Order; see
 * CuttingListController::push().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cutting_lists')) {
            return;
        }

        Schema::create('cutting_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->foreignId('project_id')->constrained('projects')->onDelete('cascade');
            $table->foreignId('project_component_id')->constrained('project_components')->onDelete('cascade');
            $table->foreignId('measurement_schedule_id')->nullable()->constrained('measurement_schedules')->nullOnDelete();
            $table->string('title');
            $table->string('status')->default('draft'); // draft, pushed
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id']);
            $table->index(['project_component_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cutting_lists');
    }
};
