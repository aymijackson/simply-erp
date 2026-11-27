<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a BoQ/Sales Quote preparer control what a client-facing copy shows:
 * - show_cost_breakdown: the per-line cost build-up note (Labour, Container
 *   & Clearance, etc. - see the Computation workbench) is new and reveals
 *   margin composition, so it defaults OFF.
 * - show_item_segmentation: the existing "consolidated identical items
 *   across sections" summary has always printed unconditionally until now -
 *   defaults ON so no existing document's printed output silently changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boqs', function (Blueprint $table) {
            $table->boolean('show_cost_breakdown')->default(false)->after('notes');
            $table->boolean('show_item_segmentation')->default(true)->after('show_cost_breakdown');
        });

        Schema::table('sales_quotes', function (Blueprint $table) {
            $table->boolean('show_cost_breakdown')->default(false)->after('notes');
            $table->boolean('show_item_segmentation')->default(true)->after('show_cost_breakdown');
        });
    }

    public function down(): void
    {
        Schema::table('boqs', function (Blueprint $table) {
            $table->dropColumn(['show_cost_breakdown', 'show_item_segmentation']);
        });

        Schema::table('sales_quotes', function (Blueprint $table) {
            $table->dropColumn(['show_cost_breakdown', 'show_item_segmentation']);
        });
    }
};
