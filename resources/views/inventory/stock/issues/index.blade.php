@extends('layouts.master')
@section('title','Stock Issues')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">
<div class="container-fluid">
  <div class="d-sm-flex align-items-center justify-content-between mb-4">
      <div>
        <h1 class="h3 mb-1 text-gray-800"><i class="fas fa-dolly text-primary me-2"></i>Stock Issues</h1>
        <div class="text-muted">Issue stock out of a store for consumption, BOM material use, sales, or write-off.</div>
      </div>
      <div class="mt-3 mt-sm-0">
        <button class="btn btn-outline-secondary me-2" id="reportBtn">
            <i class="fas fa-file-alt me-1"></i> Generate&nbsp;Report
        </button>
        <button id="addBtn" class="btn btn-primary"><i class="fas fa-plus me-1"></i> New Issue</button>
      </div>
  </div>

  {{-- KPI cards --}}
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3">
      <div class="card shadow-sm border-left-primary h-100">
        <div class="card-body py-3">
          <div class="text-xs text-uppercase text-muted fw-bold mb-1">Total Issues</div>
          <div class="h4 mb-0">{{ number_format($kpis['total']) }}</div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="card shadow-sm border-left-secondary h-100">
        <div class="card-body py-3">
          <div class="text-xs text-uppercase text-muted fw-bold mb-1">Draft</div>
          <div class="h4 mb-0">{{ number_format($kpis['draft']) }}</div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="card shadow-sm border-left-warning h-100">
        <div class="card-body py-3">
          <div class="text-xs text-uppercase text-muted fw-bold mb-1">Approved</div>
          <div class="h4 mb-0">{{ number_format($kpis['approved']) }}</div>
        </div>
      </div>
    </div>
    <div class="col-sm-6 col-lg-3">
      <div class="card shadow-sm border-left-success h-100">
        <div class="card-body py-3">
          <div class="text-xs text-uppercase text-muted fw-bold mb-1">Posted</div>
          <div class="h4 mb-0">{{ number_format($kpis['posted']) }}</div>
        </div>
      </div>
    </div>
  </div>

  <div class="card shadow-sm">
     <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <h6 class="m-0 font-weight-bold text-primary">All Stock Issues</h6>
     </div>
     <div class="card-body">
       <table id="issueTbl" class="table table-bordered table-hover w-100">
          <thead class="table-light">
            <tr>
              <th>No</th><th>Store</th><th>Status</th><th>Posted at</th><th class="text-end">Actions</th>
            </tr>
          </thead>
       </table>
     </div>
  </div>
</div>

{{-- Report Modal --}}
<div class="modal fade" id="reportModal" tabindex="-1" aria-labelledby="reportModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form id="reportForm" class="modal-content" target="_blank" method="GET" action="{{ route('admin.inventory.stock_issues.export') }}">
      <div class="modal-header bg-secondary text-white">
        <h5 class="modal-title" id="reportModalLabel">Stock Issue Report Filters</h5>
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
            <label class="form-label">Store</label>
            <select name="store_id" class="form-select select2-report-store">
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
              <option value="approved">Approved</option>
              <option value="posted">Posted</option>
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

{{-- ─── Create/Edit modal (header + dynamic lines) ───────────────────────── --}}
@include('inventory.stock.issues.partials.modal')
@endsection


@push('scripts')
<script>
$(function(){
   $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

   const reportModal = new bootstrap.Modal(document.getElementById('reportModal'));
   $('#reportBtn').on('click', () => reportModal.show());
   $('.select2-report-store').select2({ dropdownParent: $('#reportModal'), width: '100%' });

   const tbl = $('#issueTbl').DataTable({
       serverSide:true, responsive:true, ajax:"{{ route('admin.inventory.stock_issues.datatable') }}",
       columns:[
          {data:'issue_no'},
          {data:'store'},
          {data:'status'},
          {data:'posted_at'},
          {data:'actions', orderable:false, searchable:false, className:'text-end'}
       ],
       rowId: 'id'
   });

   function showAjaxError(xhr, {title='Error', fallback='Something went wrong'} = {}) {
    let msg = fallback;
    if (xhr.responseJSON) {
        const r = xhr.responseJSON;
        if (r.errors && typeof r.errors === 'object') {
          msg = Object.values(r.errors).flat().join('<br>');
        } else if (typeof r.message === 'string' && r.message.trim()) {
          msg = r.message;
        }
    }
    Swal.fire({ icon:'error', title, html: msg });
   }

   // Single set of delegated handlers (bound once - no drawCallback
   // duplication, which previously double-fired Post on every click).
   $('#issueTbl').on('click', '.edit-btn', function () {
       window.openIssueModal($(this).data('id'));
   });

   $('#issueTbl').on('click', '.approve-btn', function () {
       const id = $(this).data('id');
       Swal.fire({title:'Approve this draft?', icon:'question', showCancelButton:true, confirmButtonText:'Yes, approve'})
           .then(res => {
               if (!res.isConfirmed) return;
               $.post(`/admin/inventory/stock-issues/${id}/approve`)
                .done(() => { tbl.ajax.reload(null,false); Swal.fire('Approved','','success'); })
                .fail(xhr => showAjaxError(xhr, {title:'Approve failed'}));
           });
   });

   $('#issueTbl').on('click', '.post-btn', function () {
       const id = $(this).data('id');
       Swal.fire({title:'Post this issue?', icon:'question', showCancelButton:true, confirmButtonText:'Yes, post'})
           .then(res => {
               if (!res.isConfirmed) return;
               $.post(`/admin/inventory/stock-issues/${id}/post`)
                .done(() => { tbl.ajax.reload(null,false); Swal.fire('Posted', 'Issue successfully posted', 'success'); })
                .fail(xhr => {
                    if (xhr.status === 422 && xhr.responseJSON?.errors?.qty?.length) {
                        Swal.fire({icon:'error', title:'Insufficient stock', html: xhr.responseJSON.errors.qty[0]});
                        return;
                    }
                    showAjaxError(xhr, {title:'Post failed'});
                });
           });
   });

   $('#issueTbl').on('click', '.unpost-btn', function () {
       const id = $(this).data('id');
       Swal.fire({title:'Unpost this issue?', text:'This reverses the stock ledger entries.', icon:'warning', showCancelButton:true, confirmButtonText:'Yes, unpost'})
           .then(res => {
               if (!res.isConfirmed) return;
               $.post(`/admin/inventory/stock-issues/${id}/unpost`)
                .done(() => { tbl.ajax.reload(null,false); Swal.fire('Unposted','','success'); })
                .fail(xhr => showAjaxError(xhr, {title:'Unpost failed'}));
           });
   });

   $('#issueTbl').on('click', '.delete-btn', function () {
       const id = $(this).data('id');
       Swal.fire({title:'Delete this draft?', text:'This cannot be undone.', icon:'warning', showCancelButton:true, confirmButtonText:'Yes, delete'})
           .then(res => {
               if (!res.isConfirmed) return;
               $.ajax({ url: `/admin/inventory/stock-issues/${id}`, type: 'DELETE' })
                .done(() => { tbl.ajax.reload(null,false); Swal.fire('Deleted','','success'); })
                .fail(xhr => showAjaxError(xhr, {title:'Delete failed'}));
           });
   });
});
</script>
@endpush
