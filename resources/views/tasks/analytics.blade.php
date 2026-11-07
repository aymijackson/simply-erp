@extends('layouts.master')

@section('title', 'Task Analytics')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">Task Analytics</h1>
            <small class="text-muted">Tasks / Performance (all modules)</small>
        </div>
        <a href="{{ route('admin.tasks.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> Back to Tasks
        </a>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="text-muted small">Subject</label>
                    <select class="form-control" id="f_subject">
                        <option value="">All</option>
                        <option value="general">General</option>
                        <option value="project">Project</option>
                        @foreach($taskableTypes ?? [] as $key => $meta)
                            <option value="{{ $meta['class'] }}">{{ $meta['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="text-muted small">Status</label>
                    <select class="form-control" id="f_status">
                        <option value="">All</option>
                        <option value="pending">Pending</option>
                        <option value="in_progress">In Progress</option>
                        <option value="blocked">Blocked</option>
                        <option value="submitted_for_review">Submitted for Review</option>
                        <option value="completed">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="text-muted small">Assignee</label>
                    <select class="form-control" id="f_assignee_id" style="width:100%"></select>
                </div>
                <div class="col-md-2">
                    <label class="text-muted small">From</label>
                    <input type="date" class="form-control" id="f_from">
                </div>
                <div class="col-md-2">
                    <label class="text-muted small">To</label>
                    <input type="date" class="form-control" id="f_to">
                </div>
            </div>
            <button class="btn btn-outline-primary mt-2" id="applyBtn"><i class="fas fa-filter"></i> Apply</button>
        </div>
    </div>

    <div class="row g-3 mb-3" id="kpiCards"></div>

    <div class="row g-3">
        <div class="col-md-4">
            <div class="card shadow-sm"><div class="card-header">By Status</div>
                <div class="card-body"><canvas id="chartStatus" height="160"></canvas></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm"><div class="card-header">Completed Trend</div>
                <div class="card-body"><canvas id="chartTrend" height="160"></canvas></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm"><div class="card-header">Checklist Pass Rate</div>
                <div class="card-body"><canvas id="chartChecklist" height="160"></canvas></div>
            </div>
        </div>
        <div class="col-md-12">
            <div class="card shadow-sm"><div class="card-header">Workload & Completion by Assignee</div>
                <div class="card-body"><canvas id="chartAssignee" height="100"></canvas></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

const routes = {
    kpis: @json(route('admin.tasks.analytics.kpis')),
    charts: @json(route('admin.tasks.analytics.charts')),
    users: @json(route('admin.tasks.lookups.users')),
};

let chartStatus, chartTrend, chartChecklist, chartAssignee;

function filters() {
    return {
        subject: $('#f_subject').val(),
        status: $('#f_status').val(),
        assignee_id: $('#f_assignee_id').val(),
        date_from: $('#f_from').val(),
        date_to: $('#f_to').val(),
    };
}

function kpiCard(label, value, icon) {
    return `<div class="col-md-2"><div class="card shadow-sm h-100"><div class="card-body text-center">
        <i class="fas ${icon} text-primary mb-1"></i>
        <div class="h5 mb-0">${value}</div>
        <small class="text-muted">${label}</small>
    </div></div></div>`;
}

async function loadKpis() {
    const k = await $.get(routes.kpis, filters());
    $('#kpiCards').html([
        kpiCard('Total', k.total, 'fa-list'),
        kpiCard('In Progress', k.in_progress, 'fa-spinner'),
        kpiCard('Completed', k.completed, 'fa-check-circle'),
        kpiCard('Overdue', k.overdue, 'fa-exclamation-triangle'),
        kpiCard('On-Time %', k.on_time_rate + '%', 'fa-clock'),
        kpiCard('Avg Cycle (days)', k.avg_cycle_days ?? '—', 'fa-hourglass-half'),
        kpiCard('Cost Variance', Number(k.cost_variance).toFixed(2), 'fa-coins'),
        kpiCard('Hours Variance', Number(k.hours_variance).toFixed(2), 'fa-business-time'),
        kpiCard('Open Blockers', k.open_blockers, 'fa-ban'),
    ].join(''));
}

async function loadCharts() {
    const c = await $.get(routes.charts, filters());

    if (chartStatus) chartStatus.destroy();
    chartStatus = new Chart(document.getElementById('chartStatus'), {
        type: 'doughnut',
        data: {
            labels: c.by_status.map(r => r.status),
            datasets: [{ data: c.by_status.map(r => r.c), backgroundColor: ['#6c757d','#0d6efd','#0dcaf0','#ffc107','#198754','#dc3545'] }]
        }
    });

    if (chartTrend) chartTrend.destroy();
    chartTrend = new Chart(document.getElementById('chartTrend'), {
        type: 'line',
        data: { labels: c.completed_trend.map(r => r.d), datasets: [{ label: 'Completed', data: c.completed_trend.map(r => r.c), borderColor: '#198754', tension: 0.3 }] }
    });

    if (chartChecklist) chartChecklist.destroy();
    chartChecklist = new Chart(document.getElementById('chartChecklist'), {
        type: 'pie',
        data: { labels: ['Passed', 'Not Passed'], datasets: [{ data: [c.checklist_pass_rate.passed, c.checklist_pass_rate.not_passed], backgroundColor: ['#198754', '#dc3545'] }] }
    });

    if (chartAssignee) chartAssignee.destroy();
    chartAssignee = new Chart(document.getElementById('chartAssignee'), {
        type: 'bar',
        data: {
            labels: c.by_assignee.map(r => r.name),
            datasets: [
                { label: 'Total', data: c.by_assignee.map(r => r.total), backgroundColor: '#0d6efd' },
                { label: 'Completed', data: c.by_assignee.map(r => r.completed), backgroundColor: '#198754' },
            ]
        }
    });
}

function s2($el, url, placeholder) {
    $el.select2({ theme: 'bootstrap-5', width: '100%', placeholder, allowClear: true, dropdownParent: $(document.body),
        ajax: { url, dataType: 'json', delay: 200, data: p => ({ q: p.term || '' }), processResults: d => d, cache: true } });
}

$('#applyBtn').on('click', function () { loadKpis(); loadCharts(); });

$(function () {
    s2($('#f_assignee_id'), routes.users, 'Assignee...');
    loadKpis();
    loadCharts();
});
</script>
@endpush
