@extends('layouts.master')

@section('title', $project->project_name)

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-start mb-3">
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
                <div class="col-md-2"><strong>Status</strong><div>
                    @php $sb = ['planned'=>'info','active'=>'success','on_hold'=>'warning text-dark','completed'=>'primary','cancelled'=>'danger'][$project->status] ?? 'secondary'; @endphp
                    <span class="badge bg-{{ $sb }}">{{ strtoupper($project->status) }}</span>
                </div></div>
                <div class="col-md-2"><strong>Priority</strong><div>
                    @php $pb = ['low'=>'light text-dark border','high'=>'warning text-dark','critical'=>'danger'][$project->priority] ?? 'info'; @endphp
                    <span class="badge bg-{{ $pb }}">{{ strtoupper($project->priority) }}</span>
                </div></div>
                <div class="col-md-2"><strong>Client</strong><div>{{ $project->client->name ?? '—' }}</div></div>
                <div class="col-md-2"><strong>Location</strong><div>{{ $project->location->name ?? '—' }}</div></div>
                <div class="col-md-2"><strong>Manager</strong><div>{{ $project->projectManager->name ?? '—' }}</div></div>
                <div class="col-md-2"><strong>Dates</strong><div>{{ optional($project->start_date)->format('d-m-Y') ?: '—' }} &rarr; {{ optional($project->end_date)->format('d-m-Y') ?: '—' }}</div></div>
                <div class="col-md-2"><strong>Budget</strong><div>{{ number_format((float) $project->budget, 2) }}</div></div>
                <div class="col-md-2"><strong>Actual Cost</strong><div>{{ number_format((float) $project->actual_cost, 2) }}</div></div>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs" id="projectTabs">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabOverview">Overview</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabComponents">Components</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabTasks">Tasks</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabBudgets">Budgets</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCosts">Costs</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMilestones">Milestones</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabInvoices">Invoices</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabQuotes">Quotes &amp; BoQs</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDocuments">Documents</button></li>
    </ul>

    <div class="tab-content pt-3">
        {{-- Overview --}}
        <div class="tab-pane fade show active" id="tabOverview">
            <div class="row g-3 mb-3" id="kpiCards"></div>
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="card shadow-sm"><div class="card-header">Cost by Component</div>
                        <div class="card-body"><canvas id="chartCostByComponent" height="160"></canvas></div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card shadow-sm"><div class="card-header">Tasks by Status</div>
                        <div class="card-body"><canvas id="chartTaskStatus" height="160"></canvas></div>
                    </div>
                </div>
            </div>
        </div>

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

        {{-- Tasks --}}
        <div class="tab-pane fade" id="tabTasks">
            <div class="card shadow-sm">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <strong>Recent Tasks</strong>
                    <a href="{{ route('admin.project_tasks.index') }}?project_id={{ $project->id }}" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-tasks"></i> Manage All Tasks
                    </a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead class="bg-light"><tr><th>Code</th><th>Task</th><th>Assignees</th><th>Status</th><th>Due</th></tr></thead>
                            <tbody>
                                @forelse($project->tasks as $task)
                                    <tr>
                                        <td>{{ $task->task_code }}</td>
                                        <td>{{ $task->task_name }}</td>
                                        <td>{{ $task->assignees->pluck('name')->implode(', ') ?: '—' }}</td>
                                        <td><span class="badge bg-secondary">{{ strtoupper($task->status) }}</span></td>
                                        <td>{{ optional($task->due_date)->format('d-m-Y') ?: '—' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-muted text-center">No tasks yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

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

        {{-- Quotes & BoQs --}}
        <div class="tab-pane fade" id="tabQuotes">
            <div class="row g-3">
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
            </div>
        </div>

        {{-- Documents --}}
        <div class="tab-pane fade" id="tabDocuments">
            @include('documents.partials.linked-documents-tab', ['model' => $project])
        </div>
    </div>
</div>

@include('projects.components.partials.modal')
@endsection

@push('styles')
<style>
    .select2-container--bootstrap-5 .select2-dropdown { z-index: 2060 !important; }
    .select2-container--open { z-index: 2060 !important; }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

const projectId = {{ $project->id }};
const analyticsUrl = "{{ route('admin.projects.analytics', $project->id) }}";
const componentsDtUrl = "{{ route('admin.project_components.datatable') }}";
const componentsBaseUrl = "{{ url('admin/project-components') }}";
const componentsSelect2Url = "{{ route('admin.project_components.select2') }}";
const costsStoreUrl = "{{ route('admin.project_costs.store') }}";

function swalOk(msg){ if (window.Swal?.fire) return Swal.fire({icon:'success', title:'Success', text: msg || 'Done.'}); alert(msg || 'Done.'); }
function swalErr(msg){ if (window.Swal?.fire) return Swal.fire({icon:'error', title:'Error', text: msg || 'Something went wrong.'}); alert(msg || 'Error'); }
function swalAsk(opts){ if (window.Swal?.fire) return Swal.fire(opts); return Promise.resolve({isConfirmed: confirm(opts?.title || 'Confirm?')}); }

let chartCost, chartStatus, componentsDT;

async function loadAnalytics(){
    const a = await $.get(analyticsUrl);

    $('#kpiCards').html([
        `<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${Number(a.budget).toFixed(2)}</div><small class="text-muted">Budget</small></div></div></div>`,
        `<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${Number(a.actual_cost).toFixed(2)}</div><small class="text-muted">Actual Cost</small></div></div></div>`,
        `<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${Number(a.cost_variance).toFixed(2)}</div><small class="text-muted">Cost Variance</small></div></div></div>`,
        `<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${a.overdue_tasks}</div><small class="text-muted">Overdue Tasks</small></div></div></div>`,
        `<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${a.milestone_progress_avg ?? '—'}${a.milestone_progress_avg !== null ? '%' : ''}</div><small class="text-muted">Avg Milestone Progress</small></div></div></div>`,
        `<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center"><div class="h5 mb-0">${Number(a.outstanding).toFixed(2)}</div><small class="text-muted">Invoices Outstanding</small></div></div></div>`,
    ].join(''));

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

function resetComponentModal(){
    $('#componentForm')[0].reset();
    $('#component_id').val('');
    $('#component_status').val('planning');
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

$(function(){
    s2($('#cost_component_id'), componentsSelect2Url, 'No component', () => ({ project_id: projectId }));

    loadAnalytics();
    initComponentsDT();
});
</script>
@endpush
