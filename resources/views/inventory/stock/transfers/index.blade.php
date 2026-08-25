@extends('layouts.master')
@section('title','Stock Transfers')

@section('content')
<div class="container-fluid">
  <div class="d-flex justify-content-between align-items-center mb-4">
      <h1 class="h3 text-primary">Stock Transfers</h1>
      <a href="{{ route('admin.inventory.stock.transfers.create') }}" class="btn btn-primary">
          <i class="fas fa-plus me-1"></i> New Transfer
      </a>
  </div>

  <div class="card shadow-sm">
    <div class="card-body">
      <table id="trfTable" class="table table-bordered w-100">
        <thead class="table-light">
          <tr>
            <th>No</th><th>From → To</th><th>Lines</th><th>Status</th><th>Posted</th><th>Actions</th>
          </tr>
        </thead>
      </table>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
  $('#trfTable').DataTable({
      serverSide:true, responsive:true,
      ajax:"{{ route('admin.inventory.stock.transfers.datatable') }}",
      columns:[
        {data:'transfer_no'},
        {data:'stores'},
        {data:'lines', className:'text-end'},
        {
          data:'status',
          render: s => s === 'draft'
            ? '<span class="badge bg-secondary">Draft</span>'
            : (s === 'posted'
                ? '<span class="badge bg-success">Posted</span>'
                : '<span class="badge bg-danger">Void</span>')
        },
        {data:'posted_at'},
        {data:'actions', orderable:false, searchable:false}
      ]
  });

  $(document).on('click', '.post-transfer', function () {
    const id = $(this).data('id');
    Swal.fire({
      title: 'Post this transfer?',
      html: 'Once posted, the transfer will be <b>locked</b> and cannot be edited.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Yes, Post Transfer'
    }).then(r => {
      if (!r.isConfirmed) return;
      $.post(`/admin/inventory/stock/transfers/${id}/post`)
        .done(res => {
          Swal.fire('Posted', res.message || 'Transfer posted.', 'success');
          $('#trfTable').DataTable().ajax.reload(null, false);
        })
        .fail(x => Swal.fire('Error', x.responseJSON?.message || 'Could not post transfer.', 'error'));
    });
  });

  $(document).on('click', '.delete-transfer', function () {
    const id = $(this).data('id');
    Swal.fire({
      title: 'Delete this draft?',
      text: 'This cannot be undone.',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonText: 'Yes, Delete'
    }).then(r => {
      if (!r.isConfirmed) return;
      $.ajax({ url: `/admin/inventory/stock/transfers/${id}`, type: 'DELETE' })
        .done(res => {
          Swal.fire('Deleted', res.ok || 'Transfer deleted.', 'success');
          $('#trfTable').DataTable().ajax.reload(null, false);
        })
        .fail(x => Swal.fire('Error', x.responseJSON?.message || 'Could not delete transfer.', 'error'));
    });
  });
});
</script>
@endpush
