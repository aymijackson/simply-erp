<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('sales_deliveries', 'delivered_at')) {
            DB::statement('ALTER TABLE sales_deliveries MODIFY delivered_at DATETIME NULL');
        }
        if (Schema::hasColumn('sales_deliveries', 'location_store_id')) {
            DB::statement('ALTER TABLE sales_deliveries MODIFY location_store_id BIGINT UNSIGNED NULL');
        }
    }

    public function down(): void
    {
        // Intentionally not reverted: reverting to NOT NULL would break existing
        // draft deliveries that rely on these being nullable.
    }
};
