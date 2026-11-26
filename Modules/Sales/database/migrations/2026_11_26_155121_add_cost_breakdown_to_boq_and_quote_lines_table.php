<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Populated only when a Computation is pushed into a BoQ/Quote line -
 * cost_breakdown holds the subset of a line's computation elements marked
 * is_visible_on_document; cost_breakdown_visible is a simple presence flag
 * so the PDF/show views don't have to inspect the JSON to decide whether
 * to render anything.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boq_lines', function (Blueprint $table) {
            $table->json('cost_breakdown')->nullable()->after('amount');
            $table->boolean('cost_breakdown_visible')->default(false)->after('cost_breakdown');
        });

        Schema::table('sales_quote_lines', function (Blueprint $table) {
            $table->json('cost_breakdown')->nullable()->after('image_path');
            $table->boolean('cost_breakdown_visible')->default(false)->after('cost_breakdown');
        });
    }

    public function down(): void
    {
        Schema::table('boq_lines', function (Blueprint $table) {
            $table->dropColumn(['cost_breakdown', 'cost_breakdown_visible']);
        });

        Schema::table('sales_quote_lines', function (Blueprint $table) {
            $table->dropColumn(['cost_breakdown', 'cost_breakdown_visible']);
        });
    }
};
