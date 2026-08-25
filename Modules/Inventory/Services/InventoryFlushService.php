<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Procurement\Models\PurchaseOrder;

/**
 * Single source of truth for the "reset stock data" tool, shared by the
 * inventory:flush console command and the Flush Inventory admin page, so
 * the two never drift apart on which tables are involved.
 */
class InventoryFlushService
{
    public const MODES = ['caches', 'ledger', 'full'];

    public const MODE_LABELS = [
        'caches' => 'Reset on-hand caches only',
        'ledger' => 'Wipe all stock activity',
        'full'   => 'Full reset including receiving docs',
    ];

    public const MODE_DESCRIPTIONS = [
        'caches' => 'Zeroes the on-hand cache columns only. Cosmetic and temporary: stock_transactions is untouched, so v_stock_levels / the Aging report still show the real numbers, and the next real stock movement (entry, issue, transfer...) recalculates the cache straight back. Rarely useful on its own.',
        'ledger' => 'Deletes stock_transactions (the ledger) and every movement document: Stock Entries, Adjustments, Transfers, Issues, Returns. Products, Variants, Purchase Orders, and Goods Receipts are left alone - Goods Receipts will still say "posted" but the ledger entry they posted no longer exists.',
        'full'   => 'Everything in "Wipe all stock activity", plus Goods Receipts are deleted and Purchase Order received quantities/status are reset back to "approved". Purchase Orders themselves are never deleted.',
    ];

    public function counts(): array
    {
        return [
            'stock_transactions'       => $this->countIfExists('stock_transactions'),
            'stock_entries'            => $this->countIfExists('stock_entries'),
            'stock_entry_lines'        => $this->countIfExists('stock_entry_lines'),
            'stock_adjustments'        => $this->countIfExists('stock_adjustments'),
            'stock_transfers'          => $this->countIfExists('stock_transfers'),
            'stock_transfer_lines'     => $this->countIfExists('stock_transfer_lines'),
            'stock_issues'             => $this->countIfExists('stock_issues'),
            'stock_issue_lines'        => $this->countIfExists('stock_issue_lines'),
            'stock_returns'            => $this->countIfExists('stock_returns'),
            'stock_return_lines'       => $this->countIfExists('stock_return_lines'),
            'proc_goods_receipts'      => $this->countIfExists('proc_goods_receipts'),
            'proc_goods_receipt_lines' => $this->countIfExists('proc_goods_receipt_lines'),
            'product_variants'         => $this->countIfExists('product_variants', fn ($q) => $q->where('stock_quantity', '!=', 0)),
            'products'                 => $this->countIfExists('products', fn ($q) => $q->where('product_stock_quantity', '!=', 0)),
        ];
    }

    /**
     * Some of these tables come from migrations that may not have run yet
     * on a given environment (schema drift between local/prod has bitten
     * this app before) - the preview should degrade to "0, table missing"
     * rather than 500 the whole page.
     */
    private function countIfExists(string $table, ?\Closure $scope = null): int|string
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
            return 'table missing';
        }

        $query = DB::table($table);
        if ($scope) {
            $scope($query);
        }

        return $query->count();
    }

    /**
     * Structured breakdown of what a mode will do, for rendering in either
     * the console command or the admin page. Each row is
     * [table, label, count] ; count is null for rows that aren't a delete
     * (e.g. the "always" cache reset).
     */
    public function plan(string $mode): array
    {
        $c = $this->counts();

        $always = [
            ['table' => 'product_variants.stock_quantity', 'label' => 'Non-zero variant stock caches to zero', 'count' => $c['product_variants']],
            ['table' => 'products.product_stock_quantity', 'label' => 'Non-zero product stock caches to zero', 'count' => $c['products']],
        ];

        if ($mode === 'caches') {
            return ['always' => $always, 'deletes' => []];
        }

        $deletes = [
            ['table' => 'stock_transactions', 'label' => 'Ledger rows', 'count' => $c['stock_transactions']],
            ['table' => 'stock_entries', 'label' => 'Stock Entry headers', 'count' => $c['stock_entries']],
            ['table' => 'stock_entry_lines', 'label' => 'Stock Entry lines', 'count' => $c['stock_entry_lines']],
            ['table' => 'stock_adjustments', 'label' => 'Stock Adjustments', 'count' => $c['stock_adjustments']],
            ['table' => 'stock_transfers', 'label' => 'Stock Transfer headers', 'count' => $c['stock_transfers']],
            ['table' => 'stock_transfer_lines', 'label' => 'Stock Transfer lines', 'count' => $c['stock_transfer_lines']],
            ['table' => 'stock_issues', 'label' => 'Stock Issue headers', 'count' => $c['stock_issues']],
            ['table' => 'stock_issue_lines', 'label' => 'Stock Issue lines', 'count' => $c['stock_issue_lines']],
            ['table' => 'stock_returns', 'label' => 'Stock Return headers', 'count' => $c['stock_returns']],
            ['table' => 'stock_return_lines', 'label' => 'Stock Return lines', 'count' => $c['stock_return_lines']],
        ];

        if ($mode === 'full') {
            $deletes[] = ['table' => 'proc_goods_receipts', 'label' => 'Goods Receipt headers', 'count' => $c['proc_goods_receipts']];
            $deletes[] = ['table' => 'proc_goods_receipt_lines', 'label' => 'Goods Receipt lines', 'count' => $c['proc_goods_receipt_lines']];
        }

        return ['always' => $always, 'deletes' => $deletes];
    }

    public function run(string $mode): void
    {
        if (!in_array($mode, self::MODES, true)) {
            throw new \InvalidArgumentException("Unknown flush mode: {$mode}");
        }

        if ($mode === 'ledger' || $mode === 'full') {
            $this->deleteIfExists('stock_entry_lines');
            $this->deleteIfExists('stock_entries');
            $this->deleteIfExists('stock_adjustments');
            $this->deleteIfExists('stock_transfer_lines');
            $this->deleteIfExists('stock_transfers');
            $this->deleteIfExists('stock_issue_lines');
            $this->deleteIfExists('stock_issues');
            $this->deleteIfExists('stock_return_lines');
            $this->deleteIfExists('stock_returns');
            $this->deleteIfExists('stock_transactions');

            // Not a real FK (plain unsignedBigInteger), but it now points at a
            // stock_entries row that no longer exists - clear it so nothing
            // downstream tries to resolve a ghost id.
            if (\Illuminate\Support\Facades\Schema::hasTable('proc_goods_receipts')) {
                DB::table('proc_goods_receipts')->update(['stock_entry_id' => null]);
            }
        }

        if ($mode === 'full') {
            $this->deleteIfExists('proc_goods_receipt_lines');
            $this->deleteIfExists('proc_goods_receipts');

            if (\Illuminate\Support\Facades\Schema::hasTable('proc_purchase_order_lines')) {
                DB::table('proc_purchase_order_lines')->update(['received_qty' => 0]);
            }

            PurchaseOrder::whereIn('status', ['partially_rcv', 'fully_rcv'])
                ->update(['status' => 'approved', 'updated_at' => now()]);
        }

        DB::table('product_variants')->update(['stock_quantity' => 0]);
        DB::table('products')->update(['product_stock_quantity' => 0]);
    }

    /**
     * Skips a table that doesn't exist rather than fatal - a schema-drift
     * environment (this app has had that bite it before) has nothing in
     * that table to delete anyway.
     */
    private function deleteIfExists(string $table): void
    {
        if (\Illuminate\Support\Facades\Schema::hasTable($table)) {
            DB::table($table)->delete();
        }
    }
}
