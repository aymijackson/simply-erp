<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-quote instances of sales_quote_cost_types. A charge being
 * "optional" is just: a row exists here (included) or it doesn't (not
 * included) - no separate is_included flag, same as work_order_cost_lines.
 * label is snapshotted from the type's name at the time it's added, so
 * renaming/disabling a type later never changes what an already-issued
 * quote prints.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_quote_cost_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_quote_id')->constrained('sales_quotes')->cascadeOnDelete();
            $table->foreignId('sales_quote_cost_type_id')->nullable()->constrained('sales_quote_cost_types')->nullOnDelete();
            $table->string('label');
            $table->decimal('amount', 12, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quote_cost_lines');
    }
};
