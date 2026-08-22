<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('sales_delivery_lines', 'qty_delivered')) {
            DB::statement('ALTER TABLE sales_delivery_lines MODIFY qty_delivered DECIMAL(18,4) NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        // Intentionally not reverted: this legacy column is unused by the
        // application; reverting to no-default would just reintroduce the bug.
    }
};
