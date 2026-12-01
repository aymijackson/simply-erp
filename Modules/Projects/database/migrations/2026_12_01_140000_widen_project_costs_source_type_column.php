<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * project_costs.source_type is a live ENUM('manual','purchase_order',
 * 'goods_receipt','supplier_bill','expense','journal_entry','timesheet')
 * with no migration in this repo that ever created it that way - the
 * original create_project_costs_table migration declares it as a plain
 * nullable string, so this enum was added directly against the live DB
 * outside of any migration file and was never kept in sync with new
 * features. Real app code already writes 'work_order' (WorkOrderService),
 * 'stock_issue' (StockIssueService), 'site_visit' (ProjectSiteVisitController)
 * and 'supplier_bill_line' (SupplierBillsController) - none of which are
 * in the enum - so those inserts fail with a truncation error the moment
 * they run (reported live: logging a Site Visit cost). Converts the
 * column back to a plain string, matching the original migration's intent,
 * so a future new source_type never needs its own schema migration again.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE project_costs MODIFY source_type VARCHAR(50) NOT NULL DEFAULT 'manual'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE project_costs MODIFY source_type ENUM('manual','purchase_order','goods_receipt','supplier_bill','expense','journal_entry','timesheet') NOT NULL DEFAULT 'manual'");
    }
};
