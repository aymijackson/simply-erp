<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-defined cost-build-up templates (Labour, Transport/Logistics,
 * Diesel, Container & Clearance, etc.) for the Computation workbench. Like
 * MeasurementTemplateType, `elements` is a flexible JSON schema so a new
 * template never needs a migration, only a new row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('computation_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('elements');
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
        Schema::dropIfExists('computation_templates');
    }
};
