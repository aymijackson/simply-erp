<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-line, not per-issue: a single stock issue can mix consumables
 * (no return expected) with borrowed tools (return expected by a date),
 * so loan tracking has to live on the line, not the header. A line is a
 * "loan" purely by having expected_return_date set - no separate
 * boolean flag, one source of truth. returned_at null + a past
 * expected_return_date is what "overdue" means; this is tracking/
 * reporting only and deliberately does NOT reverse the stock ledger on
 * return (that's the existing, unrelated StockReturn feature's job if
 * ever wired together later).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_issue_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_issue_lines', 'expected_return_date')) {
                $table->date('expected_return_date')->nullable()->after('value');
            }
            if (!Schema::hasColumn('stock_issue_lines', 'returned_at')) {
                $table->timestamp('returned_at')->nullable()->after('expected_return_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_issue_lines', function (Blueprint $table) {
            $table->dropColumn('returned_at');
            $table->dropColumn('expected_return_date');
        });
    }
};
