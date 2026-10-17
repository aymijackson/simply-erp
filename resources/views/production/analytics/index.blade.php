@extends('layouts.master')
@section('title', 'Production Analytics')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h1 class="h3 text-primary mb-0"><i class="fas fa-chart-pie me-2"></i>Production Analytics</h1>
        <a href="{{ route('admin.production.work-orders.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Work Orders
        </a>
    </div>

    {{-- Filters --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-3">
                    <label class="form-label mb-1">From</label>
                    <input type="date" class="form-control" id="f_from">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label mb-1">To</label>
                    <input type="date" class="form-control" id="f_to">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label mb-1">Store</label>
                    <select class="form-select" id="f_store">
                        <option value="">-- Any store --</option>
                        @foreach($stores ?? [] as $s)
                            <option value="{{ $s->id }}">{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <button class="btn btn-primary w-100" id="applyBtn"><i class="fas fa-filter me-1"></i> Apply</button>
                </div>
            </div>
        </div>
    </div>

    {{-- KPI cards --}}
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-2">
            <div class="card shadow-sm h-100"><div class="card-body text-center">
                <div class="h4 mb-0" id="kpi_wo_count">—</div>
                <small class="text-muted">Work Orders</small>
            </div></div>
        </div>
        <div class="col-6 col-md-2">
            <div class="card shadow-sm h-100"><div class="card-body text-center">
                <div class="h4 mb-0" id="kpi_total_cost">—</div>
                <small class="text-muted">Total Cost</small>
            </div></div>
        </div>
        <div class="col-6 col-md-2">
            <div class="card shadow-sm h-100"><div class="card-body text-center">
                <div class="h4 mb-0" id="kpi_cycle">—</div>
                <small class="text-muted">Avg Cycle (days)</small>
            </div></div>
        </div>
        <div class="col-6 col-md-2">
            <div class="card shadow-sm h-100"><div class="card-body text-center">
                <div class="h4 mb-0" id="kpi_yield">—</div>
                <small class="text-muted">Avg Yield %</small>
            </div></div>
        </div>
        <div class="col-6 col-md-2">
            <div class="card shadow-sm h-100"><div class="card-body text-center">
                <div class="h4 mb-0" id="kpi_good">—</div>
                <small class="text-muted">Good Units</small>
            </div></div>
        </div>
        <div class="col-6 col-md-2">
            <div class="card shadow-sm h-100"><div class="card-body text-center">
                <div class="h4 mb-0" id="kpi_scrap">—</div>
                <small class="text-muted">Scrap Units</small>
            </div></div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-md-6">
            <div class="card shadow-sm"><div class="card-header">Work Orders by Status</div>
                <div class="card-body"><canvas id="chartFunnel" height="180"></canvas></div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card shadow-sm"><div class="card-header">Cost by Category</div>
                <div class="card-body"><canvas id="chartCost" height="180"></canvas></div>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-0">
        <div class="col-md-6">
            <div class="card shadow-sm"><div class="card-header">Labour Cost: Auto (time-tracked) vs Manual Entry</div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6">
                            <div class="h5 mb-0" id="kpi_labour_auto">—</div>
                            <small class="text-muted">From logged task time</small>
                        </div>
                        <div class="col-6">
                            <div class="h5 mb-0" id="kpi_labour_manual">—</div>
                            <small class="text-muted">Manually entered</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const URLS = { data: "{{ route('admin.production.analytics.data') }}" };
let chartFunnel = null, chartCost = null;

function fmtMoney(v) {
    return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function load() {
    $.get(URLS.data, {
        date_from: $('#f_from').val(),
        date_to: $('#f_to').val(),
        store_id: $('#f_store').val(),
    }).done(render).fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load analytics', 'error'));
}

function render(d) {
    $('#kpi_wo_count').text(d.work_order_count);
    $('#kpi_total_cost').text(fmtMoney(d.total_cost));
    $('#kpi_cycle').text(d.avg_cycle_days !== null ? d.avg_cycle_days : '—');
    $('#kpi_yield').text(d.avg_yield_percent !== null ? d.avg_yield_percent + '%' : '—');
    $('#kpi_good').text(Number(d.total_good_qty || 0).toLocaleString());
    $('#kpi_scrap').text(Number(d.total_scrap_qty || 0).toLocaleString());
    $('#kpi_labour_auto').text(fmtMoney(d.labour_split.auto));
    $('#kpi_labour_manual').text(fmtMoney(d.labour_split.manual));

    if (chartFunnel) chartFunnel.destroy();
    chartFunnel = new Chart(document.getElementById('chartFunnel'), {
        type: 'bar',
        data: {
            labels: d.funnel.map(f => f.status.replace('_', ' ')),
            datasets: [{ label: 'Work Orders', data: d.funnel.map(f => f.count), backgroundColor: '#0d6efd' }]
        },
        options: { plugins: { legend: { display: false } } }
    });

    if (chartCost) chartCost.destroy();
    chartCost = new Chart(document.getElementById('chartCost'), {
        type: 'doughnut',
        data: {
            labels: d.cost_by_category.map(c => c.category),
            datasets: [{
                data: d.cost_by_category.map(c => c.amount),
                backgroundColor: ['#0d6efd','#198754','#ffc107','#dc3545','#6610f2','#fd7e14','#20c997','#6c757d']
            }]
        }
    });
}

$('#applyBtn').on('click', load);
$(load);
</script>
@endpush
