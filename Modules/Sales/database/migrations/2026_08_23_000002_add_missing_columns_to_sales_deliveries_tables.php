<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_deliveries', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_deliveries', 'ship_date')) {
                $table->date('ship_date')->nullable()->after('location_store_id');
            }
        });

        Schema::table('sales_delivery_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_delivery_lines', 'sales_order_line_id')) {
                $table->foreignId('sales_order_line_id')->nullable()->after('sales_delivery_id');
            }
            if (!Schema::hasColumn('sales_delivery_lines', 'location_store_id')) {
                $table->foreignId('location_store_id')->nullable()->after('product_variant_id');
            }
            if (!Schema::hasColumn('sales_delivery_lines', 'qty_to_deliver')) {
                $table->decimal('qty_to_deliver', 15, 4)->default(0)->after('location_store_id');
            }
            if (!Schema::hasColumn('sales_delivery_lines', 'qty_delivered_actual')) {
                $table->decimal('qty_delivered_actual', 15, 4)->default(0)->after('qty_to_deliver');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_delivery_lines', function (Blueprint $table) {
            foreach (['sales_order_line_id', 'location_store_id', 'qty_to_deliver', 'qty_delivered_actual'] as $col) {
                if (Schema::hasColumn('sales_delivery_lines', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('sales_deliveries', function (Blueprint $table) {
            if (Schema::hasColumn('sales_deliveries', 'ship_date')) {
                $table->dropColumn('ship_date');
            }
        });
    }
};
