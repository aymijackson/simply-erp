@extends('layouts.master')

@section('title', 'Bills of Quantities')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Bills of Quantities</h1>
            <div class="text-muted">Costing documents for more elaborate projects - sections ("Bills") of line items with per-section subtotals and a final summary.</div>
        </div>
        @can('sales.boqs.create')
        <a href="{{ route('admin.sales.boqs.create') }}" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New BoQ
        </a>
        @endcan
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="boqsTable">
                <thead class="table-light">
                    <tr>
                        <th>BoQ #</th>
                        <th>Project</th>
                        <th>Customer</th>
                        <th>Date</th>
                        <th class="text-end">Total</th>
                        <th>Status</th>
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
$(function () {
    $('#boqsTable').DataTable({
        responsive: true,
        processing: true,
        serverSide: true,
        ajax: '{{ route("admin.sales.boqs.datatable") }}',
        columns: [
            { data: 'boq_no' },
            { data: 'project_name' },
            { data: 'customer' },
            { data: 'boq_date_fmt' },
            { data: 'total_fmt', className: 'text-end' },
            { data: 'status_badge', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });
});
</script>
@endpush
