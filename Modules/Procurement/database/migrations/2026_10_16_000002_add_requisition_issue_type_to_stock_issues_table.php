<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * stock_issues.issue_type is a live MySQL ENUM that was expanded over time
 * directly on the database (normal, supp_return, bom, sales, scrap,
 * transfer) without ever being captured in a tracked migration - the same
 * kind of schema drift seen before on project_tasks.status. Internal
 * requisition fulfillment needs one more value, 'requisition', so this
 * forces the full known set via a raw MODIFY COLUMN (safe no-op if the
 * column already matches) rather than guessing at an ALTER that assumes
 * the untracked baseline.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('stock_issues') || !Schema::hasColumn('stock_issues', 'issue_type')) {
            return;
        }

        DB::statement("ALTER TABLE `stock_issues` MODIFY COLUMN `issue_type` ENUM('normal','supp_return','bom','sales','scrap','transfer','requisition') NOT NULL DEFAULT 'normal'");
    }

    public function down(): void
    {
        if (!Schema::hasTable('stock_issues') || !Schema::hasColumn('stock_issues', 'issue_type')) {
            return;
        }

        DB::statement("ALTER TABLE `stock_issues` MODIFY COLUMN `issue_type` ENUM('normal','supp_return','bom','sales','scrap','transfer') NOT NULL DEFAULT 'normal'");
    }
};
