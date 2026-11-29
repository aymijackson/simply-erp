<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One board/panel on a CuttingList - the raw sheet material plus the cut
 * dimensions needed to assemble it. Once pushed, bom_item_id points back
 * at the BomItem auto-created from this row, for traceability.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cutting_list_items')) {
            return;
        }

        Schema::create('cutting_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cutting_list_id')->constrained('cutting_lists')->onDelete('cascade');
            $table->foreignId('product_variant_id')->constrained('product_variants')->onDelete('restrict');
            $table->string('part_name');
            $table->decimal('length_mm', 10, 2)->nullable();
            $table->decimal('width_mm', 10, 2)->nullable();
            $table->decimal('thickness_mm', 10, 2)->nullable();
            $table->decimal('qty', 10, 2)->default(1);
            $table->string('edge_banding')->nullable();
            $table->string('grain_direction')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('bom_item_id')->nullable()->constrained('bom_items')->nullOnDelete();
            $table->timestamps();

            $table->index(['cutting_list_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cutting_list_items');
    }
};
