<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-configurable measurement schedule template (Door Schedule, and
 * whatever else gets added later - Window Schedule, Furniture Spec, etc.)
 * - the columns themselves are JSON (key/label/data_type/unit/options/
 * is_required/sort_order per column) so adding a new template type never
 * needs a migration, only a row here.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('measurement_template_types')) {
            return;
        }

        Schema::create('measurement_template_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->onDelete('cascade');
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('columns');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('measurement_template_types');
    }
};
