<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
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
            'stock_transactions'       => DB::table('stock_transactions')->count(),
            'stock_entries'            => DB::table('stock_entries')->count(),
            'stock_entry_lines'        => DB::table('stock_entry_lines')->count(),
            'stock_adjustments'        => DB::table('stock_adjustments')->count(),
            'stock_transfers'          => DB::table('stock_transfers')->count(),
            'stock_transfer_lines'     => DB::table('stock_transfer_lines')->count(),
            'stock_issues'             => DB::table('stock_issues')->count(),
            'stock_issue_lines'        => DB::table('stock_issue_lines')->count(),
            'stock_returns'            => DB::table('stock_returns')->count(),
            'stock_return_lines'       => DB::table('stock_return_lines')->count(),
            'proc_goods_receipts'      => DB::table('proc_goods_receipts')->count(),
            'proc_goods_receipt_lines' => DB::table('proc_goods_receipt_lines')->count(),
            'product_variants'         => DB::table('product_variants')->where('stock_quantity', '!=', 0)->count(),
            'products'                 => DB::table('products')->where('product_stock_quantity', '!=', 0)->count(),
        ];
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
            DB::table('stock_entry_lines')->delete();
            DB::table('stock_entries')->delete();
            DB::table('stock_adjustments')->delete();
            DB::table('stock_transfer_lines')->delete();
            DB::table('stock_transfers')->delete();
            DB::table('stock_issue_lines')->delete();
            DB::table('stock_issues')->delete();
            DB::table('stock_return_lines')->delete();
            DB::table('stock_returns')->delete();
            DB::table('stock_transactions')->delete();

            // Not a real FK (plain unsignedBigInteger), but it now points at a
            // stock_entries row that no longer exists - clear it so nothing
            // downstream tries to resolve a ghost id.
            DB::table('proc_goods_receipts')->update(['stock_entry_id' => null]);
        }

        if ($mode === 'full') {
            DB::table('proc_goods_receipt_lines')->delete();
            DB::table('proc_goods_receipts')->delete();
            DB::table('proc_purchase_order_lines')->update(['received_qty' => 0]);

            PurchaseOrder::whereIn('status', ['partially_rcv', 'fully_rcv'])
                ->update(['status' => 'approved', 'updated_at' => now()]);
        }

        DB::table('product_variants')->update(['stock_quantity' => 0]);
        DB::table('products')->update(['product_stock_quantity' => 0]);
    }
}
