@extends('layouts.master')
@section('title','Quote Charge Types')

@section('content')
<div class="container-fluid">

  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h4 text-primary mb-0">Quote Charge Types</h1>
      <small class="text-muted">Optional additional charges (Delivery/Installation, Shipping, Clearance, etc.) that can be added to a Sales Quote</small>
    </div>
    <div class="d-print-none">
      <a href="{{ route('admin.sales.quotes.index') }}" class="btn btn-outline-secondary me-2"><i class="fas fa-arrow-left me-1"></i> Back</a>
      <button id="addBtn" class="btn btn-primary"><i class="fas fa-plus me-1"></i> Add Charge Type</button>
    </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-body">
      <table id="typesTbl" class="table table-bordered w-100">
        <thead class="table-light">
          <tr>
            <th>#</th>
            <th>Name</th>
            <th>On New Quotes</th>
            <th>Status</th>
            <th class="text-end">Actions</th>
          </tr>
        </thead>
      </table>
    </div>
  </div>
</div>

{{-- Modal --}}
<div class="modal fade" id="typeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form id="typeForm" class="modal-content">
      @csrf
      <input type="hidden" id="type_id">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title">Add Charge Type</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label">Name *</label>
            <input class="form-control" id="name" name="name" maxlength="120" required placeholder="e.g. Delivery/Installation, Shipping, Clearance">
          </div>
          <div class="col-12 form-check mt-2">
            <input class="form-check-input" type="checkbox" id="is_default_included">
            <label class="form-check-label" for="is_default_included">Pre-checked (shown by default) on new quotes</label>
          </div>
          <div class="col-12 form-check">
            <input class="form-check-input" type="checkbox" id="is_active" checked>
            <label class="form-check-label" for="is_active">Active</label>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success" id="saveBtn">Save</button>
      </div>
    </form>
  </div>
</div>
@endsection

@push('scripts')
<script>
const BASE   = "{{ route('admin.sales.quotes.cost_types.index') }}".replace(/\/$/, '');
const DT_URL = "{{ route('admin.sales.quotes.cost_types.datatable') }}";
const CSRF   = @json(csrf_token());

const modal  = new bootstrap.Modal('#typeModal');
const $form  = $('#typeForm');
const $id    = $('#type_id');
const $name  = $('#name');
const $def   = $('#is_default_included');
const $act   = $('#is_active');

const tbl = $('#typesTbl').DataTable({
  serverSide:true, responsive:true,
  ajax:{ url: DT_URL },
  columns:[
    {data:'DT_RowIndex', orderable:false, searchable:false},
    {data:'name', name:'name'},
    {data:'is_default_included_badge', orderable:false, searchable:false},
    {data:'is_active_badge', orderable:false, searchable:false},
    {data:'actions', orderable:false, searchable:false, className:'text-end'}
  ],
  order:[[1,'asc']]
});

$('#addBtn').on('click', () => {
  $form[0].reset();
  $id.val('');
  $def.prop('checked', false);
  $act.prop('checked', true);
  $('.modal-title').text('Add Charge Type');
  modal.show();
});

$('#saveBtn').on('click', function(e){
  e.preventDefault();
  const payload = {
    _token: CSRF,
    name: $name.val(),
    is_default_included: $def.is(':checked') ? 1 : 0,
    is_active: $act.is(':checked') ? 1 : 0,
  };

  const id = $id.val();
  const url = id ? `${BASE}/${id}` : BASE;
  const type = id ? 'PUT' : 'POST';

  $.ajax({url, type, data: payload})
    .done(res => { modal.hide(); tbl.ajax.reload(null,false); Swal.fire('Done', res.message || 'Saved', 'success'); })
    .fail(x => {
      const msg = x.responseJSON?.message || 'Save failed';
      const errs = x.responseJSON?.errors;
      Swal.fire('Error', errs ? Object.values(errs).flat().join('<br>') : msg, 'error');
    });
});

$(document).on('click', '.edit-type', function(){
  const r = $(this).data('record');
  $id.val(r.id); $name.val(r.name);
  $def.prop('checked', !!r.is_default_included);
  $act.prop('checked', !!r.is_active);
  $('.modal-title').text('Edit Charge Type');
  modal.show();
});

$(document).on('click', '.del-type', function(){
  const id = $(this).data('id');
  Swal.fire({title:'Delete this charge type?', text:'Quotes that already included it keep their printed amount.', icon:'warning', showCancelButton:true})
    .then(res => {
      if (!res.isConfirmed) return;
      $.ajax({url:`${BASE}/${id}`, type:'DELETE', data:{_token:CSRF}})
        .done(r => { tbl.ajax.reload(null,false); Swal.fire('Deleted', r.message || 'Removed', 'success'); })
        .fail(x => { Swal.fire('Error', x.responseJSON?.message || 'Failed', 'error'); });
    });
});
</script>
@endpush
