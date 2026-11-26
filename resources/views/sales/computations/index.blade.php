@extends('layouts.master')

@section('title', 'Computations')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Computations</h1>
            <div class="text-muted">Build up BoQ/Quote line pricing (labour, logistics, markup, etc.) before pushing to a real document.</div>
        </div>
        @can('sales.computations.create')
        <a href="{{ route('admin.sales.computations.create') }}{{ $presetProjectId ? '?project_id='.$presetProjectId : '' }}" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New Computation
        </a>
        @endcan
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="computationsTable">
                <thead class="table-light">
                    <tr>
                        <th>Title</th>
                        <th>Project</th>
                        <th>Template</th>
                        <th>Source</th>
                        <th class="text-end">Subtotal</th>
                        <th class="text-end">Markup</th>
                        <th class="text-end">Grand Total</th>
                        <th>Updated</th>
                        <th class="text-end">Actions</th>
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
$(document).ready(function(){
    $('#computationsTable').DataTable({
        responsive: true,
        processing: true,
        serverSide: true,
        ajax: {
            url: '{{ route("admin.sales.computations.datatable") }}',
            data: d => { d.project_id = {{ $presetProjectId ?? 'null' }}; }
        },
        columns: [
            { data: 'title' },
            { data: 'project' },
            { data: 'template' },
            { data: 'source', orderable: false },
            { data: 'subtotal', className: 'text-end' },
            { data: 'markup', className: 'text-end' },
            { data: 'grand_total', className: 'text-end' },
            { data: 'updated_at' },
            { data: 'actions', orderable: false, className: 'text-end' }
        ],
        order: [[7, 'desc']]
    });
});
</script>
@endpush
