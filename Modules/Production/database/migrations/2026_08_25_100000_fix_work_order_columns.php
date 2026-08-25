<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two real gaps found auditing the Production module:
 *
 * 1. work_orders had no store_id at all, despite Work Order completion
 *    needing to know where raw materials come from and finished goods go
 *    to (the only store-scoped thing production ever did was via a
 *    separately-linked BOM Stock Issue - a totally different, disconnected
 *    path from the actual Work Order release/start/complete/close
 *    lifecycle, which never touched physical stock at all).
 *
 * 2. WorkOrderService::release() has always tried to insert
 *    work_order_steps.routing_step_id, which never existed on the live
 *    table - every release() call throws "Unknown column" and Work
 *    Orders could never actually be released. Adding the column (rather
 *    than just removing the reference) also fixes
 *    WorkOrderController::routingStepsDatatable(), which already has
 *    Schema::hasColumn('work_order_steps','routing_step_id') detection
 *    logic waiting for this column to exist - it was always falling
 *    into the "column missing" fallback for the same reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('work_orders', 'store_id')) {
                $table->foreignId('store_id')->nullable()->after('routing_id')
                    ->constrained('location_stores')->nullOnDelete();
            }
        });

        Schema::table('work_order_steps', function (Blueprint $table) {
            if (!Schema::hasColumn('work_order_steps', 'routing_step_id')) {
                $table->foreignId('routing_step_id')->nullable()->after('work_order_id')
                    ->constrained('routing_steps')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_order_steps', function (Blueprint $table) {
            if (Schema::hasColumn('work_order_steps', 'routing_step_id')) {
                $table->dropConstrainedForeignId('routing_step_id');
            }
        });

        Schema::table('work_orders', function (Blueprint $table) {
            if (Schema::hasColumn('work_orders', 'store_id')) {
                $table->dropConstrainedForeignId('store_id');
            }
        });
    }
};
