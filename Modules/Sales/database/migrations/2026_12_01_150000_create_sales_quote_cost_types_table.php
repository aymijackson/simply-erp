<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-manageable catalog of optional quote-level charges (Delivery/
 * Installation, Shipping, Clearance, etc.) - mirrors
 * Modules\Production\Models\WorkOrderCostType's shape, but company-scoped
 * like LeadSource since these are commercial/import-handling charges
 * that plausibly differ by company, not a shared global category list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_quote_cost_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_default_included')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quote_cost_types');
    }
};
