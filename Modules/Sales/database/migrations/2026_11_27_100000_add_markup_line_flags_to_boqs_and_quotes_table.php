<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * is_markup_line tags the one extra freeform line ComputationController::push()
 * appends for the grand-total markup, so it can be told apart from a real
 * item line. show_markup_line (document-level, default false - clients
 * don't need to see it) controls whether that tagged line renders at all
 * in the show page / PDF / item segmentation summary - the totals
 * themselves are always computed from every line regardless, so hiding the
 * line never changes what's actually being charged, only what's disclosed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boq_lines', function (Blueprint $table) {
            $table->boolean('is_markup_line')->default(false)->after('amount');
        });

        Schema::table('sales_quote_lines', function (Blueprint $table) {
            $table->boolean('is_markup_line')->default(false)->after('line_total');
        });

        Schema::table('boqs', function (Blueprint $table) {
            $table->boolean('show_markup_line')->default(false)->after('show_item_segmentation');
        });

        Schema::table('sales_quotes', function (Blueprint $table) {
            $table->boolean('show_markup_line')->default(false)->after('show_item_segmentation');
        });
    }

    public function down(): void
    {
        Schema::table('boq_lines', function (Blueprint $table) {
            $table->dropColumn('is_markup_line');
        });

        Schema::table('sales_quote_lines', function (Blueprint $table) {
            $table->dropColumn('is_markup_line');
        });

        Schema::table('boqs', function (Blueprint $table) {
            $table->dropColumn('show_markup_line');
        });

        Schema::table('sales_quotes', function (Blueprint $table) {
            $table->dropColumn('show_markup_line');
        });
    }
};
