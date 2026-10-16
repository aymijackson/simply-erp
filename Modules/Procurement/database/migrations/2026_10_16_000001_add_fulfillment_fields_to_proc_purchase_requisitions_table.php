<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase Requisitions have always been step 1 of EXTERNAL buying only
 * (requisition -> RFQ -> supplier quotation -> PO). This adds a
 * fulfillment_type so a requisition can instead be satisfied directly from
 * existing Inventory stock (fulfillment_type = from_stock), with
 * from_store_id naming the source store and stock_issue_id linking to the
 * Stock Issue created to actually move the stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proc_purchase_requisitions', function (Blueprint $table) {
            if (!Schema::hasColumn('proc_purchase_requisitions', 'fulfillment_type')) {
                $table->string('fulfillment_type', 20)->default('from_supplier')->after('department_id');
            }
            if (!Schema::hasColumn('proc_purchase_requisitions', 'from_store_id')) {
                $table->foreignId('from_store_id')->nullable()->after('fulfillment_type')
                    ->constrained('location_stores')->nullOnDelete();
            }
            if (!Schema::hasColumn('proc_purchase_requisitions', 'stock_issue_id')) {
                $table->foreignId('stock_issue_id')->nullable()->after('from_store_id')
                    ->constrained('stock_issues')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('proc_purchase_requisitions', function (Blueprint $table) {
            if (Schema::hasColumn('proc_purchase_requisitions', 'stock_issue_id')) {
                $table->dropConstrainedForeignId('stock_issue_id');
            }
            if (Schema::hasColumn('proc_purchase_requisitions', 'from_store_id')) {
                $table->dropConstrainedForeignId('from_store_id');
            }
            if (Schema::hasColumn('proc_purchase_requisitions', 'fulfillment_type')) {
                $table->dropColumn('fulfillment_type');
            }
        });
    }
};
