@extends('layouts.master')

@section('title', 'Borrowed Stock / Tool Loans')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 text-primary mb-0"><i class="fas fa-wrench me-2"></i>Borrowed Stock / Tool Loans</h1>
            <small class="text-muted">Every stock issue line with a return date - tools and anything else marked as a loan at the point of issue</small>
        </div>
        <a href="{{ route('admin.inventory.stock_issues.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Stock Issues
        </a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Active Loans</div>
                    <div class="fs-3 fw-bold">{{ $kpis['active'] }}</div>
                    <div class="small text-muted mt-1">Not yet returned</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Overdue</div>
                    <div class="fs-3 fw-bold text-danger">{{ $kpis['overdue'] }}</div>
                    <div class="small text-muted mt-1">Past the expected return date</div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-body">
                    <div class="small text-muted">Returned</div>
                    <div class="fs-3 fw-bold text-success">{{ $kpis['returned'] }}</div>
                    <div class="small text-muted mt-1">All time</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-md-3">
                    <select id="f_status" class="form-control form-control-sm">
                        <option value="">All Statuses</option>
                        <option value="active">On Loan</option>
                        <option value="overdue">Overdue</option>
                        <option value="returned">Returned</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive">
                <table id="loansTable" class="table table-bordered table-hover align-middle" style="width:100%">
                    <thead class="bg-light">
                        <tr>
                            <th>SKU</th>
                            <th>Item</th>
                            <th>Type</th>
                            <th class="text-end">Qty</th>
                            <th>Issue No</th>
                            <th>Recipient</th>
                            <th>Expected Return</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

$(function () {
    const table = $('#loansTable').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: "{{ route('admin.inventory.stock_issues.loans.datatable') }}",
            data: function (d) { d.status = $('#f_status').val(); }
        },
        columns: [
            {data: 'sku'},
            {data: 'product_name'},
            {data: 'item_type'},
            {data: 'qty', className: 'text-end'},
            {data: 'issue_no'},
            {data: 'recipient'},
            {data: 'expected_return_date'},
            {data: 'status'},
            {data: 'actions', orderable: false, searchable: false},
        ],
        order: [[6, 'asc']]
    });

    $('#f_status').on('change', function () { table.ajax.reload(); });

    $('#loansTable').on('click', '.mark-returned', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Mark as returned?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, returned'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.post(`/admin/inventory/stock-issues/lines/${id}/return`)
                .done(function (res) { Swal.fire('Done', res.message, 'success'); table.ajax.reload(null, false); })
                .fail(function (xhr) { Swal.fire('Error', xhr.responseJSON?.message || 'Failed', 'error'); });
        });
    });
});
</script>
@endpush
