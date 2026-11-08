<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CooDashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:core.dashboard.coo.view');
    }

    public function index()
    {
        $companyId = auth()->user()->company_id ?? 1;

        $kpis = [
            'open_requisitions'          => $this->countByStatuses('proc_purchase_requisitions', $companyId, ['draft', 'submitted']),
            'pending_supplier_quotes'    => $this->countByStatuses('proc_supplier_quotations', $companyId, ['submitted', 'reviewed']),
            'open_purchase_orders'       => $this->countByStatuses('proc_purchase_orders', $companyId, ['draft', 'approved', 'issued', 'partially_rcv']),
            'goods_receipts_pending'     => $this->countByStatuses('proc_goods_receipts', $companyId, ['draft'], 'status'),
            'grn_pending_billing'        => $this->countPendingBillingPurchaseOrders($companyId),
            'active_projects'            => $this->countByStatuses('projects', $companyId, ['active', 'open', 'in_progress']),
            'projects_over_budget'       => $this->getProjectsOverBudgetCount($companyId),
            'billable_hours_month'       => $this->getBillableHoursThisMonth($companyId),
            'open_tickets'               => $this->countOpenTickets($companyId),
            'overdue_tickets'            => $this->countOverdueTickets($companyId),
            'low_stock_items'            => $this->countLowStockItems($companyId),
            'open_work_orders'           => $this->countByStatuses('work_orders', $companyId, ['open', 'released', 'in_progress']),
            'late_milestones'            => $this->countLateMilestones($companyId),
        ];

        $procurementPipeline = $this->getProcurementPipeline($companyId);
        $projectExecution = $this->getProjectExecutionSummary($companyId);
        $supportSummary = $this->getSupportSummary($companyId);
        $inventorySummary = $this->getInventorySummary($companyId);
        $productionSummary = $this->getProductionSummary($companyId);

        $riskItems = [
            'late_projects'        => $this->getLateProjects($companyId),
            'late_milestones'      => $this->getLateMilestones($companyId),
            'low_stock_items'      => $this->getLowStockItems($companyId),
            'overdue_tickets'      => $this->getOverdueTickets($companyId),
            'pending_goods_receipt'=> $this->getPendingGoodsReceipts($companyId),
            'stuck_in_approval'    => $this->getStuckInApproval($companyId),
        ];

        $recentActivities = [
            'purchase_orders' => $this->getRecentRows('proc_purchase_orders', $companyId, 5),
            'goods_receipts'  => $this->getRecentRows('proc_goods_receipts', $companyId, 5),
            'project_tasks'   => $this->hasTable('tasks') ? $this->baseQuery('tasks', $companyId)->whereNotNull('project_id')->orderByDesc('id')->limit(5)->get() : collect(),
            'timesheets'      => $this->getRecentRows('project_timesheets', $companyId, 5),
            'tickets'         => $this->getRecentRows('support_tickets', $companyId, 5),
        ];

        return view('dashboard.coo', compact(
            'kpis',
            'procurementPipeline',
            'projectExecution',
            'supportSummary',
            'inventorySummary',
            'productionSummary',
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

    protected function baseQuery(string $table, int $companyId)
    {
        $q = DB::table($table);

        if ($this->hasColumn($table, 'company_id')) {
            $q->where('company_id', $companyId);
        }

        if ($this->hasColumn($table, 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return $q;
    }

    protected function countByStatuses(string $table, int $companyId, array $statuses, string $statusColumn = 'status'): int
    {
        if (!$this->hasTable($table) || !$this->hasColumn($table, $statusColumn)) {
            return 0;
        }

        return (int) $this->baseQuery($table, $companyId)
            ->whereIn($statusColumn, $statuses)
            ->count();
    }

    protected function countOpenTickets(int $companyId): int
    {
        if (!$this->hasTable('support_tickets') || !$this->hasColumn('support_tickets', 'status')) {
            return 0;
        }

        return (int) $this->baseQuery('support_tickets', $companyId)
            ->whereNotIn('status', ['closed', 'resolved'])
            ->count();
    }

    protected function countOverdueTickets(int $companyId): int
    {
        if (!$this->hasTable('support_tickets') || !$this->hasColumn('support_tickets', 'due_date')) {
            return 0;
        }

        $q = $this->baseQuery('support_tickets', $companyId)
            ->whereDate('due_date', '<', now()->toDateString());

        if ($this->hasColumn('support_tickets', 'status')) {
            $q->whereNotIn('status', ['closed', 'resolved']);
        }

        return (int) $q->count();
    }

    protected function countLowStockItems(int $companyId): int
    {
        if (
            !$this->hasTable('products') ||
            !$this->hasColumn('products', 'product_stock_quantity') ||
            !$this->hasColumn('products', 'reorder_level')
        ) {
            return 0;
        }

        return (int) $this->baseQuery('products', $companyId)
            ->whereColumn('product_stock_quantity', '<=', 'reorder_level')
            ->count();
    }

    protected function getProjectsOverBudgetCount(int $companyId): int
    {
        if (
            !$this->hasTable('projects') ||
            !$this->hasColumn('projects', 'budget_amount') ||
            !$this->hasColumn('projects', 'actual_cost')
        ) {
            return 0;
        }

        return (int) $this->baseQuery('projects', $companyId)
            ->where('actual_cost', '>', DB::raw('budget_amount'))
            ->count();
    }

    protected function getBillableHoursThisMonth(int $companyId): float
    {
        if (!$this->hasTable('project_timesheets')) {
            return 0;
        }

        $q = $this->baseQuery('project_timesheets', $companyId);

        if ($this->hasColumn('project_timesheets', 'entry_date')) {
            $q->whereMonth('entry_date', now()->month)
              ->whereYear('entry_date', now()->year);
        }

        if ($this->hasColumn('project_timesheets', 'billable_hours')) {
            return round((float) $q->sum('billable_hours'), 2);
        }

        return 0;
    }

    protected function countLateMilestones(int $companyId): int
    {
        if (!$this->hasTable('project_milestones') || !$this->hasColumn('project_milestones', 'due_date')) {
            return 0;
        }

        $q = $this->baseQuery('project_milestones', $companyId)
            ->whereDate('due_date', '<', now()->toDateString());

        if ($this->hasColumn('project_milestones', 'status')) {
            $q->whereNotIn('status', ['completed', 'closed']);
        }

        return (int) $q->count();
    }

    protected function getProcurementPipeline(int $companyId): array
    {
        return [
            'labels' => ['Requisitions', 'Quotations', 'Purchase Orders', 'Goods Receipts', 'Pending Billing'],
            'values' => [
                $this->countByStatuses('proc_purchase_requisitions', $companyId, ['draft', 'submitted']),
                $this->countByStatuses('proc_supplier_quotations', $companyId, ['submitted', 'reviewed']),
                $this->countByStatuses('proc_purchase_orders', $companyId, ['draft', 'approved', 'issued', 'partially_rcv']),
                $this->countByStatuses('proc_goods_receipts', $companyId, ['posted']),
                $this->countPendingBillingPurchaseOrders($companyId),
            ],
        ];
    }

    /**
     * "Pending billing" lives on the PO itself (billed_amount vs
     * received_amount), not a goods_receipts.billing_status column that
     * never existed on the current proc_goods_receipts table - the same
     * received-but-not-yet-billed signal the 3-way-match billing flow
     * already tracks.
     */
    protected function countPendingBillingPurchaseOrders(int $companyId): int
    {
        if (!$this->hasTable('proc_purchase_orders')
            || !$this->hasColumn('proc_purchase_orders', 'received_amount')
            || !$this->hasColumn('proc_purchase_orders', 'billed_amount')) {
            return 0;
        }

        $q = DB::table('proc_purchase_orders')
            ->where('received_amount', '>', 0)
            ->whereColumn('billed_amount', '<', 'received_amount');

        if ($this->hasColumn('proc_purchase_orders', 'company_id')) {
            $q->where('company_id', $companyId);
        }
        if ($this->hasColumn('proc_purchase_orders', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return (int) $q->count();
    }

    protected function getProjectExecutionSummary(int $companyId): array
    {
        $active = $this->countByStatuses('projects', $companyId, ['active', 'open', 'in_progress']);

        $openTasks = 0;
        $completedTasks = 0;

        if ($this->hasTable('tasks') && $this->hasColumn('tasks', 'status')) {
            $openTasks = (int) $this->baseQuery('tasks', $companyId)
                ->whereNotNull('project_id')
                ->whereNotIn('status', ['completed', 'closed'])
                ->count();

            $completedTasks = (int) $this->baseQuery('tasks', $companyId)
                ->whereNotNull('project_id')
                ->whereIn('status', ['completed', 'closed'])
                ->count();
        }

        $lateMilestones = $this->countLateMilestones($companyId);

        return [
            'active_projects' => $active,
            'open_tasks' => $openTasks,
            'completed_tasks' => $completedTasks,
            'late_milestones' => $lateMilestones,
        ];
    }

    protected function getSupportSummary(int $companyId): array
    {
        $open = $this->countOpenTickets($companyId);
        $overdue = $this->countOverdueTickets($companyId);

        $resolved = 0;
        if ($this->hasTable('support_tickets') && $this->hasColumn('support_tickets', 'status')) {
            $resolved = (int) $this->baseQuery('support_tickets', $companyId)
                ->whereIn('status', ['resolved', 'closed'])
                ->count();
        }

        return [
            'open_tickets' => $open,
            'overdue_tickets' => $overdue,
            'resolved_tickets' => $resolved,
        ];
    }

    protected function getInventorySummary(int $companyId): array
    {
        $lowStock = $this->countLowStockItems($companyId);

        $totalProducts = 0;
        $stockQty = 0;

        if ($this->hasTable('products')) {
            $q = $this->baseQuery('products', $companyId);

            $totalProducts = (int) (clone $q)->count();

            if ($this->hasColumn('products', 'product_stock_quantity')) {
                $stockQty = round((float) (clone $q)->sum('product_stock_quantity'), 2);
            }
        }

        return [
            'low_stock_items' => $lowStock,
            'total_products' => $totalProducts,
            'total_stock_qty' => $stockQty,
        ];
    }

    protected function getProductionSummary(int $companyId): array
    {
        $open = $this->countByStatuses('work_orders', $companyId, ['open', 'released', 'in_progress']);
        $completed = $this->countByStatuses('work_orders', $companyId, ['completed', 'closed']);
        $draft = $this->countByStatuses('work_orders', $companyId, ['draft']);

        return [
            'open_work_orders' => $open,
            'completed_work_orders' => $completed,
            'draft_work_orders' => $draft,
        ];
    }

    protected function getLateProjects(int $companyId)
    {
        if (!$this->hasTable('projects') || !$this->hasColumn('projects', 'end_date')) {
            return collect();
        }

        $q = $this->baseQuery('projects', $companyId)
            ->whereDate('end_date', '<', now()->toDateString());

        if ($this->hasColumn('projects', 'status')) {
            $q->whereNotIn('status', ['completed', 'closed', 'cancelled']);
        }

        return $q->limit(5)->get();
    }

    protected function getLateMilestones(int $companyId)
    {
        if (!$this->hasTable('project_milestones') || !$this->hasColumn('project_milestones', 'due_date')) {
            return collect();
        }

        $q = $this->baseQuery('project_milestones', $companyId)
            ->whereDate('due_date', '<', now()->toDateString());

        if ($this->hasColumn('project_milestones', 'status')) {
            $q->whereNotIn('status', ['completed', 'closed']);
        }

        return $q->limit(5)->get();
    }

    protected function getLowStockItems(int $companyId)
    {
        if (
            !$this->hasTable('products') ||
            !$this->hasColumn('products', 'product_stock_quantity') ||
            !$this->hasColumn('products', 'reorder_level')
        ) {
            return collect();
        }

        return $this->baseQuery('products', $companyId)
            ->whereColumn('product_stock_quantity', '<=', 'reorder_level')
            ->limit(5)
            ->get();
    }

    protected function getOverdueTickets(int $companyId)
    {
        if (!$this->hasTable('support_tickets') || !$this->hasColumn('support_tickets', 'due_date')) {
            return collect();
        }

        $q = $this->baseQuery('support_tickets', $companyId)
            ->whereDate('due_date', '<', now()->toDateString());

        if ($this->hasColumn('support_tickets', 'status')) {
            $q->whereNotIn('status', ['resolved', 'closed']);
        }

        return $q->limit(5)->get();
    }

    protected function getPendingGoodsReceipts(int $companyId)
    {
        if (!$this->hasTable('proc_goods_receipts')) {
            return collect();
        }

        $q = $this->baseQuery('proc_goods_receipts', $companyId);

        if ($this->hasColumn('proc_goods_receipts', 'status')) {
            $q->whereIn('status', ['draft']);
        }

        return $q->limit(5)->get();
    }

    /**
     * Unifies the three Procurement approval gates (requisition awaiting
     * approval, supplier quotation awaiting a decision, PO awaiting
     * approval) into one "oldest first" list, since none of them have a
     * real "pending my approval" queue of their own (approval is
     * permission-based, not assigned to a named approver) - this is the
     * closest thing to that for an exec: what's been sitting the longest.
     */
    protected function getStuckInApproval(int $companyId)
    {
        $items = collect();

        if ($this->hasTable('proc_purchase_requisitions')) {
            $this->baseQuery('proc_purchase_requisitions', $companyId)
                ->where('status', 'submitted')
                ->get(['id', 'requisition_no', 'updated_at'])
                ->each(function ($r) use ($items) {
                    $items->push((object) [
                        'type'  => 'Requisition',
                        'label' => $r->requisition_no ?: ('Requisition-' . $r->id),
                        'since' => $r->updated_at,
                        'days'  => $r->updated_at ? (int) now()->diffInDays($r->updated_at, true) : 0,
                        'url'   => route('admin.procurement.purchase_requisitions.index'),
                    ]);
                });
        }

        if ($this->hasTable('proc_supplier_quotations')) {
            $this->baseQuery('proc_supplier_quotations', $companyId)
                ->whereIn('status', ['submitted', 'reviewed'])
                ->get(['id', 'quotation_no', 'submitted_at', 'updated_at'])
                ->each(function ($r) use ($items) {
                    $since = $r->submitted_at ?? $r->updated_at;
                    $items->push((object) [
                        'type'  => 'Supplier Quotation',
                        'label' => $r->quotation_no ?: ('Quotation-' . $r->id),
                        'since' => $since,
                        'days'  => $since ? (int) now()->diffInDays($since, true) : 0,
                        'url'   => route('admin.procurement.supplier_quotations.index'),
                    ]);
                });
        }

        if ($this->hasTable('proc_purchase_orders')) {
            $this->baseQuery('proc_purchase_orders', $companyId)
                ->where('status', 'draft')
                ->get(['id', 'po_no', 'updated_at'])
                ->each(function ($r) use ($items) {
                    $items->push((object) [
                        'type'  => 'Purchase Order',
                        'label' => $r->po_no ?: ('PO-' . $r->id),
                        'since' => $r->updated_at,
                        'days'  => $r->updated_at ? (int) now()->diffInDays($r->updated_at, true) : 0,
                        'url'   => route('admin.procurement.purchase_orders.index'),
                    ]);
                });
        }

        return $items->sortByDesc('days')->values()->take(8);
    }

    protected function getRecentRows(string $table, int $companyId, int $limit = 5)
    {
        if (!$this->hasTable($table)) {
            return collect();
        }

        return $this->baseQuery($table, $companyId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}