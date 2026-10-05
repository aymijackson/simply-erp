<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A reusable quote skeleton - header defaults (not client-specific; no
 * customer/site/dates) plus child sections/lines, loadable into a new
 * quote so the user only has to touch line items. Mirrors BomHeader's
 * reusable-recipe shape (Modules/Production/Models/BomHeader.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_quote_templates')) {
            return;
        }

        Schema::create('sales_quote_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('default_vat_rate', 5, 2)->nullable();
            $table->decimal('default_delivery_installation_amount', 12, 2)->default(0);
            $table->decimal('default_upfront_percent', 5, 2)->nullable();
            $table->string('default_lead_time')->nullable();
            $table->text('default_other_comments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quote_templates');
    }
};
