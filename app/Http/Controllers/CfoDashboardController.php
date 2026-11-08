<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CfoDashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:core.dashboard.cfo.view');
    }

    public function index()
    {
        // current_company_ids() respects the "Viewing data for X" company
        // switcher and multi-company membership - see CeoDashboardController
        // for the full explanation (same fix applied there).
        $companyIds = current_company_ids();

        $kpis = [
            'cash_balance'             => $this->getCashBalance($companyIds),
            'accounts_receivable'      => $this->getAccountsReceivable($companyIds),
            'accounts_payable'         => $this->getAccountsPayable($companyIds),
            'revenue_month'            => $this->getRevenueThisMonth($companyIds),
            'expenses_month'           => $this->getExpensesThisMonth($companyIds),
            'net_profit_month'         => $this->getRevenueThisMonth($companyIds) - $this->getExpensesThisMonth($companyIds),
            'overdue_receivables'      => $this->getOverdueReceivablesAmount($companyIds),
            'overdue_payables'         => $this->getOverduePayablesAmount($companyIds),
            'posted_supplier_bills'    => $this->getPostedSupplierBillsCount($companyIds),
            'posted_sales_invoices'    => $this->getPostedSalesInvoicesCount($companyIds),
            'project_invoice_total'    => $this->getProjectInvoiceTotalThisMonth($companyIds),
            'supplier_credit_total'    => $this->getSupplierCreditTotal($companyIds),
        ];

        $profitTrend = $this->getProfitTrend($companyIds);
        $bankBreakdown = $this->getBankBreakdown($companyIds);
        $arApTrend = $this->getArApTrend($companyIds);

        $riskItems = [
            'overdue_customer_invoices' => $this->getOverdueCustomerInvoices($companyIds),
            'overdue_supplier_bills'    => $this->getOverdueSupplierBills($companyIds),
            'largest_unpaid_invoices'   => $this->getLargestUnpaidInvoices($companyIds),
            'largest_unpaid_bills'      => $this->getLargestUnpaidBills($companyIds),
        ];

        $recentActivities = [
            'sales_invoices'   => $this->getRecentSalesInvoices($companyIds),
            'supplier_bills'   => $this->getRecentSupplierBills($companyIds),
            'supplier_credits' => $this->getRecentSupplierCredits($companyIds),
            'journal_entries'  => $this->getRecentJournalEntries($companyIds),
            'project_invoices' => $this->getRecentProjectInvoices($companyIds),
        ];

        return view('dashboard.cfo', compact(
            'kpis',
            'profitTrend',
            'bankBreakdown',
            'arApTrend',
            'riskItems',
            'recentActivities'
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
     * Per-bank-account balance as of now, same formula as getCashBalance()
     * but kept per-account for getBankBreakdown() below.
     */
    protected function bankAccountBalance(object $account): float
    {
        $total = (float) $account->opening_balance;

        if (!empty($account->gl_account_id)
            && $this->hasTable('finance_journal_entry_lines')
            && $this->hasTable('finance_journal_entries')) {
            $net = DB::table('finance_journal_entry_lines as l')
                ->join('finance_journal_entries as je', 'je.id', '=', 'l.journal_entry_id')
                ->where('l.account_id', $account->gl_account_id)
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
        if ($this->hasColumn('sales_invoices', 'balance')) {
            return round((float) $q->sum('balance'), 2);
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

    protected function getOverdueReceivablesAmount(array $companyIds): float
    {
        if (!$this->hasTable('sales_invoices') || !$this->hasColumn('sales_invoices', 'due_date')) return 0;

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

        $q->whereDate('due_date', '<', now()->toDateString());

        if ($this->hasColumn('sales_invoices', 'balance_due')) {
            return round((float) $q->sum('balance_due'), 2);
        }
        if ($this->hasColumn('sales_invoices', 'balance')) {
            return round((float) $q->sum('balance'), 2);
        }

        return 0;
    }

    protected function getOverduePayablesAmount(array $companyIds): float
    {
        if (!$this->hasTable('finance_supplier_bills') || !$this->hasColumn('finance_supplier_bills', 'due_date')) return 0;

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

        $q->whereDate('due_date', '<', now()->toDateString());

        if ($this->hasColumn('finance_supplier_bills', 'balance_due')) {
            return round((float) $q->sum('balance_due'), 2);
        }

        return 0;
    }

    protected function getPostedSupplierBillsCount(array $companyIds): int
    {
        if (!$this->hasTable('finance_supplier_bills')) return 0;

        $q = DB::table('finance_supplier_bills');
        if ($this->hasColumn('finance_supplier_bills', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) $q->whereNull('deleted_at');
        if ($this->hasColumn('finance_supplier_bills', 'status')) $q->whereIn('status', ['posted', 'part_paid', 'paid']);

        return (int) $q->count();
    }

    protected function getPostedSalesInvoicesCount(array $companyIds): int
    {
        if (!$this->hasTable('sales_invoices')) return 0;

        $q = DB::table('sales_invoices');
        if ($this->hasColumn('sales_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');
        if ($this->hasColumn('sales_invoices', 'status')) $q->whereIn('status', ['posted', 'part_paid', 'paid']);

        return (int) $q->count();
    }

    protected function getProjectInvoiceTotalThisMonth(array $companyIds): float
    {
        if (!$this->hasTable('project_invoices')) return 0;

        $q = DB::table('project_invoices');
        if ($this->hasColumn('project_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('project_invoices', 'deleted_at')) $q->whereNull('deleted_at');
        if ($this->hasColumn('project_invoices', 'status')) $q->whereIn('status', ['posted', 'part_paid', 'paid']);
        if ($this->hasColumn('project_invoices', 'invoice_date')) {
            $q->whereMonth('invoice_date', now()->month)->whereYear('invoice_date', now()->year);
        }
        if ($this->hasColumn('project_invoices', 'total_amount')) {
            return round((float) $q->sum('total_amount'), 2);
        }

        return 0;
    }

    protected function getSupplierCreditTotal(array $companyIds): float
    {
        if (!$this->hasTable('finance_supplier_credits')) return 0;

        $q = DB::table('finance_supplier_credits');
        if ($this->hasColumn('finance_supplier_credits', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('finance_supplier_credits', 'deleted_at')) $q->whereNull('deleted_at');
        if ($this->hasColumn('finance_supplier_credits', 'status')) $q->whereIn('status', ['posted']);
        if ($this->hasColumn('finance_supplier_credits', 'unapplied_amount')) {
            return round((float) $q->sum('unapplied_amount'), 2);
        }
        if ($this->hasColumn('finance_supplier_credits', 'total_amount')) {
            return round((float) $q->sum('total_amount'), 2);
        }

        return 0;
    }

    protected function getProfitTrend(array $companyIds): array
    {
        $labels = [];
        $revenue = [];
        $expenses = [];
        $profit = [];

        for ($i = 5; $i >= 0; $i--) {
            $d = now()->copy()->subMonths($i);
            $labels[] = $d->format('M Y');

            $rev = 0;
            $exp = 0;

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
            $profit[] = round($rev - $exp, 2);
        }

        return compact('labels', 'revenue', 'expenses', 'profit');
    }

    protected function getBankBreakdown(array $companyIds): array
    {
        if (!$this->hasTable('finance_bank_accounts')) return [];

        $q = DB::table('finance_bank_accounts');
        if ($this->hasColumn('finance_bank_accounts', 'company_id')) $q->whereIn('company_id', $companyIds);

        $rows = $q->limit(10)->get();

        return $rows->map(function ($row) {
            return [
                'name' => $row->name ?? $row->account_name ?? ('Bank-'.$row->id),
                'balance' => $this->bankAccountBalance($row),
            ];
        })->toArray();
    }

    protected function getArApTrend(array $companyIds): array
    {
        $labels = [];
        $ar = [];
        $ap = [];

        for ($i = 5; $i >= 0; $i--) {
            $d = now()->copy()->subMonths($i);
            $labels[] = $d->format('M Y');

            $arVal = 0;
            if ($this->hasTable('sales_invoices')) {
                $q = DB::table('sales_invoices');
                if ($this->hasColumn('sales_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
                if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');
                if ($this->hasColumn('sales_invoices', 'status')) $q->whereIn('status', ['posted', 'part_paid']);
                if ($this->hasColumn('sales_invoices', 'invoice_date')) $q->whereMonth('invoice_date', $d->month)->whereYear('invoice_date', $d->year);
                if ($this->hasColumn('sales_invoices', 'balance_due')) $arVal = (float) $q->sum('balance_due');
                elseif ($this->hasColumn('sales_invoices', 'balance')) $arVal = (float) $q->sum('balance');
            }

            $apVal = 0;
            if ($this->hasTable('finance_supplier_bills')) {
                $q = DB::table('finance_supplier_bills');
                if ($this->hasColumn('finance_supplier_bills', 'company_id')) $q->whereIn('company_id', $companyIds);
                if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) $q->whereNull('deleted_at');
                if ($this->hasColumn('finance_supplier_bills', 'status')) $q->whereIn('status', ['posted', 'part_paid']);
                if ($this->hasColumn('finance_supplier_bills', 'bill_date')) $q->whereMonth('bill_date', $d->month)->whereYear('bill_date', $d->year);
                if ($this->hasColumn('finance_supplier_bills', 'balance_due')) $apVal = (float) $q->sum('balance_due');
            }

            $ar[] = round($arVal, 2);
            $ap[] = round($apVal, 2);
        }

        return compact('labels', 'ar', 'ap');
    }

    protected function getOverdueCustomerInvoices(array $companyIds)
    {
        if (!$this->hasTable('sales_invoices') || !$this->hasColumn('sales_invoices', 'due_date')) return collect();

        $q = DB::table('sales_invoices');
        if ($this->hasColumn('sales_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');
        if ($this->hasColumn('sales_invoices', 'status')) $q->whereIn('status', ['posted', 'part_paid']);

        return $q->whereDate('due_date', '<', now()->toDateString())
            ->orderBy('due_date')
            ->limit(5)
            ->get();
    }

    protected function getOverdueSupplierBills(array $companyIds)
    {
        if (!$this->hasTable('finance_supplier_bills') || !$this->hasColumn('finance_supplier_bills', 'due_date')) return collect();

        $q = DB::table('finance_supplier_bills');
        if ($this->hasColumn('finance_supplier_bills', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) $q->whereNull('deleted_at');
        if ($this->hasColumn('finance_supplier_bills', 'status')) $q->whereIn('status', ['posted', 'part_paid']);

        return $q->whereDate('due_date', '<', now()->toDateString())
            ->orderBy('due_date')
            ->limit(5)
            ->get();
    }

    protected function getLargestUnpaidInvoices(array $companyIds)
    {
        if (!$this->hasTable('sales_invoices')) return collect();

        $q = DB::table('sales_invoices');
        if ($this->hasColumn('sales_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');
        if ($this->hasColumn('sales_invoices', 'status')) $q->whereIn('status', ['posted', 'part_paid']);

        if ($this->hasColumn('sales_invoices', 'balance_due')) {
            return $q->orderByDesc('balance_due')->limit(5)->get();
        }

        return collect();
    }

    protected function getLargestUnpaidBills(array $companyIds)
    {
        if (!$this->hasTable('finance_supplier_bills')) return collect();

        $q = DB::table('finance_supplier_bills');
        if ($this->hasColumn('finance_supplier_bills', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) $q->whereNull('deleted_at');
        if ($this->hasColumn('finance_supplier_bills', 'status')) $q->whereIn('status', ['posted', 'part_paid']);

        if ($this->hasColumn('finance_supplier_bills', 'balance_due')) {
            return $q->orderByDesc('balance_due')->limit(5)->get();
        }

        return collect();
    }

    protected function getRecentSalesInvoices(array $companyIds)
    {
        if (!$this->hasTable('sales_invoices')) return collect();

        $q = DB::table('sales_invoices');
        if ($this->hasColumn('sales_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');

        return $q->orderByDesc('id')->limit(5)->get();
    }

    protected function getRecentSupplierBills(array $companyIds)
    {
        if (!$this->hasTable('finance_supplier_bills')) return collect();

        $q = DB::table('finance_supplier_bills');
        if ($this->hasColumn('finance_supplier_bills', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) $q->whereNull('deleted_at');

        return $q->orderByDesc('id')->limit(5)->get();
    }

    protected function getRecentSupplierCredits(array $companyIds)
    {
        if (!$this->hasTable('finance_supplier_credits')) return collect();

        $q = DB::table('finance_supplier_credits');
        if ($this->hasColumn('finance_supplier_credits', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('finance_supplier_credits', 'deleted_at')) $q->whereNull('deleted_at');

        return $q->orderByDesc('id')->limit(5)->get();
    }

    protected function getRecentJournalEntries(array $companyIds)
    {
        if (!$this->hasTable('finance_journal_entries')) return collect();

        $q = DB::table('finance_journal_entries');
        if ($this->hasColumn('finance_journal_entries', 'company_id')) $q->whereIn('company_id', $companyIds);

        return $q->orderByDesc('id')->limit(5)->get();
    }

    protected function getRecentProjectInvoices(array $companyIds)
    {
        if (!$this->hasTable('project_invoices')) return collect();

        $q = DB::table('project_invoices');
        if ($this->hasColumn('project_invoices', 'company_id')) $q->whereIn('company_id', $companyIds);
        if ($this->hasColumn('project_invoices', 'deleted_at')) $q->whereNull('deleted_at');

        return $q->orderByDesc('id')->limit(5)->get();
    }
}