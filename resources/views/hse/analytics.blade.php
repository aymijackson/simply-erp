@extends('layouts.master')
@section('title', 'HSE Analytics')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">

  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h3 text-primary mb-0">HSE Analytics</h1>
      <small class="text-muted">Health, Safety &amp; Environment</small>
    </div>
    <a href="{{ route('admin.hse.incidents.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
  </div>

  {{-- Filters --}}
  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="row g-2 align-items-end">
        <div class="col-md-3">
          <label class="form-label mb-1">Date From</label>
          <input type="date" id="f_date_from" class="form-control">
        </div>
        <div class="col-md-3">
          <label class="form-label mb-1">Date To</label>
          <input type="date" id="f_date_to" class="form-control">
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button class="btn btn-outline-primary w-100" id="applyBtn"><i class="fas fa-filter me-1"></i> Apply</button>
          <button class="btn btn-outline-secondary w-100" id="resetBtn"><i class="fas fa-undo me-1"></i> Reset</button>
        </div>
      </div>
    </div>
  </div>

  {{-- KPI Cards --}}
  <div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Open Incidents</div><div class="h4" id="k_open_incidents">—</div></div></div></div>
    <div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Incidents This Month</div><div class="h4" id="k_incidents_month">—</div></div></div></div>
    <div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Inspections This Month</div><div class="h4" id="k_inspections_month">—</div></div></div></div>
    <div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Inspection Pass Rate</div><div class="h4" id="k_pass_rate">—</div></div></div></div>
  </div>
  <div class="row g-3 mb-3">
    <div class="col-md-3"><div class="card shadow-sm border-danger"><div class="card-body"><div class="text-muted small">Overdue Corrective Actions</div><div class="h4 text-danger" id="k_overdue">—</div></div></div></div>
  </div>

  {{-- Charts --}}
  <div class="row g-3">
    <div class="col-lg-6">
      <div class="card shadow-sm">
        <div class="card-header bg-white"><strong>Incidents by Severity</strong></div>
        <div class="card-body"><canvas id="chartSeverity" height="140"></canvas></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card shadow-sm">
        <div class="card-header bg-white"><strong>Incidents by Type</strong></div>
        <div class="card-body"><canvas id="chartType" height="140"></canvas></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card shadow-sm">
        <div class="card-header bg-white"><strong>Inspections by Result</strong></div>
        <div class="card-body"><canvas id="chartResult" height="140"></canvas></div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card shadow-sm">
        <div class="card-header bg-white"><strong>Incident Trend (6 months)</strong></div>
        <div class="card-body"><canvas id="chartTrend" height="140"></canvas></div>
      </div>
    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
(function(){
  const routes = {
    kpis: @json(route('admin.hse.analytics.kpis')),
    charts: @json(route('admin.hse.analytics.charts')),
  };

  function filters(){
    return {
      date_from: $('#f_date_from').val() || '',
      date_to: $('#f_date_to').val() || '',
    };
  }

  let chartSeverity, chartType, chartResult, chartTrend;

  async function loadAll(){
    try{
      const f = filters();

      const k = await $.get(routes.kpis, f);
      $('#k_open_incidents').text(k.open_incidents ?? '—');
      $('#k_incidents_month').text(k.incidents_this_month ?? '—');
      $('#k_inspections_month').text(k.inspections_this_month ?? '—');
      $('#k_pass_rate').text((k.inspection_pass_rate ?? 0) + '%');
      $('#k_overdue').text(k.overdue_corrective_actions ?? '—');

      const c = await $.get(routes.charts, f);

      const sevLabels = (c.by_severity || []).map(x => x.severity || 'Unknown');
      const sevData   = (c.by_severity || []).map(x => x.c);
      if (chartSeverity) chartSeverity.destroy();
      chartSeverity = new Chart(document.getElementById('chartSeverity'), {
        type: 'bar',
        data: { labels: sevLabels, datasets: [{ label: 'Incidents', data: sevData }] }
      });

      const typeLabels = (c.by_type || []).map(x => x.incident_type || 'Unknown');
      const typeData   = (c.by_type || []).map(x => x.c);
      if (chartType) chartType.destroy();
      chartType = new Chart(document.getElementById('chartType'), {
        type: 'bar',
        data: { labels: typeLabels, datasets: [{ label: 'Incidents', data: typeData }] }
      });

      const resLabels = (c.by_result || []).map(x => x.result || 'Pending');
      const resData   = (c.by_result || []).map(x => x.c);
      if (chartResult) chartResult.destroy();
      chartResult = new Chart(document.getElementById('chartResult'), {
        type: 'doughnut',
        data: { labels: resLabels, datasets: [{ label: 'Inspections', data: resData }] }
      });

      const trendLabels = (c.incident_trend || []).map(x => x.m);
      const trendData   = (c.incident_trend || []).map(x => x.c);
      if (chartTrend) chartTrend.destroy();
      chartTrend = new Chart(document.getElementById('chartTrend'), {
        type: 'line',
        data: { labels: trendLabels, datasets: [{ label: 'Incidents per month', data: trendData }] }
      });

    }catch(e){
      alert('Failed to load analytics.');
    }
  }

  $('#applyBtn').on('click', loadAll);
  $('#resetBtn').on('click', function(){
    $('#f_date_from').val('');
    $('#f_date_to').val('');
    loadAll();
  });

  loadAll();
})();
</script>
@endpush
