@extends('layouts.master')

@section('title','Sales Settings')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">

  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h1 class="h3 text-primary mb-0">Sales Settings</h1>
      <small class="text-muted">Sales Module Configuration</small>
    </div>

    @can('sales.settings.edit')
    <button class="btn btn-primary" id="saveBtn">
      <i class="fas fa-save"></i> Save Settings
    </button>
    @endcan
  </div>

  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card shadow-sm">
        <div class="card-header fw-bold">
          <i class="fas fa-book me-1"></i> Quote Catalog
        </div>

        <div class="card-body">
          <form id="salesSettingsForm">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" role="switch"
                     name="require_unique_quote_catalog_code" id="requireUniqueQuoteCatalogCode"
                     value="1"
                     @checked(optional($settings)->require_unique_quote_catalog_code)
                     @disabled(!auth()->user()->can('sales.settings.edit'))>
              <label class="form-check-label" for="requireUniqueQuoteCatalogCode">
                Require unique Quote Catalog codes
              </label>
              <div class="small text-muted">
                When enabled, a Quote Catalog item's code must be unique within this company -
                items left without a code are unaffected. Disabled by default.
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
$.ajaxSetup({headers:{'X-CSRF-TOKEN':$('meta[name="csrf-token"]').attr('content')}});

function swalOk(msg){
  Swal.fire({icon:'success', title:'Success', text: msg || 'Saved.'});
}
function swalErr(xhr, fallback){
  const msg = xhr?.responseJSON?.message || fallback || 'Something went wrong.';
  Swal.fire({icon:'error', title:'Error', text: msg});
}

$('#saveBtn').on('click', function(){
  const form = $('#salesSettingsForm');

  Swal.fire({
    title: 'Saving...',
    allowOutsideClick: false,
    didOpen: ()=>Swal.showLoading()
  });

  $.post("{{ route('admin.sales.settings.save') }}", form.serialize())
    .done(res => swalOk(res.message))
    .fail(xhr => swalErr(xhr, 'Failed to save sales settings.'));
});
</script>
@endpush
