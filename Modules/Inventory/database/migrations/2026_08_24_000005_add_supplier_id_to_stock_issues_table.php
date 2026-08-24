<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * StockIssue's $fillable and supplier() relation have always referenced
 * supplier_id (used by the 'supp_return' issue_type), but the column never
 * existed on stock_issues - so it was silently dropped on every create/update
 * and the relation always returned null.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_issues', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_issues', 'supplier_id')) {
                $table->foreignId('supplier_id')->nullable()->after('reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_issues', function (Blueprint $table) {
            if (Schema::hasColumn('stock_issues', 'supplier_id')) {
                $table->dropColumn('supplier_id');
            }
        });
    }
};
