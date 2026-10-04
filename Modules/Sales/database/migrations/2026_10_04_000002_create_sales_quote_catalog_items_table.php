<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The "pre-defined entries" a quote line can be populated from when it's a
 * billable service/job line rather than a stocked Inventory SKU (e.g.
 * "Repainting of kitchen back door") - price_list_items is variant-bound
 * and can't hold these, so this is a parallel, freeform source searched
 * alongside Inventory variants from the same line picker.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_quote_catalog_items')) {
            return;
        }

        Schema::create('sales_quote_catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('description');
            $table->string('default_uom', 20)->nullable();
            $table->decimal('default_unit_price', 12, 4)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quote_catalog_items');
    }
};
