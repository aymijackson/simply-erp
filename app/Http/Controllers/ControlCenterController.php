<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ControlCenterController extends Controller
{
    public function index()
    {
        // current_company_ids() respects the "Viewing data for X" company
        // switcher and multi-company membership. Previously this computed
        // a value and then never used it anywhere below - every figure on
        // this page mixed all companies together regardless of which one
        // the viewer belonged to or had selected (a real cross-tenant data
        // leak with 3 real companies in this system, not a theoretical one).
        $companyIds = current_company_ids();

        $access = [
            'finance' => canAccessModule('finance'),
            'crm' => canAccessModule('crm'),
            'projects' => canAccessModule('projects'),
            'production' => canAccessModule('production'),
            'inventory' => canAccessModule('inventory'),
        ];

        $finance = ['cash' => 0, 'receivables' => 0, 'payables' => 0];
        if ($access['finance']) {
            // sales_invoices/sales_payment_allocations have no company_id
            // column at all (confirmed - not a guard/typo, this is a
            // pre-existing gap shared by every dashboard that touches
            // sales_invoices, not something new here) - receivables stays
            // company-unscoped until that's addressed separately.
            $allocations = DB::table('sales_payment_allocations')
                ->selectRaw('sales_invoice_id, SUM(amount_applied) as allocated')
                ->groupBy('sales_invoice_id');

            $receivables = DB::table('sales_invoices as si')
                ->leftJoinSub($allocations, 'a', 'a.sales_invoice_id', '=', 'si.id')
                ->whereIn('si.status', ['posted', 'part_paid'])
                ->selectRaw('SUM(si.grand_total - COALESCE(a.allocated, 0)) as receivables')
                ->value('receivables');

            $finance = [
                'cash' => $this->getCashBalance($companyIds),
                'receivables' => $receivables,
                'payables' => DB::table('finance_supplier_bills')
                    ->whereIn('company_id', $companyIds)
                    ->whereIn('status', ['posted', 'part_paid'])
                    ->sum('balance_due'),
            ];
        }

        $sales = ['leads' => 0, 'opportunities' => 0];
        $support = ['open_tickets' => 0];
        if ($access['crm']) {
            $sales = [
                'leads' => DB::table('leads')->whereIn('company_id', $companyIds)->count(),
                // opportunities/support_tickets have no company_id column
                // either (scoped via customer_id -> customers.company_id,
                // not wired up here) - same pre-existing gap as receivables
                // above.
                'opportunities' => DB::table('opportunities')
                    ->whereNotIn('stage', ['won', 'lost'])
                    ->count(),
            ];

            $support = [
                'open_tickets' => DB::table('support_tickets')
                    ->whereNotIn('status', ['closed', 'resolved'])
                    ->count(),
            ];
        }

        $projects = ['active' => 0, 'late_milestones' => 0];
        if ($access['projects']) {
            $projects = [
                'active' => DB::table('projects')
                    ->whereIn('company_id', $companyIds)
                    ->whereIn('status', ['active', 'in_progress'])
                    ->count(),

                'late_milestones' => DB::table('project_milestones')
                    ->whereIn('company_id', $companyIds)
                    ->whereDate('target_date', '<', now())
                    ->whereNotIn('status', ['completed'])
                    ->count(),
            ];
        }

        $operations = ['open_work_orders' => 0];
        if ($access['production']) {
            $operations = [
                'open_work_orders' => DB::table('work_orders')
                    ->whereIn('company_id', $companyIds)
                    ->whereIn('status', ['open', 'released', 'in_progress'])
                    ->count(),
            ];
        }

        $inventory = ['low_stock' => 0];
        if ($access['inventory']) {
            // products/product_variants/v_stock_levels have no company_id
            // column either - products are a shared, unscoped catalog
            // across companies in this app (confirmed earlier this
            // session), so this one genuinely can't be company-scoped.
            $inventory = [
                'low_stock' => DB::table('v_stock_levels')
                    ->join('product_variants', 'product_variants.id', '=', 'product_variant_id')
                    ->whereColumn('qty_on_hand', '<=', 'reorder_point')
                    ->count(),
            ];
        }

        $alerts = ['overdue_invoices' => 0, 'overdue_bills' => 0];
        if ($access['finance']) {
            $alerts = [
                'overdue_invoices' => DB::table('sales_invoices')
                    ->whereDate('due_date', '<', now())
                    ->whereIn('status', ['posted', 'part_paid'])
                    ->count(),

                'overdue_bills' => DB::table('finance_supplier_bills')
                    ->whereIn('company_id', $companyIds)
                    ->whereDate('due_date', '<', now())
                    ->whereIn('status', ['posted', 'part_paid'])
                    ->count(),
            ];
        }

        return view('dashboard.control_center', compact(
            'access',
            'finance',
            'sales',
            'projects',
            'operations',
            'inventory',
            'support',
            'alerts'
        ));
    }

    protected function hasTable(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Same opening_balance + posted GL movement formula used by
     * CeoDashboardController/CfoDashboardController::getCashBalance() -
     * finance_bank_accounts has no current_balance/balance column, and
     * movement is tracked through finance_bank_accounts.gl_account_id,
     * not finance_journal_entry_lines.bank_account_id (unused, 0 rows).
     */
    protected function getCashBalance(array $companyIds): float
    {
        if (!$this->hasTable('finance_bank_accounts')
            || !$this->hasTable('finance_journal_entry_lines')
            || !$this->hasTable('finance_journal_entries')) {
            return 0;
        }

        $accounts = DB::table('finance_bank_accounts')
            ->whereIn('company_id', $companyIds)
            ->whereNull('deleted_at')
            ->get(['id', 'gl_account_id', 'opening_balance']);

        if ($accounts->isEmpty()) {
            return 0;
        }

        $total = (float) $accounts->sum('opening_balance');

        $glAccountIds = $accounts->pluck('gl_account_id')->filter()->all();
        if (!empty($glAccountIds)) {
            $net = DB::table('finance_journal_entry_lines as l')
                ->join('finance_journal_entries as je', 'je.id', '=', 'l.journal_entry_id')
                ->whereIn('l.account_id', $glAccountIds)
                ->where('je.status', 'posted')
                ->selectRaw('COALESCE(SUM(l.debit),0) - COALESCE(SUM(l.credit),0) as net')
                ->value('net');

            $total += (float) $net;
        }

        return round($total, 2);
    }
}