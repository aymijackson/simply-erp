@extends('layouts.master')

@section('title', $project->project_name)

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
        <div>
            <h1 class="h3 text-primary mb-0">{{ $project->project_name }}</h1>
            <small class="text-muted">{{ $project->project_code }} &middot; Projects / Portfolio Management</small>
        </div>
        <a href="{{ route('admin.projects.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> Back to Projects
        </a>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-6 col-md-2"><strong>Status</strong><div>
                    @php $sb = ['planned'=>'info','active'=>'success','on_hold'=>'warning text-dark','completed'=>'primary','cancelled'=>'danger'][$project->status] ?? 'secondary'; @endphp
                    <span class="badge bg-{{ $sb }}">{{ strtoupper($project->status) }}</span>
                </div></div>
                <div class="col-6 col-md-2"><strong>Priority</strong><div>
                    @php $pb = ['low'=>'light text-dark border','high'=>'warning text-dark','critical'=>'danger'][$project->priority] ?? 'info'; @endphp
                    <span class="badge bg-{{ $pb }}">{{ strtoupper($project->priority) }}</span>
                </div></div>
                <div class="col-6 col-md-2"><strong>Client</strong><div><x-entity-link :href="$project->client ? route('admin.customers.show', $project->client->id) : null">{{ $project->client->name ?? '—' }}</x-entity-link></div></div>
                <div class="col-6 col-md-2"><strong>Company</strong><div><x-entity-link :href="$project->company ? route('admin.companies.show', $project->company->id) : null">{{ $project->company->name ?? '—' }}</x-entity-link></div></div>
                <div class="col-6 col-md-2"><strong>Location</strong><div>{{ $project->location->name ?? '—' }}</div></div>
                <div class="col-6 col-md-2"><strong>Manager</strong><div><x-entity-link :href="$project->projectManager ? route('admin.users.show', $project->projectManager->id) : null">{{ $project->projectManager->name ?? '—' }}</x-entity-link></div></div>
                <div class="col-6 col-md-2"><strong>Team</strong><div>
                    @forelse($project->members as $member)
                        <span class="badge bg-light text-dark border">{{ $member->name }}</span>
                    @empty
                        &mdash;
                    @endforelse
                </div></div>
                <div class="col-6 col-md-2"><strong>Dates</strong><div>{{ optional($project->start_date)->format('d-m-Y') ?: '—' }} &rarr; {{ optional($project->end_date)->format('d-m-Y') ?: '—' }}</div></div>
                @can('projects.projects.costs.view')
                <div class="col-6 col-md-2"><strong>Budget</strong><div>{{ number_format((float) $project->budget, 2) }}</div></div>
                <div class="col-6 col-md-2"><strong>Actual Cost</strong><div>{{ number_format((float) $project->actual_cost, 2) }}</div></div>
                @endcan
                <div class="col-12 col-md-2">
                    <strong>Progress</strong>
                    @php $progress = $project->progress_percent; @endphp
                    @if($progress === null)
                        <div class="text-muted">No data</div>
                    @else
                        <div class="progress mt-1" style="height: 20px;" title="{{ $progress }}% complete">
                            <div class="progress-bar {{ $progress >= 100 ? 'bg-success' : 'bg-primary' }}" style="width: {{ min(100, $progress) }}%">
                                {{ number_format($progress, 0) }}%
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs" id="projectTabs">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabOverview">Overview</button></li>
        @can('projects.components.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabComponents">Components</button></li>
        @endcan
        @can('projects.projects.plans.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPlanning">Planning</button></li>
        @endcan
        @can('projects.tasks.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabTasks">Tasks</button></li>
        <li class="nav-item"><button class="nav-link" id="tabTimelineBtn" data-bs-toggle="tab" data-bs-target="#tabTimeline">Timeline</button></li>
        @endcan
        @can('projects.projects.budgets.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabBudgets">Budgets</button></li>
        @endcan
        @can('projects.projects.costs.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCosts">Costs</button></li>
        @endcan
        @can('projects.projects.milestones.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMilestones">Milestones</button></li>
        @endcan
        @can('projects.projects.requirements.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabRequirements">Requirements</button></li>
        @endcan
        @can('projects.projects.site_visits.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabSiteVisits">Site Visits</button></li>
        @endcan
        @can('projects.projects.measurement_schedules.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMeasurementSchedules">Measurement Schedules</button></li>
        @endcan
        @can('projects.cutting_lists.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCuttingLists">Cutting Lists</button></li>
        @endcan
        @can('projects.projects.invoices.view')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabInvoices">Invoices</button></li>
        @endcan
        @canany(['sales.quotes.view', 'sales.boqs.view'])
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabQuotes">Quotes &amp; BoQs</button></li>
        @endcanany
        @can('documents.view.index')
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDocuments">Documents</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabGallery">Gallery</button></li>
        @endcan
    </ul>

    <div class="tab-content pt-3">
        {{-- Overview --}}
        <div class="tab-pane fade show active" id="tabOverview">
            <div class="row g-3 mb-3" id="kpiCards"></div>
            <div class="row g-3">
                @can('projects.projects.costs.view')
                <div class="col-md-6">
                    <div class="card shadow-sm"><div class="card-header">Cost by Component</div>
                        <div class="card-body"><canvas id="chartCostByComponent" height="160"></canvas></div>
                    </div>
                </div>
                @endcan
                <div class="col-md-6">
                    <div class="card shadow-sm"><div class="card-header">Tasks by Status</div>
                        <div class="card-body"><canvas id="chartTaskStatus" height="160"></canvas></div>
                    </div>
                </div>
            </div>
        </div>

        @can('projects.components.view')
        {{-- Components --}}
        <div class="tab-pane fade" id="tabComponents">
            <div class="card shadow-sm mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Components</strong>
                    <button class="btn btn-sm btn-primary" id="createComponentBtn"><i class="fas fa-plus"></i> Add Component</button>
                </div>
                <div class="card-body">
                    <p class="text-muted small">Divide this project into functional/physical areas (e.g. Banquet Hall, Chalets, Mall) - tasks and costs can be tagged to a component, and these feed as ready-made sections when raising a Quote or BoQ for this project.</p>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle" id="componentsTable" style="width:100%">
                            <thead class="bg-light">
                                <tr>
                                    <th>Name</th><th>Code</th><th>Tasks</th><th>Costs</th>
                                    <th class="text-end">Est. Cost</th><th class="text-end">Actual Cost</th><th>Status</th><th></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.projects.plans.view')
        {{-- Planning --}}
        <div class="tab-pane fade" id="tabPlanning">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Planning</strong>
                    @can('projects.projects.plans.create')
                    <a href="{{ route('admin.project_plans.create') }}?project_id={{ $project->id }}" class="btn btn-sm btn-primary"><i class="fas fa-plus"></i> New Plan</a>
                    @endcan
                </div>
                <div class="card-body">
                    <p class="text-muted small">A pre-execution work breakdown structure: sketch out phases/tasks with rough estimated hours/cost and planned dates, get it approved, then convert it into real Tasks and Milestones.</p>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm" id="projectPlansTable" style="width:100%">
                            <thead class="bg-light"><tr><th>Title</th><th>V</th><th>Rows</th><th>Est. Cost</th><th>Status</th><th></th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.tasks.view')
        {{-- Tasks --}}
        <div class="tab-pane fade" id="tabTasks">
            <div class="card shadow-sm">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <strong>Tasks</strong>
                    <div class="d-flex flex-wrap gap-2">
                        <input type="text" id="pt_search" class="form-control form-control-sm" style="width:220px"
                               placeholder="Search tasks...">
                        @can('projects.tasks.create')
                        <button class="btn btn-sm btn-primary" id="pt_createBtn">
                            <i class="fas fa-plus"></i> New Task
                        </button>
                        @endcan
                        <a href="{{ route('admin.project_tasks.analytics.index') }}?project_id={{ $project->id }}" class="btn btn-sm btn-outline-secondary">
                            <i class="fas fa-chart-line"></i> Analytics
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle" id="pt_table" style="width:100%">
                            <thead class="bg-light">
                                <tr>
                                    <th>Code</th>
                                    <th>Task</th>
                                    <th>Assignees</th>
                                    <th>Start</th>
                                    <th>Due</th>
                                    <th class="text-end">Est. Cost</th>
                                    <th class="text-end">Act. Cost</th>
                                    <th>Progress</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        @include('projects.tasks.partials.modal', ['lockedProjectId' => $project->id])
        @include('projects.tasks.partials.detail', [
            'documentCategories' => $documentCategories,
            'documentTypes' => $documentTypes,
        ])

        {{-- Timeline --}}
        <div class="tab-pane fade" id="tabTimeline">
            <div class="card shadow-sm mb-3">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-1">
                    <strong>Timeline</strong>
                    <small class="text-muted d-none d-sm-inline" id="ganttHint">Drag a bar to reschedule - dependent tasks shift automatically.</small>
                </div>
                <div class="card-body">
                    <div id="ganttContainer" class="table-responsive"></div>
                    <div id="ganttEmpty" class="text-muted text-center py-4 d-none">No scheduled tasks yet - set a start and due date on at least one task to see it here.</div>
                </div>
            </div>

            <div class="card shadow-sm mb-3 d-none" id="unscheduledCard">
                <div class="card-header"><strong>Unscheduled Tasks</strong> <small class="text-muted">(missing a start or due date, so they can't be placed on the timeline)</small></div>
                <div class="card-body">
                    <ul class="list-group list-group-flush" id="unscheduledList"></ul>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header"><strong>Milestones</strong></div>
                <div class="card-body">
                    <div id="milestoneStrip" class="d-flex flex-wrap gap-2"></div>
                    <div class="text-muted text-center py-2 d-none" id="milestoneEmpty">No milestones with a target date yet.</div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.projects.budgets.view')
        {{-- Budgets --}}
        <div class="tab-pane fade" id="tabBudgets">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Budgets</strong>
                    <a href="{{ route('admin.project_budgets.index') }}?project_id={{ $project->id }}" class="btn btn-sm btn-outline-primary">Manage Budgets</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead class="bg-light"><tr><th>Code</th><th>Name</th><th>Version</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                            <tbody>
                                @forelse($project->budgets as $b)
                                    <tr><td>{{ $b->budget_code }}</td><td>{{ $b->budget_name }}</td><td>{{ $b->version_no }}</td>
                                        <td class="text-end">{{ number_format((float) $b->total_budget_amount, 2) }}</td>
                                        <td><span class="badge bg-secondary">{{ strtoupper($b->status) }}</span></td></tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No budgets yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.projects.costs.view')
        {{-- Costs --}}
        <div class="tab-pane fade" id="tabCosts">
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong>Log a Cost</strong></div>
                <div class="card-body">
                    <form id="quickCostForm" class="row g-2">
                        <div class="col-md-2"><input type="date" class="form-control" name="cost_date" value="{{ now()->toDateString() }}" required></div>
                        <div class="col-md-2">
                            <select class="form-control" name="project_component_id" id="cost_component_id" style="width:100%">
                                <option value="">No component</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select class="form-control" name="cost_category" required>
                                <option value="materials">Materials</option>
                                <option value="labour">Labour</option>
                                <option value="logistics">Logistics</option>
                                <option value="subcontract">Subcontract</option>
                                <option value="overhead">Overhead</option>
                                <option value="expense">Expense</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-3"><input type="text" class="form-control" name="description" placeholder="Description"></div>
                        <div class="col-md-2"><input type="number" step="0.01" min="0" class="form-control" name="amount" placeholder="Amount" required></div>
                        <input type="hidden" name="project_id" value="{{ $project->id }}">
                        <input type="hidden" name="source_type" value="manual">
                        <input type="hidden" name="status" value="posted">
                        <div class="col-md-1"><button class="btn btn-primary w-100" type="submit">Add</button></div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Recent Costs</strong>
                    <a href="{{ route('admin.project_costs.index') }}?project_id={{ $project->id }}" class="btn btn-sm btn-outline-primary">Manage All Costs</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm" id="recentCostsTable">
                            <thead class="bg-light"><tr><th>Date</th><th>Component</th><th>Category</th><th>Description</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                            <tbody>
                                @forelse($project->costs as $c)
                                    <tr><td>{{ optional($c->cost_date)->format('d-m-Y') }}</td><td>{{ $c->component->name ?? '—' }}</td>
                                        <td>{{ ucwords(str_replace('_',' ', $c->cost_category)) }}</td><td>{{ $c->description ?: '—' }}</td>
                                        <td class="text-end">{{ number_format((float) $c->amount, 2) }}</td>
                                        <td><span class="badge bg-secondary">{{ strtoupper($c->status) }}</span></td></tr>
                                @empty
                                    <tr><td colspan="6" class="text-muted text-center">No costs logged yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.projects.milestones.view')
        {{-- Milestones --}}
        <div class="tab-pane fade" id="tabMilestones">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Milestones</strong>
                    <a href="{{ route('admin.project_milestones.index') }}?project_id={{ $project->id }}" class="btn btn-sm btn-outline-primary">Manage Milestones</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead class="bg-light"><tr><th>Code</th><th>Name</th><th>Target</th><th>Progress</th><th>Status</th></tr></thead>
                            <tbody>
                                @forelse($project->milestones as $m)
                                    <tr><td>{{ $m->milestone_code }}</td><td>{{ $m->milestone_name }}</td>
                                        <td>{{ optional($m->target_date)->format('d-m-Y') ?: '—' }}</td>
                                        <td>{{ number_format((float) $m->progress_percent, 0) }}%</td>
                                        <td><span class="badge bg-secondary">{{ strtoupper($m->status) }}</span></td></tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No milestones yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.projects.requirements.view')
        {{-- Requirements --}}
        <div class="tab-pane fade" id="tabRequirements">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Requirements</strong>
                    @can('projects.projects.requirements.create')
                    <button class="btn btn-sm btn-primary" id="createRequirementBtn"><i class="fas fa-plus"></i> Add Requirement</button>
                    @endcan
                </div>
                <div class="card-body">
                    <p class="text-muted small">Cumulative design/spec notes for this project - e.g. "cream coloured leather furniture" or "glass for wardrobe doors". Each one moves through draft &rarr; approved &rarr; confirmed &rarr; implemented; editing one after it's left draft automatically flags it "changed" for re-review.</p>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle" id="requirementsTable" style="width:100%">
                            <thead class="bg-light">
                                <tr><th>Title</th><th>Component</th><th>Category</th><th>V</th><th>Priority</th><th>Status</th><th></th></tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.projects.site_visits.view')
        {{-- Site Visits --}}
        <div class="tab-pane fade" id="tabSiteVisits">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Site Visits</strong>
                    @can('projects.projects.site_visits.create')
                    <button class="btn btn-sm btn-primary" id="createSiteVisitBtn"><i class="fas fa-plus"></i> Log Visit</button>
                    @endcan
                </div>
                <div class="card-body">
                    <p class="text-muted small">Who visited the site, how they got there, and what it cost. Posting a visit adds its cost into this project's (or component's) actual cost, and its assignees are tracked as a Task so it shows up alongside other project work.</p>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle" id="siteVisitsTable" style="width:100%">
                            <thead class="bg-light">
                                <tr><th>Date</th><th>Component</th><th>Purpose</th><th>Transport</th><th class="text-end">Cost</th><th>Tasks</th><th>Schedules</th><th>Status</th><th></th></tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.projects.measurement_schedules.view')
        {{-- Measurement Schedules --}}
        <div class="tab-pane fade" id="tabMeasurementSchedules">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Measurement Schedules</strong>
                    @can('projects.projects.measurement_schedules.create')
                    <a href="{{ route('admin.measurement_schedules.create') }}?project_id={{ $project->id }}" class="btn btn-sm btn-primary"><i class="fas fa-plus"></i> New Schedule</a>
                    @endcan
                </div>
                <div class="card-body">
                    <p class="text-muted small">Site measurement schedules (Door Schedule, etc.) for this project - download as PDF or Excel from the schedule's own page.</p>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm" id="measurementSchedulesTable" style="width:100%">
                            <thead class="bg-light"><tr><th>Title</th><th>Component</th><th>Template</th><th>V</th><th>Status</th><th></th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.cutting_lists.view')
        {{-- Cutting Lists --}}
        <div class="tab-pane fade" id="tabCuttingLists">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Cutting Lists</strong>
                    @can('projects.cutting_lists.create')
                    <a href="{{ route('admin.cutting_lists.create') }}?project_id={{ $project->id }}" class="btn btn-sm btn-primary"><i class="fas fa-plus"></i> New Cutting List</a>
                    @endcan
                </div>
                <div class="card-body">
                    <p class="text-muted small">The board/panel breakdown for a furniture item (e.g. "Living Room &gt; Dining Table") - push one to Production once it's ready to build.</p>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm" id="cuttingListsTable" style="width:100%">
                            <thead class="bg-light"><tr><th>Title</th><th>Component</th><th>Items</th><th>Status</th><th></th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @can('projects.projects.invoices.view')
        {{-- Invoices --}}
        <div class="tab-pane fade" id="tabInvoices">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Invoices</strong>
                    <a href="{{ route('admin.project_invoices.index') }}?project_id={{ $project->id }}" class="btn btn-sm btn-outline-primary">Manage Invoices</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead class="bg-light"><tr><th>No.</th><th>Date</th><th class="text-end">Total</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th></tr></thead>
                            <tbody>
                                @forelse($project->invoices as $inv)
                                    <tr><td>{{ $inv->invoice_no }}</td><td>{{ optional($inv->invoice_date)->format('d-m-Y') }}</td>
                                        <td class="text-end">{{ number_format((float) $inv->total_amount, 2) }}</td>
                                        <td class="text-end">{{ number_format((float) $inv->amount_paid, 2) }}</td>
                                        <td class="text-end">{{ number_format((float) $inv->balance_due, 2) }}</td>
                                        <td><span class="badge bg-secondary">{{ strtoupper($inv->status) }}</span></td></tr>
                                @empty
                                    <tr><td colspan="6" class="text-muted text-center">No invoices yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        @endcan

        @canany(['sales.quotes.view', 'sales.boqs.view'])
        {{-- Quotes & BoQs --}}
        <div class="tab-pane fade" id="tabQuotes">
            <div class="row g-3">
                @can('sales.quotes.view')
                <div class="col-md-6">
                    <div class="card shadow-sm">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <strong>Sales Quotes</strong>
                            <a href="{{ route('admin.sales.quotes.create') }}?project_id={{ $project->id }}" class="btn btn-sm btn-primary">Raise Quote</a>
                        </div>
                        <div class="card-body">
                            <table class="table table-bordered table-sm">
                                <thead class="bg-light"><tr><th>No.</th><th class="text-end">Total</th><th>Status</th></tr></thead>
                                <tbody>
                                    @forelse($project->quotes as $q)
                                        <tr><td><a href="{{ route('admin.sales.quotes.show', $q->id) }}">{{ $q->quote_no }}</a></td>
                                            <td class="text-end">{{ number_format((float) $q->total_amount, 2) }}</td>
                                            <td><span class="badge bg-secondary">{{ strtoupper($q->status) }}</span></td></tr>
                                    @empty
                                        <tr><td colspan="3" class="text-muted text-center">No quotes yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                @endcan
                @can('sales.boqs.view')
                <div class="col-md-6">
                    <div class="card shadow-sm">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <strong>Bills of Quantities</strong>
                            <a href="{{ route('admin.sales.boqs.create') }}?project_id={{ $project->id }}" class="btn btn-sm btn-primary">Raise BoQ</a>
                        </div>
                        <div class="card-body">
                            <table class="table table-bordered table-sm">
                                <thead class="bg-light"><tr><th>No.</th><th>Status</th></tr></thead>
                                <tbody>
                                    @forelse($project->boqs as $boq)
                                        <tr><td><a href="{{ route('admin.sales.boqs.show', $boq->id) }}">{{ $boq->boq_no }}</a></td>
                                            <td><span class="badge bg-secondary">{{ strtoupper($boq->status) }}</span></td></tr>
                                    @empty
                                        <tr><td colspan="2" class="text-muted text-center">No BoQs yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                @endcan
            </div>
        </div>
        @endcanany

        @can('documents.view.index')
        {{-- Documents --}}
        <div class="tab-pane fade" id="tabDocuments">
            @include('documents.partials.linked-documents-tab', [
                'model' => $project,
                'extraLinks' => $taskDocumentLinks,
                'extraLinksLabel' => 'Task Documents',
                'extraLinksSourceLabel' => fn ($link) => 'Task: '.($link->linkable->task_name ?? '—'),
            ])
        </div>

        {{-- Gallery --}}
        <div class="tab-pane fade" id="tabGallery">
            <div class="card shadow-sm">
                <div class="card-header">
                    <strong>Project Gallery</strong>
                    <div class="small text-muted">Every image attached to this project or its tasks</div>
                </div>
                <div class="card-body">
                    @if(empty($galleryImages))
                        <div class="text-muted">No images attached yet. Upload one from the Documents tab above.</div>
                    @else
                        <div class="row g-2 mb-3">
                            <div class="col-md-5">
                                <input type="text" class="form-control form-control-sm" id="galleryImageSearch"
                                       placeholder="Search by caption, group, or source...">
                            </div>
                            <div class="col-md-7">
                                <div class="btn-group flex-wrap" role="group" id="galleryGroupFilter">
                                    <button type="button" class="btn btn-sm btn-primary gallery-group-btn" data-group="">All</button>
                                    @foreach(collect($galleryImages)->pluck('group')->unique()->sort() as $group)
                                        <button type="button" class="btn btn-sm btn-outline-primary gallery-group-btn" data-group="{{ $group }}">{{ $group }}</button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="row g-3" id="galleryGrid">
                            @foreach($galleryImages as $image)
                                <div class="col-6 col-md-3 col-lg-2 gallery-item"
                                     data-group="{{ $image['group'] }}"
                                     data-search="{{ strtolower($image['caption'].' '.$image['group'].' '.$image['source']) }}">
                                    <div class="card h-100 shadow-sm">
                                        <img src="{{ $image['thumbnail_url'] }}"
                                             class="card-img-top"
                                             style="height:120px; object-fit:cover; cursor:zoom-in;"
                                             data-zoomable
                                             data-zoom-group="projectGallery"
                                             data-zoom-src="{{ $image['full_url'] }}"
                                             data-zoom-caption="{{ $image['caption'] }} — {{ $image['group'] }} ({{ $image['source'] }})">
                                        <div class="card-body p-2">
                                            <div class="small fw-bold text-truncate" title="{{ $image['caption'] }}">{{ $image['caption'] }}</div>
                                            <div class="small text-muted text-truncate">{{ $image['group'] }} &middot; {{ $image['source'] }}</div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="text-muted small mt-2 d-none" id="galleryEmptyState">No images match your search.</div>
                    @endif
                </div>
            </div>
        </div>
        @endcan
    </div>
</div>

@include('projects.components.partials.modal')
@include('projects.requirements.partials.modal')
@include('projects.site_visits.partials.modal')
@endsection

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/frappe-gantt@0.6.1/dist/frappe-gantt.min.css">
<style>
    .select2-container--bootstrap-5 .select2-dropdown { z-index: 2060 !important; }
    .select2-container--open { z-index: 2060 !important; }

    #ganttContainer .bar-wrapper.gantt-status-pending .bar { fill: #adb5bd; }
    #ganttContainer .bar-wrapper.gantt-status-in_progress .bar { fill: #0d6efd; }
    #ganttContainer .bar-wrapper.gantt-status-blocked .bar { fill: #ffc107; }
    #ganttContainer .bar-wrapper.gantt-status-submitted_for_review .bar { fill: #0dcaf0; }
    #ganttContainer .bar-wrapper.gantt-status-completed .bar { fill: #198754; }
    #ganttContainer .bar-wrapper.gantt-status-cancelled .bar { fill: #dc3545; }
    #ganttContainer .bar-wrapper .bar-progress { fill: rgba(0,0,0,.25); }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/frappe-gantt@0.6.1/dist/frappe-gantt.min.js"></script>
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

const projectId = {{ $project->id }};
const analyticsUrl = "{{ route('admin.projects.analytics', $project->id) }}";
const componentsDtUrl = "{{ route('admin.project_components.datatable') }}";
const componentsBaseUrl = "{{ url('admin/project-components') }}";
const componentsSelect2Url = "{{ route('admin.project_components.select2') }}";
const costsStoreUrl = "{{ route('admin.project_costs.store') }}";
const requirementsDtUrl = "{{ route('admin.project_requirements.datatable') }}";
const requirementsBaseUrl = "{{ url('admin/project-requirements') }}";
const requirementComponentsUrl = "{{ route('admin.project_requirements.lookups.components') }}";
const siteVisitsDtUrl = "{{ route('admin.project_site_visits.datatable') }}";
const siteVisitsBaseUrl = "{{ url('admin/project-site-visits') }}";
const siteVisitSchedulesUrl = "{{ route('admin.project_site_visits.lookups.schedules') }}";
const vehiclesSelect2Url = "{{ route('admin.vehicles.select2') }}";
const driversSelect2Url = "{{ route('admin.drivers.select2') }}";
const measurementSchedulesDtUrl = "{{ route('admin.measurement_schedules.datatable') }}";
const cuttingListsDtUrl = "{{ route('admin.cutting_lists.datatable') }}";
const projectPlansDtUrl = "{{ route('admin.project_plans.datatable') }}";
const ganttDataUrl = "{{ route('admin.projects.gantt', $project->id) }}";
const taskRescheduleBaseUrl = "{{ url('admin/project-tasks') }}";
const milestoneRescheduleBaseUrl = "{{ url('admin/project-milestones') }}";
const canEditMilestones = @can('projects.projects.milestones.edit') true @else false @endcan;
const canViewCosts = @can('projects.projects.costs.view') true @else false @endcan;
const canViewInvoices = @can('projects.projects.invoices.view') true @else false @endcan;

function swalOk(msg){ if (window.Swal?.fire) return Swal.fire({icon:'success', title:'Success', text: msg || 'Done.'}); alert(msg || 'Done.'); }
function swalErr(msg){ if (window.Swal?.fire) return Swal.fire({icon:'error', title:'Error', text: msg || 'Something went wrong.'}); alert(msg || 'Error'); }
function swalAsk(opts){ if (window.Swal?.fire) return Swal.fire(opts); return Promise.resolve({isConfirmed: confirm(opts?.title || 'Confirm?')}); }
function swalToast(msg){
    if (window.Swal?.fire) {
        return Swal.fire({ toast: true, position: 'top-end', icon: 'info', title: msg, showConfirmButton: false, timer: 4000, timerProgressBar: true });
    }
    alert(msg);
}

let chartCost, chartStatus, componentsDT;
let ganttInstance = null;
let ganttTasksData = [];
let ganttCanReschedule = false;
let ganttLoaded = false;

async function loadAnalytics(){
    const a = await $.get(analyticsUrl);

    const cards = [];
    if (canViewCosts) {
        cards.push(`<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${Number(a.budget).toFixed(2)}</div><small class="text-muted">Budget</small></div></div></div>`);
        cards.push(`<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${Number(a.actual_cost).toFixed(2)}</div><small class="text-muted">Actual Cost</small></div></div></div>`);
        cards.push(`<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${Number(a.cost_variance).toFixed(2)}</div><small class="text-muted">Cost Variance</small></div></div></div>`);
    }
    cards.push(`<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${a.overdue_tasks}</div><small class="text-muted">Overdue Tasks</small></div></div></div>`);
    cards.push(`<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${a.milestone_progress_avg ?? '—'}${a.milestone_progress_avg !== null ? '%' : ''}</div><small class="text-muted">Avg Milestone Progress</small></div></div></div>`);
    if (canViewInvoices) {
        cards.push(`<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${Number(a.outstanding).toFixed(2)}</div><small class="text-muted">Invoices Outstanding</small></div></div></div>`);
    }
    $('#kpiCards').html(cards.join(''));

    if (canViewCosts) {
        if (chartCost) chartCost.destroy();
        chartCost = new Chart(document.getElementById('chartCostByComponent'), {
            type: 'bar',
            data: {
                labels: a.cost_by_component.map(c => c.name),
                datasets: [
                    { label: 'Estimated', data: a.cost_by_component.map(c => c.estimated_cost), backgroundColor: '#0d6efd' },
                    { label: 'Actual', data: a.cost_by_component.map(c => c.actual_cost), backgroundColor: '#198754' },
                ]
            }
        });
    }

    if (chartStatus) chartStatus.destroy();
    const statusLabels = Object.keys(a.task_status_counts || {});
    chartStatus = new Chart(document.getElementById('chartTaskStatus'), {
        type: 'doughnut',
        data: { labels: statusLabels, datasets: [{ data: statusLabels.map(k => a.task_status_counts[k]), backgroundColor: ['#6c757d','#0d6efd','#0dcaf0','#ffc107','#198754','#dc3545'] }] }
    });
}

function s2($el, url, placeholder, extra){
    $el.select2({
        theme:'bootstrap-5', width:'100%', placeholder, allowClear:true, dropdownParent: $(document.body),
        ajax: { url, dataType:'json', delay:200, data: p => Object.assign({ q: p.term || '' }, extra ? extra() : {}), processResults: d => d, cache:true }
    });
}

function initComponentParentSelect2(){
    s2($('#component_parent_component_id'), componentsSelect2Url, 'Select a parent component…', () => ({ project_id: projectId }));
}

function resetComponentModal(){
    $('#componentForm')[0].reset();
    $('#component_id').val('');
    $('#component_status').val('planning');
    $('#component_parent_component_id').val(null).trigger('change');
}

function initComponentsDT(){
    componentsDT = $('#componentsTable').DataTable({
        processing: true, serverSide: true, responsive: true, pageLength: 25,
        ajax: { url: componentsDtUrl, data: d => { d.project_id = projectId; } },
        columns: [
            {data:'name'}, {data:'code'}, {data:'tasks_count'}, {data:'costs_count'},
            {data:'estimated_cost', className:'text-end'}, {data:'actual_cost', className:'text-end'},
            {data:'status', orderable:false}, {data:'actions', orderable:false, searchable:false},
        ],
        order: [[0,'asc']]
    });
}

function refreshComponentsDT(){ if (componentsDT) componentsDT.ajax.reload(null, false); }

$('#createComponentBtn').on('click', function(){
    resetComponentModal();
    $('#componentModalTitle').text('New Component');
    $('#componentModal').modal('show');
});

$(document).on('click', '.btn-edit-component', function(){
    resetComponentModal();
    const c = $(this).data('json');
    $('#componentModalTitle').text('Edit Component');
    $('#component_id').val(c.id);
    $('#component_name').val(c.name || '');
    $('#component_code').val(c.code || '');
    $('#component_description').val(c.description || '');
    $('#component_status').val(c.status || 'planning');
    $('#component_estimated_cost').val(c.estimated_cost || 0);
    $('#component_sort_order').val(c.sort_order || 0);
    if (c.parent_component_id && c.parent_name) {
        const opt = new Option(c.parent_name, c.parent_component_id, true, true);
        $('#component_parent_component_id').append(opt).trigger('change');
    }
    $('#componentModal').modal('show');
});

$('#saveComponentBtn').on('click', function(){
    const id = $('#component_id').val();
    const method = id ? 'PUT' : 'POST';
    const url = id ? `${componentsBaseUrl}/${id}` : componentsBaseUrl;
    const payload = $('#componentForm').serializeArray();
    if (!id) payload.push({name:'project_id', value: projectId});

    $.ajax({ url, method, data: $.param(payload) })
        .done(res => { $('#componentModal').modal('hide'); swalOk(res.message); refreshComponentsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Save failed.'));
});

$(document).on('click', '.btn-del-component', async function(){
    const id = $(this).data('id');
    const r = await swalAsk({icon:'warning', title:'Delete component?', showCancelButton:true, confirmButtonText:'Yes, delete'});
    if (!r.isConfirmed) return;
    $.ajax({ url: `${componentsBaseUrl}/${id}`, method: 'DELETE' })
        .done(res => { swalOk(res.message); refreshComponentsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Delete failed.'));
});

$('#quickCostForm').on('submit', function(e){
    e.preventDefault();
    $.ajax({ url: costsStoreUrl, method: 'POST', data: $(this).serialize() })
        .done(res => { swalOk(res.message); setTimeout(() => window.location.reload(), 600); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Could not log cost.'));
});

function toISODate(d){
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
}

function patchGanttTaskDates(id, start, end){
    const t = ganttTasksData.find(x => String(x.id) === String(id));
    if (t) { t.start = start; t.end = end; }
}

function renderUnscheduled(list){
    if (!list || !list.length) {
        $('#unscheduledCard').addClass('d-none');
        return;
    }
    $('#unscheduledCard').removeClass('d-none');
    $('#unscheduledList').html(list.map(t =>
        `<li class="list-group-item">${$('<div>').text(t.name).html()}</li>`
    ).join(''));
}

function renderMilestones(list){
    if (!list || !list.length) {
        $('#milestoneStrip').empty();
        $('#milestoneEmpty').removeClass('d-none');
        return;
    }
    $('#milestoneEmpty').addClass('d-none');
    $('#milestoneStrip').html(list.map(m => {
        const name = $('<div>').text(m.name).html();
        const btn = canEditMilestones
            ? `<button class="btn btn-sm btn-outline-secondary btn-reschedule-milestone" data-id="${m.id}" data-date="${m.date}" title="Reschedule"><i class="fas fa-calendar-alt"></i></button>`
            : '';
        return `
            <div class="border rounded px-3 py-2 d-flex align-items-center gap-2">
                <i class="fas fa-flag text-warning"></i>
                <div>
                    <div class="fw-bold">${name}</div>
                    <small class="text-muted">${m.date} &middot; ${Number(m.progress).toFixed(0)}%</small>
                </div>
                ${btn}
            </div>`;
    }).join(''));
}

async function loadGantt(){
    const res = await $.get(ganttDataUrl);
    ganttTasksData = res.tasks || [];
    ganttCanReschedule = !!res.can_reschedule;

    renderUnscheduled(res.unscheduled);
    renderMilestones(res.milestones);

    if (!ganttCanReschedule) {
        $('#ganttHint').text('You have view-only access to this timeline.');
    }

    if (!ganttTasksData.length) {
        $('#ganttContainer').addClass('d-none');
        $('#ganttEmpty').removeClass('d-none');
        return;
    }
    $('#ganttContainer').removeClass('d-none');
    $('#ganttEmpty').addClass('d-none');

    ganttInstance = new Gantt('#ganttContainer', ganttTasksData, {
        on_date_change: function(task, start, end){
            if (!ganttCanReschedule) {
                swalToast('You do not have permission to reschedule tasks.');
                ganttInstance.refresh(ganttTasksData);
                return;
            }

            const startStr = toISODate(start);
            const endStr = toISODate(end);

            $.ajax({
                url: `${taskRescheduleBaseUrl}/${task.id}/reschedule`,
                method: 'POST',
                data: { start_date: startStr, due_date: endStr }
            }).done(function(res){
                patchGanttTaskDates(task.id, res.task.start_date, res.task.due_date);
                (res.moved || []).forEach(m => patchGanttTaskDates(m.id, m.start_date, m.due_date));
                ganttInstance.refresh(ganttTasksData);

                if (res.moved && res.moved.length) {
                    swalToast('Also rescheduled: ' + res.moved.map(m => m.name).join(', '));
                }
            }).fail(function(xhr){
                swalErr(xhr?.responseJSON?.message || 'Could not reschedule task.');
                ganttInstance.refresh(ganttTasksData);
            });
        }
    });
}

$(document).on('click', '.btn-reschedule-milestone', async function(){
    const id = $(this).data('id');
    const currentDate = $(this).data('date');

    const result = await Swal.fire({
        title: 'Reschedule milestone',
        input: 'date',
        inputValue: currentDate,
        showCancelButton: true,
        confirmButtonText: 'Save'
    });

    if (!result.isConfirmed || !result.value) return;

    $.ajax({
        url: `${milestoneRescheduleBaseUrl}/${id}/reschedule`,
        method: 'POST',
        data: { target_date: result.value }
    }).done(function(res){
        swalOk(res.message);
        loadGantt();
    }).fail(function(xhr){
        swalErr(xhr?.responseJSON?.message || 'Could not reschedule milestone.');
    });
});

$('#tabTimelineBtn').on('shown.bs.tab', function(){
    if (!ganttLoaded) {
        ganttLoaded = true;
        loadGantt();
    }
});

$(function(){
    s2($('#cost_component_id'), componentsSelect2Url, 'No component', () => ({ project_id: projectId }));
    initComponentParentSelect2();
    s2($('#requirement_component_id'), requirementComponentsUrl, '-- none --', () => ({ project_id: projectId }));
    s2($('#visit_component_id'), requirementComponentsUrl, '-- none --', () => ({ project_id: projectId }));
    s2($('#visit_vehicle_id'), vehiclesSelect2Url, '-- none --');
    s2($('#visit_driver_id'), driversSelect2Url, '-- none --');
    $('#visit_assignee_ids').select2({ theme:'bootstrap-5', width:'100%', placeholder:'Who visited?', ajax: { url: usersUrl, dataType:'json', delay:200, data: p => ({ q: p.term || '' }), processResults: d => d } });
    $('#visit_schedule_ids').select2({ theme:'bootstrap-5', width:'100%', placeholder:'-- none --', ajax: { url: siteVisitSchedulesUrl, dataType:'json', delay:200, data: p => ({ q: p.term || '', project_id: projectId }), processResults: d => (d && d.results ? d : { results: [] }) } });

    loadAnalytics();
    initComponentsDT();
    initRequirementsDT();
    initSiteVisitsDT();
    initMeasurementSchedulesDT();
    initCuttingListsDT();
    initProjectPlansDT();
});

function initMeasurementSchedulesDT(){
    $('#measurementSchedulesTable').DataTable({
        processing: true, serverSide: true, responsive: true,
        ajax: { url: measurementSchedulesDtUrl, data: d => { d.project_id = projectId; } },
        columns: [
            {data:'title'}, {data:'component'}, {data:'template'}, {data:'version', className:'text-end'},
            {data:'status', orderable:false}, {data:'actions', orderable:false, searchable:false},
        ],
    });
}

function initCuttingListsDT(){
    if (!$('#cuttingListsTable').length) return;
    $('#cuttingListsTable').DataTable({
        processing: true, serverSide: true, responsive: true,
        ajax: { url: cuttingListsDtUrl, data: d => { d.project_id = projectId; } },
        columns: [
            {data:'title'}, {data:'component'}, {data:'items', className:'text-end'},
            {data:'status', orderable:false}, {data:'actions', orderable:false, searchable:false},
        ],
    });
}

function initProjectPlansDT(){
    if (!$('#projectPlansTable').length) return;
    $('#projectPlansTable').DataTable({
        processing: true, serverSide: true, responsive: true,
        ajax: { url: projectPlansDtUrl, data: d => { d.project_id = projectId; } },
        columns: [
            {data:'title'}, {data:'version', className:'text-end'}, {data:'items_count', className:'text-end'},
            {data:'estimated_cost', className:'text-end'},
            {data:'status', orderable:false}, {data:'actions', orderable:false, searchable:false},
        ],
    });
}

// ---------------------------------------------------------------------
// Requirements tab: cumulative design/spec notes with a status lifecycle.
// Same inline DataTable + modal pattern as the Components tab above.
// ---------------------------------------------------------------------
let requirementsDT;

function resetRequirementModal(){
    $('#requirementForm')[0].reset();
    $('#requirement_id').val('');
    $('#requirement_priority').val('medium');
    $('#requirement_component_id').val(null).trigger('change');
}

function initRequirementsDT(){
    requirementsDT = $('#requirementsTable').DataTable({
        processing: true, serverSide: true, responsive: true, pageLength: 25,
        ajax: { url: requirementsDtUrl, data: d => { d.project_id = projectId; } },
        columns: [
            {data:'title'}, {data:'component'}, {data:'category'}, {data:'version'},
            {data:'priority', orderable:false}, {data:'status', orderable:false},
            {data:'actions', orderable:false, searchable:false},
        ],
        order: [[0,'asc']]
    });
}

function refreshRequirementsDT(){ if (requirementsDT) requirementsDT.ajax.reload(null, false); }

$('#createRequirementBtn').on('click', function(){
    resetRequirementModal();
    $('#requirementModalTitle').text('New Requirement');
    $('#requirementModal').modal('show');
});

$(document).on('click', '.btn-edit-requirement', function(){
    resetRequirementModal();
    const r = $(this).data('json');
    $('#requirementModalTitle').text('Edit Requirement');
    $('#requirement_id').val(r.id);
    $('#requirement_title').val(r.title || '');
    $('#requirement_category').val(r.category || '');
    $('#requirement_priority').val(r.priority || 'medium');
    $('#requirement_requested_by').val(r.requested_by || '');
    $('#requirement_description').val(r.description || '');
    if (r.project_component_id) {
        $.get(requirementComponentsUrl, { project_id: projectId }).done(res => {
            const match = (res.results || []).find(c => c.id == r.project_component_id);
            if (match) {
                const opt = new Option(match.text, match.id, true, true);
                $('#requirement_component_id').append(opt).trigger('change');
            }
        });
    }
    $('#requirementModal').modal('show');
});

$('#saveRequirementBtn').on('click', function(){
    const id = $('#requirement_id').val();
    const method = id ? 'PUT' : 'POST';
    const url = id ? `${requirementsBaseUrl}/${id}` : requirementsBaseUrl;
    const payload = $('#requirementForm').serializeArray();
    payload.push({name:'project_id', value: projectId});

    $.ajax({ url, method, data: $.param(payload) })
        .done(res => { $('#requirementModal').modal('hide'); swalOk(res.message); refreshRequirementsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Save failed.'));
});

$(document).on('click', '.btn-del-requirement', async function(){
    const id = $(this).data('id');
    const r = await swalAsk({icon:'warning', title:'Delete requirement?', showCancelButton:true, confirmButtonText:'Yes, delete'});
    if (!r.isConfirmed) return;
    $.ajax({ url: `${requirementsBaseUrl}/${id}`, method: 'DELETE' })
        .done(res => { swalOk(res.message); refreshRequirementsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Delete failed.'));
});

$(document).on('click', '.btn-req-action', async function(){
    const id = $(this).data('id');
    const action = $(this).data('action');
    let payload = {};

    if ($(this).data('needs-reason')) {
        const r = await swalAsk({
            title: action === 'reject' ? 'Reject requirement' : 'Cancel requirement',
            input: 'text',
            inputLabel: 'Reason',
            inputPlaceholder: 'Why?',
            showCancelButton: true,
            inputValidator: v => !v ? 'A reason is required.' : undefined,
        });
        if (!r.isConfirmed) return;
        payload.reason = r.value;
    }

    $.ajax({ url: `${requirementsBaseUrl}/${id}/${action}`, method: 'POST', data: payload })
        .done(res => { swalOk(res.message); refreshRequirementsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Action failed.'));
});

// ---------------------------------------------------------------------
// Site Visits tab: who visited, by what transport, at what cost.
// ---------------------------------------------------------------------
let siteVisitsDT;

function toggleVisitTransportFields(){
    const isVehicle = $('#visit_transport_mode').val() === 'company_vehicle';
    $('#visit_vehicle_wrap, #visit_driver_wrap').toggle(isVehicle);
}
$('#visit_transport_mode').on('change', toggleVisitTransportFields);

function resetSiteVisitModal(){
    $('#siteVisitForm')[0].reset();
    $('#visit_id').val('');
    $('#visit_component_id').val(null).trigger('change');
    $('#visit_vehicle_id').val(null).trigger('change');
    $('#visit_driver_id').val(null).trigger('change');
    $('#visit_assignee_ids').val(null).trigger('change');
    $('#visit_schedule_ids').val(null).trigger('change');
    $('#visit_transport_mode').val('other');
    toggleVisitTransportFields();
}

function initSiteVisitsDT(){
    siteVisitsDT = $('#siteVisitsTable').DataTable({
        processing: true, serverSide: true, responsive: true, pageLength: 25,
        ajax: { url: siteVisitsDtUrl, data: d => { d.project_id = projectId; } },
        columns: [
            {data:'visit_date'}, {data:'component'}, {data:'purpose'}, {data:'transport'},
            {data:'cost_amount', className:'text-end'}, {data:'tasks', orderable:false},
            {data:'schedules', orderable:false}, {data:'status', orderable:false},
            {data:'actions', orderable:false, searchable:false},
        ],
        order: [[0,'desc']]
    });
}

function refreshSiteVisitsDT(){ if (siteVisitsDT) siteVisitsDT.ajax.reload(null, false); }

$('#createSiteVisitBtn').on('click', function(){
    resetSiteVisitModal();
    $('#siteVisitModalTitle').text('Log Site Visit');
    $('#siteVisitModal').modal('show');
});

$(document).on('click', '.btn-edit-visit', function(){
    resetSiteVisitModal();
    const v = $(this).data('json');
    $('#siteVisitModalTitle').text('Edit Site Visit');
    $('#visit_id').val(v.id);
    $('#visit_date').val(v.visit_date || '');
    $('#visit_purpose').val(v.purpose || '');
    $('#visit_transport_mode').val(v.transport_mode || 'other');
    $('#visit_distance_km').val(v.distance_km || '');
    $('#visit_cost_amount').val(v.cost_amount || 0);
    $('#visit_cost_notes').val(v.cost_notes || '');
    toggleVisitTransportFields();

    (v.assignees || []).forEach(a => {
        $('#visit_assignee_ids').append(new Option(a.text, a.id, true, true));
    });
    $('#visit_assignee_ids').trigger('change');

    (v.measurement_schedules || []).forEach(s => {
        $('#visit_schedule_ids').append(new Option(s.text, s.id, true, true));
    });
    $('#visit_schedule_ids').trigger('change');

    if (v.project_component_id) {
        $.get(requirementComponentsUrl, { project_id: projectId }).done(res => {
            const match = (res.results || []).find(c => c.id == v.project_component_id);
            if (match) $('#visit_component_id').append(new Option(match.text, match.id, true, true)).trigger('change');
        });
    }
    if (v.vehicle_id) {
        $.get(vehiclesSelect2Url, { q: '' }).done(res => {
            const match = (res.results || []).find(c => c.id == v.vehicle_id);
            if (match) $('#visit_vehicle_id').append(new Option(match.text, match.id, true, true)).trigger('change');
        });
    }
    if (v.driver_id) {
        $.get(driversSelect2Url, { q: '' }).done(res => {
            const match = (res.results || []).find(c => c.id == v.driver_id);
            if (match) $('#visit_driver_id').append(new Option(match.text, match.id, true, true)).trigger('change');
        });
    }

    $('#siteVisitModal').modal('show');
});

$('#saveSiteVisitBtn').on('click', function(){
    const id = $('#visit_id').val();
    const method = id ? 'PUT' : 'POST';
    const url = id ? `${siteVisitsBaseUrl}/${id}` : siteVisitsBaseUrl;
    const payload = $('#siteVisitForm').serializeArray();
    payload.push({name:'project_id', value: projectId});

    $.ajax({ url, method, data: $.param(payload) })
        .done(res => { $('#siteVisitModal').modal('hide'); swalOk(res.message); refreshSiteVisitsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Save failed.'));
});

$(document).on('click', '.btn-del-visit', async function(){
    const id = $(this).data('id');
    const r = await swalAsk({icon:'warning', title:'Delete this site visit?', showCancelButton:true, confirmButtonText:'Yes, delete'});
    if (!r.isConfirmed) return;
    $.ajax({ url: `${siteVisitsBaseUrl}/${id}`, method: 'DELETE' })
        .done(res => { swalOk(res.message); refreshSiteVisitsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Delete failed.'));
});

$(document).on('click', '.btn-visit-post', async function(){
    const id = $(this).data('id');
    const r = await swalAsk({icon:'question', title:'Post this site visit?', text:'This adds its cost into the project (or component)\'s actual cost.', showCancelButton:true, confirmButtonText:'Yes, post'});
    if (!r.isConfirmed) return;
    $.ajax({ url: `${siteVisitsBaseUrl}/${id}/post`, method: 'POST' })
        .done(res => { swalOk(res.message); refreshSiteVisitsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Could not post.'));
});

$(document).on('click', '.btn-visit-cancel', async function(){
    const id = $(this).data('id');
    const r = await swalAsk({
        title: 'Cancel this site visit',
        input: 'text',
        inputLabel: 'Reason',
        inputPlaceholder: 'Why?',
        showCancelButton: true,
        inputValidator: v => !v ? 'A reason is required.' : undefined,
    });
    if (!r.isConfirmed) return;
    $.ajax({ url: `${siteVisitsBaseUrl}/${id}/cancel`, method: 'POST', data: { reason: r.value } })
        .done(res => { swalOk(res.message); refreshSiteVisitsDT(); })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Could not cancel.'));
});

// ---------------------------------------------------------------------
// Tasks tab: full inline task management (create/edit/manage/delete),
// reusing the exact same modal/detail partials and datatable endpoint
// the standalone Project Tasks page uses, scoped to this project - so
// managing a task never requires leaving this page. refreshDT/usersUrl
// are deliberately NOT wrapped in an IIFE: projects.tasks.partials.detail
// is a separate <script> block that calls both as bare globals.
// ---------------------------------------------------------------------
const usersUrl = "{{ route('admin.project_tasks.lookups.users') }}";
const parentTasksUrl = "{{ route('admin.project_tasks.lookups.parent_tasks') }}";
const ptDtUrl = "{{ route('admin.project_tasks.datatable') }}";

let ptDT = null;

function refreshDT(){ if (ptDT) ptDT.ajax.reload(null, false); }

function initPtDT(){
    ptDT = $('#pt_table').DataTable({
        processing: true, serverSide: true, responsive: true, pageLength: 10,
        ajax: {
            url: ptDtUrl,
            data: function (d) { d.project_id = projectId; d.q = $('#pt_search').val(); }
        },
        columns: [
            {data:'task_code'},
            {data:'task_name'},
            {data:'assignees'},
            {data:'start_date'},
            {data:'due_date'},
            {data:'estimated_cost', className:'text-end'},
            {data:'actual_cost', className:'text-end'},
            {data:'progress', orderable:false, searchable:false},
            {data:'priority', orderable:false, searchable:false},
            {data:'status', orderable:false, searchable:false},
            {data:'actions', orderable:false, searchable:false},
        ],
        order: [[4, 'asc']]
    });
}

let ptSearchTimer;
$('#pt_search').on('input', function () {
    clearTimeout(ptSearchTimer);
    ptSearchTimer = setTimeout(refreshDT, 350);
});

function resetTaskModal(){
    $('#taskForm')[0].reset();
    $('#task_id').val('');
    $('#task_status_badge').html('');
    $('#parent_task_id').empty().trigger('change');
    $('#project_component_id').empty().trigger('change');
    $('#supervisor_ids').empty().trigger('change');
    $('#assignee_ids').empty().trigger('change');
    $('#progress_percent').val(0);
    $('#estimated_hours').val(0);
    $('#estimated_cost').val(0);
    $('#actual_cost').val(0);
    $('#sort_order').val(0);
    $('#is_confirmation_required').prop('checked', true);
}

function setTaskSelect2Value($el, id, text){
    if (!id) return;
    const opt = new Option(text || id, id, true, true);
    $el.append(opt).trigger('change');
}

$('#pt_createBtn').on('click', function () {
    resetTaskModal();
    $('#taskModalTitle').text('New Task');
    $('#taskModal').modal('show');
});

$('#saveTaskBtn').on('click', function () {
    const id = $('#task_id').val();
    const method = id ? 'PUT' : 'POST';
    const url = id ? `${taskRescheduleBaseUrl}/${id}` : taskRescheduleBaseUrl;

    const payload = $('#taskForm').serializeArray();
    ($('#assignee_ids').val() || []).forEach(v => payload.push({name: 'assignee_ids[]', value: v}));
    ($('#supervisor_ids').val() || []).forEach(v => payload.push({name: 'supervisor_ids[]', value: v}));

    $.ajax({ url, method, data: $.param(payload) })
        .done(function (res) {
            $('#taskModal').modal('hide');
            swalOk(res.message || 'Saved.');
            refreshDT();
        })
        .fail(function (xhr) {
            swalErr(xhr?.responseJSON?.message || 'Save failed.');
        });
});

$(document).on('click', '#tabTasks .btn-edit-task', function () {
    resetTaskModal();
    const task = $(this).data('json');

    $('#taskModalTitle').text('Edit Task');
    $('#task_id').val(task.id);
    $('#task_code').val(task.task_code || '');
    $('#task_name').val(task.task_name || '');
    $('#description').val(task.description || '');
    $('#status').val(task.status || 'pending');
    $('#priority').val(task.priority || 'medium');
    $('#start_date').val(task.start_date || '');
    $('#due_date').val(task.due_date || '');
    $('#estimated_hours').val(task.estimated_hours || 0);
    $('#estimated_cost').val(task.estimated_cost || 0);
    $('#actual_cost').val(task.actual_cost || 0);
    $('#progress_percent').val(task.progress_percent || 0);
    $('#sort_order').val(task.sort_order || 0);
    $('#notes').val(task.notes || '');
    $('#is_confirmation_required').prop('checked', !!task.is_confirmation_required);

    $('#task_status_badge').html(
        task.status ? `<span class="badge bg-secondary">${String(task.status).toUpperCase().replace('_',' ')}</span>` : ''
    );

    if (task.parent_task_id && task.parent_task_label) {
        setTaskSelect2Value($('#parent_task_id'), task.parent_task_id, task.parent_task_label);
    }
    if (task.project_component_id && task.component_label) {
        setTaskSelect2Value($('#project_component_id'), task.project_component_id, task.component_label);
    }
    (task.supervisor_ids || []).forEach((id, i) => {
        setTaskSelect2Value($('#supervisor_ids'), id, (task.supervisor_labels || [])[i]);
    });

    $('#taskModal').modal('show');
});

$(document).on('click', '#tabTasks .btn-del-task', async function () {
    const id = $(this).data('id');
    const r = await swalAsk({
        icon: 'warning', title: 'Delete task?', text: 'This will soft-delete the task.',
        showCancelButton: true, confirmButtonText: 'Yes, delete'
    });
    if (!r.isConfirmed) return;

    $.ajax({ url: `${taskRescheduleBaseUrl}/${id}`, method: 'DELETE' })
        .done(function (res) { swalOk(res.message || 'Deleted.'); refreshDT(); })
        .fail(function (xhr) { swalErr(xhr?.responseJSON?.message || 'Delete failed.'); });
});

$(document).on('click', '#tabTasks .btn-manage-task', function () {
    window.openTaskDetail($(this).data('id'));
});

$(function () {
    s2($('#parent_task_id'), parentTasksUrl, 'Select parent task...', () => ({ project_id: projectId }));
    s2($('#project_component_id'), componentsSelect2Url, 'Select component...', () => ({ project_id: projectId }));
    s2($('#supervisor_ids'), usersUrl, 'Select supervisors...', () => ({ project_id: projectId }));
    s2($('#assignee_ids'), usersUrl, 'Select assignees...', () => ({ project_id: projectId }));

    initPtDT();
});

// Gallery tab: client-side search + group filter over the image grid
// already rendered server-side - no AJAX needed, galleries here are
// small enough (attached images, not a bulk media library) that this
// stays instant without pagination.
(function () {
    var $search = $('#galleryImageSearch');
    var $groupBtns = $('.gallery-group-btn');
    var $items = $('.gallery-item');
    var $empty = $('#galleryEmptyState');

    if (!$items.length) return;

    var activeGroup = '';

    function applyFilter() {
        var term = ($search.val() || '').toLowerCase().trim();
        var visibleCount = 0;

        $items.each(function () {
            var $item = $(this);
            var matchesGroup = !activeGroup || $item.data('group') === activeGroup;
            var matchesSearch = !term || ($item.data('search') || '').indexOf(term) !== -1;
            var show = matchesGroup && matchesSearch;
            $item.toggle(show);
            if (show) visibleCount++;
        });

        $empty.toggleClass('d-none', visibleCount > 0);
    }

    $search.on('input', applyFilter);

    $groupBtns.on('click', function () {
        activeGroup = $(this).data('group') || '';
        $groupBtns.removeClass('btn-primary').addClass('btn-outline-primary');
        $(this).removeClass('btn-outline-primary').addClass('btn-primary');
        applyFilter();
    });
})();
</script>
@endpush
