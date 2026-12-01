@extends('layouts.master')

@section('title', 'Safety Inspections')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Safety Inspections</h1>
            <div class="text-muted">Site/plant safety walks and compliance checklists.</div>
        </div>
        @can('hse.inspections.create')
        <a href="{{ route('admin.hse.inspections.create') }}" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New Inspection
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
                        <option value="draft">Draft</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Result</label>
                    <select id="filter_result" class="form-control">
                        <option value="">All</option>
                        <option value="pass">Pass</option>
                        <option value="pass_with_findings">Pass with Findings</option>
                        <option value="fail">Fail</option>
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
            <table class="table table-bordered w-100" id="inspectionsTable">
                <thead class="table-light">
                    <tr>
                        <th>Title</th><th>Type</th><th>Inspected</th><th>Project</th>
                        <th>Inspector</th><th>Result</th><th>Status</th><th class="text-end">Actions</th>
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
    const table = $('#inspectionsTable').DataTable({
        responsive: true,
        processing: true,
        ajax: {
            url: '{{ route("admin.hse.inspections.datatable") }}',
            data: d => { d.status = $('#filter_status').val() || ''; d.result = $('#filter_result').val() || ''; }
        },
        columns: [
            { data: 'title' },
            { data: 'inspection_type' },
            { data: 'inspected_at' },
            { data: 'project' },
            { data: 'inspector' },
            { data: 'result', orderable: false },
            { data: 'status', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });

    $('#applyFiltersBtn').on('click', () => table.ajax.reload());
});
</script>
@endpush
