<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * The original v_stock_age summed raw (unsigned) qty grouped by
 * (variant, store, bucket, individual tx_date), with no direction at all -
 * so an ISSUE/TRANSFER_OUT row was added as if it were incoming stock
 * instead of depleting it, and grouping by raw tx_date fragmented a single
 * variant's on-hand balance across one row per transaction date rather than
 * reflecting what's actually still on hand and how old it is.
 *
 * Rebuilt as genuine FIFO-layer depletion: each incoming transaction is a
 * "layer" with its own received date and cost; a running cumulative-in
 * total (window function) minus total qty consumed since tells us how much
 * of that specific layer is still on hand right now, valued at what it
 * actually cost when received (distinct from - and a useful complement to -
 * the weighted-average cost used for issue/transfer costing elsewhere).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<SQL
        CREATE OR REPLACE VIEW v_stock_age AS
        WITH layers AS (
            SELECT
                id, product_variant_id, location_store_id, qty AS layer_qty, unit_cost, tx_date,
                SUM(qty) OVER (
                    PARTITION BY product_variant_id, location_store_id
                    ORDER BY tx_date, created_at, id
                    ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                ) AS running_in
            FROM stock_transactions
            WHERE tx_type IN ('ENTRY','TRANSFER_IN','RETURN_IN')
               OR (tx_type = 'ADJUST' AND qty > 0)
        ),
        outs AS (
            SELECT
                product_variant_id, location_store_id,
                SUM(CASE
                    WHEN tx_type IN ('ISSUE','TRANSFER_OUT') THEN qty
                    WHEN tx_type = 'ADJUST' AND qty < 0 THEN -qty
                    ELSE 0
                END) AS total_out
            FROM stock_transactions
            GROUP BY product_variant_id, location_store_id
        ),
        remaining AS (
            SELECT
                l.product_variant_id,
                l.location_store_id,
                l.tx_date,
                GREATEST(0, LEAST(l.layer_qty, l.running_in - COALESCE(o.total_out, 0))) AS qty_remaining,
                l.unit_cost
            FROM layers l
            LEFT JOIN outs o
                ON o.product_variant_id = l.product_variant_id
               AND o.location_store_id = l.location_store_id
        )
        SELECT
            product_variant_id,
            location_store_id,
            DATEDIFF(CURDATE(), tx_date) AS age_days,
            CASE
                WHEN DATEDIFF(CURDATE(), tx_date) BETWEEN 0 AND 30 THEN '0-30'
                WHEN DATEDIFF(CURDATE(), tx_date) BETWEEN 31 AND 60 THEN '31-60'
                WHEN DATEDIFF(CURDATE(), tx_date) BETWEEN 61 AND 90 THEN '61-90'
                WHEN DATEDIFF(CURDATE(), tx_date) BETWEEN 91 AND 180 THEN '91-180'
                ELSE '180+'
            END AS age_bucket,
            qty_remaining AS qty,
            qty_remaining * COALESCE(unit_cost, 0) AS value
        FROM remaining
        WHERE qty_remaining > 0;
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<SQL
        CREATE OR REPLACE VIEW v_stock_age AS
        SELECT   t.product_variant_id, t.location_store_id,
        DATEDIFF(CURDATE(), t.tx_date)          AS age_days,
        CASE
            WHEN DATEDIFF(CURDATE(), t.tx_date)  BETWEEN 0  AND 30  THEN '0-30'
            WHEN DATEDIFF(CURDATE(), t.tx_date)  BETWEEN 31 AND 60  THEN '31-60'
            WHEN DATEDIFF(CURDATE(), t.tx_date)  BETWEEN 61 AND 90  THEN '61-90'
            ELSE '91+'
        END
        AS age_bucket,
        SUM(t.qty)                                 AS qty,
        SUM(t.qty * t.unit_cost)                   AS value
        FROM   stock_transactions t
        GROUP  BY t.product_variant_id, t.location_store_id, age_bucket, tx_date
        HAVING qty <> 0
        SQL);
    }
};
