<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('computation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('computation_id')->constrained('computations')->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained('sales_quote_catalog_items')->nullOnDelete();
            $table->string('description')->nullable();
            $table->string('uom', 20)->nullable();
            $table->decimal('qty', 15, 4)->default(0);
            $table->decimal('unit_price', 15, 4)->default(0);
            // snapshot per line: [{key,label,type,value,is_applicable,computed_amount}] -
            // seeded from the template's defaults, overridable per row since an
            // element may not apply (or may need a different rate) on every line
            $table->json('elements')->nullable();
            $table->decimal('computed_unit_price', 15, 4)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('source_line_type', 20)->nullable();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->timestamps();

            $table->index(['computation_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('computation_lines');
    }
};
