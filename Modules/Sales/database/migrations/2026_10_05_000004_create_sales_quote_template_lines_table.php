<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Same column set as sales_quote_lines, minus the quote-specific/computed
 * columns (sales_quote_id, discount_amount, tax_amount, line_total,
 * image_path) - a template line's amounts are recomputed fresh by
 * SalesQuoteController::validateQuote() when it's loaded into a real quote.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_quote_template_lines')) {
            return;
        }

        Schema::create('sales_quote_template_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('sales_quote_templates')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sales_quote_template_sections')->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('sales_quote_catalog_items')->nullOnDelete();
            $table->string('description')->nullable();
            $table->string('uom', 20)->nullable();
            $table->decimal('qty', 15, 4)->default(0);
            $table->decimal('unit_price', 15, 4)->default(0);
            $table->decimal('discount_percent', 8, 4)->default(0);
            $table->foreignId('tax_code_id')->nullable()->constrained('finance_tax_codes')->nullOnDelete();
            $table->decimal('tax_rate', 8, 4)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quote_template_lines');
    }
};
