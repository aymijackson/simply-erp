@extends('layouts.master')
@section('title','Stock Transfers')

@section('content')
<div class="container-fluid">
  <div class="d-flex justify-content-between align-items-center mb-4">
      <h1 class="h3 text-primary">Stock Transfers</h1>
      <div>
          <button class="btn btn-outline-secondary me-2" id="reportBtn">
              <i class="fas fa-file-alt me-1"></i> Generate&nbsp;Report
          </button>
          <a href="{{ route('admin.inventory.stock.transfers.create') }}" class="btn btn-primary">
              <i class="fas fa-plus me-1"></i> New Transfer
          </a>
      </div>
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

{{-- Report Modal --}}
<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form id="reportForm" class="modal-content" target="_blank" method="GET" action="{{ route('admin.inventory.stock.transfers.export') }}">
      <div class="modal-header bg-secondary text-white">
        <h5 class="modal-title" id="reportModalLabel">Stock Transfer Report Filters</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label">From date</label>
            <input type="date" name="from" class="form-control">
          </div>
          <div class="col-md-6">
            <label class="form-label">To date</label>
            <input type="date" name="to" class="form-control">
          </div>
        </div>

        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">From Store</label>
            <select name="from_store_id" class="form-select select2-report-store">
              <option value="">-- Any store --</option>
              @foreach($stores as $s)
                <option value="{{ $s->id }}">{{ $s->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">To Store</label>
            <select name="to_store_id" class="form-select select2-report-store">
              <option value="">-- Any store --</option>
              @foreach($stores as $s)
                <option value="{{ $s->id }}">{{ $s->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-md-6">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <option value="">-- Any status --</option>
              <option value="draft">Draft</option>
              <option value="posted">Posted</option>
              <option value="void">Void</option>
            </select>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <div class="ms-auto d-flex gap-2">
            <button name="type" value="excel" class="btn btn-success">
              <i class="fas fa-file-excel me-1"></i> Excel
            </button>
            <button name="type" value="pdf" class="btn btn-danger">
              <i class="fas fa-file-pdf me-1"></i> PDF
            </button>
        </div>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
  const reportModal = new bootstrap.Modal(document.getElementById('reportModal'));
  $('#reportBtn').on('click', function () {
    reportModal.show();
  });

  $('.select2-report-store').select2({
    dropdownParent: $('#reportModal'),
    width: '100%'
  });

  // From/To Store guard - same rule as the transfer edit form: whichever
  // store is picked in one filter gets disabled in the other, and clears
  // it if they already matched. Both are optional here ("Any store"), so
  // the guard only kicks in once a real value is picked in either one.
  const $reportFrom = $('select[name="from_store_id"]');
  const $reportTo   = $('select[name="to_store_id"]');

  function syncReportStoreOptions() {
    const fromVal = $reportFrom.val();
    const toVal   = $reportTo.val();

    $reportFrom.find('option').prop('disabled', false);
    $reportTo.find('option').prop('disabled', false);

    if (fromVal) {
      $reportTo.find(`option[value="${fromVal}"]`).prop('disabled', true);
      if (toVal === fromVal) $reportTo.val('').trigger('change');
    }

    if (toVal) {
      $reportFrom.find(`option[value="${toVal}"]`).prop('disabled', true);
      if (fromVal === toVal) $reportFrom.val('').trigger('change');
    }
  }

  $reportFrom.on('change', syncReportStoreOptions);
  $reportTo.on('change', syncReportStoreOptions);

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
