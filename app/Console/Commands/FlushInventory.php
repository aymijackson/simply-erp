<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Procurement\Models\PurchaseOrder;

/**
 * Resets stock data at one of three levels. Never touches Products, Variants,
 * Categories, Brands, Customers, Suppliers, or (outside "full" mode)
 * Purchase Orders / Goods Receipts - only stock movement data.
 *
 * php artisan inventory:flush --mode=ledger --dry-run
 * php artisan inventory:flush --mode=ledger --confirm="FLUSH INVENTORY" --force --by="you@company.com"
 */
class FlushInventory extends Command
{
    protected $signature = 'inventory:flush
        {--mode= : caches | ledger | full - see "php artisan inventory:flush --help"}
        {--dry-run : Show counts and exit without changing anything}
        {--confirm= : Must be exactly "FLUSH INVENTORY" to execute for real}
        {--force : Required in addition to --confirm when APP_ENV=production}
        {--by= : Name/email of whoever is running this, written to the log}';

    protected $description = 'Reset stock data. caches = zero the on-hand cache columns only (cosmetic, history untouched, will be overwritten by the next real stock movement). ledger = also permanently delete stock_transactions and every stock movement document (entries, adjustments, transfers, issues, returns). full = also permanently delete Goods Receipts and reset Purchase Order received quantities/status. Products, Variants, Purchase Orders (except in full mode) and all other master data are never touched.';

    private const MODES = ['caches', 'ledger', 'full'];

    public function handle(): int
    {
        $mode = $this->option('mode');

        if (!in_array($mode, self::MODES, true)) {
            $this->error('--mode is required and must be one of: ' . implode(', ', self::MODES));
            $this->line('Run "php artisan inventory:flush --help" for what each mode does.');
            return self::FAILURE;
        }

        $counts = $this->collectCounts();
        $this->printPlan($mode, $counts);

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->info('Dry run only - nothing was changed.');
            return self::SUCCESS;
        }

        if ($this->option('confirm') !== 'FLUSH INVENTORY') {
            $this->newLine();
            $this->error('Refusing to run. Re-add --confirm="FLUSH INVENTORY" (exact, case-sensitive) to execute for real.');
            return self::FAILURE;
        }

        if (app()->environment('production') && !$this->option('force')) {
            $this->newLine();
            $this->error('APP_ENV is production. Re-run with --force in addition to --confirm to proceed.');
            return self::FAILURE;
        }

        if (!$this->confirm('Have you taken a fresh database backup you can restore from if this goes wrong?', false)) {
            $this->warn('Aborted. Take a backup first, then re-run with the same flags.');
            return self::FAILURE;
        }

        if (!$this->confirm("Final check - about to run mode \"{$mode}\" for real. Continue?", false)) {
            $this->warn('Aborted.');
            return self::FAILURE;
        }

        DB::transaction(function () use ($mode) {
            $this->runMode($mode);
        });

        Log::warning('inventory:flush executed', [
            'mode'  => $mode,
            'by'    => $this->option('by') ?: 'unspecified',
            'at'    => now()->toDateTimeString(),
            'env'   => app()->environment(),
        ]);

        $this->newLine();
        $this->info("Done. Mode \"{$mode}\" completed and was logged.");
        return self::SUCCESS;
    }

    private function collectCounts(): array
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

    private function printPlan(string $mode, array $c): void
    {
        $this->newLine();
        $this->line("<fg=yellow;options=bold>inventory:flush - mode: {$mode}</>");
        $this->line('Environment: ' . app()->environment());
        $this->newLine();

        $this->line('Always: zero product_variants.stock_quantity ('.$c['product_variants'].' non-zero rows) and products.product_stock_quantity ('.$c['products'].' non-zero rows).');

        if ($mode === 'caches') {
            $this->newLine();
            $this->warn('caches mode only zeroes those two cache columns. It does NOT touch stock_transactions or any');
            $this->warn('movement document, so v_stock_levels/v_stock_age will keep showing the real, ledger-derived');
            $this->warn('numbers, and the very next real stock movement (entry, issue, transfer...) will recalculate the');
            $this->warn('cache straight back from the ledger. Use this only for a purely cosmetic, temporary reset.');
            return;
        }

        $this->newLine();
        $this->line('Will permanently DELETE:');
        $this->line("  stock_transactions ....... {$c['stock_transactions']} rows (the ledger itself)");
        $this->line("  stock_entries ............ {$c['stock_entries']} headers, {$c['stock_entry_lines']} lines");
        $this->line("  stock_adjustments ........ {$c['stock_adjustments']} rows");
        $this->line("  stock_transfers ........... {$c['stock_transfers']} headers, {$c['stock_transfer_lines']} lines");
        $this->line("  stock_issues .............. {$c['stock_issues']} headers, {$c['stock_issue_lines']} lines");
        $this->line("  stock_returns ............. {$c['stock_returns']} headers, {$c['stock_return_lines']} lines");
        $this->line('Products and Variants are never touched. Purchase Orders and Goods Receipts are left alone too');
        $this->line('(unless full mode, below) - they will be left pointing at a stock entry that no longer exists');
        $this->line('(harmless, not a real FK), but PO received-quantity totals and GRN "posted" status will visually');
        $this->line('disagree with the now-empty ledger.');

        if ($mode === 'full') {
            $this->newLine();
            $this->line('full mode additionally DELETES:');
            $this->line("  proc_goods_receipts ....... {$c['proc_goods_receipts']} headers, {$c['proc_goods_receipt_lines']} lines");
            $this->line('and RESETS proc_purchase_order_lines.received_qty to 0, reverting any Purchase Order currently');
            $this->line('marked partially/fully received back to "approved" - matching how the app treats a PO with');
            $this->line('nothing received yet. Purchase Orders themselves are not deleted.');
        }
    }

    private function runMode(string $mode): void
    {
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
