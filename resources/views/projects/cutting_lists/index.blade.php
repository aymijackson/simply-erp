@extends('layouts.master')

@section('title', 'Cutting Lists')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Cutting Lists</h1>
            <div class="text-muted">The board/panel breakdown for a furniture piece, ready to push to Production.</div>
        </div>
        @can('projects.cutting_lists.create')
        <a href="{{ route('admin.cutting_lists.create') }}{{ $presetProjectId ? '?project_id='.$presetProjectId : '' }}" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New Cutting List
        </a>
        @endcan
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="cuttingListsTable">
                <thead class="table-light">
                    <tr>
                        <th>Title</th><th>Project</th><th>Component</th>
                        <th>Items</th><th>Status</th><th class="text-end">Actions</th>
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
    $('#cuttingListsTable').DataTable({
        responsive: true,
        processing: true,
        ajax: {
            url: '{{ route("admin.cutting_lists.datatable") }}',
            data: d => { d.project_id = {{ $presetProjectId ?? 'null' }}; }
        },
        columns: [
            { data: 'title' },
            { data: 'project' },
            { data: 'component' },
            { data: 'items', className: 'text-end' },
            { data: 'status', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });
});
</script>
@endpush
