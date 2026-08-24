<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * stock_transactions.tx_type is really enum('ENTRY','ISSUE','ADJUST',
 * 'TRANSFER_IN','TRANSFER_OUT','RETURN_IN') - but v_stock_levels and
 * v_stock_layers were written against a different, never-implemented set of
 * values ('ADJUST_POS'/'ADJUST_NEG'), and neither included 'RETURN_IN' in
 * v_stock_levels at all. Since MySQL doesn't validate that a view's CASE/WHERE
 * literals correspond to real enum values, this silently fell through to
 * ELSE 0 for every RETURN_IN and ADJUST row ever written - both of which are
 * actively used (RETURN_IN by StockService::postEntry() for customer
 * returns), meaning "current stock" was undercounting reality with no error
 * anywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ADJUST is the only stock-adjustment tx_type the schema has (there's
        // no separate ADJUST_POS/ADJUST_NEG) and qty was UNSIGNED, so there
        // was no way to represent a downward adjustment (shrinkage/damage/
        // count correction) at all. Widen it to SIGNED so a single ADJUST
        // transaction can carry a positive or negative delta directly; every
        // other tx_type still only ever writes positive qty, unaffected.
        DB::statement('ALTER TABLE stock_transactions MODIFY qty DECIMAL(18,4) NOT NULL');

        DB::statement(<<<SQL
        CREATE OR REPLACE VIEW v_stock_levels AS
        SELECT
            product_variant_id,
            location_store_id,
            SUM(
                CASE
                    WHEN tx_type IN ('ENTRY','TRANSFER_IN','RETURN_IN') THEN qty
                    WHEN tx_type IN ('ISSUE','TRANSFER_OUT')            THEN -qty
                    WHEN tx_type = 'ADJUST'                             THEN qty
                    ELSE 0
                END
            )                       AS qty_on_hand,
            SUM(
                CASE
                    WHEN unit_cost IS NULL THEN 0
                    WHEN tx_type IN ('ENTRY','TRANSFER_IN','RETURN_IN') THEN qty * unit_cost
                    WHEN tx_type IN ('ISSUE','TRANSFER_OUT')            THEN -qty * unit_cost
                    WHEN tx_type = 'ADJUST'                             THEN qty * unit_cost
                    ELSE 0
                END
            )                       AS value_on_hand
        FROM stock_transactions
        GROUP BY product_variant_id, location_store_id;
        SQL);

        DB::statement(<<<SQL
        CREATE OR REPLACE VIEW v_stock_layers AS
        SELECT  id,
                product_variant_id,
                location_store_id,
                qty                 AS layer_qty,
                unit_cost,
                created_at
        FROM    stock_transactions
        WHERE   tx_type IN ('ENTRY','TRANSFER_IN','RETURN_IN');
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<SQL
        CREATE OR REPLACE VIEW v_stock_levels AS
        SELECT
            product_variant_id,
            location_store_id,
            SUM(
                CASE
                    WHEN tx_type IN ('ENTRY','TRANSFER_IN','ADJUST_POS')  THEN qty
                    WHEN tx_type IN ('ISSUE','TRANSFER_OUT','ADJUST_NEG') THEN -qty
                    ELSE 0
                END
            )                       AS qty_on_hand,
            SUM(
                CASE
                    WHEN unit_cost IS NULL THEN 0
                    WHEN tx_type IN ('ENTRY','TRANSFER_IN','ADJUST_POS')  THEN qty * unit_cost
                    WHEN tx_type IN ('ISSUE','TRANSFER_OUT','ADJUST_NEG') THEN -qty * unit_cost
                    ELSE 0
                END
            )                       AS value_on_hand
        FROM stock_transactions
        GROUP BY product_variant_id, location_store_id;
        SQL);

        DB::statement(<<<SQL
        CREATE OR REPLACE VIEW v_stock_layers AS
        SELECT  id,
                product_variant_id,
                location_store_id,
                qty                 AS layer_qty,
                unit_cost,
                created_at
        FROM    stock_transactions
        WHERE   tx_type IN ('ENTRY','TRANSFER_IN','RETURN_IN','ADJUST_POS');
        SQL);
    }
};
