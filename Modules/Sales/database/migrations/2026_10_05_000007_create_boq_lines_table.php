<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A BoQ line is either a normal qty x unit_price line, or a lump sum
 * (is_lump_sum = true, qty/unit_price left null, amount entered directly)
 * - matches the reference document's "sum" UoM rows (e.g. "Site
 * Accommodation ... sum ... 500,000") which have no quantity breakdown.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('boq_lines')) {
            return;
        }

        Schema::create('boq_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boq_id')->constrained('boqs')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('boq_sections')->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('sales_quote_catalog_items')->nullOnDelete();
            $table->string('description')->nullable();
            $table->string('uom', 20)->nullable();
            $table->decimal('qty', 15, 4)->nullable();
            $table->decimal('unit_price', 15, 4)->nullable();
            $table->boolean('is_lump_sum')->default(false);
            $table->decimal('amount', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boq_lines');
    }
};
