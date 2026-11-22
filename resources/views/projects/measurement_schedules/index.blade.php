@extends('layouts.master')

@section('title', 'Measurement Schedules')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Measurement Schedules</h1>
            <div class="text-muted">Site measurement schedules (Door Schedule, etc.) built from a Measurement Template.</div>
        </div>
        @can('projects.projects.measurement_schedules.create')
        <a href="{{ route('admin.measurement_schedules.create') }}{{ $presetProjectId ? '?project_id='.$presetProjectId : ($presetCustomerId ? '?customer_id='.$presetCustomerId : '') }}" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New Schedule
        </a>
        @endcan
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="schedulesTable">
                <thead class="table-light">
                    <tr>
                        <th>Title</th><th>Project</th><th>Component</th><th>Template</th>
                        <th>Version</th><th>Status</th><th class="text-end">Actions</th>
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
    $('#schedulesTable').DataTable({
        responsive: true,
        processing: true,
        ajax: {
            url: '{{ route("admin.measurement_schedules.datatable") }}',
            data: d => { d.project_id = {{ $presetProjectId ?? 'null' }}; d.customer_id = {{ $presetCustomerId ?? 'null' }}; }
        },
        columns: [
            { data: 'title' },
            { data: 'project' },
            { data: 'component' },
            { data: 'template' },
            { data: 'version', className: 'text-end' },
            { data: 'status', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });
});
</script>
@endpush
