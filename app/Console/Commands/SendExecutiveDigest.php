<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Models\User;
use App\Services\EventNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Inventory\Models\Product\ProductVariant;

/**
 * Weekly email summary for anyone who can see the CEO/CFO/COO dashboards -
 * those all require logging in to check, so this is the "didn't have to
 * open the ERP to know what needs attention" counterpart. Deliberately
 * narrower than the full dashboards: a handful of high-signal counts
 * (confirmed correct against the current schema - see
 * CeoDashboardController/CooDashboardController's dead-legacy-table fix
 * earlier), not a wall of numbers nobody reads.
 *
 * Does NOT include a cash/bank balance figure - CfoDashboardController's
 * getCashBalance() only ever returns 0 (it looks for a current_balance or
 * balance column on finance_bank_accounts; neither exists, only
 * opening_balance) - shipping a confidently-wrong number in an executive
 * email is worse than leaving it out until that's fixed separately.
 *
 * php artisan digest:executive
 * php artisan digest:executive --dry-run
 */
class SendExecutiveDigest extends Command
{
    protected $signature = 'digest:executive {--dry-run : List recipients and their numbers without sending anything}';

    protected $description = 'Email a weekly operational summary to everyone who can see the CEO/CFO/COO dashboards.';

    private const DASHBOARD_PERMISSIONS = [
        'core.dashboard.ceo.view',
        'core.dashboard.cfo.view',
        'core.dashboard.coo.view',
    ];

    public function handle(): int
    {
        $recipients = User::permission(self::DASHBOARD_PERMISSIONS)
            ->whereNotNull('email')
            ->get(['id', 'name', 'email']);

        if ($recipients->isEmpty()) {
            $this->info('No one currently holds a CEO/CFO/COO dashboard permission - nothing to send.');
            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        foreach ($recipients as $user) {
            $companyIds = user_company_ids($user);
            $lines = $this->buildLines($companyIds);

            if ($dryRun) {
                $this->line("{$user->name} <{$user->email}>:");
                foreach ($lines as $label => $value) {
                    $this->line("  {$label}: {$value}");
                }
                continue;
            }

            // pdf_company_branding() (called inside EventNotifier::notify())
            // reads auth()->user()->company - there's no session in a
            // console command, so briefly act as this recipient to get
            // their own company's branding rather than every recipient
            // getting the same generic fallback.
            Auth::loginUsingId($user->id);

            EventNotifier::notify([[
                'email' => $user->email,
                'name' => $user->name,
                'user_id' => $user->id,
            ]], [
                'subject' => 'Weekly Executive Summary - ' . now()->format('d M Y'),
                'heading' => 'Weekly Executive Summary',
                'lines' => $lines,
                'view_url' => url('/admin/dashboard'),
                'view_label' => 'Open Dashboard',
                'title' => 'Weekly Executive Summary',
                'message' => 'Your weekly operational summary is ready.',
                'type' => 'digest',
            ]);
        }

        Auth::logout();

        if (!$dryRun) {
            $this->info('Sent the weekly executive digest to ' . $recipients->count() . ' recipient(s).');
        }

        return self::SUCCESS;
    }

    /** @return array<string, int> */
    private function buildLines(array $companyIds): array
    {
        return [
            'Open Purchase Requisitions' => $this->countByStatus('proc_purchase_requisitions', $companyIds, ['draft', 'submitted']),
            'Open Purchase Orders' => $this->countByStatus('proc_purchase_orders', $companyIds, ['draft', 'approved', 'issued', 'partially_rcv']),
            'Items Stuck in Approval (3+ days)' => $this->countStuckInApproval($companyIds),
            'Overdue Tasks' => $this->countOverdueTasks($companyIds),
            'Low Stock Items' => $this->countLowStockItems($companyIds),
            'Open Support Tickets' => $this->countOpenTickets($companyIds),
        ];
    }

    private function hasTable(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * support_tickets has no company_id column at all (unlike the
     * Procurement tables) - matches CooDashboardController::
     * countOpenTickets()'s own whereNotIn(closed/resolved) definition of
     * "open" rather than guessing at a positive status list.
     */
    private function countOpenTickets(array $companyIds): int
    {
        if (!$this->hasTable('support_tickets') || !Schema::hasColumn('support_tickets', 'status')) {
            return 0;
        }

        $q = DB::table('support_tickets')->whereNotIn('status', ['closed', 'resolved']);
        if (Schema::hasColumn('support_tickets', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }

        return (int) $q->count();
    }

    private function countByStatus(string $table, array $companyIds, array $statuses): int
    {
        if (!$this->hasTable($table) || empty($companyIds) || !Schema::hasColumn($table, 'status')) {
            return 0;
        }

        $q = DB::table($table)->whereIn('status', $statuses);
        if (Schema::hasColumn($table, 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if (Schema::hasColumn($table, 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return (int) $q->count();
    }

    private function countStuckInApproval(array $companyIds): int
    {
        if (empty($companyIds)) {
            return 0;
        }

        $cutoff = now()->subDays(3);
        $count = 0;

        if ($this->hasTable('proc_purchase_requisitions')) {
            $count += DB::table('proc_purchase_requisitions')
                ->whereIn('company_id', $companyIds)
                ->where('status', 'submitted')
                ->where('updated_at', '<=', $cutoff)
                ->count();
        }

        if ($this->hasTable('proc_purchase_orders')) {
            $count += DB::table('proc_purchase_orders')
                ->whereIn('company_id', $companyIds)
                ->where('status', 'draft')
                ->where('updated_at', '<=', $cutoff)
                ->count();
        }

        if ($this->hasTable('proc_supplier_quotations')) {
            $count += DB::table('proc_supplier_quotations')
                ->whereIn('company_id', $companyIds)
                ->whereIn('status', ['submitted', 'reviewed'])
                ->where('updated_at', '<=', $cutoff)
                ->count();
        }

        return $count;
    }

    private function countOverdueTasks(array $companyIds): int
    {
        if (empty($companyIds)) {
            return 0;
        }

        return Task::query()
            ->whereIn('company_id', $companyIds)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();
    }

    private function countLowStockItems(array $companyIds): int
    {
        // Reuses the same scope the Dashboard's inventory widget and the
        // low-stock alert already rely on - products/variants have no
        // company_id column at all (a shared, unscoped catalog), so this
        // one genuinely can't be company-scoped the way the others are.
        return (int) ProductVariant::lowStock()->count();
    }
}
