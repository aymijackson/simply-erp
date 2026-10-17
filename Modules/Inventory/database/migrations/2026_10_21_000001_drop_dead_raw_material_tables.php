<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Two separate, never-finished "raw material" catalogs existed alongside
 * each other and alongside the real one: Modules\Inventory\Models\RawMaterial
 * (table `raw_materials`) had an empty $fillable (couldn't save anything)
 * and the controller code referencing it queried columns that don't exist
 * on the live table at all; every route reaching it pointed at methods that
 * don't exist on the routed class either (confirmed via reflection - a
 * fatal error if ever hit). Modules\Production\Models\RawMaterial (table
 * `production_raw_materials`) had working CRUD in isolation but was never
 * referenced by BomItem/WorkOrderMaterial, which use product_variant_id
 * (Modules\Inventory\Models\Product\ProductVariant) for real material
 * tracking - confirmed robust: product_variants.item_type already
 * distinguishes raw/wip/fg/tool/service, with real stock via
 * stock_transactions/v_stock_levels, already wired into Production.
 *
 * `item_categories` (used only by the broken raw_materials code above, via
 * an item_type enum of its own - a second, disconnected categorization
 * axis from the real Product\Category used by Product/ProductVariant) and
 * the raw_materials child tables (raw_material_attributes/_instances/
 * _price_records - zero code references anywhere, zero rows) go with it.
 *
 * All confirmed via grep across the whole app, live schema inspection, and
 * PHP reflection (method_exists) - not just absence of obvious callers.
 * Single rows of placeholder/test data existed in both raw_materials
 * tables (none in the others, all 0 rows); none referenced from anywhere
 * live.
 *
 * `raw_materials` turned out to be the root of a deeper never-finished
 * scaffold (raw_material_attributes/_attribute_values/_instances/_lots/
 * _price_records/_uom_conversions) - same zero-code-reference, zero-row
 * story throughout, dropped here too in FK-safe order. `raw_material_
 * instances.stock_id` was one of the two blockers noted in
 * 2026_08_24_000007_drop_dead_legacy_stock_tables.php for why the `stock`
 * table itself couldn't be dropped yet; the other blocker
 * (product_instances.stock_id, from code that's still live) remains, so
 * `stock` is still left in place here too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('raw_material_instances');
        Schema::dropIfExists('raw_material_lots');
        Schema::dropIfExists('raw_material_attribute_values');
        Schema::dropIfExists('raw_material_attributes');
        Schema::dropIfExists('raw_material_price_records');
        Schema::dropIfExists('raw_material_uom_conversions');
        Schema::dropIfExists('raw_materials');
        Schema::dropIfExists('item_categories');
        Schema::dropIfExists('production_raw_materials');
    }

    public function down(): void
    {
        // Intentionally not recreated - these were dead, unreferenced (or
        // confirmed-broken) tables. If something needs one back, restore
        // from its original create migration.
    }
};
