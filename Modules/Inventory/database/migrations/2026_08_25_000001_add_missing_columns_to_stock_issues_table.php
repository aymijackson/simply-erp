<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * StockIssueController::store()/approve() have always tried to set
 * issue_date/approved_by/approved_at, and the model's $fillable didn't even
 * list the latter two - none of the three columns existed on stock_issues,
 * so they were silently dropped on every save (issue_date isn't fillable
 * either, so no SQL error - just quietly lost) and Approve has never
 * actually recorded who approved an issue or when.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_issues', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_issues', 'issue_date')) {
                $table->date('issue_date')->nullable()->after('reason');
            }
            if (!Schema::hasColumn('stock_issues', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('requested_by')
                    ->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_issues', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_issues', function (Blueprint $table) {
            if (Schema::hasColumn('stock_issues', 'approved_at')) {
                $table->dropColumn('approved_at');
            }
            if (Schema::hasColumn('stock_issues', 'approved_by')) {
                $table->dropConstrainedForeignId('approved_by');
            }
            if (Schema::hasColumn('stock_issues', 'issue_date')) {
                $table->dropColumn('issue_date');
            }
        });
    }
};
