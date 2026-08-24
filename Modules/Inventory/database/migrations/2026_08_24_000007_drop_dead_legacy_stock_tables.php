<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Migrations\Migration;

/**
 * `stock` and `stock_movements` predate the current stock_transactions
 * ledger (created Feb 2025, before the ledger/v_stock_levels design existed)
 * and have zero direct code references anywhere in the app - confirmed via
 * grep across the whole codebase and both tables being empty in the live DB.
 *
 * `stock_movements` is fully clean (zero incoming FKs too) and is dropped
 * here. `stock` turned out to still have live foreign keys pointing at it
 * from product_instances.stock_id and raw_material_instances.stock_id -
 * both currently empty, but referenced by real code (ProductInstance model,
 * app/Http/Controllers/ProductController.php) that wasn't part of this
 * audit's scope. Dropping `stock` would mean cascading into that unrelated
 * feature, which goes beyond what was approved - left in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('stock_movements');
    }

    public function down(): void
    {
        // Intentionally not recreated - this was a dead, unreferenced
        // table; if something needs it back, restore from the original
        // 2025_02_25_225626_create_stock_movements_table.php migration.
    }
};
