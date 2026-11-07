<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Production\Models\WorkOrder;

/**
 * Builds the per-module "needs your attention" widgets on the main
 * dashboard: what's pending/blocked/recently completed for tasks assigned
 * to the viewer, and separately for tasks they supervise. Each public
 * method returns null when the viewer has no access to that module/
 * permission at all, so the dashboard can simply skip rendering the card -
 * callers should never show an empty "0 of everything" card for a module
 * the viewer can't see into.
 *
 * One service method per module is added wave-by-wave (Projects/Production
 * first); later waves (Procurement, Finance, HRM, CRM, Sales, Inventory)
 * add their own methods here rather than scattering this logic across
 * controllers, since every widget needs the same company/permission-aware
 * shape and will be polled from the same JSON endpoint.
 */
class DashboardAttentionService
{
    private const RECENT_COMPLETION_DAYS = 7;
    private const OPEN_ITEMS_LIMIT = 8;
    private const RECENT_ITEMS_LIMIT = 5;

    public function projects(User $user): ?array
    {
        if (! canAccessModule('projects') || ! $user->can('projects.tasks.view')) {
            return null;
        }

        $companyScope = fn ($q) => $q->whereIn('company_id', user_company_ids($user));

        $mine = $this->summarizeProjectTasks(
            Task::query()->whereNotNull('project_id')->assignedToUser($user->id)->tap($companyScope)
        );

        $supervisedBase = Task::query()->whereNotNull('project_id')->supervisedByUser($user->id)->tap($companyScope);
        $supervised = $supervisedBase->exists()
            ? $this->summarizeProjectTasks(Task::query()->whereNotNull('project_id')->supervisedByUser($user->id)->tap($companyScope))
            : null;

        return [
            'module' => 'projects',
            'label' => 'Projects',
            'type' => 'tasks',
            'mine' => $mine,
            'supervised' => $supervised,
        ];
    }

    public function production(User $user): ?array
    {
        if (! canAccessModule('production') || ! $user->can('production.work_orders.view')) {
            return null;
        }

        $companyScope = fn ($q) => $q->where('taskable_type', WorkOrder::class)->whereIn('company_id', user_company_ids($user));

        $mine = $this->summarizeWorkOrderTasks(
            Task::query()->assignedToUser($user->id)->tap($companyScope)
        );

        $supervisedBase = Task::query()->supervisedByUser($user->id)->tap($companyScope);
        $supervised = $supervisedBase->exists()
            ? $this->summarizeWorkOrderTasks(Task::query()->supervisedByUser($user->id)->tap($companyScope))
            : null;

        if ($mine === null && $supervised === null) {
            return null;
        }

        return [
            'module' => 'production',
            'label' => 'Production',
            'type' => 'tasks',
            'mine' => $mine,
            'supervised' => $supervised,
        ];
    }

    /**
     * The standalone cross-module Tasks system (general tasks, or ones
     * linked to CRM/Procurement via taskable_type) - deliberately excludes
     * Project-scoped and Work-Order-taskable tasks, since those already
     * have their own widgets above and would otherwise be double-counted.
     */
    public function tasks(User $user): ?array
    {
        if (! canAccessModule('tasks') || ! $user->can('tasks.view')) {
            return null;
        }

        $companyScope = fn ($q) => $q->whereNull('project_id')
            ->where(fn ($qq) => $qq->whereNull('taskable_type')->orWhere('taskable_type', '!=', WorkOrder::class))
            ->whereIn('company_id', user_company_ids($user));

        $mine = $this->summarizeGeneralTasks(
            Task::query()->assignedToUser($user->id)->tap($companyScope)
        );

        $supervisedBase = Task::query()->supervisedByUser($user->id)->tap($companyScope);
        $supervised = $supervisedBase->exists()
            ? $this->summarizeGeneralTasks(Task::query()->supervisedByUser($user->id)->tap($companyScope))
            : null;

        if ($mine === null && $supervised === null) {
            return null;
        }

        return [
            'module' => 'tasks',
            'label' => 'Tasks',
            'type' => 'tasks',
            'mine' => $mine,
            'supervised' => $supervised,
        ];
    }

    /**
     * Procurement has no "pending my approval" personal queue - approving a
     * requisition/PO is permission-gated, not assigned to a named approver
     * (confirmed: no approver_id/threshold-routing column anywhere), so
     * "pending approval" is necessarily the same company-wide count every
     * holder of the .approve permission sees. The one genuinely personal
     * piece is "my requisitions" via the real requested_by column.
     */
    public function procurement(User $user): ?array
    {
        if (! canAccessModule('procurement') || ! $user->can('procurement.requisitions.view')) {
            return null;
        }

        $companyIds = user_company_ids($user);
        $sections = [];

        $myReqBase = DB::table('proc_purchase_requisitions')
            ->where('requested_by', $user->id)
            ->whereIn('company_id', $companyIds);

        $myAwaiting = (clone $myReqBase)->where('status', 'submitted')->count();
        $myRejected = (clone $myReqBase)->where('status', 'rejected')->count();

        if ($myAwaiting + $myRejected > 0) {
            $sections[] = [
                'heading' => 'My Requisitions',
                'metrics' => [
                    ['label' => 'Awaiting Approval', 'value' => $myAwaiting, 'severity' => $myAwaiting ? 'warn' : 'ok'],
                    ['label' => 'Rejected', 'value' => $myRejected, 'severity' => $myRejected ? 'danger' : 'ok'],
                ],
                'url' => route('admin.procurement.purchase_requisitions.index'),
            ];
        }

        if ($user->can('procurement.requisitions.approve')) {
            $pending = DB::table('proc_purchase_requisitions')
                ->whereIn('company_id', $companyIds)
                ->where('status', 'submitted')
                ->count();

            $sections[] = [
                'heading' => 'Requisitions Pending Approval',
                'metrics' => [
                    ['label' => 'Awaiting Approval', 'value' => $pending, 'severity' => $pending ? 'warn' : 'ok'],
                ],
                'url' => route('admin.procurement.purchase_requisitions.index'),
            ];
        }

        if ($user->can('procurement.purchase_orders.approve')) {
            $pending = DB::table('proc_purchase_orders')
                ->whereIn('company_id', $companyIds)
                ->where('status', 'draft')
                ->count();

            $sections[] = [
                'heading' => 'Purchase Orders Pending Approval',
                'metrics' => [
                    ['label' => 'Awaiting Approval', 'value' => $pending, 'severity' => $pending ? 'warn' : 'ok'],
                ],
                'url' => route('admin.procurement.purchase_orders.index'),
            ];
        }

        if ($user->can('procurement.rfqs.view')) {
            $overdue = DB::table('proc_request_for_quotations')
                ->whereIn('company_id', $companyIds)
                ->whereIn('status', ['draft', 'sent'])
                ->whereDate('closing_date', '<', now()->toDateString())
                ->count();

            if ($overdue > 0) {
                $sections[] = [
                    'heading' => 'RFQs Overdue',
                    'metrics' => [
                        ['label' => 'Past Closing Date', 'value' => $overdue, 'severity' => 'danger'],
                    ],
                    'url' => route('admin.procurement.rfqs.index'),
                ];
            }
        }

        if ($user->can('procurement.purchase_orders.view')) {
            $overdue = DB::table('proc_purchase_orders')
                ->whereIn('company_id', $companyIds)
                ->whereIn('status', ['issued', 'partially_rcv'])
                ->whereNotNull('expected_delivery_date')
                ->whereDate('expected_delivery_date', '<', now()->toDateString())
                ->count();

            if ($overdue > 0) {
                $sections[] = [
                    'heading' => 'Purchase Orders Overdue for Delivery',
                    'metrics' => [
                        ['label' => 'Past Expected Delivery', 'value' => $overdue, 'severity' => 'danger'],
                    ],
                    'url' => route('admin.procurement.purchase_orders.index'),
                ];
            }
        }

        if (empty($sections)) {
            return null;
        }

        return [
            'module' => 'procurement',
            'label' => 'Procurement',
            'type' => 'metrics',
            'sections' => $sections,
        ];
    }

    /**
     * Most Finance tables track who posted/voided a record, not who
     * requested it (confirmed: no created_by on journal entries, supplier
     * bills, or sales invoices) - those surface as company-wide counts.
     * Bank reconciliations and petty cash reconciliations are the two
     * tables that DO have a real created_by, so those sections are
     * genuinely personal ("my reconciliations still open/pending").
     */
    public function finance(User $user): ?array
    {
        if (! canAccessModule('finance')) {
            return null;
        }

        $companyIds = user_company_ids($user);
        $sections = [];

        if ($user->can('finance.bank_reconciliation.view')) {
            $myOpen = DB::table('finance_bank_reconciliations')
                ->where('created_by', $user->id)
                ->whereIn('company_id', $companyIds)
                ->where('status', '!=', 'closed')
                ->count();

            if ($myOpen > 0) {
                $sections[] = [
                    'heading' => 'My Bank Reconciliations',
                    'metrics' => [
                        ['label' => 'Still In Progress', 'value' => $myOpen, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.finance.bank_reconciliations.index'),
                ];
            }
        }

        if ($user->can('finance.petty_cash.reconciliation.view')) {
            $myPending = DB::table('petty_cash_reconciliations')
                ->where('created_by', $user->id)
                ->whereIn('company_id', $companyIds)
                ->where('status', 'submitted')
                ->count();
            $myRejected = DB::table('petty_cash_reconciliations')
                ->where('created_by', $user->id)
                ->whereIn('company_id', $companyIds)
                ->where('status', 'rejected')
                ->count();

            if ($myPending + $myRejected > 0) {
                $sections[] = [
                    'heading' => 'My Petty Cash Reconciliations',
                    'metrics' => [
                        ['label' => 'Pending Approval', 'value' => $myPending, 'severity' => $myPending ? 'warn' : 'ok'],
                        ['label' => 'Rejected', 'value' => $myRejected, 'severity' => $myRejected ? 'danger' : 'ok'],
                    ],
                    'url' => route('admin.finance.petty_cash.reconciliations'),
                ];
            }
        }

        if ($user->can('finance.ap.view')) {
            $overdue = DB::table('finance_supplier_bills')
                ->whereIn('company_id', $companyIds)
                ->whereIn('status', ['posted', 'part_paid'])
                ->where('balance_due', '>', 0)
                ->whereDate('due_date', '<', now()->toDateString())
                ->count();

            if ($overdue > 0) {
                $sections[] = [
                    'heading' => 'Supplier Bills Overdue',
                    'metrics' => [
                        ['label' => 'Unpaid Past Due', 'value' => $overdue, 'severity' => 'danger'],
                    ],
                    'url' => route('admin.finance.supplier_bills.index'),
                ];
            }
        }

        if ($user->can('finance.ar.view')) {
            $overdue = DB::table('v_ar_open_invoices as v')
                ->join('customers as c', 'c.id', '=', 'v.customer_id')
                ->where('v.balance_due', '>', 0)
                ->whereIn('c.company_id', $companyIds)
                ->whereDate('v.due_date', '<', now()->toDateString())
                ->count();

            if ($overdue > 0) {
                $sections[] = [
                    'heading' => 'Customer Invoices Overdue',
                    'metrics' => [
                        ['label' => 'Unpaid Past Due', 'value' => $overdue, 'severity' => 'danger'],
                    ],
                    'url' => route('admin.finance.ar.ageing'),
                ];
            }
        }

        if ($user->can('finance.asset_capitalisations.view')) {
            $pending = DB::table('finance_asset_capitalisations')
                ->whereIn('company_id', $companyIds)
                ->whereNull('converted_asset_id')
                ->where('status', '!=', 'voided')
                ->count();

            if ($pending > 0) {
                $sections[] = [
                    'heading' => 'Fixed Assets Pending Capitalisation',
                    'metrics' => [
                        ['label' => 'Awaiting Capitalisation', 'value' => $pending, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.finance.fixed_assets.capitalisations.index'),
                ];
            }
        }

        if (empty($sections)) {
            return null;
        }

        return [
            'module' => 'finance',
            'label' => 'Finance',
            'type' => 'metrics',
            'sections' => $sections,
        ];
    }

    /**
     * Leave approval is permission-gated with no named-approver column
     * anywhere (confirmed in EmployeeController), so "pending approval" is
     * a blanket company-wide count, same as Procurement/Finance. Interview
     * scheduling and payroll run authorship ARE genuinely personal
     * (interviewer_id/created_by are real columns). Training and
     * Performance are deliberately left out - neither has a real
     * enrollment/completion/review-due table to query, so a widget for
     * either would have to invent fields that don't exist.
     */
    public function hrm(User $user): ?array
    {
        if (! canAccessModule('hrm')) {
            return null;
        }

        $companyIds = user_company_ids($user);
        $sections = [];

        if ($user->can('hrm.leaves.view')) {
            $employee = current_employee();

            if ($employee) {
                $myPending = DB::table('leaves')->where('employee_id', $employee->id)->where('status', 'pending')->count();

                if ($myPending > 0) {
                    $sections[] = [
                        'heading' => 'My Leave Requests',
                        'metrics' => [
                            ['label' => 'Pending Approval', 'value' => $myPending, 'severity' => 'warn'],
                        ],
                        'url' => route('admin.hrm.employees.leaves.index'),
                    ];
                }
            }

            if ($user->can('hrm.leave.approve')) {
                $pending = DB::table('leaves')
                    ->join('employees', 'employees.id', '=', 'leaves.employee_id')
                    ->whereIn('employees.company_id', $companyIds)
                    ->where('leaves.status', 'pending')
                    ->count();

                if ($pending > 0) {
                    $sections[] = [
                        'heading' => 'Leave Requests Pending Approval',
                        'metrics' => [
                            ['label' => 'Awaiting Approval', 'value' => $pending, 'severity' => 'warn'],
                        ],
                        'url' => route('admin.hrm.employees.leaves.index'),
                    ];
                }
            }
        }

        if ($user->can('hrm.recruitment.interviews.manage')) {
            $upcoming = DB::table('hr_interviews')
                ->where('interviewer_id', $user->id)
                ->whereNull('outcome')
                ->whereBetween('scheduled_at', [now(), now()->addDays(7)])
                ->count();

            if ($upcoming > 0) {
                $sections[] = [
                    'heading' => 'My Interviews',
                    'metrics' => [
                        ['label' => 'Scheduled This Week', 'value' => $upcoming, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.hrm.recruitment.openings.index'),
                ];
            }
        }

        if ($user->can('hrm.payroll_runs.view')) {
            $myDrafts = DB::table('hr_payroll_runs')
                ->where('created_by', $user->id)
                ->whereIn('company_id', $companyIds)
                ->where('status', 'draft')
                ->count();

            if ($myDrafts > 0) {
                $sections[] = [
                    'heading' => 'My Payroll Runs',
                    'metrics' => [
                        ['label' => 'Awaiting Approval', 'value' => $myDrafts, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.hrm.payroll-runs.index'),
                ];
            }

            if ($user->can('hrm.payroll_runs.approve')) {
                $pending = DB::table('hr_payroll_runs')
                    ->whereIn('company_id', $companyIds)
                    ->where('status', 'draft')
                    ->count();

                if ($pending > 0) {
                    $sections[] = [
                        'heading' => 'Payroll Runs Pending Approval',
                        'metrics' => [
                            ['label' => 'Awaiting Approval', 'value' => $pending, 'severity' => 'warn'],
                        ],
                        'url' => route('admin.hrm.payroll-runs.index'),
                    ];
                }
            }
        }

        if ($user->can('hrm.contracts.view')) {
            $expiring = DB::table('hr_contracts')
                ->join('employees', 'employees.id', '=', 'hr_contracts.employee_id')
                ->whereIn('employees.company_id', $companyIds)
                ->where('hr_contracts.status', 'active')
                ->whereNotNull('hr_contracts.end_date')
                ->whereBetween('hr_contracts.end_date', [now()->toDateString(), now()->addDays(30)->toDateString()])
                ->count();

            if ($expiring > 0) {
                $sections[] = [
                    'heading' => 'Contracts Expiring Soon',
                    'metrics' => [
                        ['label' => 'Within 30 Days', 'value' => $expiring, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.hrm.contracts.index'),
                ];
            }
        }

        if (empty($sections)) {
            return null;
        }

        return [
            'module' => 'hrm',
            'label' => 'HRM',
            'type' => 'metrics',
            'sections' => $sections,
        ];
    }

    /**
     * Inventory/stock tables have no company_id anywhere in this app
     * (confirmed - products/stock_issues/stock_transfers are a shared,
     * unscoped catalog, not per-company) - every count here is app-wide,
     * not filtered by user_company_ids(). stock_issues/stock_transfers DO
     * have a real requested_by column though, so "my" sections there are
     * genuinely personal despite the lack of company scoping.
     */
    public function inventory(User $user): ?array
    {
        if (! canAccessModule('inventory')) {
            return null;
        }

        $sections = [];

        if ($user->can('inventory.stock.levels.low.view')) {
            $lowStock = \Modules\Inventory\Models\Product\ProductVariant::lowStock()->count();

            if ($lowStock > 0) {
                $sections[] = [
                    'heading' => 'Low Stock',
                    'metrics' => [
                        ['label' => 'Items At/Below Reorder Point', 'value' => $lowStock, 'severity' => 'danger'],
                    ],
                    'url' => route('admin.inventory.stock.levels.low.index'),
                ];
            }
        }

        if ($user->can('inventory.stock.issues.view')) {
            $myDrafts = DB::table('stock_issues')->where('requested_by', $user->id)->where('status', 'draft')->count();

            if ($myDrafts > 0) {
                $sections[] = [
                    'heading' => 'My Stock Issues',
                    'metrics' => [
                        ['label' => 'Draft', 'value' => $myDrafts, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.inventory.stock_issues.index'),
                ];
            }

            if ($user->can('inventory.stock.issues.approve')) {
                $pending = DB::table('stock_issues')->where('status', 'draft')->count();

                if ($pending > 0) {
                    $sections[] = [
                        'heading' => 'Stock Issues Pending Approval',
                        'metrics' => [
                            ['label' => 'Draft', 'value' => $pending, 'severity' => 'warn'],
                        ],
                        'url' => route('admin.inventory.stock_issues.index'),
                    ];
                }
            }

            $approvedAwaitingPosting = DB::table('stock_issues')->where('status', 'approved')->count();
            if ($approvedAwaitingPosting > 0 && $user->can('inventory.stock.issues.post')) {
                $sections[] = [
                    'heading' => 'Stock Issues Awaiting Posting',
                    'metrics' => [
                        ['label' => 'Approved', 'value' => $approvedAwaitingPosting, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.inventory.stock_issues.index'),
                ];
            }

            $overdueLoans = DB::table('stock_issue_lines')
                ->whereNotNull('expected_return_date')
                ->whereNull('returned_at')
                ->whereDate('expected_return_date', '<', now()->toDateString())
                ->count();

            if ($overdueLoans > 0) {
                $sections[] = [
                    'heading' => 'Overdue Tool Loans',
                    'metrics' => [
                        ['label' => 'Not Yet Returned', 'value' => $overdueLoans, 'severity' => 'danger'],
                    ],
                    'url' => route('admin.inventory.stock_issues.index'),
                ];
            }
        }

        if ($user->can('inventory.stock.transfers.view')) {
            $myDrafts = DB::table('stock_transfers')->where('requested_by', $user->id)->where('status', 'draft')->count();

            if ($myDrafts > 0) {
                $sections[] = [
                    'heading' => 'My Stock Transfers',
                    'metrics' => [
                        ['label' => 'Draft', 'value' => $myDrafts, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.inventory.stock.transfers.index'),
                ];
            }

            if ($user->can('inventory.stock.transfers.post')) {
                $pending = DB::table('stock_transfers')->where('status', 'draft')->count();

                if ($pending > 0) {
                    $sections[] = [
                        'heading' => 'Stock Transfers Awaiting Posting',
                        'metrics' => [
                            ['label' => 'Draft', 'value' => $pending, 'severity' => 'warn'],
                        ],
                        'url' => route('admin.inventory.stock.transfers.index'),
                    ];
                }
            }
        }

        if ($user->can('inventory.returns.customer.view')) {
            $pending = DB::table('sales_returns')->whereIn('status', ['draft', 'approved'])->count();

            if ($pending > 0) {
                $sections[] = [
                    'heading' => 'Customer Returns Awaiting Posting',
                    'metrics' => [
                        ['label' => 'Draft/Approved', 'value' => $pending, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.inventory.returns.customer.index'),
                ];
            }
        }

        if ($user->can('inventory.returns.supplier.view')) {
            $pending = DB::table('stock_returns')->whereIn('status', ['draft', 'approved'])->count();

            if ($pending > 0) {
                $sections[] = [
                    'heading' => 'Supplier Returns Awaiting Posting',
                    'metrics' => [
                        ['label' => 'Draft/Approved', 'value' => $pending, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.inventory.returns.supplier.index'),
                ];
            }
        }

        if (empty($sections)) {
            return null;
        }

        return [
            'module' => 'inventory',
            'label' => 'Inventory',
            'type' => 'metrics',
            'sections' => $sections,
        ];
    }

    /**
     * Lead/Opportunity/Activity/SupportTicket all key ownership off an HRM
     * Employee (assigned_to/owner_id), not User directly - resolved once
     * via current_employee() rather than per-section. A user with no
     * linked Employee record simply has nothing personal to show here.
     */
    public function crm(User $user): ?array
    {
        if (! canAccessModule('crm')) {
            return null;
        }

        $employee = current_employee();
        $sections = [];

        if ($employee && $user->can('crm.leads.view')) {
            $overdue = DB::table('leads')
                ->where('assigned_to', $employee->id)
                ->whereNotIn('status', ['converted', 'closed'])
                ->whereNotNull('follow_up_date')
                ->whereDate('follow_up_date', '<', now()->toDateString())
                ->count();

            if ($overdue > 0) {
                $sections[] = [
                    'heading' => 'My Leads Overdue for Follow-Up',
                    'metrics' => [
                        ['label' => 'Past Follow-Up Date', 'value' => $overdue, 'severity' => 'danger'],
                    ],
                    'url' => route('admin.crm.leads.index'),
                ];
            }
        }

        if ($employee && $user->can('crm.opportunities.view')) {
            $closingSoon = DB::table('opportunities')
                ->where('owner_id', $employee->id)
                ->whereNotIn('stage', ['won', 'lost'])
                ->whereNotNull('close_date')
                ->whereBetween('close_date', [now()->toDateString(), now()->addDays(7)->toDateString()])
                ->count();

            if ($closingSoon > 0) {
                $sections[] = [
                    'heading' => 'My Opportunities Closing Soon',
                    'metrics' => [
                        ['label' => 'Within 7 Days', 'value' => $closingSoon, 'severity' => 'warn'],
                    ],
                    'url' => route('admin.crm.opportunities.index'),
                ];
            }
        }

        if ($employee && $user->can('crm.activities.view')) {
            $overdue = DB::table('activities')
                ->where('owner_id', $employee->id)
                ->where('status', 'pending')
                ->whereNotNull('due_date')
                ->where('due_date', '<', now())
                ->count();

            if ($overdue > 0) {
                $sections[] = [
                    'heading' => 'My Overdue Activities',
                    'metrics' => [
                        ['label' => 'Past Due', 'value' => $overdue, 'severity' => 'danger'],
                    ],
                    'url' => route('admin.crm.activities.index'),
                ];
            }
        }

        if ($employee && $user->can('crm.support_tickets.view')) {
            $open = DB::table('support_tickets')
                ->where('assigned_to', $employee->id)
                ->whereNotIn('status', ['resolved', 'closed'])
                ->count();
            $urgent = DB::table('support_tickets')
                ->where('assigned_to', $employee->id)
                ->whereNotIn('status', ['resolved', 'closed'])
                ->whereIn('priority', ['high', 'urgent'])
                ->count();

            if ($open > 0) {
                $sections[] = [
                    'heading' => 'My Open Support Tickets',
                    'metrics' => [
                        ['label' => 'Open', 'value' => $open, 'severity' => 'warn'],
                        ['label' => 'High/Urgent Priority', 'value' => $urgent, 'severity' => $urgent ? 'danger' : 'ok'],
                    ],
                    'url' => route('admin.crm.support_tickets.index'),
                ];
            }
        }

        if (empty($sections)) {
            return null;
        }

        return [
            'module' => 'crm',
            'label' => 'CRM',
            'type' => 'metrics',
            'sections' => $sections,
        ];
    }

    /**
     * Sales Quotes are genuinely personal (created_by is a real, direct
     * User column, confirmed via auth()->id() at creation). Sales Orders
     * have no created_by/company_id, and customer invoice overdue data is
     * already covered by the Finance widget's v_ar_open_invoices query -
     * not duplicated here.
     */
    public function sales(User $user): ?array
    {
        if (! canAccessModule('sales') || ! $user->can('sales.quotes.view')) {
            return null;
        }

        $companyIds = user_company_ids($user);
        $sections = [];

        $expiringSoon = DB::table('sales_quotes')
            ->where('created_by', $user->id)
            ->whereIn('company_id', $companyIds)
            ->whereNotIn('status', ['won', 'rejected', 'expired', 'converted'])
            ->whereNotNull('valid_until')
            ->whereBetween('valid_until', [now()->toDateString(), now()->addDays(7)->toDateString()])
            ->count();

        if ($expiringSoon > 0) {
            $sections[] = [
                'heading' => 'My Quotes Expiring Soon',
                'metrics' => [
                    ['label' => 'Within 7 Days', 'value' => $expiringSoon, 'severity' => 'warn'],
                ],
                'url' => route('admin.sales.quotes.index'),
            ];
        }

        if (empty($sections)) {
            return null;
        }

        return [
            'module' => 'sales',
            'label' => 'Sales',
            'type' => 'metrics',
            'sections' => $sections,
        ];
    }

    private function summarizeProjectTasks($base): array
    {
        $openStatuses = ['pending', 'in_progress', 'blocked'];

        $pending = (clone $base)->where('status', 'pending')->count();
        $inProgress = (clone $base)->where('status', 'in_progress')->count();
        $blocked = (clone $base)->where('status', 'blocked')->count();
        $overdue = (clone $base)
            ->whereIn('status', $openStatuses)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();

        $openItems = (clone $base)
            ->with('project:id,project_name')
            ->whereIn('status', $openStatuses)
            ->orderBy('due_date')
            ->limit(self::OPEN_ITEMS_LIMIT)
            ->get();

        $recentlyCompleted = (clone $base)
            ->with('project:id,project_name')
            ->where('status', 'completed')
            ->where('completed_at', '>=', now()->subDays(self::RECENT_COMPLETION_DAYS))
            ->orderByDesc('completed_at')
            ->limit(self::RECENT_ITEMS_LIMIT)
            ->get();

        $mapTask = fn (Task $task) => [
            'id' => $task->id,
            'title' => $task->task_name,
            'status' => $task->status,
            'due' => optional($task->due_date)->toDateString(),
            'completed_at' => optional($task->completed_at)->toDateTimeString(),
            'context' => $task->project->project_name ?? null,
            'url' => route('admin.project_tasks.index'),
        ];

        return $this->shape(
            $pending, $inProgress, $blocked, $overdue,
            $openItems->map($mapTask)->values(),
            $recentlyCompleted->map($mapTask)->values()
        );
    }

    private function summarizeWorkOrderTasks($base): array
    {
        $openStatuses = ['pending', 'in_progress', 'blocked', 'paused'];

        $pending = (clone $base)->where('status', 'pending')->count();
        $inProgress = (clone $base)->whereIn('status', ['in_progress', 'paused'])->count();
        $blocked = (clone $base)->where('status', 'blocked')->count();
        $overdue = (clone $base)
            ->whereIn('status', $openStatuses)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();

        $openItems = (clone $base)
            ->with('taskable:id,work_order_number')
            ->whereIn('status', $openStatuses)
            ->orderBy('due_date')
            ->limit(self::OPEN_ITEMS_LIMIT)
            ->get();

        $recentlyCompleted = (clone $base)
            ->with('taskable:id,work_order_number')
            ->where('status', 'completed')
            ->where('completed_at', '>=', now()->subDays(self::RECENT_COMPLETION_DAYS))
            ->orderByDesc('completed_at')
            ->limit(self::RECENT_ITEMS_LIMIT)
            ->get();

        $mapTask = fn (Task $task) => [
            'id' => $task->id,
            'title' => $task->task_name,
            'status' => $task->status,
            'due' => optional($task->due_date)->toDateString(),
            'completed_at' => optional($task->completed_at)->toDateTimeString(),
            'context' => $task->taskable->work_order_number ?? null,
            'url' => $task->taskable ? route('admin.production.work-orders.show', $task->taskable->id) : null,
        ];

        return $this->shape(
            $pending, $inProgress, $blocked, $overdue,
            $openItems->map($mapTask)->values(),
            $recentlyCompleted->map($mapTask)->values()
        );
    }

    private function summarizeGeneralTasks($base): array
    {
        $openStatuses = ['pending', 'in_progress', 'blocked', 'submitted_for_review'];

        $pending = (clone $base)->where('status', 'pending')->count();
        $inProgress = (clone $base)->whereIn('status', ['in_progress', 'submitted_for_review'])->count();
        $blocked = (clone $base)->where('status', 'blocked')->count();
        $overdue = (clone $base)
            ->whereIn('status', $openStatuses)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', now()->toDateString())
            ->count();

        $openItems = (clone $base)
            ->with('taskable')
            ->whereIn('status', $openStatuses)
            ->orderBy('due_date')
            ->limit(self::OPEN_ITEMS_LIMIT)
            ->get();

        $recentlyCompleted = (clone $base)
            ->with('taskable')
            ->where('status', 'completed')
            ->where('completed_at', '>=', now()->subDays(self::RECENT_COMPLETION_DAYS))
            ->orderByDesc('completed_at')
            ->limit(self::RECENT_ITEMS_LIMIT)
            ->get();

        $mapTask = fn (Task $task) => [
            'id' => $task->id,
            'title' => $task->task_name,
            'status' => $task->status,
            'due' => optional($task->due_date)->toDateString(),
            'completed_at' => optional($task->completed_at)->toDateTimeString(),
            'context' => $this->generalTaskContext($task),
            'url' => route('admin.tasks.index') . '?open=' . $task->id,
        ];

        return $this->shape(
            $pending, $inProgress, $blocked, $overdue,
            $openItems->map($mapTask)->values(),
            $recentlyCompleted->map($mapTask)->values()
        );
    }

    /**
     * Short "what is this task about" label for a general/CRM/Procurement-
     * taskable task, mirroring App\Http\Controllers\Concerns\
     * ManagesTaskLifecycle::taskContextLabel() - duplicated rather than
     * shared since that trait is controller-only and this service isn't a
     * controller, and the two have slightly different jobs (this one never
     * needs to handle the Project case, already excluded upstream).
     */
    private function generalTaskContext(Task $task): ?string
    {
        if (! $task->taskable_type) {
            return null;
        }

        $subject = $task->taskable;

        return match (true) {
            $subject instanceof \Modules\CRM\Models\Lead => trim('CRM Lead: ' . ($subject->lead_name ?? '')),
            $subject instanceof \Modules\CRM\Models\Opportunity => trim('CRM Opportunity: ' . ($subject->title ?? '')),
            $subject instanceof \Modules\CRM\Models\Customer => trim('Customer: ' . ($subject->name ?? '')),
            $subject instanceof \Modules\Procurement\Models\PurchaseRequisition => trim('Requisition ' . ($subject->requisition_no ?? '')),
            $subject instanceof \Modules\Procurement\Models\PurchaseOrder => trim('Purchase Order ' . ($subject->po_no ?? '')),
            default => class_basename($task->taskable_type),
        };
    }

    private function shape(int $pending, int $inProgress, int $blocked, int $overdue, Collection $openItems, Collection $recentlyCompleted): array
    {
        return [
            'pending' => $pending,
            'in_progress' => $inProgress,
            'blocked' => $blocked,
            'overdue' => $overdue,
            'open_items' => $openItems,
            'recently_completed' => $recentlyCompleted,
        ];
    }
}
