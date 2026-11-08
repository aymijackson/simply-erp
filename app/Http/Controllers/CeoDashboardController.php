<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CeoDashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:core.dashboard.ceo.view');
    }

    public function index()
    {
        // current_company_ids() respects the "Viewing data for X" company
        // switcher and multi-company membership (falls back to every
        // company the user belongs to when none is selected) - the old
        // auth()->user()->company_id ?? 1 ignored both, silently showing
        // only the user's single primary company regardless of what they'd
        // actually selected, and ControlCenterController's version of this
        // same line was never even applied to its queries at all (fixed
        // alongside this).
        $companyIds = current_company_ids();

        // Cash/AR/AP/expenses/P&L/GL figures are restricted to users whose
        // role actually carries a Finance permission - not every exec with
        // dashboard access should see the company's cash position. Mirrors
        // canAccessModule('finance')'s existing use in ControlCenterController.
        $canFinance = canAccessModule('finance');

        $kpis = [
            'cash_balance'         => $canFinance ? $this->getCashBalance($companyIds) : null,
            'revenue_month'        => $this->getRevenueThisMonth($companyIds),
            'expenses_month'       => $canFinance ? $this->getExpensesThisMonth($companyIds) : null,
            'net_profit_month'     => $canFinance ? ($this->getRevenueThisMonth($companyIds) - $this->getExpensesThisMonth($companyIds)) : null,
            'accounts_receivable'  => $canFinance ? $this->getAccountsReceivable($companyIds) : null,
            'accounts_payable'     => $canFinance ? $this->getAccountsPayable($companyIds) : null,
            'active_projects'      => $this->getActiveProjects($companyIds),
            'projects_over_budget' => $this->getProjectsOverBudget($companyIds),
            'open_procurement'     => $this->getOpenProcurementExposure($companyIds),
            'open_opportunities'   => $this->getOpenOpportunities($companyIds),
            'open_tickets'         => $this->getOpenTickets($companyIds),
            'low_stock_items'      => $this->getLowStockItems($companyIds),
        ];

        $financeTrend = $canFinance ? $this->getFinanceTrend($companyIds) : ['labels' => [], 'revenue' => [], 'expenses' => []];
        $projectSummary = $this->getProjectSummary($companyIds);
        $procurementSummary = $this->getProcurementSummary($companyIds);
        $riskItems = $this->getRiskItems($companyIds, $canFinance);
        $recentActivities = $this->getRecentActivities($companyIds, $canFinance);

        return view('dashboard.ceo', compact(
            'kpis',
            'financeTrend',
            'projectSummary',
            'procurementSummary',
            'riskItems',
            'recentActivities',
            'canFinance'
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

    protected function hasColumn(string $table, string $column): bool
    {
        try {
            return Schema::hasTable($table) && Schema::hasColumn($table, $column);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * finance_bank_accounts has no running current_balance/balance column -
     * only opening_balance. The real balance is opening_balance plus net
     * posted movement (debit - credit, matching the Asset normal-balance
     * convention from finance_account_types) through the bank's linked GL
     * account (finance_bank_accounts.gl_account_id), confirmed against real
     * posted journal entries - not a guess.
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

    /**
     * Expense-category journal activity (finance_account_types.category =
     * 'expense') for one calendar month - the real source for "monthly
     * expenses", since the expenses table this used to read from no longer
     * exists.
     */
    protected function expensesForMonth(array $companyIds, int $month, int $year): float
    {
        if (!$this->hasTable('finance_journal_entry_lines')
            || !$this->hasTable('finance_accounts')
            || !$this->hasTable('finance_account_types')) {
            return 0;
        }

        $net = DB::table('finance_journal_entry_lines as l')
            ->join('finance_journal_entries as je', 'je.id', '=', 'l.journal_entry_id')
            ->join('finance_accounts as a', 'a.id', '=', 'l.account_id')
            ->join('finance_account_types as t', 't.id', '=', 'a.account_type_id')
            ->where('t.category', 'expense')
            ->where('je.status', 'posted')
            ->whereIn('je.company_id', $companyIds)
            ->whereMonth('je.entry_date', $month)
            ->whereYear('je.entry_date', $year)
            ->selectRaw('COALESCE(SUM(l.debit),0) - COALESCE(SUM(l.credit),0) as net')
            ->value('net');

        return round((float) $net, 2);
    }

    protected function getRevenueThisMonth(array $companyIds): float
    {
        if (!$this->hasTable('sales_invoices')) return 0;

        $q = DB::table('sales_invoices');

        if ($this->hasColumn('sales_invoices', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if ($this->hasColumn('sales_invoices', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('sales_invoices', 'status')) {
            $q->whereIn('status', ['posted', 'part_paid', 'paid']);
        }
        if ($this->hasColumn('sales_invoices', 'invoice_date')) {
            $q->whereMonth('invoice_date', now()->month)
              ->whereYear('invoice_date', now()->year);
        }

        if ($this->hasColumn('sales_invoices', 'total_amount')) {
            return round((float) $q->sum('total_amount'), 2);
        }

        if ($this->hasColumn('sales_invoices', 'total')) {
            return round((float) $q->sum('total'), 2);
        }

        return 0;
    }

    protected function getExpensesThisMonth(array $companyIds): float
    {
        return $this->expensesForMonth($companyIds, now()->month, now()->year);
    }

    protected function getAccountsReceivable(array $companyIds): float
    {
        if (!$this->hasTable('sales_invoices')) return 0;

        $q = DB::table('sales_invoices');

        if ($this->hasColumn('sales_invoices', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if ($this->hasColumn('sales_invoices', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('sales_invoices', 'status')) {
            $q->whereIn('status', ['posted', 'part_paid']);
        }

        if ($this->hasColumn('sales_invoices', 'balance_due')) {
            return round((float) $q->sum('balance_due'), 2);
        }

        return 0;
    }

    protected function getAccountsPayable(array $companyIds): float
    {
        if (!$this->hasTable('finance_supplier_bills')) return 0;

        $q = DB::table('finance_supplier_bills');

        if ($this->hasColumn('finance_supplier_bills', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('finance_supplier_bills', 'status')) {
            $q->whereIn('status', ['posted', 'part_paid']);
        }
        if ($this->hasColumn('finance_supplier_bills', 'balance_due')) {
            return round((float) $q->sum('balance_due'), 2);
        }

        return 0;
    }

    protected function getActiveProjects(array $companyIds): int
    {
        if (!$this->hasTable('projects')) return 0;

        $q = DB::table('projects');

        if ($this->hasColumn('projects', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if ($this->hasColumn('projects', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('projects', 'status')) {
            $q->whereIn('status', ['active', 'open', 'in_progress']);
        }

        return (int) $q->count();
    }

    protected function getProjectsOverBudget(array $companyIds): int
    {
        if (!$this->hasTable('projects')) return 0;
        if (!$this->hasColumn('projects', 'budget_amount') || !$this->hasColumn('projects', 'actual_cost')) return 0;

        $q = DB::table('projects')
            ->where('actual_cost', '>', DB::raw('budget_amount'));

        if ($this->hasColumn('projects', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if ($this->hasColumn('projects', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return (int) $q->count();
    }

    protected function getOpenProcurementExposure(array $companyIds): int
    {
        $count = 0;

        foreach ([
            // purchase_requisitions/purchase_orders/supplier_quotations were
            // the pre-Procurement-rebuild table names - renamed to these
            // proc_* ones, with a different status vocabulary per module
            // (confirmed against each controller's actual status writes),
            // which this silently stopped counting at all until fixed.
            ['proc_purchase_requisitions', ['draft', 'submitted']],
            ['proc_supplier_quotations', ['submitted', 'reviewed']],
            ['proc_purchase_orders', ['draft', 'approved', 'issued', 'partially_rcv']],
        ] as [$table, $statuses]) {
            if (!$this->hasTable($table)) continue;

            $q = DB::table($table);

            if ($this->hasColumn($table, 'company_id')) {
                $q->whereIn('company_id', $companyIds);
            }
            if ($this->hasColumn($table, 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($this->hasColumn($table, 'status')) {
                $q->whereIn('status', $statuses);
            }

            $count += (int) $q->count();
        }

        return $count;
    }

    protected function getOpenOpportunities(array $companyIds): int
    {
        if (!$this->hasTable('opportunities')) return 0;

        $q = DB::table('opportunities');

        if ($this->hasColumn('opportunities', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if ($this->hasColumn('opportunities', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('opportunities', 'status')) {
            $q->whereNotIn('status', ['won', 'lost', 'closed']);
        }

        return (int) $q->count();
    }

    protected function getOpenTickets(array $companyIds): int
    {
        if (!$this->hasTable('support_tickets')) return 0;

        $q = DB::table('support_tickets');

        if ($this->hasColumn('support_tickets', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if ($this->hasColumn('support_tickets', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('support_tickets', 'status')) {
            $q->whereNotIn('status', ['closed', 'resolved']);
        }

        return (int) $q->count();
    }

    protected function getLowStockItems(array $companyIds): int
    {
        if (!$this->hasTable('products')) return 0;
        if (!$this->hasColumn('products', 'product_stock_quantity') || !$this->hasColumn('products', 'reorder_level')) return 0;

        $q = DB::table('products')
            ->whereColumn('product_stock_quantity', '<=', 'reorder_level');

        if ($this->hasColumn('products', 'company_id')) {
            $q->whereIn('company_id', $companyIds);
        }
        if ($this->hasColumn('products', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return (int) $q->count();
    }

    protected function getFinanceTrend(array $companyIds): array
    {
        $labels = [];
        $revenue = [];
        $expenses = [];

        for ($i = 5; $i >= 0; $i--) {
            $d = now()->copy()->subMonths($i);
            $labels[] = $d->format('M Y');

            $rev = 0;
            if ($this->hasTable('sales_invoices')) {
                $q = DB::table('sales_invoices');
                if ($this->hasColumn('sales_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
                if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');
                if ($this->hasColumn('sales_invoices', 'status')) $q->whereIn('status', ['posted', 'part_paid', 'paid']);
                if ($this->hasColumn('sales_invoices', 'invoice_date')) $q->whereMonth('invoice_date', $d->month)->whereYear('invoice_date', $d->year);
                if ($this->hasColumn('sales_invoices', 'total_amount')) $rev = (float) $q->sum('total_amount');
                elseif ($this->hasColumn('sales_invoices', 'total')) $rev = (float) $q->sum('total');
            }

            $exp = $this->expensesForMonth($companyIds, $d->month, $d->year);

            $revenue[] = round($rev, 2);
            $expenses[] = round($exp, 2);
        }

        return compact('labels', 'revenue', 'expenses');
    }

    protected function getProjectSummary(array $companyIds): array
    {
        $active = $this->getActiveProjects($companyIds);
        $overBudget = $this->getProjectsOverBudget($companyIds);

        $projectRevenue = 0;
        if ($this->hasTable('project_invoices')) {
            $q = DB::table('project_invoices');
            if ($this->hasColumn('project_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('project_invoices', 'deleted_at')) $q->whereNull('deleted_at');
            if ($this->hasColumn('project_invoices', 'status')) $q->whereIn('status', ['posted', 'part_paid', 'paid']);
            if ($this->hasColumn('project_invoices', 'total_amount')) $projectRevenue = (float) $q->sum('total_amount');
        }

        $projectCost = 0;
        if ($this->hasTable('project_costs')) {
            $q = DB::table('project_costs');
            if ($this->hasColumn('project_costs', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('project_costs', 'deleted_at')) $q->whereNull('deleted_at');
            if ($this->hasColumn('project_costs', 'status')) $q->where('status', 'posted');
            if ($this->hasColumn('project_costs', 'amount')) $projectCost = (float) $q->sum('amount');
        }

        return [
            'active_projects' => $active,
            'over_budget_projects' => $overBudget,
            'project_revenue' => round($projectRevenue, 2),
            'project_cost' => round($projectCost, 2),
        ];
    }

    protected function getProcurementSummary(array $companyIds): array
    {
        $summary = [
            'rfqs' => 0,
            'supplier_quotes' => 0,
            'purchase_orders' => 0,
            'goods_receipts_pending_billing' => 0,
        ];

        if ($this->hasTable('proc_purchase_requisitions')) {
            $q = DB::table('proc_purchase_requisitions');
            if ($this->hasColumn('proc_purchase_requisitions', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('proc_purchase_requisitions', 'deleted_at')) $q->whereNull('deleted_at');
            if ($this->hasColumn('proc_purchase_requisitions', 'status')) $q->whereIn('status', ['draft', 'submitted']);
            $summary['rfqs'] = (int) $q->count();
        }

        if ($this->hasTable('proc_supplier_quotations')) {
            $q = DB::table('proc_supplier_quotations');
            if ($this->hasColumn('proc_supplier_quotations', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('proc_supplier_quotations', 'deleted_at')) $q->whereNull('deleted_at');
            if ($this->hasColumn('proc_supplier_quotations', 'status')) $q->whereIn('status', ['submitted', 'reviewed']);
            $summary['supplier_quotes'] = (int) $q->count();
        }

        if ($this->hasTable('proc_purchase_orders')) {
            $q = DB::table('proc_purchase_orders');
            if ($this->hasColumn('proc_purchase_orders', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('proc_purchase_orders', 'deleted_at')) $q->whereNull('deleted_at');
            if ($this->hasColumn('proc_purchase_orders', 'status')) $q->whereIn('status', ['draft', 'approved', 'issued', 'partially_rcv']);
            $summary['purchase_orders'] = (int) $q->count();
        }

        // "Pending billing" now lives on the PO itself (billed_amount vs
        // received_amount), not a goods_receipts.billing_status column that
        // never existed on the current proc_goods_receipts table - this is
        // the same received-but-not-yet-billed signal the 3-way-match
        // billing flow already tracks.
        if ($this->hasTable('proc_purchase_orders')
            && $this->hasColumn('proc_purchase_orders', 'received_amount')
            && $this->hasColumn('proc_purchase_orders', 'billed_amount')) {
            $q = DB::table('proc_purchase_orders')
                ->where('received_amount', '>', 0)
                ->whereColumn('billed_amount', '<', 'received_amount');
            if ($this->hasColumn('proc_purchase_orders', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('proc_purchase_orders', 'deleted_at')) $q->whereNull('deleted_at');
            $summary['goods_receipts_pending_billing'] = (int) $q->count();
        }

        return $summary;
    }

    protected function getRiskItems(array $companyIds, bool $canFinance = true): array
    {
        $overdueInvoices = collect();
        $overdueBills = collect();
        $overBudgetProjects = collect();

        if ($canFinance && $this->hasTable('sales_invoices') && $this->hasColumn('sales_invoices', 'due_date')) {
            $q = DB::table('sales_invoices');
            if ($this->hasColumn('sales_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');
            if ($this->hasColumn('sales_invoices', 'status')) $q->whereIn('status', ['posted', 'part_paid']);
            $overdueInvoices = $q->whereDate('due_date', '<', now()->toDateString())->limit(5)->get();
        }

        if ($canFinance && $this->hasTable('finance_supplier_bills') && $this->hasColumn('finance_supplier_bills', 'due_date')) {
            $q = DB::table('finance_supplier_bills');
            if ($this->hasColumn('finance_supplier_bills', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) $q->whereNull('deleted_at');
            if ($this->hasColumn('finance_supplier_bills', 'status')) $q->whereIn('status', ['posted', 'part_paid']);
            $overdueBills = $q->whereDate('due_date', '<', now()->toDateString())->limit(5)->get();
        }

        if ($this->hasTable('projects') && $this->hasColumn('projects', 'budget_amount') && $this->hasColumn('projects', 'actual_cost')) {
            $q = DB::table('projects')->where('actual_cost', '>', DB::raw('budget_amount'));
            if ($this->hasColumn('projects', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('projects', 'deleted_at')) $q->whereNull('deleted_at');
            $overBudgetProjects = $q->limit(5)->get();
        }

        return [
            'overdue_invoices' => $overdueInvoices,
            'overdue_bills' => $overdueBills,
            'over_budget_projects' => $overBudgetProjects,
        ];
    }

    protected function getRecentActivities(array $companyIds, bool $canFinance = true): array
    {
        $salesInvoices = collect();
        $supplierBills = collect();
        $projectInvoices = collect();
        $journalEntries = collect();

        if ($this->hasTable('sales_invoices')) {
            $q = DB::table('sales_invoices');
            if ($this->hasColumn('sales_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');
            $salesInvoices = $q->orderByDesc('id')->limit(5)->get();
        }

        if ($canFinance && $this->hasTable('finance_supplier_bills')) {
            $q = DB::table('finance_supplier_bills');
            if ($this->hasColumn('finance_supplier_bills', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) $q->whereNull('deleted_at');
            $supplierBills = $q->orderByDesc('id')->limit(5)->get();
        }

        if ($this->hasTable('project_invoices')) {
            $q = DB::table('project_invoices');
            if ($this->hasColumn('project_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
            if ($this->hasColumn('project_invoices', 'deleted_at')) $q->whereNull('deleted_at');
            $projectInvoices = $q->orderByDesc('id')->limit(5)->get();
        }

        if ($canFinance && $this->hasTable('finance_journal_entries')) {
            $q = DB::table('finance_journal_entries');
            if ($this->hasColumn('finance_journal_entries', 'company_id')) $q->whereIn('company_id', $companyIds);
            $journalEntries = $q->orderByDesc('id')->limit(5)->get();
        }

        return [
            'sales_invoices' => $salesInvoices,
            'supplier_bills' => $supplierBills,
            'project_invoices' => $projectInvoices,
            'journal_entries' => $journalEntries,
        ];
    }
}