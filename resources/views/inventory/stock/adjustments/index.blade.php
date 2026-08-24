@extends('layouts.master')

@section('title', 'Stock Adjustments')

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">Stock Adjustments</h1>
            <p class="text-muted mb-0">Inventory / Stock / Adjustments</p>
        </div>

        <a href="{{ route('admin.inventory.stock.adjustments.create') }}" class="btn btn-primary">
            <i class="fas fa-plus mr-1"></i> New Adjustment
        </a>
    </div>

    <div class="card shadow">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="adjustmentsTable" width="100%">
                    <thead class="bg-light">
                        <tr>
                            <th>#</th>
                            <th>Item</th>
                            <th>Store</th>
                            <th class="text-end">Before</th>
                            <th class="text-end">Delta</th>
                            <th class="text-end">After</th>
                            <th>Reason</th>
                            <th>By</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    $('#adjustmentsTable').DataTable({
        processing: true,
        serverSide: true,
        ajax: "{{ route('admin.inventory.stock.adjustments.datatable') }}",
        columns: [
            { data: 'id' },
            { data: 'variant' },
            { data: 'store' },
            { data: 'qty_before', className: 'text-end' },
            { data: 'qty_delta', className: 'text-end' },
            { data: 'qty_after', className: 'text-end' },
            { data: 'reason' },
            { data: 'adjusted_by_name' },
            { data: 'adjusted_at_fmt' },
        ]
    });
});
</script>
@endpush
