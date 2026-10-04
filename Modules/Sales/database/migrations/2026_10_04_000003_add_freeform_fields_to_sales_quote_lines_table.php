<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quote lines were strictly Inventory-variant-bound (product_variant_id
 * NOT NULL) - a line could never represent a billable service with no SKU
 * (e.g. "Repainting of kitchen back door"). Relaxes that and adds the
 * columns a freeform/service line needs: uom, an optional link to a
 * sales_quote_catalog_items row it was populated from, an optional section
 * grouping, and an optional per-line image.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_quote_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_quote_lines', 'uom')) {
                $table->string('uom', 20)->nullable()->after('description');
            }
            if (!Schema::hasColumn('sales_quote_lines', 'section_id')) {
                $table->foreignId('section_id')->nullable()->after('sales_quote_id')
                    ->constrained('sales_quote_sections')->nullOnDelete();
            }
            if (!Schema::hasColumn('sales_quote_lines', 'catalog_item_id')) {
                $table->foreignId('catalog_item_id')->nullable()->after('product_variant_id')
                    ->constrained('sales_quote_catalog_items')->nullOnDelete();
            }
            if (!Schema::hasColumn('sales_quote_lines', 'image_path')) {
                $table->string('image_path')->nullable()->after('line_total');
            }
        });

        // product_variant_id must become nullable for a freeform line to exist at all.
        // Avoided Schema::change() (needs doctrine/dbal, not installed here): drop the
        // existing cascade-delete FK, widen the column via raw SQL, then re-add the FK
        // as nullOnDelete (cascade no longer makes sense once the column can be null).
        $fk = $this->findForeignKeyName('sales_quote_lines', 'product_variant_id');
        if ($fk) {
            Schema::table('sales_quote_lines', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        DB::statement('ALTER TABLE sales_quote_lines MODIFY product_variant_id BIGINT UNSIGNED NULL');

        Schema::table('sales_quote_lines', function (Blueprint $table) {
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_quote_lines', function (Blueprint $table) {
            if (Schema::hasColumn('sales_quote_lines', 'image_path')) {
                $table->dropColumn('image_path');
            }
            if (Schema::hasColumn('sales_quote_lines', 'catalog_item_id')) {
                $table->dropConstrainedForeignId('catalog_item_id');
            }
            if (Schema::hasColumn('sales_quote_lines', 'section_id')) {
                $table->dropConstrainedForeignId('section_id');
            }
            if (Schema::hasColumn('sales_quote_lines', 'uom')) {
                $table->dropColumn('uom');
            }
        });
    }

    private function findForeignKeyName(string $table, string $column): ?string
    {
        $dbName = DB::getDatabaseName();
        $row = DB::selectOne(
            "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL",
            [$dbName, $table, $column]
        );

        return $row->CONSTRAINT_NAME ?? null;
    }
};
