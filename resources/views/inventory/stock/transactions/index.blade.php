@extends('layouts.master')

@section('title','Stock Transactions')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
  <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
          <h1 class="h3 text-primary mb-0">Stock Transactions <small class="text-muted">Inventory</small></h1>
          <p class="text-muted mb-0">
              Read-only ledger of every stock movement. To make a correction, use
              <a href="{{ route('admin.inventory.stock.adjustments.create') }}">Stock Adjustments</a>.
          </p>
      </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table id="transactionTable" class="table table-bordered w-100">
          <thead class="thead-light">
            <tr>
              <th>Product Variant</th>
              <th>Store</th>
              <th>Tx Type</th>
              <th class="text-end">Qty</th>
              <th class="text-end">Unit Cost</th>
              <th>Source</th>
              <th class="text-end">Tx Date</th>
            </tr>
          </thead>
        </table>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<link  href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
$('#transactionTable').DataTable({
    serverSide:true,
    responsive:true,
    processing:true,
    ajax:"{{ route('admin.inventory.stock_entries.transactions.datatable') }}",
    order: [[6, 'desc']],
    columns:[
      {data:'variant'},
      {data:'store'},
      {data:'tx_type'},
      {data:'qty', className:'text-end'},
      {data:'unit_cost', className:'text-end'},
      {data:'source'},
      {data:'tx_date', className:'text-end'},
    ],
});
</script>
@endpush
