@extends('layouts.master')
@section('title','Department Budgets')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h3 text-primary mb-0">Department Budgets</h1>
      <small class="text-muted">Procurement / Spend Control</small>
    </div>

    @can('procurement.department_budgets.create')
    <button class="btn btn-primary" id="createBtn">
      <i class="fas fa-plus"></i> New Budget
    </button>
    @endcan
  </div>

  <div class="alert alert-info">
    <i class="fas fa-info-circle me-1"></i>
    A department with no budget row here is never spend-checked. When a budget exists, approving a Purchase Order
    whose originating requisition belongs to that department - for a total that would exceed the remaining amount for
    the PO date's year - is blocked.
  </div>

  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="row g-2 align-items-end">
        <div class="col-md-3">
          <label class="text-muted small">Department</label>
          <select class="form-control" id="f_department_id">
            <option value="">All</option>
            @foreach($departments as $dept)
              <option value="{{ $dept->id }}">{{ $dept->name }}</option>
            @endforeach
          </select>
        </div>

        <div class="col-md-2">
          <label class="text-muted small">Fiscal Year</label>
          <input type="number" class="form-control" id="f_fiscal_year" placeholder="e.g. {{ date('Y') }}">
        </div>

        <div class="col-md-2 d-flex gap-2">
          <button class="btn btn-outline-primary w-100" id="applyBtn">
            <i class="fas fa-filter"></i>
          </button>
          <button class="btn btn-outline-secondary w-100" id="resetBtn">
            <i class="fas fa-undo"></i>
          </button>
        </div>
      </div>
    </div>
  </div>

  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle" id="budgetTable" style="width:100%">
          <thead class="bg-light">
            <tr>
              <th>Department</th>
              <th style="width:100px;">Year</th>
              <th style="width:140px;" class="text-end">Allocated</th>
              <th style="width:140px;" class="text-end">Used</th>
              <th style="width:160px;" class="text-end">Remaining</th>
              <th>Notes</th>
              <th style="width:120px;">Actions</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>
</div>

@include('procurement.department_budgets.partials.modal')
@endsection

@push('scripts')
<script>
$.ajaxSetup({
  headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}
});

const dtUrl = "{{ route('admin.procurement.department_budgets.datatable') }}";
const baseUrl = "{{ url('admin/procurement/department-budgets') }}";

let DT = null;

function toastOk(msg){
  return Swal.fire({ icon:'success', title:'Success', text: msg || 'Done', timer:1200, showConfirmButton:false });
}
function toastErr(msg){
  return Swal.fire({ icon:'error', title:'Error', text: msg || 'Something went wrong' });
}
function confirmBox(opts){
  return Swal.fire(Object.assign({ icon:'warning', showCancelButton:true, confirmButtonText:'Yes' }, opts || {}));
}

function initDT(){
  DT = $('#budgetTable').DataTable({
    processing: true,
    responsive: true,
    pageLength: 10,
    ajax: {
      url: dtUrl,
      data: function(d){
        d.department_id = $('#f_department_id').val();
        d.fiscal_year = $('#f_fiscal_year').val();
      },
      dataSrc: 'data'
    },
    columns: [
      {data:'department'},
      {data:'fiscal_year'},
      {data:'amount', className:'text-end'},
      {data:'used', className:'text-end'},
      {data:'remaining_badge', className:'text-end'},
      {data:'notes'},
      {data:'actions', orderable:false, searchable:false},
    ],
    order: [[1,'desc'],[0,'asc']]
  });
}

function refreshDT(){ if (DT) DT.ajax.reload(null, false); }

$('#applyBtn').on('click', refreshDT);
$('#resetBtn').on('click', function(){
  $('#f_department_id').val('');
  $('#f_fiscal_year').val('');
  refreshDT();
});

const modalEl = new bootstrap.Modal(document.getElementById('budgetModal'));

function resetForm(){
  $('#budgetForm')[0].reset();
  $('#budget_id').val('');
}

$('#createBtn').on('click', function(){
  resetForm();
  $('#budgetModalTitle').text('New Department Budget');
  $('#budget_fiscal_year').val(new Date().getFullYear());
  modalEl.show();
});

$(document).on('click', '.btn-edit-budget', function(){
  const btn = $(this);
  resetForm();
  $('#budgetModalTitle').text('Edit Department Budget');
  $('#budget_id').val(btn.data('id'));
  $('#budget_department_id').val(btn.data('department_id'));
  $('#budget_fiscal_year').val(btn.data('fiscal_year'));
  $('#budget_amount').val(btn.data('amount'));
  $('#budget_notes').val(btn.data('notes') === '—' ? '' : btn.data('notes'));
  modalEl.show();
});

$('#budgetForm').on('submit', function(e){
  e.preventDefault();

  const id = $('#budget_id').val();
  const payload = {
    department_id: $('#budget_department_id').val(),
    fiscal_year: $('#budget_fiscal_year').val(),
    amount: $('#budget_amount').val(),
    notes: $('#budget_notes').val() || null,
  };

  if(!payload.department_id) return toastErr('Select a department.');
  if(!payload.fiscal_year) return toastErr('Fiscal year is required.');
  if(payload.amount === '' || payload.amount === null) return toastErr('Allocated amount is required.');

  const url = id ? `${baseUrl}/${id}` : baseUrl;
  const method = id ? 'PUT' : 'POST';

  $.ajax({ url, method, data: payload })
    .done(res=>{
      modalEl.hide();
      toastOk(res.message || 'Saved.');
      refreshDT();
    })
    .fail(xhr=> toastErr(xhr?.responseJSON?.message || 'Save failed.'));
});

$(document).on('click', '.btn-del-budget', function(){
  const id = $(this).data('id');
  confirmBox({title:'Delete this budget?', text:'This removes the allocation entirely.'})
    .then(r=>{
      if(!r.isConfirmed) return;
      $.ajax({ url:`${baseUrl}/${id}`, method:'DELETE' })
        .done(res=>{ toastOk(res.message || 'Deleted'); refreshDT(); })
        .fail(xhr=> toastErr(xhr?.responseJSON?.message || 'Delete failed.'));
    });
});

$(function(){ initDT(); });
</script>
@endpush
