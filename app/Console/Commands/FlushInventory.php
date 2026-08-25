<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Inventory\Services\InventoryFlushService;

/**
 * Resets stock data at one of three levels. Never touches Products, Variants,
 * Categories, Brands, Customers, Suppliers, or (outside "full" mode)
 * Purchase Orders / Goods Receipts - only stock movement data.
 *
 * Same underlying logic as the "Flush Inventory Data" admin page
 * (Modules\Inventory\Http\Controllers\InventoryFlushController) - both call
 * into InventoryFlushService so the table list can't drift between the two.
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

    public function handle(InventoryFlushService $service): int
    {
        $mode = $this->option('mode');

        if (!in_array($mode, InventoryFlushService::MODES, true)) {
            $this->error('--mode is required and must be one of: ' . implode(', ', InventoryFlushService::MODES));
            $this->line('Run "php artisan inventory:flush --help" for what each mode does.');
            return self::FAILURE;
        }

        $this->printPlan($service, $mode);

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

        DB::transaction(function () use ($service, $mode) {
            $service->run($mode);
        });

        Log::warning('inventory:flush executed', [
            'mode'   => $mode,
            'by'     => $this->option('by') ?: 'unspecified',
            'at'     => now()->toDateTimeString(),
            'env'    => app()->environment(),
            'source' => 'console',
        ]);

        $this->newLine();
        $this->info("Done. Mode \"{$mode}\" completed and was logged.");
        return self::SUCCESS;
    }

    private function printPlan(InventoryFlushService $service, string $mode): void
    {
        $plan = $service->plan($mode);

        $this->newLine();
        $this->line("<fg=yellow;options=bold>inventory:flush - mode: {$mode}</>");
        $this->line('Environment: ' . app()->environment());
        $this->newLine();
        $this->line(InventoryFlushService::MODE_DESCRIPTIONS[$mode]);
        $this->newLine();

        foreach ($plan['always'] as $row) {
            $this->line("Always: {$row['label']} - {$row['count']} rows");
        }

        if (empty($plan['deletes'])) {
            return;
        }

        $this->newLine();
        $this->line('Will permanently DELETE:');
        foreach ($plan['deletes'] as $row) {
            $this->line("  {$row['table']} .... {$row['count']} rows ({$row['label']})");
        }
    }
}
