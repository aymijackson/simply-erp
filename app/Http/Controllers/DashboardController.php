<?php

namespace App\Http\Controllers;

use App\Services\DashboardAttentionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    /**
     * JSON endpoint polled from the dashboard to refresh the per-module
     * "needs your attention" widgets without a full page reload. Shares
     * the exact same DashboardAttentionService output the initial page
     * load uses (see index()), so the widgets never drift from what a
     * fresh page load would show.
     */
    public function attention(DashboardAttentionService $service)
    {
        return response()->json([
            'widgets' => $this->buildAttentionWidgets($service),
        ]);
    }

    private function buildAttentionWidgets(DashboardAttentionService $service): array
    {
        $user = auth()->user();

        return array_values(array_filter([
            $service->projects($user),
            $service->production($user),
            $service->procurement($user),
            $service->finance($user),
            $service->hrm($user),
            $service->inventory($user),
            $service->crm($user),
            $service->sales($user),
        ]));
    }

    /**
     * Every KPI/chart/list on this page is module-specific data (cash
     * balance, AR/AP, overdue bills with real amounts, journal entries,
     * leads, low stock, etc.) - none of it should reach a user who
     * doesn't have access to that module, the same gate the sidebar
     * itself uses to decide whether to show a section at all. These are
     * computed once per request and used both to skip the underlying
     * queries entirely (defense in depth - the data is never fetched for
     * a module the viewer can't see) and to decide what the view renders.
     */
    private function moduleAccess(): array
    {
        return [
            'finance' => canAccessModule('finance'),
            'projects' => canAccessModule('projects'),
            'procurement' => canAccessModule('procurement'),
            'crm' => canAccessModule('crm'),
            'inventory' => canAccessModule('inventory'),
        ];
    }

    public function index()
    {
        $companyId = auth()->user()->company_id ?? 1;
        $access = $this->moduleAccess();

        $kpis = [
            'cash_balance'              => $access['finance'] ? $this->getCashBalance($companyId) : 0,
            'accounts_receivable'       => $access['finance'] ? $this->getAccountsReceivable($companyId) : 0,
            'accounts_payable'          => $access['finance'] ? $this->getAccountsPayable($companyId) : 0,
            'revenue_month'             => $access['finance'] ? $this->getRevenueThisMonth($companyId) : 0,
            'expenses_month'            => $access['finance'] ? $this->getExpensesThisMonth($companyId) : 0,
            'net_profit_month'          => $access['finance'] ? ($this->getRevenueThisMonth($companyId) - $this->getExpensesThisMonth($companyId)) : 0,
            'active_projects'           => $access['projects'] ? $this->getActiveProjects($companyId) : 0,
            'projects_over_budget'      => $access['projects'] ? $this->getProjectsOverBudget($companyId) : 0,
            'open_rfqs'                 => $access['procurement'] ? $this->getCountIfTableExists('purchase_requisitions', ['company_id' => $companyId, 'status' => 'open']) : 0,
            'pending_supplier_quotes'   => $access['procurement'] ? $this->getCountIfTableExists('supplier_quotations', ['company_id' => $companyId, 'status' => 'pending']) : 0,
            'open_purchase_orders'      => $access['procurement'] ? $this->getCountIfTableExists('purchase_orders', ['company_id' => $companyId, 'status' => 'open']) : 0,
            'grn_pending_billing'       => $access['procurement'] ? $this->getGrnPendingBilling($companyId) : 0,
            'open_tickets'              => $access['crm'] ? $this->getOpenTickets($companyId) : 0,
            'low_stock_items'           => $access['inventory'] ? $this->getLowStockItems($companyId) : 0,
            'active_leads'              => $access['crm'] ? $this->getActiveLeads($companyId) : 0,
            'open_opportunities'        => $access['crm'] ? $this->getOpenOpportunities($companyId) : 0,
            'billable_hours_month'      => $access['projects'] ? $this->getBillableHoursThisMonth($companyId) : 0,
            'project_invoice_total'     => $access['projects'] ? $this->getProjectInvoiceTotalThisMonth($companyId) : 0,
            'pending_tasks'             => $access['projects'] ? $this->getTaskCountByStatus(['pending']) : 0,
            'in_progress_tasks'         => $access['projects'] ? $this->getTaskCountByStatus(['in_progress', 'blocked']) : 0,
            'overdue_tasks'             => $access['projects'] ? $this->getOverdueTasksCount() : 0,
            'tasks_awaiting_review'     => $access['projects'] ? $this->getTaskCountByStatus(['submitted_for_review']) : 0,
        ];

        $financeTrend = $access['finance'] ? $this->getFinanceTrend($companyId) : ['labels' => [], 'revenue' => [], 'expenses' => []];
        $procurementStatus = $access['procurement'] ? $this->getProcurementStatusSummary($companyId) : ['rfqs' => 0, 'quotes_pending' => 0, 'purchase_orders' => 0, 'grn_pending_billing' => 0];
        $projectStatus = $access['projects'] ? $this->getProjectStatusSummary($companyId) : ['labels' => [], 'values' => []];
        $ticketStatus = $access['crm'] ? $this->getTicketStatusSummary($companyId) : ['labels' => [], 'values' => []];
        $topCostProjects = $access['projects'] ? $this->getTopCostProjects($companyId) : [];

        $attentionItems = [
            'overdue_customer_invoices' => $access['finance'] ? $this->getOverdueCustomerInvoices($companyId) : collect(),
            'overdue_supplier_bills'    => $access['finance'] ? $this->getOverdueSupplierBills($companyId) : collect(),
            'over_budget_projects'      => $access['projects'] ? $this->getOverBudgetProjectsList($companyId) : collect(),
            'low_stock_items'           => $access['inventory'] ? $this->getLowStockItemsList($companyId) : collect(),
            'overdue_tasks'             => $access['projects'] ? $this->getOverdueTasksList() : collect(),
        ];

        $myTasks = $access['projects'] ? $this->getMyTasksSummary() : ['pending' => 0, 'in_progress' => 0, 'overdue' => 0, 'tasks' => collect()];
        $attentionWidgets = $this->buildAttentionWidgets(app(DashboardAttentionService::class));

        $recentActivities = [
            'sales_invoices'   => $access['finance'] ? $this->getRecentSalesInvoices($companyId) : collect(),
            'supplier_bills'   => $access['finance'] ? $this->getRecentSupplierBills($companyId) : collect(),
            'project_invoices' => $access['projects'] ? $this->getRecentProjectInvoices($companyId) : collect(),
            'timesheets'       => $access['projects'] ? $this->getRecentTimesheets($companyId) : collect(),
            'journal_entries'  => $access['finance'] ? $this->getRecentJournalEntries($companyId) : collect(),
        ];

        return view('dashboard.index', compact(
            'kpis',
            'access',
            'financeTrend',
            'procurementStatus',
            'projectStatus',
            'ticketStatus',
            'topCostProjects',
            'attentionItems',
            'recentActivities',
            'myTasks',
            'attentionWidgets'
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

    protected function getCountIfTableExists(string $table, array $where = []): int
    {
        if (!$this->hasTable($table)) {
            return 0;
        }

        $q = DB::table($table);

        foreach ($where as $k => $v) {
            if ($this->hasColumn($table, $k)) {
                $q->where($k, $v);
            }
        }

        if ($this->hasColumn($table, 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return (int) $q->count();
    }

    protected function getCashBalance(int $companyId): float
    {
        if ($this->hasTable('finance_bank_accounts')) {
            $q = DB::table('finance_bank_accounts');

            if ($this->hasColumn('finance_bank_accounts', 'company_id')) {
                $q->where('company_id', $companyId);
            }
            if ($this->hasColumn('finance_bank_accounts', 'current_balance')) {
                return (float) $q->sum('current_balance');
            }
            if ($this->hasColumn('finance_bank_accounts', 'balance')) {
                return (float) $q->sum('balance');
            }
        }

        return 0;
    }

    protected function getAccountsReceivable(int $companyId): float
    {
        if ($this->hasTable('sales_invoices')) {
            $q = DB::table('sales_invoices');

            if ($this->hasColumn('sales_invoices', 'company_id')) {
                $q->where('company_id', $companyId);
            }
            if ($this->hasColumn('sales_invoices', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($this->hasColumn('sales_invoices', 'status')) {
                $q->whereIn('status', ['posted', 'part_paid']);
            }
            if ($this->hasColumn('sales_invoices', 'balance_due')) {
                return (float) $q->sum('balance_due');
            }
            if ($this->hasColumn('sales_invoices', 'balance')) {
                return (float) $q->sum('balance');
            }
        }

        return 0;
    }

    protected function getAccountsPayable(int $companyId): float
    {
        if ($this->hasTable('finance_supplier_bills')) {
            $q = DB::table('finance_supplier_bills');

            if ($this->hasColumn('finance_supplier_bills', 'company_id')) {
                $q->where('company_id', $companyId);
            }
            if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($this->hasColumn('finance_supplier_bills', 'status')) {
                $q->whereIn('status', ['posted', 'part_paid']);
            }
            if ($this->hasColumn('finance_supplier_bills', 'balance_due')) {
                return (float) $q->sum('balance_due');
            }
        }

        return 0;
    }

    protected function getRevenueThisMonth(int $companyId): float
    {
        $month = now()->month;
        $year = now()->year;

        if ($this->hasTable('sales_invoices')) {
            $q = DB::table('sales_invoices');

            if ($this->hasColumn('sales_invoices', 'company_id')) {
                $q->where('company_id', $companyId);
            }
            if ($this->hasColumn('sales_invoices', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($this->hasColumn('sales_invoices', 'status')) {
                $q->whereIn('status', ['posted', 'part_paid', 'paid']);
            }
            if ($this->hasColumn('sales_invoices', 'invoice_date')) {
                $q->whereMonth('invoice_date', $month)->whereYear('invoice_date', $year);
            }
            if ($this->hasColumn('sales_invoices', 'total_amount')) {
                return (float) $q->sum('total_amount');
            }
            if ($this->hasColumn('sales_invoices', 'total')) {
                return (float) $q->sum('total');
            }
        }

        return 0;
    }

    protected function getExpensesThisMonth(int $companyId): float
    {
        $month = now()->month;
        $year = now()->year;

        if ($this->hasTable('expenses')) {
            $q = DB::table('expenses');

            if ($this->hasColumn('expenses', 'company_id')) {
                $q->where('company_id', $companyId);
            }
            if ($this->hasColumn('expenses', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($this->hasColumn('expenses', 'expense_date')) {
                $q->whereMonth('expense_date', $month)->whereYear('expense_date', $year);
            }
            if ($this->hasColumn('expenses', 'amount')) {
                return (float) $q->sum('amount');
            }
        }

        if ($this->hasTable('finance_journal_entry_lines') && $this->hasTable('finance_journal_entries') && $this->hasTable('finance_accounts')) {
            $q = DB::table('finance_journal_entry_lines as l')
                ->join('finance_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
                ->join('finance_accounts as a', 'a.id', '=', 'l.account_id');

            if ($this->hasColumn('finance_journal_entries', 'company_id')) {
                $q->where('e.company_id', $companyId);
            }
            if ($this->hasColumn('finance_journal_entries', 'status')) {
                $q->where('e.status', 'posted');
            }
            if ($this->hasColumn('finance_journal_entries', 'entry_date')) {
                $q->whereMonth('e.entry_date', $month)->whereYear('e.entry_date', $year);
            }

            if ($this->hasColumn('finance_accounts', 'account_type') && $this->hasColumn('finance_journal_entry_lines', 'debit')) {
                return (float) $q->where('a.account_type', 'expense')->sum('l.debit');
            }
        }

        return 0;
    }

    protected function getActiveProjects(int $companyId): int
    {
        if (!$this->hasTable('projects')) {
            return 0;
        }

        $q = DB::table('projects');

        if ($this->hasColumn('projects', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('projects', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('projects', 'status')) {
            $q->whereIn('status', ['active', 'in_progress', 'open']);
        }

        return (int) $q->count();
    }

    /**
     * Task visibility uses current_company_ids() (the correct multi-company
     * helper) rather than this controller's own single-company $companyId
     * param used everywhere else here - that's a known pre-existing gap in
     * this controller, not something newly introduced for tasks.
     */
    protected function getTaskCountByStatus(array $statuses): int
    {
        if (!$this->hasTable('project_tasks')) {
            return 0;
        }

        return (int) \Modules\Projects\Models\ProjectTask::query()
            ->whereIn('company_id', current_company_ids())
            ->whereIn('status', $statuses)
            ->count();
    }

    protected function getOverdueTasksCount(): int
    {
        if (!$this->hasTable('project_tasks')) {
            return 0;
        }

        return (int) \Modules\Projects\Models\ProjectTask::query()
            ->whereIn('company_id', current_company_ids())
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();
    }

    protected function getOverdueTasksList()
    {
        if (!$this->hasTable('project_tasks')) {
            return collect();
        }

        return \Modules\Projects\Models\ProjectTask::query()
            ->with(['project:id,project_name,project_code', 'assignees:id,name'])
            ->whereIn('company_id', current_company_ids())
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->orderBy('due_date')
            ->limit(8)
            ->get();
    }

    /**
     * The logged-in user's own open tasks, independent of which company is
     * currently selected in the switcher (a person's task list shouldn't
     * disappear just because they're viewing a different company's data) -
     * scoped by user_company_ids() rather than current_company_ids().
     */
    protected function getMyTasksSummary(): array
    {
        if (!$this->hasTable('project_tasks') || !auth()->check()) {
            return ['pending' => 0, 'in_progress' => 0, 'overdue' => 0, 'tasks' => collect()];
        }

        $base = \Modules\Projects\Models\ProjectTask::query()
            ->whereHas('assignees', fn ($q) => $q->where('users.id', auth()->id()))
            ->whereIn('company_id', user_company_ids());

        $pending = (clone $base)->where('status', 'pending')->count();
        $inProgress = (clone $base)->whereIn('status', ['in_progress', 'blocked'])->count();
        $overdue = (clone $base)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();

        $tasks = (clone $base)
            ->with('project:id,project_name')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->orderBy('due_date')
            ->limit(8)
            ->get();

        return ['pending' => $pending, 'in_progress' => $inProgress, 'overdue' => $overdue, 'tasks' => $tasks];
    }

    protected function getProjectsOverBudget(int $companyId): int
    {
        if (!$this->hasTable('projects') || !$this->hasColumn('projects', 'budget_amount') || !$this->hasColumn('projects', 'actual_cost')) {
            return 0;
        }

        $q = DB::table('projects')
            ->where('actual_cost', '>', DB::raw('budget_amount'));

        if ($this->hasColumn('projects', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('projects', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return (int) $q->count();
    }

    protected function getGrnPendingBilling(int $companyId): int
    {
        if (!$this->hasTable('goods_receipts')) {
            return 0;
        }

        $q = DB::table('goods_receipts');

        if ($this->hasColumn('goods_receipts', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('goods_receipts', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('goods_receipts', 'billing_status')) {
            $q->whereIn('billing_status', ['pending', 'unbilled']);
            return (int) $q->count();
        }

        return 0;
    }

    protected function getOpenTickets(int $companyId): int
    {
        if (!$this->hasTable('support_tickets')) {
            return 0;
        }

        $q = DB::table('support_tickets');

        if ($this->hasColumn('support_tickets', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('support_tickets', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('support_tickets', 'status')) {
            $q->whereNotIn('status', ['closed', 'resolved']);
        }

        return (int) $q->count();
    }

    protected function getLowStockItems(int $companyId): int
    {
        if (!$this->hasTable('products')) {
            return 0;
        }

        $q = DB::table('products');

        if ($this->hasColumn('products', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('products', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        if ($this->hasColumn('products', 'product_stock_quantity') && $this->hasColumn('products', 'reorder_level')) {
            $q->whereColumn('product_stock_quantity', '<=', 'reorder_level');
            return (int) $q->count();
        }

        return 0;
    }

    protected function getActiveLeads(int $companyId): int
    {
        if (!$this->hasTable('leads')) {
            return 0;
        }

        $q = DB::table('leads');

        if ($this->hasColumn('leads', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('leads', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('leads', 'status')) {
            $q->whereNotIn('status', ['converted', 'closed', 'lost']);
        }

        return (int) $q->count();
    }

    protected function getOpenOpportunities(int $companyId): int
    {
        if (!$this->hasTable('opportunities')) {
            return 0;
        }

        $q = DB::table('opportunities');

        if ($this->hasColumn('opportunities', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('opportunities', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('opportunities', 'status')) {
            $q->whereNotIn('status', ['won', 'lost', 'closed']);
        }

        return (int) $q->count();
    }

    protected function getBillableHoursThisMonth(int $companyId): float
    {
        if (!$this->hasTable('project_timesheets')) {
            return 0;
        }

        $q = DB::table('project_timesheets');

        if ($this->hasColumn('project_timesheets', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('project_timesheets', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('project_timesheets', 'entry_date')) {
            $q->whereMonth('entry_date', now()->month)
              ->whereYear('entry_date', now()->year);
        }
        if ($this->hasColumn('project_timesheets', 'billable_hours')) {
            return (float) $q->sum('billable_hours');
        }

        return 0;
    }

    protected function getProjectInvoiceTotalThisMonth(int $companyId): float
    {
        if (!$this->hasTable('project_invoices')) {
            return 0;
        }

        $q = DB::table('project_invoices');

        if ($this->hasColumn('project_invoices', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('project_invoices', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('project_invoices', 'invoice_date')) {
            $q->whereMonth('invoice_date', now()->month)
              ->whereYear('invoice_date', now()->year);
        }
        if ($this->hasColumn('project_invoices', 'status')) {
            $q->whereIn('status', ['posted', 'part_paid', 'paid']);
        }
        if ($this->hasColumn('project_invoices', 'total_amount')) {
            return (float) $q->sum('total_amount');
        }

        return 0;
    }

    protected function getFinanceTrend(int $companyId): array
    {
        $months = [];
        $revenue = [];
        $expenses = [];

        for ($i = 5; $i >= 0; $i--) {
            $date = now()->copy()->subMonths($i);
            $months[] = $date->format('M Y');

            $rev = 0;
            if ($this->hasTable('sales_invoices')) {
                $q = DB::table('sales_invoices');
                if ($this->hasColumn('sales_invoices', 'company_id')) {
                    $q->where('company_id', $companyId);
                }
                if ($this->hasColumn('sales_invoices', 'status')) {
                    $q->whereIn('status', ['posted', 'part_paid', 'paid']);
                }
                if ($this->hasColumn('sales_invoices', 'invoice_date')) {
                    $q->whereMonth('invoice_date', $date->month)
                      ->whereYear('invoice_date', $date->year);
                }
                if ($this->hasColumn('sales_invoices', 'total_amount')) {
                    $rev = (float) $q->sum('total_amount');
                } elseif ($this->hasColumn('sales_invoices', 'total')) {
                    $rev = (float) $q->sum('total');
                }
            }

            $exp = 0;
            if ($this->hasTable('expenses')) {
                $q = DB::table('expenses');
                if ($this->hasColumn('expenses', 'company_id')) {
                    $q->where('company_id', $companyId);
                }
                if ($this->hasColumn('expenses', 'expense_date')) {
                    $q->whereMonth('expense_date', $date->month)
                      ->whereYear('expense_date', $date->year);
                }
                if ($this->hasColumn('expenses', 'amount')) {
                    $exp = (float) $q->sum('amount');
                }
            }

            $revenue[] = round($rev, 2);
            $expenses[] = round($exp, 2);
        }

        return [
            'labels' => $months,
            'revenue' => $revenue,
            'expenses' => $expenses,
        ];
    }

    protected function getProcurementStatusSummary(int $companyId): array
    {
        return [
            'rfqs' => $this->getCountIfTableExists('purchase_requisitions', ['company_id' => $companyId, 'status' => 'open']),
            'quotes_pending' => $this->getCountIfTableExists('supplier_quotations', ['company_id' => $companyId, 'status' => 'pending']),
            'purchase_orders' => $this->getCountIfTableExists('purchase_orders', ['company_id' => $companyId, 'status' => 'open']),
            'grn_pending_billing' => $this->getGrnPendingBilling($companyId),
        ];
    }

    protected function getProjectStatusSummary(int $companyId): array
    {
        if (!$this->hasTable('projects')) {
            return [
                'labels' => ['Active', 'Completed', 'On Hold', 'Cancelled'],
                'values' => [0, 0, 0, 0],
            ];
        }

        $labels = ['Active', 'Completed', 'On Hold', 'Cancelled'];
        $statuses = [
            ['active', 'in_progress', 'open'],
            ['completed', 'closed'],
            ['on_hold', 'paused'],
            ['cancelled'],
        ];

        $values = [];

        foreach ($statuses as $group) {
            $q = DB::table('projects');
            if ($this->hasColumn('projects', 'company_id')) {
                $q->where('company_id', $companyId);
            }
            if ($this->hasColumn('projects', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($this->hasColumn('projects', 'status')) {
                $q->whereIn('status', $group);
            }
            $values[] = (int) $q->count();
        }

        return compact('labels', 'values');
    }

    protected function getTicketStatusSummary(int $companyId): array
    {
        if (!$this->hasTable('support_tickets')) {
            return [
                'labels' => ['Open', 'In Progress', 'Resolved', 'Closed'],
                'values' => [0, 0, 0, 0],
            ];
        }

        $map = [
            'Open' => ['open'],
            'In Progress' => ['in_progress', 'pending'],
            'Resolved' => ['resolved'],
            'Closed' => ['closed'],
        ];

        $labels = [];
        $values = [];

        foreach ($map as $label => $statuses) {
            $q = DB::table('support_tickets');
            if ($this->hasColumn('support_tickets', 'company_id')) {
                $q->where('company_id', $companyId);
            }
            if ($this->hasColumn('support_tickets', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($this->hasColumn('support_tickets', 'status')) {
                $q->whereIn('status', $statuses);
            }
            $labels[] = $label;
            $values[] = (int) $q->count();
        }

        return compact('labels', 'values');
    }

    protected function getTopCostProjects(int $companyId): array
    {
        if (!$this->hasTable('project_costs') || !$this->hasTable('projects')) {
            return [];
        }

        $q = DB::table('project_costs as pc')
            ->join('projects as p', 'p.id', '=', 'pc.project_id')
            ->selectRaw('p.project_name, p.project_code, SUM(pc.amount) as total_amount');

        if ($this->hasColumn('project_costs', 'company_id')) {
            $q->where('pc.company_id', $companyId);
        }
        if ($this->hasColumn('project_costs', 'deleted_at')) {
            $q->whereNull('pc.deleted_at');
        }
        if ($this->hasColumn('project_costs', 'status')) {
            $q->where('pc.status', 'posted');
        }

        return $q->groupBy('p.project_name', 'p.project_code')
            ->orderByDesc('total_amount')
            ->limit(5)
            ->get()
            ->map(fn($r) => [
                'name' => trim(($r->project_code ?? '') . ' - ' . ($r->project_name ?? '')),
                'amount' => (float) $r->total_amount,
            ])->toArray();
    }

    protected function getOverdueCustomerInvoices(int $companyId)
    {
        if (!$this->hasTable('sales_invoices') || !$this->hasColumn('sales_invoices', 'due_date')) {
            return collect();
        }

        $q = DB::table('sales_invoices');
        if ($this->hasColumn('sales_invoices', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('sales_invoices', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('sales_invoices', 'status')) {
            $q->whereIn('status', ['posted', 'part_paid']);
        }

        return $q->whereDate('due_date', '<', now()->toDateString())
            ->limit(8)
            ->get();
    }

    protected function getOverdueSupplierBills(int $companyId)
    {
        if (!$this->hasTable('finance_supplier_bills') || !$this->hasColumn('finance_supplier_bills', 'due_date')) {
            return collect();
        }

        $q = DB::table('finance_supplier_bills');
        if ($this->hasColumn('finance_supplier_bills', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if ($this->hasColumn('finance_supplier_bills', 'status')) {
            $q->whereIn('status', ['posted', 'part_paid']);
        }

        return $q->whereDate('due_date', '<', now()->toDateString())
            ->limit(8)
            ->get();
    }

    protected function getOverBudgetProjectsList(int $companyId)
    {
        if (!$this->hasTable('projects') || !$this->hasColumn('projects', 'budget_amount') || !$this->hasColumn('projects', 'actual_cost')) {
            return collect();
        }

        $q = DB::table('projects')
            ->where('actual_cost', '>', DB::raw('budget_amount'));

        if ($this->hasColumn('projects', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('projects', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return $q->limit(8)->get();
    }

    protected function getLowStockItemsList(int $companyId)
    {
        if (!$this->hasTable('products') || !$this->hasColumn('products', 'product_stock_quantity') || !$this->hasColumn('products', 'reorder_level')) {
            return collect();
        }

        $q = DB::table('products')
            ->whereColumn('product_stock_quantity', '<=', 'reorder_level');

        if ($this->hasColumn('products', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('products', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return $q->limit(8)->get();
    }

    protected function getRecentSalesInvoices(int $companyId)
    {
        if (!$this->hasTable('sales_invoices')) return collect();

        $q = DB::table('sales_invoices');
        if ($this->hasColumn('sales_invoices', 'company_id')) $q->where('company_id', $companyId);
        if ($this->hasColumn('sales_invoices', 'deleted_at')) $q->whereNull('deleted_at');

        return $q->orderByDesc('id')->limit(5)->get();
    }

    protected function getRecentSupplierBills(int $companyId)
    {
        if (!$this->hasTable('finance_supplier_bills')) return collect();

        $q = DB::table('finance_supplier_bills');
        if ($this->hasColumn('finance_supplier_bills', 'company_id')) $q->where('company_id', $companyId);
        if ($this->hasColumn('finance_supplier_bills', 'deleted_at')) $q->whereNull('deleted_at');

        return $q->orderByDesc('id')->limit(5)->get();
    }

    protected function getRecentProjectInvoices(int $companyId)
    {
        if (!$this->hasTable('project_invoices')) return collect();

        $q = DB::table('project_invoices');
        if ($this->hasColumn('project_invoices', 'company_id')) $q->where('company_id', $companyId);
        if ($this->hasColumn('project_invoices', 'deleted_at')) $q->whereNull('deleted_at');

        return $q->orderByDesc('id')->limit(5)->get();
    }

    protected function getRecentTimesheets(int $companyId)
    {
        if (!$this->hasTable('project_timesheets')) return collect();

        $q = DB::table('project_timesheets');
        if ($this->hasColumn('project_timesheets', 'company_id')) $q->where('company_id', $companyId);
        if ($this->hasColumn('project_timesheets', 'deleted_at')) $q->whereNull('deleted_at');

        return $q->orderByDesc('id')->limit(5)->get();
    }

    protected function getRecentJournalEntries(int $companyId)
    {
        if (!$this->hasTable('finance_journal_entries')) return collect();

        $q = DB::table('finance_journal_entries');
        if ($this->hasColumn('finance_journal_entries', 'company_id')) $q->where('company_id', $companyId);

        return $q->orderByDesc('id')->limit(5)->get();
    }
}