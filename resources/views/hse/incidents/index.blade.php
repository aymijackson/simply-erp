@extends('layouts.master')

@section('title', 'Incident Reports')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Incident Reports</h1>
            <div class="text-muted">HSE accident, near-miss and unsafe-condition reports.</div>
        </div>
        @can('hse.incidents.create')
        <a href="{{ route('admin.hse.incidents.create') }}" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> Report Incident
        </a>
        @endcan
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label mb-1">Status</label>
                    <select id="filter_status" class="form-control">
                        <option value="">All</option>
                        <option value="reported">Reported</option>
                        <option value="investigating">Investigating</option>
                        <option value="closed">Closed</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Severity</label>
                    <select id="filter_severity" class="form-control">
                        <option value="">All</option>
                        <option value="minor">Minor</option>
                        <option value="moderate">Moderate</option>
                        <option value="major">Major</option>
                        <option value="fatal">Fatal</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-outline-primary w-100" id="applyFiltersBtn"><i class="fas fa-filter me-1"></i> Apply</button>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="incidentsTable">
                <thead class="table-light">
                    <tr>
                        <th>Title</th><th>Type</th><th>Severity</th><th>Occurred</th>
                        <th>Project</th><th>Status</th><th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    const table = $('#incidentsTable').DataTable({
        responsive: true,
        processing: true,
        ajax: {
            url: '{{ route("admin.hse.incidents.datatable") }}',
            data: d => { d.status = $('#filter_status').val() || ''; d.severity = $('#filter_severity').val() || ''; }
        },
        columns: [
            { data: 'title' },
            { data: 'incident_type' },
            { data: 'severity' },
            { data: 'occurred_at' },
            { data: 'project' },
            { data: 'status', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });

    $('#applyFiltersBtn').on('click', () => table.ajax.reload());
});
</script>
@endpush
