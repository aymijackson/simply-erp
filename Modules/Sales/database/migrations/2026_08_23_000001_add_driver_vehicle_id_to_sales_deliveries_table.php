<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_deliveries', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_deliveries', 'driver_id')) {
                $table->foreignId('driver_id')->nullable()->after('customer_id');
            }
            if (!Schema::hasColumn('sales_deliveries', 'vehicle_id')) {
                $table->foreignId('vehicle_id')->nullable()->after('driver_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_deliveries', function (Blueprint $table) {
            if (Schema::hasColumn('sales_deliveries', 'driver_id')) {
                $table->dropColumn('driver_id');
            }
            if (Schema::hasColumn('sales_deliveries', 'vehicle_id')) {
                $table->dropColumn('vehicle_id');
            }
        });
    }
};
