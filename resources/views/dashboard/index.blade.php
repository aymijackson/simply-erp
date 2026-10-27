@extends('layouts.master')

@section('title', 'Executive Dashboard')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 text-primary mb-0">Executive Dashboard</h1>
            <small class="text-muted">Enterprise-wide overview across finance, procurement, projects, CRM and operations</small>
        </div>
    </div>

    {{-- KPI ROW --}}
    @if($access['finance'])
    <div class="row g-3 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="small text-muted">Cash Balance</div>
                    <div class="fs-4 fw-bold text-success">{{ number_format($kpis['cash_balance'], 2) }}</div>
                    <div class="small text-muted mt-1">Available bank liquidity</div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="small text-muted">Accounts Receivable</div>
                    <div class="fs-4 fw-bold text-primary">{{ number_format($kpis['accounts_receivable'], 2) }}</div>
                    <div class="small text-muted mt-1">Open customer balances</div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="small text-muted">Accounts Payable</div>
                    <div class="fs-4 fw-bold text-danger">{{ number_format($kpis['accounts_payable'], 2) }}</div>
                    <div class="small text-muted mt-1">Outstanding supplier balances</div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="small text-muted">Net Profit This Month</div>
                    <div class="fs-4 fw-bold {{ $kpis['net_profit_month'] >= 0 ? 'text-success' : 'text-danger' }}">
                        {{ number_format($kpis['net_profit_month'], 2) }}
                    </div>
                    <div class="small text-muted mt-1">Revenue minus expenses</div>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if($access['finance'] || $access['projects'] || $access['procurement'])
    <div class="row g-3 mb-4">
        @if($access['finance'])
        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Revenue This Month</div>
                    <div class="fs-4 fw-bold text-success">{{ number_format($kpis['revenue_month'], 2) }}</div>
                    <div class="small text-muted mt-1">Commercial activity</div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Expenses This Month</div>
                    <div class="fs-4 fw-bold text-warning">{{ number_format($kpis['expenses_month'], 2) }}</div>
                    <div class="small text-muted mt-1">Operational expenditure</div>
                </div>
            </div>
        </div>
        @endif

        @if($access['projects'])
        <div class="col-xl-2 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Active Projects</div>
                    <div class="fs-4 fw-bold">{{ $kpis['active_projects'] }}</div>
                    <div class="small text-muted mt-1">Current delivery load</div>
                </div>
            </div>
        </div>
        @endif

        @if($access['procurement'])
        <div class="col-xl-2 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Open RFQs</div>
                    <div class="fs-4 fw-bold">{{ $kpis['open_rfqs'] }}</div>
                    <div class="small text-muted mt-1">Procurement pipeline</div>
                </div>
            </div>
        </div>
        @endif

        @if($access['projects'])
        <div class="col-xl-2 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Over Budget Projects</div>
                    <div class="fs-4 fw-bold text-danger">{{ $kpis['projects_over_budget'] }}</div>
                    <div class="small text-muted mt-1">Needs attention</div>
                </div>
            </div>
        </div>
        @endif
    </div>
    @endif

    {{-- TASK PERFORMANCE --}}
    @if($access['projects'])
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="text-muted mb-0">Task Performance</h6>
        @can('projects.tasks.analytics.view')
            <a href="{{ route('admin.project_tasks.analytics.index') }}" class="small">View full Task Analytics &rarr;</a>
        @endcan
    </div>
    <div class="row g-3 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Pending Tasks</div>
                    <div class="fs-4 fw-bold">{{ $kpis['pending_tasks'] }}</div>
                    <div class="small text-muted mt-1">Not yet started</div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">In Progress / Blocked</div>
                    <div class="fs-4 fw-bold text-primary">{{ $kpis['in_progress_tasks'] }}</div>
                    <div class="small text-muted mt-1">Currently active</div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Overdue Tasks</div>
                    <div class="fs-4 fw-bold text-danger">{{ $kpis['overdue_tasks'] }}</div>
                    <div class="small text-muted mt-1">Past due date</div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Awaiting Confirmation</div>
                    <div class="fs-4 fw-bold text-info">{{ $kpis['tasks_awaiting_review'] }}</div>
                    <div class="small text-muted mt-1">Submitted, needs sign-off</div>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- MY OPEN TASKS --}}
    @if($access['projects'] && ($myTasks['pending'] + $myTasks['in_progress'] + $myTasks['overdue'] > 0 || $myTasks['tasks']->isNotEmpty()))
        <div class="row g-4 mb-4">
            <div class="col-12">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-bold">My Open Tasks</span>
                        <a href="{{ route('admin.project_tasks.index') }}?assigned_to={{ auth()->id() }}" class="small">View all my tasks &rarr;</a>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <div class="d-flex justify-content-between py-2 border-bottom">
                                    <span>Pending</span>
                                    <strong>{{ $myTasks['pending'] }}</strong>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex justify-content-between py-2 border-bottom">
                                    <span>In Progress / Blocked</span>
                                    <strong class="text-primary">{{ $myTasks['in_progress'] }}</strong>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex justify-content-between py-2 border-bottom">
                                    <span>Overdue</span>
                                    <strong class="text-danger">{{ $myTasks['overdue'] }}</strong>
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Task</th>
                                        <th>Project</th>
                                        <th>Status</th>
                                        <th>Due Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($myTasks['tasks'] as $task)
                                        <tr>
                                            <td>{{ $task->task_code }} &mdash; {{ $task->task_name }}</td>
                                            <td>{{ $task->project->project_name ?? '—' }}</td>
                                            <td><span class="badge bg-secondary">{{ strtoupper($task->status) }}</span></td>
                                            <td>{{ optional($task->due_date)->format('d-m-Y') ?: '—' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted">No open tasks assigned to you</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- NEEDS YOUR ATTENTION (per-module, permission-aware, polled every 60s) --}}
    <div class="row g-4 mb-4" id="attentionWidgetsRow" data-initial='@json($attentionWidgets)'></div>

    {{-- CHARTS --}}
    @if($access['finance'] || $access['projects'])
    <div class="row g-4 mb-4">
        @if($access['finance'])
        <div class="col-xl-8">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Finance Trend (Last 6 Months)</div>
                <div class="card-body">
                    <canvas id="financeTrendChart" height="110"></canvas>
                </div>
            </div>
        </div>
        @endif

        @if($access['projects'])
        <div class="col-xl-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Project Status Mix</div>
                <div class="card-body">
                    <canvas id="projectStatusChart" height="220"></canvas>
                </div>
            </div>
        </div>
        @endif
    </div>
    @endif

    {{-- OPERATIONS SUMMARY --}}
    @if($access['procurement'] || $access['projects'] || $access['crm'] || $access['inventory'])
    <div class="row g-4 mb-4">
        @if($access['procurement'])
        <div class="col-xl-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Procurement Snapshot</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span>Open RFQs</span>
                        <strong>{{ $procurementStatus['rfqs'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span>Pending Supplier Quotations</span>
                        <strong>{{ $procurementStatus['quotes_pending'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span>Open Purchase Orders</span>
                        <strong>{{ $procurementStatus['purchase_orders'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2">
                        <span>GRN Pending Billing</span>
                        <strong>{{ $procurementStatus['grn_pending_billing'] }}</strong>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($access['projects'])
        <div class="col-xl-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Projects Snapshot</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span>Active Projects</span>
                        <strong>{{ $kpis['active_projects'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span>Projects Over Budget</span>
                        <strong class="text-danger">{{ $kpis['projects_over_budget'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span>Billable Hours This Month</span>
                        <strong>{{ number_format($kpis['billable_hours_month'], 2) }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2">
                        <span>Project Invoice Total This Month</span>
                        <strong>{{ number_format($kpis['project_invoice_total'], 2) }}</strong>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($access['crm'])
        <div class="col-xl-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">CRM / Service Snapshot</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span>Active Leads</span>
                        <strong>{{ $kpis['active_leads'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span>Open Opportunities</span>
                        <strong>{{ $kpis['open_opportunities'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2">
                        <span>Open Support Tickets</span>
                        <strong>{{ $kpis['open_tickets'] }}</strong>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($access['inventory'])
        <div class="col-xl-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Inventory Snapshot</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between py-2">
                        <span>Low Stock Items</span>
                        <strong class="text-warning">{{ $kpis['low_stock_items'] }}</strong>
                    </div>
                </div>
            </div>
        </div>
        @endif
    </div>
    @endif

    {{-- ATTENTION REQUIRED --}}
    @if($access['finance'] || $access['projects'])
    <div class="row g-4 mb-4">
        <div class="col-xl-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold text-danger">Attention Required</div>
                <div class="card-body">
                    @if($access['finance'])
                    <h6 class="mb-2">Overdue Customer Invoices</h6>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Invoice</th>
                                    <th>Due Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($attentionItems['overdue_customer_invoices'] as $row)
                                    <tr>
                                        <td>{{ $row->invoice_no ?? $row->invoice_number ?? ('INV-'.$row->id) }}</td>
                                        <td>{{ $row->due_date ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="text-center text-muted">No overdue customer invoices</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <h6 class="mb-2">Overdue Supplier Bills</h6>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Bill</th>
                                    <th>Due Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($attentionItems['overdue_supplier_bills'] as $row)
                                    <tr>
                                        <td>{{ $row->bill_no ?? ('BILL-'.$row->id) }}</td>
                                        <td>{{ $row->due_date ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="2" class="text-center text-muted">No overdue supplier bills</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @endif

                    @if($access['projects'])
                    <h6 class="mb-2">Overdue Tasks</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Task</th>
                                    <th>Project</th>
                                    <th>Assignee(s)</th>
                                    <th>Due Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($attentionItems['overdue_tasks'] as $task)
                                    <tr>
                                        <td>{{ $task->task_code }} &mdash; {{ $task->task_name }}</td>
                                        <td>{{ $task->project->project_name ?? '—' }}</td>
                                        <td>{{ $task->assignees->pluck('name')->implode(', ') ?: '—' }}</td>
                                        <td>{{ optional($task->due_date)->format('d-m-Y') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted">No overdue tasks</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @endif
                </div>
            </div>
        </div>

        @if($access['projects'] || $access['inventory'])
        <div class="col-xl-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold text-warning">Risk Watchlist</div>
                <div class="card-body">
                    @if($access['projects'])
                    <h6 class="mb-2">Projects Over Budget</h6>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Project</th>
                                    <th class="text-end">Budget</th>
                                    <th class="text-end">Actual</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($attentionItems['over_budget_projects'] as $row)
                                    <tr>
                                        <td>{{ $row->project_name ?? $row->name ?? ('Project-'.$row->id) }}</td>
                                        <td class="text-end">{{ number_format((float)($row->budget_amount ?? 0), 2) }}</td>
                                        <td class="text-end">{{ number_format((float)($row->actual_cost ?? 0), 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted">No over-budget projects</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @endif

                    @if($access['inventory'])
                    <h6 class="mb-2">Low Stock Items</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Item</th>
                                    <th class="text-end">Qty</th>
                                    <th class="text-end">Reorder</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($attentionItems['low_stock_items'] as $row)
                                    <tr>
                                        <td>{{ $row->product_name ?? $row->name ?? ('Item-'.$row->id) }}</td>
                                        <td class="text-end">{{ number_format((float)($row->product_stock_quantity ?? 0), 2) }}</td>
                                        <td class="text-end">{{ number_format((float)($row->reorder_level ?? 0), 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="3" class="text-center text-muted">No low stock items</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @endif
                </div>
            </div>
        </div>
        @endif
    </div>
    @endif

    {{-- TOP COST PROJECTS + RECENT ACTIVITY --}}
    @if($access['projects'] || $access['finance'])
    <div class="row g-4">
        @if($access['projects'])
        <div class="col-xl-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Top Project Cost Consumers</div>
                <div class="card-body">
                    <canvas id="topProjectsChart" height="250"></canvas>
                </div>
            </div>
        </div>
        @endif

        <div class="col-xl-8">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white fw-bold">Recent Activity</div>
                <div class="card-body">
                    <div class="row g-3">
                        @if($access['finance'])
                        <div class="col-md-6">
                            <h6>Recent Sales Invoices</h6>
                            <ul class="list-group list-group-flush">
                                @forelse($recentActivities['sales_invoices'] as $row)
                                    <li class="list-group-item px-0">
                                        {{ $row->invoice_no ?? $row->invoice_number ?? ('INV-'.$row->id) }}
                                    </li>
                                @empty
                                    <li class="list-group-item px-0 text-muted">No recent sales invoices</li>
                                @endforelse
                            </ul>
                        </div>

                        <div class="col-md-6">
                            <h6>Recent Supplier Bills</h6>
                            <ul class="list-group list-group-flush">
                                @forelse($recentActivities['supplier_bills'] as $row)
                                    <li class="list-group-item px-0">
                                        {{ $row->bill_no ?? ('BILL-'.$row->id) }}
                                    </li>
                                @empty
                                    <li class="list-group-item px-0 text-muted">No recent supplier bills</li>
                                @endforelse
                            </ul>
                        </div>
                        @endif

                        @if($access['projects'])
                        <div class="col-md-6">
                            <h6>Recent Project Invoices</h6>
                            <ul class="list-group list-group-flush">
                                @forelse($recentActivities['project_invoices'] as $row)
                                    <li class="list-group-item px-0">
                                        {{ $row->invoice_no ?? ('PINV-'.$row->id) }}
                                    </li>
                                @empty
                                    <li class="list-group-item px-0 text-muted">No recent project invoices</li>
                                @endforelse
                            </ul>
                        </div>

                        <div class="col-md-6">
                            <h6>Recent Timesheets</h6>
                            <ul class="list-group list-group-flush">
                                @forelse($recentActivities['timesheets'] as $row)
                                    <li class="list-group-item px-0">
                                        TS-{{ $row->id }} | {{ $row->entry_date ?? '—' }}
                                    </li>
                                @empty
                                    <li class="list-group-item px-0 text-muted">No recent timesheets</li>
                                @endforelse
                            </ul>
                        </div>
                        @endif

                        @if($access['finance'])
                        <div class="col-12">
                            <h6>Recent Journal Entries</h6>
                            <ul class="list-group list-group-flush">
                                @forelse($recentActivities['journal_entries'] as $row)
                                    <li class="list-group-item px-0">
                                        {{ $row->entry_no ?? ('JE-'.$row->id) }} @if(!empty($row->reference)) | {{ $row->reference }} @endif
                                    </li>
                                @empty
                                    <li class="list-group-item px-0 text-muted">No recent journal entries</li>
                                @endforelse
                            </ul>
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const financeTrend = @json($financeTrend);
    const projectStatus = @json($projectStatus);
    const topCostProjects = @json($topCostProjects);

    // Each canvas only exists in the DOM when the viewer has access to
    // that module (see the module-access guards around each card above)
    // - null-check before constructing a Chart against it.
    const financeTrendEl = document.getElementById('financeTrendChart');
    if (financeTrendEl) {
        new Chart(financeTrendEl, {
            type: 'bar',
            data: {
                labels: financeTrend.labels,
                datasets: [
                    {
                        label: 'Revenue',
                        data: financeTrend.revenue,
                        borderWidth: 1
                    },
                    {
                        label: 'Expenses',
                        data: financeTrend.expenses,
                        borderWidth: 1
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
    }

    const projectStatusEl = document.getElementById('projectStatusChart');
    if (projectStatusEl) {
        new Chart(projectStatusEl, {
            type: 'doughnut',
            data: {
                labels: projectStatus.labels,
                datasets: [{
                    data: projectStatus.values,
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
    }

    const topProjectsEl = document.getElementById('topProjectsChart');
    if (topProjectsEl) {
        new Chart(topProjectsEl, {
            type: 'bar',
            data: {
                labels: topCostProjects.map(x => x.name),
                datasets: [{
                    label: 'Cost',
                    data: topCostProjects.map(x => x.amount),
                    borderWidth: 1
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false
            }
        });
    }

    // "Needs Your Attention" widgets - one card per module the viewer has
    // access to, each showing tasks assigned to them and (if applicable)
    // tasks they supervise. Initial render uses the data the page was
    // built with; a 60s poll keeps it current without a full reload.
    (function () {
        const row = document.getElementById('attentionWidgetsRow');
        if (!row) return;

        function escapeHtml(str) {
            return String(str ?? '').replace(/[&<>"']/g, c => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
            }[c]));
        }

        function renderTaskRows(items) {
            if (!items.length) {
                return '<tr><td colspan="4" class="text-center text-muted">Nothing open</td></tr>';
            }
            return items.map(t => `
                <tr>
                    <td><a href="${t.url ?? '#'}">${escapeHtml(t.title)}</a></td>
                    <td>${escapeHtml(t.context ?? '—')}</td>
                    <td><span class="badge bg-secondary">${escapeHtml((t.status ?? '').toUpperCase())}</span></td>
                    <td>${escapeHtml(t.due ?? '—')}</td>
                </tr>
            `).join('');
        }

        function renderSection(heading, section) {
            if (!section) return '';

            const blockedClass = section.blocked ? 'text-danger fw-bold' : '';
            const overdueClass = section.overdue ? 'text-danger fw-bold' : '';

            const completed = (section.recently_completed || []).slice(0, 3)
                .map(t => `<li>${escapeHtml(t.title)} <span class="text-muted small">(${escapeHtml((t.completed_at ?? '').split(' ')[0] || '')})</span></li>`)
                .join('');

            return `
                <div class="mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                        <span class="fw-semibold">${escapeHtml(heading)}</span>
                        <small class="text-muted">
                            Pending ${section.pending} &middot; In Progress ${section.in_progress} &middot;
                            <span class="${blockedClass}">Blocked ${section.blocked}</span> &middot;
                            <span class="${overdueClass}">Overdue ${section.overdue}</span>
                        </small>
                    </div>
                    <div class="table-responsive mb-2">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>Task</th><th>Context</th><th>Status</th><th>Due</th></tr>
                            </thead>
                            <tbody>${renderTaskRows(section.open_items || [])}</tbody>
                        </table>
                    </div>
                    ${completed ? `<div class="small text-muted">Recently completed: <ul class="mb-0 ps-3">${completed}</ul></div>` : ''}
                </div>
            `;
        }

        function renderTaskWidgetCard(widget) {
            return `
                <div class="col-xl-6">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header bg-white fw-bold">${escapeHtml(widget.label)}: Needs Your Attention</div>
                        <div class="card-body">
                            ${renderSection('Assigned to Me', widget.mine)}
                            ${widget.supervised ? renderSection('I Supervise', widget.supervised) : ''}
                        </div>
                    </div>
                </div>
            `;
        }

        function severityClass(severity) {
            if (severity === 'danger') return 'text-danger fw-bold';
            if (severity === 'warn') return 'text-warning fw-bold';
            return '';
        }

        function renderMetricWidgetCard(widget) {
            const sections = (widget.sections || []).map(section => `
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-semibold">${escapeHtml(section.heading)}</span>
                        ${section.url ? `<a href="${section.url}" class="small">View &rarr;</a>` : ''}
                    </div>
                    <div class="d-flex flex-wrap gap-3">
                        ${(section.metrics || []).map(m => `
                            <div class="d-flex justify-content-between align-items-center border rounded px-2 py-1 flex-grow-1" style="min-width:140px;">
                                <span class="small">${escapeHtml(m.label)}</span>
                                <strong class="${severityClass(m.severity)}">${m.value}</strong>
                            </div>
                        `).join('')}
                    </div>
                </div>
            `).join('');

            return `
                <div class="col-xl-6">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-header bg-white fw-bold">${escapeHtml(widget.label)}: Needs Your Attention</div>
                        <div class="card-body">${sections}</div>
                    </div>
                </div>
            `;
        }

        function renderAttentionWidgets(widgets) {
            row.innerHTML = (widgets || []).map(widget => {
                return widget.type === 'metrics' ? renderMetricWidgetCard(widget) : renderTaskWidgetCard(widget);
            }).join('');
        }

        let initialWidgets = [];
        try {
            initialWidgets = JSON.parse(row.dataset.initial || '[]');
        } catch (e) {
            initialWidgets = [];
        }
        renderAttentionWidgets(initialWidgets);

        setInterval(function () {
            fetch('{{ route('admin.dashboard.attention') }}', {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(r => r.ok ? r.json() : Promise.reject())
                .then(data => renderAttentionWidgets(data.widgets))
                .catch(() => {});
        }, 60000);
    })();
</script>
@endpush