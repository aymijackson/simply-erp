<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('sales_invoices', 'status')) {
            DB::statement("ALTER TABLE sales_invoices MODIFY status ENUM('draft','posted','paid','void','cancelled') DEFAULT 'draft'");
        }

        if (Schema::hasColumn('sales_invoice_lines', 'qty')) {
            DB::statement('ALTER TABLE sales_invoice_lines MODIFY qty DECIMAL(18,4) NOT NULL DEFAULT 0');
        }
        if (Schema::hasColumn('sales_invoice_lines', 'product_variant_id')) {
            DB::statement('ALTER TABLE sales_invoice_lines MODIFY product_variant_id BIGINT UNSIGNED NULL');
        }
    }

    public function down(): void
    {
        // Intentionally not reverted: these relax constraints to match the
        // application's actual write patterns; reverting would reintroduce bugs.
    }
};
